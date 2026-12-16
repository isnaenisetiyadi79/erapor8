<?php

namespace App\Services;

use App\Models\JurusanSp;
use App\Models\RombonganBelajar;
use App\Models\Sekolah;
use App\Models\Semester;
use Illuminate\Support\Facades\DB;

/**
 * Penentuan 10 Besar (Top N Custom) Siswa Terbaik Sekolah pada semester berjalan.
 * - Lintas semua tingkat & semua jurusan (dengan filter opsional Tingkat & Jurusan).
 * - Nilai berbasis Rata-rata semester aktif (mapel reguler + mapel pilihan, sudah filter mapel agama).
 * - Mendukung 2 mode kandidat: Semua Siswa vs Wakil Juara 1 / 1-2 / 1-3 per Rombel.
 * - Mendeteksi siswa yang belum lengkap nilainya beserta daftar mapel yang masih kosong.
 */
class SepuluhBesarService
{
    public function hitung(
        string $sekolahId,
        string $semesterId,
        string $mode = 'semua',
        int $wakilPerRombel = 3,
        int $jumlahTop = 10,
        ?int $tingkat = null,
        ?string $jurusanSpId = null,
        bool $wajibLengkap = true,
    ): array {
        $mode = $mode === 'wakil' ? 'wakil' : 'semua';
        $wakilPerRombel = max(1, min(3, $wakilPerRombel));
        $jumlahTop = max(1, min(500, $jumlahTop));

        $semester = Semester::find($semesterId);
        $sekolah = Sekolah::with(['kepala_sekolah' => function ($q) use ($semesterId) {
            $q->where('semester_id', $semesterId);
        }])->find($sekolahId);

        // 1. Ambil rombel reguler (jenis_rombel = 1) pada semester aktif
        $rombelQuery = DB::table('rombongan_belajar as r')
            ->join('ref.kurikulum as k', 'k.kurikulum_id', '=', 'r.kurikulum_id')
            ->leftJoin('jurusan_sp as j', 'j.jurusan_sp_id', '=', 'r.jurusan_sp_id')
            ->where('r.sekolah_id', $sekolahId)
            ->where('r.semester_id', $semesterId)
            ->where('r.jenis_rombel', 1)
            ->whereNull('r.deleted_at');

        if ($tingkat) {
            $rombelQuery->where('r.tingkat', $tingkat);
        }
        if ($jurusanSpId) {
            $rombelQuery->where('r.jurusan_sp_id', $jurusanSpId);
        }

        $rombelList = $rombelQuery
            ->orderBy('r.tingkat')
            ->orderBy('r.nama')
            ->get([
                'r.rombongan_belajar_id',
                'r.nama',
                'r.tingkat',
                'r.jurusan_sp_id',
                'k.nama_kurikulum',
                'j.nama_jurusan_sp',
            ]);

        if ($rombelList->isEmpty()) {
            return $this->hasilKosong($sekolah, $semester, $mode, $wakilPerRombel, $jumlahTop, $tingkat, $jurusanSpId, $wajibLengkap);
        }

        $rombelMap = $rombelList->keyBy('rombongan_belajar_id');
        $rombelIds = $rombelMap->keys()->all();

        // 2. Ambil seluruh anggota rombel + peserta didik + agama + absensi (1 batch query)
        $anggotaList = DB::table('anggota_rombel as a')
            ->join('peserta_didik as pd', 'pd.peserta_didik_id', '=', 'a.peserta_didik_id')
            ->leftJoin('ref.agama as ag', 'ag.agama_id', '=', 'pd.agama_id')
            ->leftJoin('absensi as ab', function ($join) {
                $join->on('ab.anggota_rombel_id', '=', 'a.anggota_rombel_id')
                    ->whereNull('ab.deleted_at');
            })
            ->whereIn('a.rombongan_belajar_id', $rombelIds)
            ->whereNull('a.deleted_at')
            ->whereNull('pd.deleted_at')
            ->orderByRaw('LOWER(pd.nama) ASC')
            ->get([
                'a.anggota_rombel_id',
                'a.rombongan_belajar_id',
                'pd.peserta_didik_id',
                'pd.nama',
                'pd.no_induk',
                'pd.nisn',
                'pd.photo',
                'ag.nama as agama_nama',
                'ab.sakit',
                'ab.izin',
                'ab.alpa',
            ]);

        if ($anggotaList->isEmpty()) {
            return $this->hasilKosong($sekolah, $semester, $mode, $wakilPerRombel, $jumlahTop, $tingkat, $jurusanSpId, $wajibLengkap);
        }

        $arIds = $anggotaList->pluck('anggota_rombel_id')->all();
        $pdIds = $anggotaList->pluck('peserta_didik_id')->unique()->values()->all();

        // 3. Ambil seluruh pembelajaran induk rombel reguler (1 batch query)
        $pembelajaranReguler = DB::table('pembelajaran as p')
            ->leftJoin('ref.mata_pelajaran as mp', 'mp.mata_pelajaran_id', '=', 'p.mata_pelajaran_id')
            ->whereIn('p.rombongan_belajar_id', $rombelIds)
            ->whereNull('p.induk_pembelajaran_id')
            ->whereNotNull('p.kelompok_id')
            ->whereNotNull('p.no_urut')
            ->whereNull('p.deleted_at')
            ->orderBy('p.kelompok_id')
            ->orderBy('p.no_urut')
            ->get([
                'p.pembelajaran_id',
                'p.rombongan_belajar_id',
                'p.mata_pelajaran_id',
                'p.nama_mata_pelajaran',
                'mp.nama as mp_nama',
            ])
            ->groupBy('rombongan_belajar_id');

        // 4. Ambil seluruh nilai akhir reguler (kompetensi 1 & 4) dalam 1 query
        $nilaiRegulerRaw = DB::table('nilai_akhir')
            ->whereIn('anggota_rombel_id', $arIds)
            ->whereIn('kompetensi_id', [1, 4])
            ->whereNull('deleted_at')
            ->get(['anggota_rombel_id', 'pembelajaran_id', 'kompetensi_id', 'nilai']);

        $nilaiRegulerMap = [];
        foreach ($nilaiRegulerRaw as $n) {
            if (is_numeric($n->nilai)) {
                $nilaiRegulerMap[$n->anggota_rombel_id][$n->pembelajaran_id][$n->kompetensi_id] = (float) $n->nilai;
            }
        }

        // 5. Ambil seluruh mapel pilihan (jenis_rombel = 16) + nilainya untuk semua siswa (1 query)
        $pilihanRaw = DB::table('anggota_rombel as a')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'a.rombongan_belajar_id')
            ->join('ref.kurikulum as k', 'k.kurikulum_id', '=', 'r.kurikulum_id')
            ->join('pembelajaran as p', 'p.rombongan_belajar_id', '=', 'r.rombongan_belajar_id')
            ->leftJoin('nilai_akhir as n', function ($join) {
                $join->on('n.pembelajaran_id', '=', 'p.pembelajaran_id')
                    ->on('n.anggota_rombel_id', '=', 'a.anggota_rombel_id')
                    ->whereIn('n.kompetensi_id', [1, 4])
                    ->whereNull('n.deleted_at');
            })
            ->whereIn('a.peserta_didik_id', $pdIds)
            ->where('r.sekolah_id', $sekolahId)
            ->where('r.semester_id', $semesterId)
            ->where('r.jenis_rombel', 16)
            ->whereNull('p.induk_pembelajaran_id')
            ->whereNotNull('p.kelompok_id')
            ->whereNotNull('p.no_urut')
            ->whereNull('a.deleted_at')
            ->whereNull('r.deleted_at')
            ->whereNull('p.deleted_at')
            ->orderBy('p.kelompok_id')
            ->orderBy('p.no_urut')
            ->get([
                'a.peserta_didik_id',
                'p.pembelajaran_id',
                'p.nama_mata_pelajaran',
                'k.nama_kurikulum',
                'n.kompetensi_id',
                'n.nilai',
            ]);

