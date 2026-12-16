<script setup>
definePage({
  meta: {
    action: 'read',
    subject: 'Rekap_Eligible',
    title: 'Rekap Nilai & Eligible',
  },
})

const loadingInit = ref(true)
const loadingOpsi = ref(false)
const loadingData = ref(false)
const savingKeputusan = ref({})

// Opsi filter
const daftarSemester = ref([])
const daftarKolom = ref([])
const daftarTingkat = ref([])
const jurusanPerTingkat = ref({})

// State filter utama
const semesterId = ref(null)
const tingkat = ref(null)
const jurusanSpId = ref(null)
const rombelId = ref(null)
const cari = ref('')

// State pilihan semester & kuota
const kolomDipilih = ref(['10-1', '10-2', '11-1', '11-2', '12-1'])
const akreditasi = ref('A')
const bonusErapor = ref(false)
const persenKuota = ref(40)
const pembulatan = ref('atas')
const wajibLengkap = ref(false)

// Hasil rekap
const hasil = ref(null)

// Notifikasi snackbar
const snackbar = ref({ show: false, color: 'success', text: '' })
const tampilNotif = (text, color = 'success') => {
  snackbar.value = { show: true, color, text }
}

// Modal detail & edit nilai siswa
const modalDetail = ref({
  show: false,
  loading: false,
  saving: false,
  editMode: false,
  siswa: null,
  kolom: [],
  mapel: [],
  isian: {}, // key: `${mata_pelajaran_id}|${kunci}` => string|number
})

const opsiAkreditasi = [
  { title: 'Akreditasi A (40%)', value: 'A', dasar: 40 },
  { title: 'Akreditasi B (25%)', value: 'B', dasar: 25 },
  { title: 'Akreditasi C / Lainnya (5%)', value: 'C', dasar: 5 },
  { title: 'Custom (Manual)', value: 'custom', dasar: null },
]

const jurusanTersedia = computed(() => {
  if (!tingkat.value) return []
  return jurusanPerTingkat.value[tingkat.value] || []
})

const kolomTersedia = computed(() => {
  const maks = Math.max(Number(tingkat.value) || 12, 12)
  return daftarKolom.value.filter(k => k.tingkat <= maks)
})

const opsiRombel = computed(() => {
  const list = hasil.value?.rombel || []
  return [
    { rombongan_belajar_id: null, nama: 'Semua Rombel (1 Jurusan)' },
    ...list,
  ]
})

const siswaTersaring = computed(() => {
  const list = hasil.value?.siswa || []
  const q = cari.value.trim().toLowerCase()
  if (!q) return list
  return list.filter(s =>
    s.nama.toLowerCase().includes(q)
    || String(s.nisn || '').toLowerCase().includes(q)
    || String(s.no_induk || '').toLowerCase().includes(q)
    || String(s.rombel || '').toLowerCase().includes(q),
  )
})

const urlExcel = computed(() => {
  if (!semesterId.value || !tingkat.value || !jurusanSpId.value || !kolomDipilih.value.length) return ''
  const params = new URLSearchParams({
    semester_id: semesterId.value,
    tingkat: String(tingkat.value),
    jurusan_sp_id: jurusanSpId.value,
    kolom: kolomDipilih.value.join(','),
    persen: String(persenKuota.value ?? 40),
    pembulatan: pembulatan.value,
    wajib_lengkap: wajibLengkap.value ? '1' : '0',
  })
  if (rombelId.value) params.set('rombongan_belajar_id', rombelId.value)
  return `/downloads/rekap-eligible/${$user.sekolah_id}?${params.toString()}`
})

const terapkanPresetAkreditasi = () => {
  const item = opsiAkreditasi.find(a => a.value === akreditasi.value)
  if (!item || item.dasar === null) return
  persenKuota.value = item.dasar + (bonusErapor.value ? 5 : 0)
}

const onUbahPersenManual = () => {
  const matched = opsiAkreditasi.find(a => a.dasar !== null && (a.dasar + (bonusErapor.value ? 5 : 0)) === Number(persenKuota.value))
  akreditasi.value = matched ? matched.value : 'custom'
}

