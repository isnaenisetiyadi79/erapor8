<script setup>
/**
 * Tabel leger nilai (dipakai /walas/unduh-legger & /monitoring/unduh-legger).
 *
 * Total & peringkat dihitung sama persis dengan Excel (App\Exports\LeggerNilaiKurmerExport):
 * total = jumlah nilai akhir (Kurikulum Merdeka: kompetensi 4, selain itu: pengetahuan),
 * peringkat unik (1, 2, 3, ... tanpa dobel) dengan tie-breaker:
 * Total (DESC) → Alpa (ASC) → Izin (ASC) → Sakit (ASC) → Nilai Terendah (DESC) → Nama (ASC).
 * Siswa tanpa nilai = "-".
 */
const props = defineProps({
  siswa: { type: Array, required: true },
  pembelajaran: { type: Array, required: true },
  merdeka: { type: Boolean, default: false },
  isPpa: { type: Boolean, default: false },
})
// Urutan tabel (v-model:urut di halaman, dipakai juga untuk ?urut= saat unduh Excel): 'nama' | 'peringkat'
const urut = defineModel('urut', { type: String, default: 'nama' })
// Mode sempitkan kolom mapel + rotate up header (v-model:sempit, ikut dikirim ke ?sempit= saat unduh Excel)
const sempit = defineModel('sempit', { type: Boolean, default: false })

// Warna peringkat 1–3: hijau, biru, kuning (transparan agar terbaca di tema terang & gelap).
const WARNA = {
  1: { chip: '#28C76F', baris: 'rgba(40, 199, 111, 0.16)' },
  2: { chip: '#2196F3', baris: 'rgba(33, 150, 243, 0.16)' },
  3: { chip: '#FFB400', baris: 'rgba(255, 180, 0, 0.22)' },
}

const cariNilai = (daftar, anggota) => {
  if (!anggota || !daftar) return '-'
  return daftar.find(item => item.anggota_rombel_id === anggota.anggota_rombel_id)?.nilai ?? '-'
}
const getRasio = rasio => rasio ?? 50
const getRerata = (nilai_p, nilai_k, rasio_p, rasio_k) => {
  const nilai_akhir = (nilai_p * getRasio(rasio_p) + nilai_k * getRasio(rasio_k)) / 100
  return isNaN(nilai_akhir) ? '-' : Math.ceil(nilai_akhir)
}
const angka = nilai => (nilai === '-' || nilai === null || nilai === '' || isNaN(Number(nilai))) ? null : Number(nilai)

// Kolom nilai yang tampil per siswa (bentuk sama dengan tabel lama).
const kolomNilai = siswa => {
  const kolom = []
  props.pembelajaran.forEach(pembelajaran => {
    const reguler = pembelajaran.rombongan_belajar.jenis_rombel == '1'
    const anggota = reguler ? siswa.anggota_rombel : siswa.anggota_pilihan
    if (props.merdeka || !reguler) {
      kolom.push(cariNilai(pembelajaran.all_nilai_akhir_kurmer, anggota))
    } else if (props.isPpa) {
      kolom.push(cariNilai(pembelajaran.all_nilai_akhir_pengetahuan, anggota))
    } else {
      const p = cariNilai(pembelajaran.all_nilai_akhir_pengetahuan, anggota)
      const k = cariNilai(pembelajaran.all_nilai_akhir_keterampilan, anggota)
      kolom.push(p, k, getRerata(p, k, pembelajaran.rasio_p, pembelajaran.rasio_k))
    }
  })
  return kolom
}

const adaMapelPilihan = computed(() =>
  props.siswa.some(s => Array.isArray(s.mapel_pilihan) && s.mapel_pilihan.length > 0),
)