        $pilihanPerSiswa = [];
        foreach ($pilihanRaw as $pr) {
            $isMerdekaPil = merdeka($pr->nama_kurikulum);
            $targetKomp = $isMerdekaPil ? 4 : 1;
            $key = $pr->pembelajaran_id;
            if (!isset($pilihanPerSiswa[$pr->peserta_didik_id][$key])) {
                $pilihanPerSiswa[$pr->peserta_didik_id][$key] = [
                    'nama' => $pr->nama_mata_pelajaran,
                    'nilai' => null,
                ];
            }
            if ($pr->kompetensi_id == $targetKomp && is_numeric($pr->nilai)) {
                $pilihanPerSiswa[$pr->peserta_didik_id][$key]['nilai'] = (float) $pr->nilai;
            }
        }

        $mapelAgamaIds = mapel_agama();

        // 6. Hitung nilai, rata-rata, kelengkapan, dan detail mapel tiap siswa
        $semuaSiswa = [];
        foreach ($anggotaList as $item) {
            $r = $rombelMap[$item->rombongan_belajar_id];
            $isMerdeka = merdeka($r->nama_kurikulum);
            $kompetensiTarget = $isMerdeka ? 4 : 1;

            $mapelRombel = $pembelajaranReguler->get($item->rombongan_belajar_id, collect());
            $total = 0.0;
            $terisi = 0;
            $totalMapel = 0;
            $nilaiMin = null;
            $mapelKosong = [];
            $detailNilai = [];

            foreach ($mapelRombel as $p) {
                if (in_array($p->mata_pelajaran_id, $mapelAgamaIds)) {
                    $namaAgamaMapel = $p->mp_nama ?: $p->nama_mata_pelajaran;
                    if (!$item->agama_nama || !filter_pembelajaran_agama($item->agama_nama, $namaAgamaMapel)) {
                        continue;
                    }
                }
                $totalMapel++;
                $nilai = $nilaiRegulerMap[$item->anggota_rombel_id][$p->pembelajaran_id][$kompetensiTarget] ?? null;
                if ($nilai !== null) {
                    $total += $nilai;
                    $terisi++;
                    $nilaiMin = $nilaiMin === null ? $nilai : min($nilaiMin, $nilai);
                } else {
                    $mapelKosong[] = $p->nama_mata_pelajaran;
                }
                $detailNilai[] = [
                    'nama' => $p->nama_mata_pelajaran,
                    'pilihan' => false,
                    'nilai' => $nilai,
                ];
            }

            // Tambahkan mapel pilihan siswa (jika ada)
            foreach (($pilihanPerSiswa[$item->peserta_didik_id] ?? []) as $mp) {
                $totalMapel++;
                $nilai = $mp['nilai'];
                if ($nilai !== null) {
                    $total += $nilai;
                    $terisi++;
                    $nilaiMin = $nilaiMin === null ? $nilai : min($nilaiMin, $nilai);
                } else {
                    $mapelKosong[] = $mp['nama'] . ' (Pilihan)';
                }
                $detailNilai[] = [
                    'nama' => $mp['nama'],
                    'pilihan' => true,
                    'nilai' => $nilai,
                ];
            }

            $rataRata = $terisi > 0 ? round($total / $terisi, 2) : null;
            $lengkap = $totalMapel > 0 && count($mapelKosong) === 0;

            $sakitNum = is_numeric($item->sakit) && $item->sakit > 0 ? (int) $item->sakit : 0;
            $izinNum = is_numeric($item->izin) && $item->izin > 0 ? (int) $item->izin : 0;
            $alpaNum = is_numeric($item->alpa) && $item->alpa > 0 ? (int) $item->alpa : 0;

            $semuaSiswa[] = [
                'peserta_didik_id' => $item->peserta_didik_id,
                'nama' => strtoupper($item->nama),
                'no_induk' => $item->no_induk ?? '-',
                'nisn' => $item->nisn ?? '-',
                'photo' => $item->photo ? '/storage/' . $item->photo : '/images/avatars/blank-profile.png',
                'rombongan_belajar_id' => $item->rombongan_belajar_id,
                'rombel' => $r->nama,
                'tingkat' => (int) $r->tingkat,
                'jurusan' => $r->nama_jurusan_sp ?? '-',
                'total_nilai' => $terisi > 0 ? round($total, 2) : null,
                'jumlah_mapel_terisi' => $terisi,
                'jumlah_mapel_total' => $totalMapel,
                'rata_rata' => $rataRata,
                'nilai_min' => $nilaiMin,
                'lengkap' => $lengkap,
                'mapel_kosong' => $mapelKosong,
                'sakit' => $sakitNum,
                'izin' => $izinNum,
                'alpa' => $alpaNum,
                'peringkat_rombel' => null,
                'peringkat' => null,
                'detail_nilai' => $detailNilai,
            ];
        }