const pilihPresetSemester = jenis => {
  if (jenis === 'snbp') {
    kolomDipilih.value = ['10-1', '10-2', '11-1', '11-2', '12-1']
  } else if (jenis === 'smt14') {
    kolomDipilih.value = ['10-1', '10-2', '11-1', '11-2']
  } else if (jenis === 'smt12') {
    kolomDipilih.value = ['10-1', '10-2']
  } else if (jenis === 'semua') {
    kolomDipilih.value = kolomTersedia.value.map(k => k.kunci)
  }
  muatData()
}

onMounted(async () => {
  try {
    const res = await $api('/rekap-eligible')
    daftarSemester.value = res.semester || []
    daftarKolom.value = res.daftar_kolom || []
    if (daftarSemester.value.length) {
      const aktif = daftarSemester.value.find(s => s.semester_id === $semester.semester_id)
      semesterId.value = aktif ? aktif.semester_id : daftarSemester.value[0].semester_id
      await muatOpsi()
    }
  } catch (e) {
    console.error(e)
    tampilNotif('Gagal memuat halaman Rekap Nilai & Eligible.', 'error')
  } finally {
    loadingInit.value = false
  }
})

const muatOpsi = async () => {
  if (!semesterId.value) return
  loadingOpsi.value = true
  hasil.value = null
  rombelId.value = null
  try {
    const res = await $api(`/rekap-eligible/opsi?semester_id=${encodeURIComponent(semesterId.value)}`)
    daftarTingkat.value = res.tingkat || []
    jurusanPerTingkat.value = res.jurusan_per_tingkat || {}
    if (daftarTingkat.value.length) {
      tingkat.value = daftarTingkat.value.includes(12)
        ? 12
        : daftarTingkat.value[daftarTingkat.value.length - 1]
      pilihJurusanDefault()
    } else {
      tingkat.value = null
      jurusanSpId.value = null
    }
  } catch (e) {
    console.error(e)
    tampilNotif('Gagal memuat daftar tingkat & jurusan.', 'error')
  } finally {
    loadingOpsi.value = false
  }
}

const pilihJurusanDefault = () => {
  const list = jurusanTersedia.value
  rombelId.value = null
  jurusanSpId.value = list.length ? list[0].jurusan_sp_id : null
  if (jurusanSpId.value) muatData()
  else hasil.value = null
}

const onGantiTingkat = () => {
  // Sesuaikan default kolom semester sesuai tingkat jika admin baru ganti tingkat
  if (Number(tingkat.value) === 10) {
    kolomDipilih.value = ['10-1', '10-2']
  } else if (Number(tingkat.value) === 11) {
    kolomDipilih.value = ['10-1', '10-2', '11-1', '11-2']
  } else {
    kolomDipilih.value = ['10-1', '10-2', '11-1', '11-2', '12-1']
  }
  pilihJurusanDefault()
}

const muatData = async () => {
  if (!semesterId.value || !tingkat.value || !jurusanSpId.value) return
  if (!kolomDipilih.value.length) {
    tampilNotif('Pilih minimal satu semester untuk direkap.', 'warning')
    return
  }
  loadingData.value = true
  try {
    const params = new URLSearchParams({
      semester_id: semesterId.value,
      tingkat: String(tingkat.value),
      jurusan_sp_id: jurusanSpId.value,
      kolom: kolomDipilih.value.join(','),
      persen: String(persenKuota.value ?? 40),
      pembulatan: pembulatan.value,
      wajib_lengkap: wajibLengkap.value ? '1' : '0',
    })
    if (rombelId.value) params.set('rombongan_belajar_id', rombelId.value)
    hasil.value = await $api(`/rekap-eligible/data?${params.toString()}`)
  } catch (e) {
    console.error(e)
    tampilNotif('Gagal menghitung rekap nilai & eligible.', 'error')
  } finally {
    loadingData.value = false
  }
}

