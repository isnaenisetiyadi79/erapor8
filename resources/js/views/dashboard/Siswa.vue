<script setup>
const loadingBody = ref(true)
const errorMsg = ref('')
const pd = ref(null)
const rombel = ref(null)
const merdeka = ref(true)
const pembelajaran = ref([])
const ringkasan = ref({
  total_mapel: 0,
  dinilai: 0,
  rata_rata: null,
})
const kehadiran = ref({
  sakit: 0,
  izin: 0,
  alpa: 0,
})
const ekskul = ref([])
const prakerin = ref([])
const kokurikuler = ref(null)
const catatanWalas = ref(null)
const cetak = ref(null)

onMounted(async () => {
  await fetchData()
})

const fetchData = async () => {
  loadingBody.value = true
  errorMsg.value = ''
  try {
    await $api('/dashboard', {
      method: 'POST',
      body: {
        periode_aktif: $semester.nama,
        sekolah_id: $user.sekolah_id,
        semester_id: $semester.semester_id,
      },
      onResponse({ response }) {
        const getData = response._data
        if (getData) {
          pd.value = getData.pd ?? null
          rombel.value = getData.rombel ?? null
          merdeka.value = getData.merdeka ?? true
          pembelajaran.value = getData.pembelajaran ?? []
          ringkasan.value = getData.ringkasan ?? { total_mapel: 0, dinilai: 0, rata_rata: null }
          kehadiran.value = getData.kehadiran ?? { sakit: 0, izin: 0, alpa: 0 }
          ekskul.value = getData.ekskul ?? []
          prakerin.value = getData.prakerin ?? []
          kokurikuler.value = getData.kokurikuler ?? null
          catatanWalas.value = getData.catatan_walas ?? null
          cetak.value = getData.cetak ?? null
        }
      },
    })
  } catch (error) {
    console.error('fetchData siswa', error)
    errorMsg.value = 'Gagal memuat data beranda siswa. Silakan muat ulang halaman.'
  } finally {
    loadingBody.value = false
  }
}

const groupedPembelajaran = computed(() => {
  const groups = []
  const map = new Map()
  for (const item of pembelajaran.value) {
    const key = item.kelompok || 'Mata Pelajaran'
    if (!map.has(key)) {
      const group = { kelompok: key, items: [] }
      map.set(key, group)
      groups.push(group)
    }
    map.get(key).items.push(item)
  }
  return groups
})

const totalAbsen = computed(() => {
  return (kehadiran.value.sakit || 0) + (kehadiran.value.izin || 0) + (kehadiran.value.alpa || 0)
})

const dokumenCetak = computed(() => {
  const c = cetak.value
  if (!c) return []

  const urlAkademik = c.is_new_ppa
    ? `/cetak/rapor-akademik/${c.peserta_didik_id}/${c.sekolah_id}/${c.semester_id}`
    : (c.merdeka || c.is_ppa) && c.anggota_rombel_id
      ? `/cetak/rapor-nilai-akhir/${c.anggota_rombel_id}/${c.sekolah_id}/${c.semester_id}`
      : `/cetak/rapor-semester/${c.peserta_didik_id}/${c.sekolah_id}/${c.semester_id}`

  return [
    {
      kunci: 'depan',
      label: 'Halaman Depan',
      warna: 'success',
      url: `/cetak/rapor-cover/${c.peserta_didik_id}/${c.sekolah_id}/${c.semester_id}`,
    },
    {
      kunci: 'akademik',
      label: 'Rapor Akademik',
      warna: 'warning',
      url: urlAkademik,
    },
    c.merdeka && !c.is_new_ppa && c.anggota_rombel_id && {
      kunci: 'p5',
      label: 'Rapor P5',
      warna: 'info',
      url: `/cetak/rapor-p5/${c.anggota_rombel_id}/${c.semester_id}`,
    },
    {
      kunci: 'pendukung',
      label: 'Dokumen Pendukung',
      warna: 'error',
      url: `/cetak/rapor-pelengkap/${c.peserta_didik_id}/${c.sekolah_id}/${c.semester_id}`,
    },
  ].filter(Boolean)
})