        // 7. Hitung peringkat di dalam masing-masing rombel (identik dengan Legger: Total → Alpa → Izin → Sakit → Min → Nama)
        $indeksPerRombel = [];
        foreach ($semuaSiswa as $idx => $s) {
            if ($s['total_nilai'] !== null) {
                $indeksPerRombel[$s['rombongan_belajar_id']][] = $idx;
            }
        }
        foreach ($indeksPerRombel as $indeksList) {
            usort($indeksList, function ($ia, $ib) use ($semuaSiswa) {
                $a = $semuaSiswa[$ia];
                $b = $semuaSiswa[$ib];
                return ($b['total_nilai'] <=> $a['total_nilai'])
                    ?: ($a['alpa'] <=> $b['alpa'])
                    ?: ($a['izin'] <=> $b['izin'])
                    ?: ($a['sakit'] <=> $b['sakit'])
                    ?: (($b['nilai_min'] ?? -INF) <=> ($a['nilai_min'] ?? -INF))
                    ?: strcasecmp($a['nama'], $b['nama']);
            });
            foreach ($indeksList as $pos => $idx) {
                $semuaSiswa[$idx]['peringkat_rombel'] = $pos + 1;
            }
        }

        // 8. Pisahkan siswa belum lengkap nilai & saring kandidat
        $belumLengkap = [];
        $kandidat = [];
        foreach ($semuaSiswa as $s) {
            if (!$s['lengkap']) {
                $belumLengkap[] = [
                    'peserta_didik_id' => $s['peserta_didik_id'],
                    'nama' => $s['nama'],
                    'nisn' => $s['nisn'],
                    'rombel' => $s['rombel'],
                    'tingkat' => $s['tingkat'],
                    'jurusan' => $s['jurusan'],
                    'jumlah_mapel_terisi' => $s['jumlah_mapel_terisi'],
                    'jumlah_mapel_total' => $s['jumlah_mapel_total'],
                    'rata_rata' => $s['rata_rata'],
                    'mapel_kosong' => $s['mapel_kosong'],
                ];
            }

            if ($s['rata_rata'] === null) {
                continue;
            }
            if ($wajibLengkap && !$s['lengkap']) {
                continue;
            }
            if ($mode === 'wakil' && ($s['peringkat_rombel'] === null || $s['peringkat_rombel'] > $wakilPerRombel)) {
                continue;
            }
            $kandidat[] = $s;
        }

