<script setup>
definePage({
  meta: {
    action: 'read',
    subject: 'Rekap_Eligible',
    title: '10 Besar',
  },
})

const loadingInit = ref(true)
const loadingData = ref(false)
const tabAktif = ref('peringkat')

// Opsi filter
const daftarTingkat = ref([])
const daftarJurusan = ref([])

// State pengaturan
const mode = ref('semua') // 'semua' | 'wakil'
const wakilPerRombel = ref(3) // 1 | 2 | 3
const jumlahTop = ref(10)
const tingkat = ref(null)
const jurusanSpId = ref(null)
const wajibLengkap = ref(true)
const cariBelumLengkap = ref('')

// Hasil
const hasil = ref(null)

// Modal detail nilai siswa
const modalDetail = ref({
  show: false,
  siswa: null,
})

const opsiTingkat = computed(() => [
  { title: 'Semua Tingkat', value: null },
  ...daftarTingkat.value.map(t => ({ title: `Kelas ${t}`, value: t })),
])

const opsiJurusan = computed(() => [
  { nama: 'Semua Jurusan', jurusan_sp_id: null },
  ...daftarJurusan.value,
])

const queryString = computed(() => {
  const params = new URLSearchParams({
    semester_id: $semester.semester_id,
    mode: mode.value,
    wakil_per_rombel: String(wakilPerRombel.value),
    jumlah_top: String(Math.max(1, Number(jumlahTop.value) || 10)),
    wajib_lengkap: wajibLengkap.value ? '1' : '0',
  })
  if (tingkat.value) params.set('tingkat', String(tingkat.value))
  if (jurusanSpId.value) params.set('jurusan_sp_id', jurusanSpId.value)
  return params.toString()
})

const urlExcel = computed(() => `/downloads/sepuluh-besar/${$user.sekolah_id}?${queryString.value}`)
const urlPdf = computed(() => `/cetak/sepuluh-besar/${$user.sekolah_id}?${queryString.value}`)

const top3 = computed(() => (hasil.value?.siswa || []).slice(0, 3))

const belumLengkapTersaring = computed(() => {
  const list = hasil.value?.belum_lengkap || []
  const q = cariBelumLengkap.value.trim().toLowerCase()
  if (!q) return list
  return list.filter(s =>
    s.nama.toLowerCase().includes(q)
    || String(s.rombel || '').toLowerCase().includes(q)
    || String(s.jurusan || '').toLowerCase().includes(q)
    || (s.mapel_kosong || []).some(m => m.toLowerCase().includes(q)),
  )
})

const warnaPeringkat = p => {
  if (p === 1) return 'success'
  if (p === 2) return 'info'
  if (p === 3) return 'warning'
  return 'secondary'
}

const fmtAngka = v => (v === null || v === undefined ? '-' : Number(v).toFixed(2))

const setTopCepat = n => {
  jumlahTop.value = n
  muatData()
}

const muatData = async () => {
  loadingData.value = true
  try {
    hasil.value = await $api(`/sepuluh-besar/data?${queryString.value}`)
  } catch (e) {
    console.error('muatData sepuluh-besar', e)
  } finally {
    loadingData.value = false
  }
}

onMounted(async () => {
  try {
    const res = await $api(`/sepuluh-besar?semester_id=${encodeURIComponent($semester.semester_id)}`)
    daftarTingkat.value = res.tingkat || []
    daftarJurusan.value = res.jurusan || []
    await muatData()
  } catch (e) {
    console.error('init sepuluh-besar', e)
  } finally {
    loadingInit.value = false
  }
})

const bukaDetail = siswa => {
  modalDetail.value = { show: true, siswa }
}
</script>