const simpanKeputusan = async (siswa, statusBaru) => {
  savingKeputusan.value[siswa.peserta_didik_id] = true
  try {
    const res = await $api('/rekap-eligible/keputusan', {
      method: 'POST',
      body: {
        semester_id: semesterId.value,
        tingkat: tingkat.value,
        jurusan_sp_id: jurusanSpId.value,
        peserta_didik_id: siswa.peserta_didik_id,
        status: statusBaru,
      },
    })
    tampilNotif(res.text || 'Keputusan panitia tersimpan.', res.color || 'success')
    await muatData()
  } catch (e) {
    console.error(e)
    tampilNotif('Gagal menyimpan keputusan panitia.', 'error')
  } finally {
    savingKeputusan.value[siswa.peserta_didik_id] = false
  }
}

const bukaDetail = async (siswa, langsungEdit = false) => {
  modalDetail.value = {
    show: true,
    loading: true,
    saving: false,
    editMode: langsungEdit,
    siswa,
    kolom: [],
    mapel: [],
    isian: {},
  }
  try {
    const params = new URLSearchParams({
      peserta_didik_id: siswa.peserta_didik_id,
      kolom: kolomDipilih.value.join(','),
    })
    const res = await $api(`/rekap-eligible/detail?${params.toString()}`)
    const isianAwal = {}
    for (const m of (res.mapel || [])) {
      for (const k of (res.kolom || [])) {
        const val = m.manual?.[k.kunci] ?? m.rapor?.[k.kunci] ?? ''
        isianAwal[`${m.mata_pelajaran_id}|${k.kunci}`] = val === null ? '' : String(val)
      }
    }
    modalDetail.value.siswa = { ...siswa, ...res.siswa }
    modalDetail.value.kolom = res.kolom || []
    modalDetail.value.mapel = res.mapel || []
    modalDetail.value.isian = isianAwal
  } catch (e) {
    console.error(e)
    tampilNotif('Gagal memuat rincian nilai siswa.', 'error')
    modalDetail.value.show = false
  } finally {
    modalDetail.value.loading = false
  }
}

const simpanNilaiSiswa = async () => {
  const m = modalDetail.value
  if (!m.siswa) return
  const payload = []
  for (const mapel of m.mapel) {
    for (const k of m.kolom) {
      const key = `${mapel.mata_pelajaran_id}|${k.kunci}`
      const raw = String(m.isian[key] ?? '').replace(',', '.').trim()
      if (raw !== '' && (Number.isNaN(Number(raw)) || Number(raw) < 0 || Number(raw) > 100)) {
        tampilNotif(`Nilai ${mapel.nama} (${k.label}) harus angka 0–100.`, 'error')
        return
      }
      payload.push({
        mata_pelajaran_id: mapel.mata_pelajaran_id,
        kunci: k.kunci,
        nilai: raw === '' ? null : Number(raw),
      })
    }
  }

  m.saving = true
  try {
    const res = await $api('/rekap-eligible/simpan-nilai', {
      method: 'POST',
      body: {
        peserta_didik_id: m.siswa.peserta_didik_id,
        nilai: payload,
      },
    })
    tampilNotif(res.text || 'Nilai berhasil disimpan.', res.color || 'success')
    m.editMode = false
    await bukaDetail(m.siswa, false)
    await muatData()
  } catch (e) {
    console.error(e)
    tampilNotif('Gagal menyimpan nilai manual siswa.', 'error')
  } finally {
    m.saving = false
  }
}

const fmtAngka = v => (v === null || v === undefined ? '-' : Number(v).toFixed(2))

const infoStatus = row => {
  if (row.status === 'eligible') {
    return {
      color: 'success',
      label: row.keputusan_panitia === 'eligible' ? 'Eligible (Panitia)' : 'Eligible',
    }
  }
  if (row.status === 'seri') {
    return { color: 'warning', label: 'Seri — Keputusan Panitia' }
  }
  if (row.status === 'belum_lengkap') {
    return { color: 'secondary', label: 'Belum Lengkap' }
  }
  if (row.status === 'belum_ada_nilai') {
    return { color: 'secondary', label: 'Belum Ada Nilai' }
  }
  return {
    color: 'error',
    label: row.keputusan_panitia === 'tidak_eligible' ? 'Tidak Eligible (Panitia)' : 'Tidak Eligible',
  }
}
</script>