        // Urutkan daftar belum lengkap berdasarkan rombel lalu nama
        usort($belumLengkap, fn ($a, $b) => strcmp($a['rombel'], $b['rombel']) ?: strcmp($a['nama'], $b['nama']));

        // 9. Urutkan kandidat sekolah: Rata-rata DESC → Alpa ASC → Izin ASC → Sakit ASC → Nilai Terendah DESC → Total DESC → Nama ASC
        usort($kandidat, function ($a, $b) {
            return ($b['rata_rata'] <=> $a['rata_rata'])
                ?: ($a['alpa'] <=> $b['alpa'])
                ?: ($a['izin'] <=> $b['izin'])
                ?: ($a['sakit'] <=> $b['sakit'])
                ?: (($b['nilai_min'] ?? -INF) <=> ($a['nilai_min'] ?? -INF))
                ?: (($b['total_nilai'] ?? -INF) <=> ($a['total_nilai'] ?? -INF))
                ?: strcasecmp($a['nama'], $b['nama']);
        });

        foreach ($kandidat as $pos => &$row) {
            $row['peringkat'] = $pos + 1;
        }
        unset($row);

        $topSiswa = array_slice($kandidat, 0, $jumlahTop);
        $jurusanObj = $jurusanSpId ? JurusanSp::find($jurusanSpId) : null;

        return [
            'sekolah' => $sekolah,
            'semester' => $semester ? ['semester_id' => $semester->semester_id, 'nama' => $semester->nama] : null,
            'pengaturan' => [
                'mode' => $mode,
                'wakil_per_rombel' => $wakilPerRombel,
                'jumlah_top' => $jumlahTop,
                'tingkat' => $tingkat,
                'jurusan_sp_id' => $jurusanSpId,
                'jurusan_nama' => $jurusanObj?->nama_jurusan_sp,
                'wajib_lengkap' => $wajibLengkap,
            ],
            'ringkasan' => [
                'total_rombel' => $rombelList->count(),
                'total_siswa' => count($semuaSiswa),
                'total_kandidat' => count($kandidat),
                'total_belum_lengkap' => count($belumLengkap),
                'tampil_top' => count($topSiswa),
            ],
            'siswa' => $topSiswa,
            'belum_lengkap' => $belumLengkap,
        ];
    }

    private function hasilKosong($sekolah, $semester, string $mode, int $wakilPerRombel, int $jumlahTop, ?int $tingkat, ?string $jurusanSpId, bool $wajibLengkap): array
    {
        $jurusanObj = $jurusanSpId ? JurusanSp::find($jurusanSpId) : null;
        return [
            'sekolah' => $sekolah,
            'semester' => $semester ? ['semester_id' => $semester->semester_id, 'nama' => $semester->nama] : null,
            'pengaturan' => [
                'mode' => $mode,
                'wakil_per_rombel' => $wakilPerRombel,
                'jumlah_top' => $jumlahTop,
                'tingkat' => $tingkat,
                'jurusan_sp_id' => $jurusanSpId,
                'jurusan_nama' => $jurusanObj?->nama_jurusan_sp,
                'wajib_lengkap' => $wajibLengkap,
            ],
            'ringkasan' => [
                'total_rombel' => 0,
                'total_siswa' => 0,
                'total_kandidat' => 0,
                'total_belum_lengkap' => 0,
                'tampil_top' => 0,
            ],
            'siswa' => [],
            'belum_lengkap' => [],
        ];
    }
}