// Ringkasan nilai yang dipakai untuk total & tie-breaker (termasuk mapel pilihan, identik dengan Excel).
const ringkasanNilai = siswa => {
  let total = 0
  let min = Infinity
  let ada = false
  props.pembelajaran.forEach(pembelajaran => {
    const anggota = pembelajaran.rombongan_belajar.jenis_rombel == '1' ? siswa.anggota_rombel : siswa.anggota_pilihan
    const daftar = props.merdeka ? pembelajaran.all_nilai_akhir_kurmer : pembelajaran.all_nilai_akhir_pengetahuan
    const nilai = angka(cariNilai(daftar, anggota))
    if (nilai !== null) {
      total += nilai
      if (nilai < min) min = nilai
      ada = true
    }
  })
  // Tambahkan nilai Mapel Pilihan ke Total & tie-breaker Nilai Terendah
  if (Array.isArray(siswa.mapel_pilihan)) {
    siswa.mapel_pilihan.forEach(mp => {
      const nilai = angka(mp?.nilai)
      if (nilai !== null) {
        total += nilai
        if (nilai < min) min = nilai
        ada = true
      }
    })
  }
  return {
    total: ada ? Math.round(total * 100) / 100 : null,
    nilaiMin: ada ? min : null,
  }
}

const absenAngka = val => {
  const n = Number(val)
  return Number.isFinite(n) && n > 0 ? n : 0
}

const baris = computed(() => {
  const data = props.siswa.map(siswa => {
    const { total, nilaiMin } = ringkasanNilai(siswa)
    const absensi = siswa.anggota_rombel?.absensi
    return {
      siswa,
      kolom: kolomNilai(siswa),
      total,
      nilaiMin,
      alpaNum: absenAngka(absensi?.alpa),
      izinNum: absenAngka(absensi?.izin),
      sakitNum: absenAngka(absensi?.sakit),
      peringkat: null,
    }
  })

  // Peringkat unik (1, 2, 3, ...) tanpa dobel:
  // Total DESC → Alpa ASC → Izin ASC → Sakit ASC → Nilai Terendah DESC → Nama ASC
  const kandidat = data.filter(item => item.total !== null)
  kandidat.sort((a, b) => {
    if (b.total !== a.total) return b.total - a.total
    if (a.alpaNum !== b.alpaNum) return a.alpaNum - b.alpaNum
    if (a.izinNum !== b.izinNum) return a.izinNum - b.izinNum
    if (a.sakitNum !== b.sakitNum) return a.sakitNum - b.sakitNum
    if ((b.nilaiMin ?? -Infinity) !== (a.nilaiMin ?? -Infinity)) return (b.nilaiMin ?? -Infinity) - (a.nilaiMin ?? -Infinity)
    return String(a.siswa.nama || '').toLowerCase().localeCompare(String(b.siswa.nama || '').toLowerCase())
  })
  kandidat.forEach((item, idx) => {
    item.peringkat = idx + 1
  })

  if (urut.value === 'peringkat') {
    return [...data].sort((a, b) => (a.peringkat ?? Infinity) - (b.peringkat ?? Infinity))
  }
  return data
})

const gayaBaris = peringkat => WARNA[peringkat] ? { backgroundColor: WARNA[peringkat].baris } : {}
</script>