const warnaNilai = nilai => {
  if (nilai === null || nilai === undefined) return 'secondary'
  if (nilai >= 85) return 'success'
  if (nilai >= 75) return 'primary'
  if (nilai >= 60) return 'warning'
  return 'error'
}
</script>

<template>
  <div>
    <VCard v-if="loadingBody">
      <VCardText class="text-center py-12">
        <VProgressCircular :size="60" indeterminate color="primary" />
        <div class="text-body-1 mt-4">Memuat data nilai dan informasi siswa...</div>
      </VCardText>
    </VCard>

    <VAlert v-else-if="errorMsg" type="error" variant="tonal" class="mb-6">
      {{ errorMsg }}
    </VAlert>

    <VAlert v-else-if="!pd || !rombel" type="warning" variant="tonal" class="mb-6">
      Data peserta didik atau rombongan belajar pada semester <strong>{{ $semester.nama }}</strong> belum ditemukan.
    </VAlert>

    <template v-else>
      <!-- Identitas Siswa, Info Rombel & Cetak Rapor -->
      <VCard class="mb-6">
        <VCardText>
          <VRow align="center">
            <VCol cols="12" md="7">
              <div class="d-flex align-center gap-4">
                <VAvatar size="64" rounded="lg" color="primary" variant="tonal">
                  <VImg v-if="pd.photo" :src="pd.photo" :alt="pd.nama" cover />
                  <VIcon v-else icon="tabler-user" size="32" />
                </VAvatar>
                <div>
                  <h4 class="text-h5 font-weight-semibold mb-1">
                    {{ pd.nama }}
                  </h4>
                  <div class="text-body-2 text-medium-emphasis">
                    NIS: <strong>{{ pd.no_induk || '-' }}</strong> &bull;
                    NISN: <strong>{{ pd.nisn || '-' }}</strong> &bull;
                    Kelas: <strong>{{ rombel.nama }}</strong>
                    <span v-if="merdeka"> (Fase {{ rombel.fase }})</span>
                  </div>
                  <div class="text-body-2 text-medium-emphasis mt-1">
                    Wali Kelas: <strong>{{ rombel.wali_kelas }}</strong> &bull;
                    Semester: <strong>{{ $semester.nama }}</strong>
                  </div>
                  <div v-if="rombel.jurusan && rombel.jurusan !== '-'" class="text-caption text-medium-emphasis mt-1">
                    {{ rombel.jurusan }} &mdash; {{ rombel.kurikulum }}
                  </div>
                </div>
              </div>
            </VCol>
            <VCol cols="12" md="5">
              <div v-if="dokumenCetak.length" class="d-flex flex-wrap justify-md-end gap-2">
                <VBtn
                  v-for="doc in dokumenCetak"
                  :key="doc.kunci"
                  :color="doc.warna"
                  variant="tonal"
                  size="small"
                  prepend-icon="tabler-file-type-pdf"
                  :href="doc.url"
                  target="_blank"
                >
                  {{ doc.label }}
                </VBtn>
              </div>
            </VCol>
          </VRow>
        </VCardText>
      </VCard>

      <!-- Ringkasan Statistik -->
      <VRow class="mb-6">
        <VCol cols="6" sm="3">
          <VCard>
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-caption text-medium-emphasis">Mata Pelajaran</div>
                <div class="text-h4 font-weight-bold mt-1">{{ ringkasan.total_mapel }}</div>
              </div>
              <VAvatar color="primary" variant="tonal" rounded size="42">
                <VIcon icon="tabler-books" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="3">
          <VCard>
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-caption text-medium-emphasis">Sudah Dinilai</div>
                <div class="text-h4 font-weight-bold mt-1">
                  {{ ringkasan.dinilai }}/{{ ringkasan.total_mapel }}
                </div>
              </div>
              <VAvatar color="success" variant="tonal" rounded size="42">
                <VIcon icon="tabler-checklist" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="3">
          <VCard>
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-caption text-medium-emphasis">Rata-rata Nilai</div>
                <div class="text-h4 font-weight-bold mt-1">
                  {{ ringkasan.rata_rata !== null ? ringkasan.rata_rata : '-' }}
                </div>
              </div>
              <VAvatar color="info" variant="tonal" rounded size="42">
                <VIcon icon="tabler-chart-bar" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="3">
          <VCard>
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-caption text-medium-emphasis">Ketidakhadiran</div>
                <div class="text-h4 font-weight-bold mt-1">{{ totalAbsen }} hari</div>
              </div>
              <VAvatar color="warning" variant="tonal" rounded size="42">
                <VIcon icon="tabler-calendar-off" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>

      <!-- Tabel Nilai Mata Pelajaran -->
      <VCard class="mb-6">
        <VCardItem>
          <VCardTitle>Nilai Mata Pelajaran &mdash; {{ $semester.nama }}</VCardTitle>
          <VCardSubtitle>Daftar nilai akhir dan capaian kompetensi per mata pelajaran</VCardSubtitle>
        </VCardItem>
        <VDivider />
        <VTable v-if="pembelajaran.length" class="text-body-2">
          <thead>
            <tr>
              <th class="text-center" style="width: 56px;">No</th>
              <th style="min-width: 220px;">Mata Pelajaran</th>
              <th style="min-width: 180px;">Guru Pengampu</th>
              <th class="text-center" style="width: 110px;">Nilai Akhir</th>
              <th v-if="!merdeka" class="text-center" style="width: 120px;">Keterampilan</th>
              <th style="min-width: 300px;">Capaian Kompetensi</th>
            </tr>
          </thead>
          <tbody>
            <template v-for="group in groupedPembelajaran" :key="group.kelompok">
              <tr class="bg-var-theme-background">
                <td :colspan="merdeka ? 5 : 6" class="font-weight-bold text-primary">
                  {{ group.kelompok }}
                </td>
              </tr>
              <tr v-for="item in group.items" :key="item.pembelajaran_id">
                <td class="text-center">{{ item.no }}</td>
                <td>
                  <div class="font-weight-medium">
                    {{ item.nama_mata_pelajaran }}
                    <VChip v-if="item.is_pilihan" size="x-small" color="info" variant="tonal" class="ms-1">
                      Pilihan
                    </VChip>
                  </div>
                </td>
                <td>{{ item.guru }}</td>
                <td class="text-center">
                  <VChip
                    v-if="item.nilai_akhir !== null"
                    :color="warnaNilai(item.nilai_akhir)"
                    size="small"
                    class="font-weight-bold"
                  >
                    {{ item.nilai_akhir }}
                  </VChip>
                  <span v-else class="text-disabled">-</span>
                </td>
                <td v-if="!merdeka" class="text-center">
                  <VChip
                    v-if="item.nilai_keterampilan !== null"
                    :color="warnaNilai(item.nilai_keterampilan)"
                    size="small"
                    variant="tonal"
                  >
                    {{ item.nilai_keterampilan }}
                  </VChip>
                  <span v-else class="text-disabled">-</span>
                </td>
                <td class="py-2">
                  <template v-if="item.deskripsi_pengetahuan || item.deskripsi_keterampilan">
                    <div v-if="item.deskripsi_pengetahuan">{{ item.deskripsi_pengetahuan }}</div>
                    <VDivider v-if="item.deskripsi_pengetahuan && item.deskripsi_keterampilan" class="my-1" />
                    <div v-if="item.deskripsi_keterampilan">{{ item.deskripsi_keterampilan }}</div>
                  </template>
                  <span v-else class="text-disabled">Belum ada deskripsi capaian kompetensi</span>
                </td>
              </tr>
            </template>
          </tbody>
        </VTable>
        <VCardText v-else class="text-center text-medium-emphasis py-8">
          Belum ada data mata pelajaran pada semester ini.
        </VCardText>
      </VCard>

      <!-- Ketidakhadiran & Catatan Wali Kelas / Kokurikuler -->
      <VRow class="mb-6">
        <VCol cols="12" md="4">
          <VCard class="h-100">
            <VCardItem>
              <VCardTitle>Ketidakhadiran</VCardTitle>
            </VCardItem>
            <VDivider />
            <VTable density="compact">
              <tbody>
                <tr>
                  <td>Sakit</td>
                  <td class="text-end font-weight-semibold">{{ kehadiran.sakit }} hari</td>
                </tr>
                <tr>
                  <td>Izin</td>
                  <td class="text-end font-weight-semibold">{{ kehadiran.izin }} hari</td>
                </tr>
                <tr>
                  <td>Tanpa Keterangan (Alpa)</td>
                  <td class="text-end font-weight-semibold">{{ kehadiran.alpa }} hari</td>
                </tr>
              </tbody>
            </VTable>
          </VCard>
        </VCol>

        <VCol cols="12" md="8">
          <VCard class="h-100">
            <VCardItem>
              <VCardTitle>Catatan Wali Kelas</VCardTitle>
            </VCardItem>
            <VDivider />
            <VCardText>
              <p v-if="catatanWalas" class="mb-0" style="white-space: pre-line;">
                {{ catatanWalas }}
              </p>
              <p v-else class="text-disabled mb-0">
                Belum ada catatan wali kelas.
              </p>

              <template v-if="kokurikuler">
                <VDivider class="my-4" />
                <div class="text-subtitle-2 font-weight-semibold mb-1">Kokurikuler</div>
                <p class="mb-0 text-body-2" style="white-space: pre-line;">
                  {{ kokurikuler }}
                </p>
              </template>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>

      <!-- Ekstrakurikuler -->
      <VCard class="mb-6">
        <VCardItem>
          <VCardTitle>Ekstrakurikuler</VCardTitle>
        </VCardItem>
        <VDivider />
        <VTable v-if="ekskul.length" density="comfortable">
          <thead>
            <tr>
              <th class="text-center" style="width: 56px;">No</th>
              <th>Nama Ekstrakurikuler</th>
              <th class="text-center" style="width: 140px;">Predikat</th>
              <th>Keterangan</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(item, idx) in ekskul" :key="idx">
              <td class="text-center">{{ idx + 1 }}</td>
              <td class="font-weight-medium">{{ item.nama }}</td>
              <td class="text-center">
                <VChip v-if="item.predikat" size="small" color="primary" variant="tonal">
                  {{ item.predikat }}
                </VChip>
                <span v-else class="text-disabled">-</span>
              </td>
              <td>{{ item.deskripsi }}</td>
            </tr>
          </tbody>
        </VTable>
        <VCardText v-else class="text-disabled">
          Belum ada data ekstrakurikuler pada semester ini.
        </VCardText>
      </VCard>

      <!-- Praktik Kerja Lapangan (jika ada) -->
      <VCard v-if="prakerin.length">
        <VCardItem>
          <VCardTitle>Praktik Kerja Lapangan (PKL)</VCardTitle>
        </VCardItem>
        <VDivider />
        <VTable density="comfortable">
          <thead>
            <tr>
              <th class="text-center" style="width: 56px;">No</th>
              <th>Mitra DU/DI</th>
              <th>Lokasi</th>
              <th class="text-center">Lamanya (Bulan)</th>
              <th>Keterangan</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(item, idx) in prakerin" :key="idx">
              <td class="text-center">{{ idx + 1 }}</td>
              <td class="font-weight-medium">{{ item.mitra }}</td>
              <td>{{ item.lokasi }}</td>
              <td class="text-center">{{ item.lama }}</td>
              <td>{{ item.keterangan }}</td>
            </tr>
          </tbody>
        </VTable>
      </VCard>
    </template>
  </div>
</template>