<template>
  <div>
    <!-- Panel Pengaturan -->
    <VCard class="mb-6">
      <VCardItem>
        <VCardTitle>Peringkat {{ jumlahTop || 10 }} Besar Siswa Terbaik &mdash; {{ $semester.nama }}</VCardTitle>
        <VCardSubtitle>
          Penentuan siswa terbaik berdasarkan rata-rata nilai akademik pada semester berjalan (mapel reguler + mapel pilihan, sesuai agama siswa).
        </VCardSubtitle>
      </VCardItem>
      <VDivider />

      <VCardText v-if="loadingInit" class="text-center py-10">
        <VProgressCircular :size="56" indeterminate color="primary" />
      </VCardText>

      <VCardText v-else>
        <VRow align="end">
          <VCol cols="12" sm="6" md="3">
            <AppSelect
              v-model="mode"
              label="Mode Kandidat"
              :items="[
                { title: 'Semua Siswa', value: 'semua' },
                { title: 'Wakil Juara per Rombel', value: 'wakil' },
              ]"
              @update:model-value="muatData"
            />
          </VCol>

          <VCol v-if="mode === 'wakil'" cols="12" sm="6" md="2">
            <AppSelect
              v-model="wakilPerRombel"
              label="Wakil per Rombel"
              :items="[
                { title: 'Juara 1 saja', value: 1 },
                { title: 'Juara 1 & 2', value: 2 },
                { title: 'Juara 1, 2, & 3', value: 3 },
              ]"
              @update:model-value="muatData"
            />
          </VCol>

          <VCol cols="6" sm="4" md="2">
            <AppTextField
              v-model.number="jumlahTop"
              label="Jumlah Peringkat (Top N)"
              type="number"
              min="1"
              max="500"
              @change="muatData"
            />
          </VCol>

          <VCol cols="6" sm="4" md="2">
            <AppSelect
              v-model="tingkat"
              label="Filter Tingkat (Opsional)"
              :items="opsiTingkat"
              @update:model-value="muatData"
            />
          </VCol>

          <VCol cols="12" sm="4" :md="mode === 'wakil' ? 3 : 5">
            <AppSelect
              v-model="jurusanSpId"
              label="Filter Jurusan (Opsional)"
              :items="opsiJurusan"
              item-title="nama"
              item-value="jurusan_sp_id"
              @update:model-value="muatData"
            />
          </VCol>
        </VRow>

        <div class="d-flex flex-wrap align-center justify-space-between gap-3 mt-4">
          <div class="d-flex flex-wrap align-center gap-2">
            <span class="text-caption text-medium-emphasis">Preset cepat:</span>
            <VBtn size="x-small" :variant="jumlahTop === 3 ? 'elevated' : 'tonal'" color="primary" @click="setTopCepat(3)">
              3 Besar
            </VBtn>
            <VBtn size="x-small" :variant="jumlahTop === 5 ? 'elevated' : 'tonal'" color="primary" @click="setTopCepat(5)">
              5 Besar
            </VBtn>
            <VBtn size="x-small" :variant="jumlahTop === 10 ? 'elevated' : 'tonal'" color="primary" @click="setTopCepat(10)">
              10 Besar
            </VBtn>
            <VBtn size="x-small" :variant="jumlahTop === 20 ? 'elevated' : 'tonal'" color="primary" @click="setTopCepat(20)">
              20 Besar
            </VBtn>
          </div>

          <VSwitch
            v-model="wajibLengkap"
            label="Hanya sertakan siswa dengan nilai lengkap"
            density="compact"
            color="primary"
            hide-details
            @update:model-value="muatData"
          />
        </div>
      </VCardText>
    </VCard>

    <!-- Loading Data -->
    <VCard v-if="loadingData">
      <VCardText class="text-center py-12">
        <VProgressCircular :size="56" indeterminate color="primary" />
        <div class="text-body-2 mt-3">Menghitung peringkat siswa terbaik...</div>
      </VCardText>
    </VCard>

    <template v-else-if="hasil">
      <!-- Ringkasan Statistik -->
      <VRow class="mb-6">
        <VCol cols="6" sm="3">
          <VCard>
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-caption text-medium-emphasis">Total Rombel</div>
                <div class="text-h4 font-weight-bold mt-1">{{ hasil.ringkasan.total_rombel }}</div>
              </div>
              <VAvatar color="primary" variant="tonal" rounded size="42">
                <VIcon icon="tabler-school" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="3">
          <VCard>
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-caption text-medium-emphasis">Total Siswa</div>
                <div class="text-h4 font-weight-bold mt-1">{{ hasil.ringkasan.total_siswa }}</div>
              </div>
              <VAvatar color="info" variant="tonal" rounded size="42">
                <VIcon icon="tabler-users" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="3">
          <VCard>
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-caption text-medium-emphasis">Kandidat Sah</div>
                <div class="text-h4 font-weight-bold text-success mt-1">{{ hasil.ringkasan.total_kandidat }}</div>
              </div>
              <VAvatar color="success" variant="tonal" rounded size="42">
                <VIcon icon="tabler-trophy" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="3">
          <VCard class="cursor-pointer" @click="tabAktif = 'belum-lengkap'">
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-caption text-medium-emphasis">Nilai Belum Lengkap</div>
                <div class="text-h4 font-weight-bold mt-1" :class="hasil.ringkasan.total_belum_lengkap ? 'text-warning' : ''">
                  {{ hasil.ringkasan.total_belum_lengkap }}
                </div>
                <div class="text-caption text-primary">Klik untuk cek mapel kosong</div>
              </div>
              <VAvatar color="warning" variant="tonal" rounded size="42">
                <VIcon icon="tabler-alert-triangle" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>

      <!-- Highlight 3 Besar Umum -->
      <VRow v-if="top3.length && tabAktif === 'peringkat'" class="mb-6">
        <VCol v-for="item in top3" :key="item.peserta_didik_id" cols="12" md="4">
          <VCard :border="true">
            <VCardText class="d-flex align-center gap-4">
              <VAvatar size="54" :color="warnaPeringkat(item.peringkat)" variant="tonal">
                <VIcon icon="tabler-trophy" size="28" />
              </VAvatar>
              <div class="flex-grow-1 overflow-hidden">
                <div class="d-flex align-center justify-space-between gap-2">
                  <VChip :color="warnaPeringkat(item.peringkat)" size="x-small" class="font-weight-bold">
                    Peringkat {{ item.peringkat }}
                  </VChip>
                  <span class="text-h5 font-weight-bold text-primary">{{ fmtAngka(item.rata_rata) }}</span>
                </div>
                <div class="text-subtitle-1 font-weight-semibold text-truncate mt-1" :title="item.nama">
                  {{ item.nama }}
                </div>
                <div class="text-caption text-medium-emphasis text-truncate">
                  {{ item.rombel }} &bull; {{ item.jurusan }}
                </div>
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>

      <!-- Tabs: Peringkat Terbaik vs Siswa Belum Lengkap Nilai -->
      <VCard>
        <div class="d-flex flex-wrap align-center justify-space-between gap-3 px-4 pt-3">
          <VTabs v-model="tabAktif">
            <VTab value="peringkat" prepend-icon="tabler-trophy">
              Peringkat {{ hasil.pengaturan.jumlah_top }} Besar ({{ hasil.siswa.length }})
            </VTab>
            <VTab value="belum-lengkap" prepend-icon="tabler-alert-triangle">
              Belum Lengkap Nilai ({{ hasil.ringkasan.total_belum_lengkap }})
            </VTab>
          </VTabs>

          <div class="d-flex flex-wrap gap-2 pb-2">
            <VBtn variant="tonal" color="secondary" size="small" prepend-icon="tabler-refresh" @click="muatData">
              Muat Ulang
            </VBtn>
            <VBtn
              color="success"
              size="small"
              prepend-icon="tabler-file-spreadsheet"
              :href="urlExcel"
              target="_blank"
              :disabled="!hasil.siswa.length && !hasil.belum_lengkap.length"
            >
              Unduh Excel
            </VBtn>
            <VBtn
              color="error"
              size="small"
              prepend-icon="tabler-file-type-pdf"
              :href="urlPdf"
              target="_blank"
              :disabled="!hasil.siswa.length"
            >
              Cetak PDF
            </VBtn>
          </div>
        </div>
        <VDivider />

        <!-- Tab 1: Peringkat Terbaik -->
        <template v-if="tabAktif === 'peringkat'">
          <VTable v-if="hasil.siswa.length" class="text-body-2">
            <thead>
              <tr>
                <th class="text-center" style="width: 76px;">Peringkat</th>
                <th style="min-width: 230px;">Peserta Didik</th>
                <th style="min-width: 110px;">Rombel</th>
                <th style="min-width: 180px;">Jurusan</th>
                <th class="text-center" style="width: 110px;">Juara Kelas</th>
                <th class="text-center" style="width: 90px;">Mapel</th>
                <th class="text-center" style="width: 96px;">Total</th>
                <th class="text-center" style="width: 96px;">Rata-rata</th>
                <th class="text-center" style="width: 92px;">S / I / A</th>
                <th class="text-center" style="width: 90px;">Detail</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in hasil.siswa" :key="row.peserta_didik_id">
                <td class="text-center">
                  <VChip
                    :color="warnaPeringkat(row.peringkat)"
                    :variant="row.peringkat <= 3 ? 'elevated' : 'tonal'"
                    size="small"
                    class="font-weight-bold"
                  >
                    #{{ row.peringkat }}
                  </VChip>
                </td>
                <td class="py-2">
                  <div class="d-flex align-center gap-3">
                    <VAvatar size="34" rounded="circle" color="primary" variant="tonal">
                      <VImg v-if="row.photo" :src="row.photo" :alt="row.nama" cover />
                      <VIcon v-else icon="tabler-user" size="18" />
                    </VAvatar>
                    <div>
                      <div class="font-weight-medium">{{ row.nama }}</div>
                      <div class="text-caption text-medium-emphasis">
                        NISN: {{ row.nisn }} &bull; NIS: {{ row.no_induk }}
                      </div>
                    </div>
                  </div>
                </td>
                <td>
                  <div class="font-weight-medium">{{ row.rombel }}</div>
                  <div class="text-caption text-medium-emphasis">Kelas {{ row.tingkat }}</div>
                </td>
                <td>{{ row.jurusan }}</td>
                <td class="text-center">
                  <VChip v-if="row.peringkat_rombel" size="x-small" color="primary" variant="tonal">
                    Juara {{ row.peringkat_rombel }}
                  </VChip>
                  <span v-else>-</span>
                </td>
                <td class="text-center">
                  <VChip
                    size="x-small"
                    :color="row.lengkap ? 'success' : 'warning'"
                    variant="tonal"
                  >
                    {{ row.jumlah_mapel_terisi }}/{{ row.jumlah_mapel_total }}
                  </VChip>
                </td>
                <td class="text-center">{{ fmtAngka(row.total_nilai) }}</td>
                <td class="text-center font-weight-bold text-body-1 text-primary">
                  {{ fmtAngka(row.rata_rata) }}
                </td>
                <td class="text-center">{{ row.sakit }}/{{ row.izin }}/{{ row.alpa }}</td>
                <td class="text-center">
                  <VBtn size="x-small" color="primary" variant="tonal" prepend-icon="tabler-list-details" @click="bukaDetail(row)">
                    Detail
                  </VBtn>
                </td>
              </tr>
            </tbody>
          </VTable>

          <VCardText v-else class="text-center text-medium-emphasis py-10">
            Belum ada kandidat siswa yang memenuhi kriteria saat ini.
            <span v-if="wajibLengkap && hasil.ringkasan.total_belum_lengkap > 0">
              (Masih ada {{ hasil.ringkasan.total_belum_lengkap }} siswa yang nilainya belum lengkap — cek tab <strong>Belum Lengkap Nilai</strong> atau matikan opsi wajib lengkap untuk pratinjau.)
            </span>
          </VCardText>
        </template>

        <!-- Tab 2: Daftar Siswa Belum Lengkap Nilai -->
        <template v-else>
          <VCardText class="pb-2">
            <AppTextField
              v-model="cariBelumLengkap"
              placeholder="Cari nama siswa, rombel, jurusan, atau nama mapel yang kosong..."
              prepend-inner-icon="tabler-search"
              clearable
              style="max-width: 440px;"
            />
          </VCardText>
          <VTable v-if="belumLengkapTersaring.length" class="text-body-2">
            <thead>
              <tr>
                <th class="text-center" style="width: 56px;">No</th>
                <th style="min-width: 220px;">Peserta Didik</th>
                <th style="min-width: 110px;">Rombel</th>
                <th class="text-center" style="width: 110px;">Terisi / Total</th>
                <th>Mata Pelajaran Belum Dinilai</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, idx) in belumLengkapTersaring" :key="row.peserta_didik_id">
                <td class="text-center">{{ idx + 1 }}</td>
                <td class="py-2">
                  <div class="font-weight-medium">{{ row.nama }}</div>
                  <div class="text-caption text-medium-emphasis">NISN: {{ row.nisn }}</div>
                </td>
                <td>
                  <div class="font-weight-medium">{{ row.rombel }}</div>
                  <div class="text-caption text-medium-emphasis">{{ row.jurusan }}</div>
                </td>
                <td class="text-center">
                  <VChip size="small" color="warning" variant="tonal">
                    {{ row.jumlah_mapel_terisi }}/{{ row.jumlah_mapel_total }}
                  </VChip>
                </td>
                <td class="py-2">
                  <div class="d-flex flex-wrap gap-1">
                    <VChip
                      v-for="(mp, i) in row.mapel_kosong"
                      :key="i"
                      size="x-small"
                      color="error"
                      variant="tonal"
                    >
                      {{ mp }}
                    </VChip>
                  </div>
                </td>
              </tr>
            </tbody>
          </VTable>
          <VCardText v-else class="text-center text-success py-10">
            <VIcon icon="tabler-circle-check" size="36" class="mb-2" />
            <div>Semua siswa sudah memiliki nilai lengkap pada semester ini!</div>
          </VCardText>
        </template>
      </VCard>
    </template>

    <!-- Modal Detail Nilai Siswa -->
    <VDialog v-model="modalDetail.show" max-width="720" scrollable>
      <VCard v-if="modalDetail.siswa">
        <VCardItem>
          <VCardTitle>{{ modalDetail.siswa.nama }}</VCardTitle>
          <VCardSubtitle>
            Peringkat #{{ modalDetail.siswa.peringkat }} &bull;
            {{ modalDetail.siswa.rombel }} ({{ modalDetail.siswa.jurusan }}) &bull;
            Rata-rata: <strong>{{ fmtAngka(modalDetail.siswa.rata_rata) }}</strong>
          </VCardSubtitle>
          <template #append>
            <VBtn icon="tabler-x" variant="text" size="small" @click="modalDetail.show = false" />
          </template>
        </VCardItem>
        <VDivider />
        <VCardText>
          <VTable density="compact" class="text-body-2">
            <thead>
              <tr>
                <th class="text-center" style="width: 48px;">No</th>
                <th>Mata Pelajaran</th>
                <th class="text-center" style="width: 110px;">Nilai Akhir</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(mp, idx) in modalDetail.siswa.detail_nilai" :key="idx">
                <td class="text-center">{{ idx + 1 }}</td>
                <td>
                  {{ mp.nama }}
                  <VChip v-if="mp.pilihan" size="x-small" color="info" variant="tonal" class="ms-1">
                    Pilihan
                  </VChip>
                </td>
                <td class="text-center font-weight-semibold">
                  <span v-if="mp.nilai !== null">{{ mp.nilai }}</span>
                  <VChip v-else size="x-small" color="warning" variant="tonal">Kosong</VChip>
                </td>
              </tr>
            </tbody>
          </VTable>
        </VCardText>
        <VDivider />
        <VCardActions>
          <VSpacer />
          <VBtn color="primary" @click="modalDetail.show = false">Tutup</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