<template>
  <VDivider />
  <VCardText class="d-flex flex-wrap align-center gap-x-6 gap-y-3 py-4">
    <div class="d-flex align-center gap-2">
      <span class="text-body-2 text-medium-emphasis me-1">Urutkan:</span>
      <VBtn size="small" color="primary" :variant="urut === 'nama' ? 'flat' : 'tonal'" prepend-icon="tabler-sort-a-z"
        @click="urut = 'nama'">
        Nama
      </VBtn>
      <VBtn size="small" color="primary" :variant="urut === 'peringkat' ? 'flat' : 'tonal'" prepend-icon="tabler-trophy"
        @click="urut = 'peringkat'">
        Peringkat
      </VBtn>
    </div>
    <div class="d-flex align-center gap-2">
      <VSwitch v-model="sempit" label="Sempitkan Kolom" density="compact" color="primary" hide-details />
    </div>
    <div class="d-flex flex-wrap align-center gap-3 text-body-2">
      <span v-for="(warna, peringkat) in WARNA" :key="peringkat" class="d-flex align-center gap-1">
        <span class="legger-titik" :style="{ backgroundColor: warna.chip }" />
        Peringkat {{ peringkat }}
      </span>
    </div>
  </VCardText>
  <VTable class="text-no-wrap" :class="{ 'legger-sempit': sempit }">
    <thead>
      <tr>
        <th class="text-center align-middle" :rowspan="merdeka || isPpa ? 1 : 2">Peserta Didik</th>
        <th class="text-center align-middle" :rowspan="merdeka || isPpa ? 1 : 2">Peringkat</th>
        <th class="text-center align-middle" :rowspan="merdeka || isPpa ? 1 : 2">Total</th>
        <th v-for="pembelajaran in pembelajaran" :key="pembelajaran.pembelajaran_id" class="text-center"
          :class="{ 'legger-th-mapel': sempit }"
          :colspan="merdeka || isPpa || pembelajaran.rombongan_belajar.jenis_rombel != '1' ? 1 : 3"
          :title="pembelajaran.nama_mata_pelajaran">
          <span :class="{ 'legger-teks-vertikal': sempit }">{{ pembelajaran.nama_mata_pelajaran }}</span>
        </th>
        <th v-if="adaMapelPilihan" class="text-center align-middle" :rowspan="merdeka || isPpa ? 1 : 2">
          Mapel Pilihan
        </th>
        <th class="text-center align-middle" :rowspan="merdeka || isPpa ? 1 : 2">S</th>
        <th class="text-center align-middle" :rowspan="merdeka || isPpa ? 1 : 2">I</th>
        <th class="text-center align-middle" :rowspan="merdeka || isPpa ? 1 : 2">A</th>
      </tr>
      <tr v-if="!merdeka && !isPpa">
        <template v-for="pembelajaran in pembelajaran" :key="pembelajaran.pembelajaran_id">
          <template v-if="pembelajaran.rombongan_belajar.jenis_rombel == '1'">
            <th class="text-center">P</th>
            <th class="text-center">K</th>
            <th class="text-center">R</th>
          </template>
          <th v-else class="text-center">NA</th>
        </template>
      </tr>
    </thead>
    <tbody>
      <tr v-for="item in baris" :key="item.siswa.peserta_didik_id" :style="gayaBaris(item.peringkat)">
        <td>
          <ProfileSiswa :item="item.siswa" />
        </td>
        <td class="text-center">
          <VChip v-if="WARNA[item.peringkat]" :color="WARNA[item.peringkat].chip" variant="elevated" size="small"
            class="font-weight-bold">
            {{ item.peringkat }}
          </VChip>
          <span v-else>{{ item.peringkat ?? '-' }}</span>
        </td>
        <td class="text-center font-weight-medium">{{ item.total ?? '-' }}</td>
        <td v-for="(nilai, index) in item.kolom" :key="index" class="text-center"
          :class="{ 'legger-td-nilai': sempit }">{{ nilai }}</td>
        <td v-if="adaMapelPilihan" class="text-center py-1">
          <template v-if="item.siswa.mapel_pilihan?.length">
            <div v-for="mp in item.siswa.mapel_pilihan" :key="mp.pembelajaran_id" class="lh-sm">
              <div class="font-weight-medium">{{ mp.nilai ?? '-' }}</div>
              <div class="text-caption text-medium-emphasis">{{ mp.nama }}</div>
            </div>
          </template>
          <span v-else>-</span>
        </td>
        <td class="text-center">{{ item.siswa.anggota_rombel?.absensi?.sakit ?? '-' }}</td>
        <td class="text-center">{{ item.siswa.anggota_rombel?.absensi?.izin ?? '-' }}</td>
        <td class="text-center">{{ item.siswa.anggota_rombel?.absensi?.alpa ?? '-' }}</td>
      </tr>
    </tbody>
  </VTable>
</template>

<style scoped>
.legger-titik {
  display: inline-block;
  width: 12px;
  height: 12px;
  border-radius: 50%;
}

.legger-sempit :deep(th.legger-th-mapel) {
  vertical-align: bottom !important;
  padding: 8px 4px !important;
  width: 46px;
  min-width: 46px;
  max-width: 56px;
  height: auto !important;
}

.legger-sempit .legger-teks-vertikal {
  writing-mode: vertical-rl;
  transform: rotate(180deg);
  white-space: normal;
  max-height: 185px;
  line-height: 1.2;
  text-align: left;
  display: inline-block;
}

.legger-sempit :deep(td.legger-td-nilai) {
  padding-left: 4px !important;
  padding-right: 4px !important;
  width: 46px;
  min-width: 46px;
}
</style>