<template>
  <div>
    <!-- Header & Filter -->
    <VCard class="mb-6">
      <VCardItem>
        <VCardTitle>Rekap Nilai Lintas Semester &amp; Pemeringkatan Siswa Eligible</VCardTitle>
        <VCardSubtitle>
          Pemeringkatan dihitung per Jurusan / Konsentrasi Keahlian berdasarkan rata-rata semua mata pelajaran pada semester terpilih (konsisten dengan Transkrip Nilai).
        </VCardSubtitle>
      </VCardItem>
      <VDivider />

      <VCardText v-if="loadingInit" class="text-center py-10">
        <VProgressCircular :size="56" indeterminate color="primary" />
      </VCardText>

      <VCardText v-else>
        <!-- Baris 1: Tahun Pelajaran, Tingkat, Jurusan, Filter Rombel -->
        <VRow>
          <VCol cols="12" md="3">
            <AppSelect
              v-model="semesterId"
              label="Tahun Pelajaran Acuan"
              :items="daftarSemester"
              item-title="nama"
              item-value="semester_id"
              :loading="loadingOpsi"
              @update:model-value="muatOpsi"
            />
          </VCol>
          <VCol cols="12" sm="4" md="2">
            <AppSelect
              v-model="tingkat"
              label="Tingkat"
              :items="daftarTingkat.map(t => ({ title: `Kelas ${t}`, value: t }))"
              :disabled="!daftarTingkat.length"
              @update:model-value="onGantiTingkat"
            />
          </VCol>
          <VCol cols="12" sm="8" md="4">
            <AppSelect
              v-model="jurusanSpId"
              label="Jurusan / Konsentrasi Keahlian"
              :items="jurusanTersedia"
              item-title="nama"
              item-value="jurusan_sp_id"
              :disabled="!jurusanTersedia.length"
              @update:model-value="() => { rombelId = null; muatData() }"
            />
          </VCol>
          <VCol cols="12" md="3">
            <AppSelect
              v-model="rombelId"
              label="Filter Tampilan Rombel"
              :items="opsiRombel"
              item-title="nama"
              item-value="rombongan_belajar_id"
              :disabled="!hasil?.rombel?.length"
              @update:model-value="muatData"
            />
          </VCol>
        </VRow>

        <VDivider class="my-4" />

        <!-- Baris 2: Pilihan Semester & Preset Cepat -->
        <div class="d-flex flex-wrap align-center justify-space-between gap-2 mb-2">
          <div class="text-subtitle-2 font-weight-semibold">Semester yang Direkap:</div>
          <div class="d-flex flex-wrap gap-2">
            <VBtn size="x-small" color="primary" variant="tonal" @click="pilihPresetSemester('snbp')">
              Preset Smt 1–5 (SNBP)
            </VBtn>
            <VBtn size="x-small" color="secondary" variant="tonal" @click="pilihPresetSemester('smt14')">
              Smt 1–4
            </VBtn>
            <VBtn size="x-small" color="secondary" variant="tonal" @click="pilihPresetSemester('smt12')">
              Smt 1–2
            </VBtn>
            <VBtn size="x-small" color="secondary" variant="outlined" @click="pilihPresetSemester('semua')">
              Semua
            </VBtn>
          </div>
        </div>
        <div class="d-flex flex-wrap gap-x-4 gap-y-1 mb-4">
          <VCheckbox
            v-for="k in kolomTersedia"
            :key="k.kunci"
            v-model="kolomDipilih"
            :value="k.kunci"
            :label="`${k.label} (${k.keterangan})`"
            density="compact"
            hide-details
            @update:model-value="muatData"
          />
        </div>

        <VDivider class="my-4" />

        <!-- Baris 3: Pengaturan Kuota Akreditasi, Pembulatan & Siswa Pindahan -->
        <VRow align="end">
          <VCol cols="12" sm="6" md="3">
            <AppSelect
              v-model="akreditasi"
              label="Akreditasi Sekolah"
              :items="opsiAkreditasi"
              item-title="title"
              item-value="value"
              @update:model-value="() => { terapkanPresetAkreditasi(); muatData() }"
            />
          </VCol>
          <VCol cols="6" sm="3" md="2">
            <AppTextField
              v-model.number="persenKuota"
              label="Kuota (%)"
              type="number"
              min="0"
              max="100"
              step="1"
              @update:model-value="onUbahPersenManual"
              @change="muatData"
            />
          </VCol>
          <VCol cols="6" sm="3" md="2">
            <AppSelect
              v-model="pembulatan"
              label="Pembulatan Kuota"
              :items="[
                { title: 'Bulat ke Atas', value: 'atas' },
                { title: 'Bulat ke Bawah', value: 'bawah' },
              ]"
              @update:model-value="muatData"
            />
          </VCol>
          <VCol cols="12" md="5">
            <div class="d-flex flex-wrap align-center gap-x-4 gap-y-1">
              <VCheckbox
                v-model="bonusErapor"
                label="+5% e-Rapor"
                density="compact"
                hide-details
                :disabled="akreditasi === 'custom'"
                @update:model-value="() => { terapkanPresetAkreditasi(); muatData() }"
              />
              <VSwitch
                v-model="wajibLengkap"
                label="Wajib semua semester terisi untuk Eligible"
                density="compact"
                color="primary"
                hide-details
                @update:model-value="muatData"
              />
            </div>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <!-- Loading data -->
    <VCard v-if="loadingData">
      <VCardText class="text-center py-12">
        <VProgressCircular :size="56" indeterminate color="primary" />
        <div class="text-body-2 mt-3">Menghitung rekap nilai &amp; peringkat jurusan...</div>
      </VCardText>
    </VCard>

    <!-- Konten Hasil -->
    <template v-else-if="hasil">
      <!-- Ringkasan Statistik Jurusan -->
      <VRow class="mb-6">
        <VCol cols="6" sm="3">
          <VCard>
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-caption text-medium-emphasis">Total Siswa Jurusan</div>
                <div class="text-h4 font-weight-bold mt-1">{{ hasil.ringkasan.total_siswa }}</div>
                <div v-if="hasil.filter_rombel_nama" class="text-caption text-primary">
                  Tampil ({{ hasil.filter_rombel_nama }}): {{ hasil.ringkasan.tampil_siswa }}
                </div>
              </div>
              <VAvatar color="primary" variant="tonal" rounded size="42">
                <VIcon icon="tabler-users" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="3">
          <VCard>
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-caption text-medium-emphasis">
                  Kuota ({{ hasil.pengaturan.persen_kuota }}%)
                </div>
                <div class="text-h4 font-weight-bold mt-1">{{ hasil.ringkasan.kuota }} siswa</div>
                <div class="text-caption text-medium-emphasis">
                  Mentah: {{ hasil.ringkasan.kuota_mentah }} ({{ hasil.pengaturan.pembulatan === 'bawah' ? 'bulat bawah' : 'bulat atas' }})
                </div>
              </div>
              <VAvatar color="info" variant="tonal" rounded size="42">
                <VIcon icon="tabler-award" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="3">
          <VCard>
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-caption text-medium-emphasis">Status Eligible</div>
                <div class="text-h4 font-weight-bold text-success mt-1">{{ hasil.ringkasan.jumlah_eligible }}</div>
                <div v-if="hasil.ringkasan.jumlah_seri > 0" class="text-caption text-warning">
                  {{ hasil.ringkasan.jumlah_seri }} siswa seri menunggu keputusan
                </div>
              </div>
              <VAvatar color="success" variant="tonal" rounded size="42">
                <VIcon icon="tabler-rosette-discount-check" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="3">
          <VCard>
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-caption text-medium-emphasis">Semester Kosong</div>
                <div class="text-h4 font-weight-bold mt-1" :class="hasil.ringkasan.jumlah_belum_lengkap ? 'text-warning' : ''">
                  {{ hasil.ringkasan.jumlah_belum_lengkap }}
                </div>
                <div class="text-caption text-medium-emphasis">Siswa pindahan / belum lengkap</div>
              </div>
              <VAvatar color="warning" variant="tonal" rounded size="42">
                <VIcon icon="tabler-alert-triangle" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>

      <!-- Alert Nilai Seri di Batas Kuota -->
      <VAlert v-if="hasil.info_seri" type="warning" variant="tonal" class="mb-4">
        <div class="font-weight-semibold mb-1">
          Terdapat {{ hasil.info_seri.jumlah_seri }} siswa dengan nilai rata-rata sama persis ({{ fmtAngka(hasil.info_seri.nilai_batas) }}) di batas kuota!
        </div>
        <div class="text-body-2">
          Sisa jatah kuota untuk grup seri: <strong>{{ hasil.info_seri.sisa_kuota }} siswa</strong> &bull;
          Sudah ditetapkan panitia: <strong>{{ hasil.info_seri.dipilih_panitia }} siswa</strong>
          <span v-if="hasil.info_seri.dipilih_panitia > hasil.info_seri.sisa_kuota" class="text-error font-weight-bold">
            (Melebihi sisa kuota! Sesuaikan kembali pilihan.)
          </span>
          <span v-else-if="hasil.info_seri.dipilih_panitia < hasil.info_seri.sisa_kuota">
            (Silakan pilih {{ hasil.info_seri.sisa_kuota - hasil.info_seri.dipilih_panitia }} siswa lagi pada tombol di kolom Aksi.)
          </span>
        </div>
      </VAlert>

      <!-- Alert Siswa dengan Semester Kosong -->
      <VAlert v-if="hasil.ringkasan.jumlah_belum_lengkap > 0" type="info" variant="tonal" class="mb-4">
        Ada <strong>{{ hasil.ringkasan.jumlah_belum_lengkap }} siswa</strong> yang memiliki semester kosong pada periode terpilih (kemungkinan siswa pindahan).
        Klik tombol <strong>Detail / Edit</strong> pada baris siswa untuk melengkapi nilai dari rapor sekolah asal.
      </VAlert>

      <!-- Tabel Peringkat -->
      <VCard>
        <VCardText class="d-flex flex-wrap align-center justify-space-between gap-3">
          <AppTextField
            v-model="cari"
            placeholder="Cari nama, NISN, NIS, atau rombel..."
            prepend-inner-icon="tabler-search"
            clearable
            style="max-width: 340px;"
          />
          <div class="d-flex flex-wrap gap-2">
            <VBtn variant="tonal" color="secondary" prepend-icon="tabler-refresh" @click="muatData">
              Hitung Ulang
            </VBtn>
            <VBtn
              color="success"
              prepend-icon="tabler-file-spreadsheet"
              :href="urlExcel"
              target="_blank"
              :disabled="!hasil.siswa.length"
            >
              Unduh Excel (2 Sheet)
            </VBtn>
          </div>
        </VCardText>
        <VDivider />

        <VTable v-if="siswaTersaring.length" class="text-body-2">
          <thead>
            <tr>
              <th class="text-center" style="width: 72px;">Peringkat</th>
              <th style="min-width: 230px;">Peserta Didik</th>
              <th style="min-width: 110px;">Rombel</th>
              <th v-for="k in hasil.kolom" :key="k.kunci" class="text-center" style="min-width: 82px;">
                {{ k.label }}
              </th>
              <th class="text-center" style="min-width: 100px;">Jml / Mapel</th>
              <th class="text-center" style="min-width: 96px;">Rata-rata</th>
              <th class="text-center" style="min-width: 170px;">Status</th>
              <th class="text-center" style="min-width: 170px;">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in siswaTersaring"
              :key="row.peserta_didik_id"
              :class="{
                'bg-light-warning': row.is_seri_batas && row.status === 'seri',
              }"
            >
              <td class="text-center">
                <VChip
                  v-if="row.peringkat !== null"
                  size="small"
                  :color="row.status === 'eligible' ? 'success' : row.is_seri_batas ? 'warning' : 'secondary'"
                  :variant="row.status === 'eligible' ? 'elevated' : 'tonal'"
                  class="font-weight-bold"
                >
                  #{{ row.peringkat }}
                </VChip>
                <span v-else class="text-disabled">-</span>
              </td>
              <td class="py-2">
                <div class="d-flex align-center gap-3">
                  <VAvatar size="34" rounded="circle" color="primary" variant="tonal">
                    <VImg v-if="row.photo" :src="row.photo" :alt="row.nama" cover />
                    <VIcon v-else icon="tabler-user" size="18" />
                  </VAvatar>
                  <div>
                    <div class="font-weight-medium">
                      {{ row.nama }}
                      <VTooltip v-if="row.ada_manual" text="Menggunakan nilai isian manual (transkrip)">
                        <template #activator="{ props }">
                          <VIcon v-bind="props" icon="tabler-pencil-check" size="14" color="info" class="ms-1" />
                        </template>
                      </VTooltip>
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      NISN: {{ row.nisn }} &bull; NIS: {{ row.no_induk }}
                    </div>
                  </div>
                </div>
              </td>
              <td>{{ row.rombel }}</td>
              <td v-for="k in hasil.kolom" :key="k.kunci" class="text-center">
                <template v-if="row.per_semester[k.kunci]?.rata_rata !== null && row.per_semester[k.kunci]?.rata_rata !== undefined">
                  {{ fmtAngka(row.per_semester[k.kunci].rata_rata) }}
                </template>
                <VChip v-else size="x-small" color="warning" variant="tonal">
                  Kosong
                </VChip>
              </td>
              <td class="text-center">
                <template v-if="row.banyak_nilai > 0">
                  <div>{{ fmtAngka(row.total_nilai) }}</div>
                  <div class="text-caption text-medium-emphasis">{{ row.banyak_nilai }} nilai</div>
                </template>
                <span v-else class="text-disabled">-</span>
              </td>
              <td class="text-center font-weight-bold text-body-1">
                {{ fmtAngka(row.rata_rata) }}
              </td>
              <td class="text-center">
                <div class="d-flex flex-column align-center gap-1">
                  <VChip :color="infoStatus(row).color" size="small" variant="tonal" class="font-weight-semibold">
                    {{ infoStatus(row).label }}
                  </VChip>
                  <VChip
                    v-if="row.semester_kosong.length"
                    color="warning"
                    size="x-small"
                    variant="outlined"
                    prepend-icon="tabler-alert-triangle"
                  >
                    {{ row.semester_kosong.join(', ') }} kosong
                  </VChip>
                </div>
              </td>
              <td class="text-center">
                <div class="d-flex flex-wrap justify-center gap-1">
                  <template v-if="row.is_seri_batas">
                    <VBtn
                      size="x-small"
                      color="success"
                      :variant="row.keputusan_panitia === 'eligible' ? 'elevated' : 'tonal'"
                      :loading="savingKeputusan[row.peserta_didik_id]"
                      @click="simpanKeputusan(row, row.keputusan_panitia === 'eligible' ? null : 'eligible')"
                    >
                      Eligible
                    </VBtn>
                    <VBtn
                      size="x-small"
                      color="error"
                      :variant="row.keputusan_panitia === 'tidak_eligible' ? 'elevated' : 'tonal'"
                      :loading="savingKeputusan[row.peserta_didik_id]"
                      @click="simpanKeputusan(row, row.keputusan_panitia === 'tidak_eligible' ? null : 'tidak_eligible')"
                    >
                      Tidak
                    </VBtn>
                  </template>
                  <VBtn
                    size="x-small"
                    color="primary"
                    variant="tonal"
                    prepend-icon="tabler-list-details"
                    @click="bukaDetail(row, false)"
                  >
                    Detail
                  </VBtn>
                </div>
              </td>
            </tr>
          </tbody>
        </VTable>

        <VCardText v-else class="text-center text-medium-emphasis py-10">
          Tidak ada data siswa yang cocok dengan filter saat ini.
        </VCardText>
      </VCard>
    </template>

    <!-- Modal Detail & Edit Nilai Siswa -->
    <VDialog v-model="modalDetail.show" max-width="1020" scrollable>
      <VCard>
        <VCardItem>
          <VCardTitle>
            Rincian Nilai &mdash; {{ modalDetail.siswa?.nama }}
          </VCardTitle>
          <VCardSubtitle>
            NISN: {{ modalDetail.siswa?.nisn || '-' }} &bull;
            Rombel: {{ modalDetail.siswa?.rombel || '-' }} &bull;
            Rata-rata: <strong>{{ fmtAngka(modalDetail.siswa?.rata_rata) }}</strong>
          </VCardSubtitle>
          <template #append>
            <div class="d-flex gap-2">
              <VBtn
                v-if="!modalDetail.editMode"
                size="small"
                color="warning"
                variant="tonal"
                prepend-icon="tabler-edit"
                :disabled="modalDetail.loading || !modalDetail.mapel.length"
                @click="modalDetail.editMode = true"
              >
                Edit / Lengkapi Nilai
              </VBtn>
              <VBtn
                icon="tabler-x"
                variant="text"
                size="small"
                @click="modalDetail.show = false"
              />
            </div>
          </template>
        </VCardItem>
        <VDivider />

        <VCardText v-if="modalDetail.loading" class="text-center py-10">
          <VProgressCircular :size="48" indeterminate color="primary" />
        </VCardText>

        <VCardText v-else>
          <VAlert v-if="modalDetail.editMode" type="info" variant="tonal" density="compact" class="mb-4">
            Isian ini disimpan ke <strong>nilai transkrip manual</strong> (tidak mengubah nilai rapor asli). Kosongkan sel untuk kembali memakai nilai rapor asli.
          </VAlert>

          <VTable v-if="modalDetail.mapel.length" density="compact" class="text-body-2">
            <thead>
              <tr>
                <th style="width: 44px;" class="text-center">No</th>
                <th style="min-width: 240px;">Mata Pelajaran</th>
                <th v-for="k in modalDetail.kolom" :key="k.kunci" class="text-center" style="min-width: 96px;">
                  {{ k.label }}
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(m, idx) in modalDetail.mapel" :key="m.mata_pelajaran_id">
                <td class="text-center">{{ idx + 1 }}</td>
                <td>
                  <div class="font-weight-medium">{{ m.nama }}</div>
                  <div class="text-caption text-medium-emphasis">{{ m.kelompok }}</div>
                </td>
                <td v-for="k in modalDetail.kolom" :key="k.kunci" class="text-center py-1">
                  <template v-if="modalDetail.editMode">
                    <input
                      v-model="modalDetail.isian[`${m.mata_pelajaran_id}|${k.kunci}`]"
                      type="number"
                      min="0"
                      max="100"
                      step="0.01"
                      placeholder="-"
                      class="text-center border rounded px-1 py-1"
                      style="width: 72px;"
                    >
                  </template>
                  <template v-else>
                    <span v-if="m.nilai?.[k.kunci] !== null && m.nilai?.[k.kunci] !== undefined">
                      {{ m.nilai[k.kunci] }}
                      <VTooltip v-if="m.manual?.[k.kunci] !== undefined" text="Nilai isian manual">
                        <template #activator="{ props }">
                          <VIcon v-bind="props" icon="tabler-pencil" size="12" color="info" />
                        </template>
                      </VTooltip>
                    </span>
                    <span v-else class="text-warning text-caption">kosong</span>
                  </template>
                </td>
              </tr>
            </tbody>
          </VTable>

          <div v-else class="text-center text-medium-emphasis py-8">
            Siswa ini belum memiliki data mata pelajaran pada semester mana pun.
          </div>
        </VCardText>

        <VDivider />
        <VCardActions>
          <VSpacer />
          <template v-if="modalDetail.editMode">
            <VBtn variant="tonal" color="secondary" :disabled="modalDetail.saving" @click="modalDetail.editMode = false">
              Batal
            </VBtn>
            <VBtn color="primary" :loading="modalDetail.saving" @click="simpanNilaiSiswa">
              Simpan Nilai
            </VBtn>
          </template>
          <VBtn v-else color="primary" @click="modalDetail.show = false">
            Tutup
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Snackbar Notifikasi -->
    <VSnackbar v-model="snackbar.show" :color="snackbar.color" timeout="3500" location="top end">
      {{ snackbar.text }}
    </VSnackbar>
  </div>
</template>
