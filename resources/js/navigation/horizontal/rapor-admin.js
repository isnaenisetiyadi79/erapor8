// Menu Rapor khusus Admin (dipisah dari walas.js agar menu admin tersusun per bagian)
export default [
  {
    // Admin saja: Cetak Rapor kelas mana pun (isi sama dengan Wali Kelas → Cetak Rapor, termasuk ZIP)
    title: 'Cetak Rapor Kelas',
    to: 'cetak-rapor-kelas',
    icon: { icon: 'tabler-printer' },
    action: 'read',
    subject: 'Administrator',
  },
  {
    // Admin & Waka Kurikulum: transkrip Kelas X–XII (siswa aktif & alumni)
    title: 'Transkrip Nilai',
    icon: { icon: 'tabler-certificate' },
    action: 'read',
    subject: 'Transkrip',
    children: [
      {
        title: 'Semua Kelas',
        to: 'transkrip-nilai',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Transkrip',
      },
      {
        title: 'Kelas XII',
        to: 'transkrip-nilai-kelas-xii',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Transkrip',
      },
    ],
  },
  {
    // Admin & Waka Kurikulum: rekap nilai lintas semester & pemeringkatan siswa eligible SNBP
    title: 'Rekap Nilai & Eligible',
    to: 'rekap-eligible',
    icon: { icon: 'tabler-award' },
    action: 'read',
    subject: 'Rekap_Eligible',
  },
  {
    // Admin & Waka Kurikulum: 10 Besar (Top N custom) siswa terbaik semester aktif
    title: '10 Besar',
    to: 'sepuluh-besar',
    icon: { icon: 'tabler-trophy' },
    action: 'read',
    subject: 'Rekap_Eligible',
  },
]
