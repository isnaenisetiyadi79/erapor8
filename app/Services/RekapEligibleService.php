<?php

namespace App\Services;

use App\Models\JurusanSp;
use App\Models\RekapEligibleKeputusan;
use App\Models\RombonganBelajar;
use App\Models\Semester;
use Illuminate\Support\Facades\DB;

/**
 * Rekap Nilai Lintas Semester & Penentuan Siswa Eligible (SNBP).
 * Memanfaatkan App\Services\TranskripNilai agar nilai selalu 100% konsisten dengan rapor & transkrip
 * (termasuk Kurmer/K13, mapel pilihan, filter mapel agama, dan nilai manual siswa pindahan).
 */
class RekapEligibleService
{
    public const DAFTAR_SEMESTER = [
        ['kunci' => '10-1', 'label' => 'Smt 1', 'keterangan' => 'Kelas X Smt 1', 'tingkat' => 10, 'semester' => 1],
        ['kunci' => '10-2', 'label' => 'Smt 2', 'keterangan' => 'Kelas X Smt 2', 'tingkat' => 10, 'semester' => 2],
        ['kunci' => '11-1', 'label' => 'Smt 3', 'keterangan' => 'Kelas XI Smt 1', 'tingkat' => 11, 'semester' => 1],
        ['kunci' => '11-2', 'label' => 'Smt 4', 'keterangan' => 'Kelas XI Smt 2', 'tingkat' => 11, 'semester' => 2],
        ['kunci' => '12-1', 'label' => 'Smt 5', 'keterangan' => 'Kelas XII Smt 1', 'tingkat' => 12, 'semester' => 1],
        ['kunci' => '12-2', 'label' => 'Smt 6', 'keterangan' => 'Kelas XII Smt 2', 'tingkat' => 12, 'semester' => 2],
        ['kunci' => '13-1', 'label' => 'Smt 7', 'keterangan' => 'Kelas XIII Smt 1', 'tingkat' => 13, 'semester' => 1],
        ['kunci' => '13-2', 'label' => 'Smt 8', 'keterangan' => 'Kelas XIII Smt 2', 'tingkat' => 13, 'semester' => 2],
    ];

    public function __construct(private readonly TranskripNilai $transkrip) {}

    public function transkripService(): TranskripNilai
    {
        return $this->transkrip;
    }

    /** Daftar kolom semester yang tersedia berdasarkan tingkat maksimal. */
    public function opsiKolom(int $tingkat = 12): array
    {
        $maksTingkat = max($tingkat, 12);
        return collect(self::DAFTAR_SEMESTER)
            ->filter(fn ($item) => $item['tingkat'] <= $maksTingkat)
            ->values()
            ->all();
    }

    /** Validasi & normalisasi daftar kunci kolom semester yang dipilih (urut kronologis). */
    public function normalisasiKolom(array $kolomDipilih): array
    {
        $peta = collect(self::DAFTAR_SEMESTER)->keyBy('kunci');
        $dipilih = collect($kolomDipilih)
            ->map(fn ($k) => trim((string) $k))
            ->filter(fn ($k) => $peta->has($k))
            ->unique()
            ->values();

        if ($dipilih->isEmpty()) {
            $dipilih = collect(['10-1', '10-2', '11-1', '11-2', '12-1']);
        }

        return collect(self::DAFTAR_SEMESTER)
            ->filter(fn ($item) => $dipilih->contains($item['kunci']))
            ->values()
            ->all();
    }

    /**
     * Hitung rekap nilai, peringkat per jurusan, kuota eligible, deteksi seri di batas kuota,
     * dan deteksi siswa dengan semester kosong (mis. siswa pindahan).
     */
    public function hitung(
        string $sekolahId,
        string $semesterId,
        int $tingkat,
        string $jurusanSpId,
        array $kolomDipilih,
        float $persenKuota = 40.0,
        string $pembulatan = 'atas',
        bool $wajibLengkap = false,
        ?string $rombonganBelajarId = null,
        bool $sertakanDetailMapel = false,
    ): array {
        $kolom = $this->normalisasiKolom($kolomDipilih);
        $kunciKolom = array_column($kolom, 'kunci');
        $labelKolom = collect($kolom)->pluck('label', 'kunci')->all();

        $semester = Semester::find($semesterId);
        $jurusan = JurusanSp::find($jurusanSpId);

        $rombelList = RombonganBelajar::where('sekolah_id', $sekolahId)
            ->where('semester_id', $semesterId)
            ->where('jenis_rombel', 1)
            ->where('tingkat', $tingkat)
            ->where('jurusan_sp_id', $jurusanSpId)
            ->orderBy('nama')
            ->get(['rombongan_belajar_id', 'nama', 'tingkat']);

        $rombelIds = $rombelList->pluck('rombongan_belajar_id')->all();
        $namaRombelMap = $rombelList->pluck('nama', 'rombongan_belajar_id')->all();

        if (!$rombelIds) {
            return $this->hasilKosong($semester, $jurusan, $tingkat, $kolom, $rombelList, $persenKuota, $pembulatan, $wajibLengkap);
        }

        // Ambil seluruh anggota rombel di jurusan & tingkat tersebut (aktif di semester acuan)
        $anggota = DB::table('anggota_rombel as a')
            ->join('peserta_didik as pd', 'pd.peserta_didik_id', '=', 'a.peserta_didik_id')
            ->whereIn('a.rombongan_belajar_id', $rombelIds)
            ->whereNull('a.deleted_at')
            ->whereNull('pd.deleted_at')
            ->orderBy('pd.nama')
            ->get([
                'a.peserta_didik_id',
                'a.rombongan_belajar_id',
                'pd.nama',
                'pd.no_induk',
                'pd.nisn',
                'pd.photo',
            ])
            ->unique('peserta_didik_id')
            ->values();

        if ($anggota->isEmpty()) {
            return $this->hasilKosong($semester, $jurusan, $tingkat, $kolom, $rombelList, $persenKuota, $pembulatan, $wajibLengkap);
        }

        $pdIds = $anggota->pluck('peserta_didik_id')->all();
        $rombelPerSiswa = $anggota->keyBy('peserta_didik_id');

        // Ambil data nilai lintas semester dari engine TranskripNilai
        $transkripData = $this->transkrip->untukSiswa($pdIds, $sekolahId);

        // Keputusan panitia tersimpan di database untuk kelompok jurusan ini
        $keputusanMap = RekapEligibleKeputusan::where('sekolah_id', $sekolahId)
            ->where('semester_id', $semesterId)
            ->where('tingkat', $tingkat)
            ->where('jurusan_sp_id', $jurusanSpId)
            ->pluck('status', 'peserta_didik_id')
            ->all();

        $barisSiswa = [];
        foreach ($anggota as $item) {
            $pdId = $item->peserta_didik_id;
            $t = $transkripData[$pdId] ?? null;
            $mapelList = $t['mapel'] ?? [];

            $nilaiPerSemester = [];
            $semesterKosong = [];
            $totalNilai = 0.0;
            $banyakNilai = 0;
            $adaManual = false;
            $detailMapel = [];

            foreach ($kunciKolom as $kunci) {
                $sumSmt = 0.0;
                $cntSmt = 0;
                foreach ($mapelList as $m) {
                    $val = $m['nilai'][$kunci] ?? null;
                    if ($val !== null) {
                        $sumSmt += (float) $val;
                        $cntSmt++;
                        if (isset($m['manual'][$kunci])) {
                            $adaManual = true;
                        }
                    }
                }
                if ($cntSmt > 0) {
                    $nilaiPerSemester[$kunci] = [
                        'rata_rata' => round($sumSmt / $cntSmt, 2),
                        'jumlah_nilai' => round($sumSmt, 2),
                        'jumlah_mapel' => $cntSmt,
                    ];
                    $totalNilai += $sumSmt;
                    $banyakNilai += $cntSmt;
                } else {
                    $nilaiPerSemester[$kunci] = [
                        'rata_rata' => null,
                        'jumlah_nilai' => 0,
                        'jumlah_mapel' => 0,
                    ];
                    $semesterKosong[] = $labelKolom[$kunci] ?? $kunci;
                }
            }

            if ($sertakanDetailMapel) {
                foreach ($mapelList as $m) {
                    $nilaiKolom = [];
                    $adaDiPilihan = false;
                    $sumM = 0.0;
                    $cntM = 0;
                    foreach ($kunciKolom as $kunci) {
                        $val = $m['nilai'][$kunci] ?? null;
                        $nilaiKolom[$kunci] = $val !== null ? round((float) $val, 2) : null;
                        if ($val !== null) {
                            $adaDiPilihan = true;
                            $sumM += (float) $val;
                            $cntM++;
                        }
                    }
                    if ($adaDiPilihan) {
                        $detailMapel[] = [
                            'mata_pelajaran_id' => $m['mata_pelajaran_id'],
                            'nama' => $m['nama'],
                            'kelompok' => $m['kelompok'],
                            'nilai' => $nilaiKolom,
                            'rata_rata' => $cntM > 0 ? round($sumM / $cntM, 2) : null,
                        ];
                    }
                }
            }

            $rataRata = $banyakNilai > 0 ? round($totalNilai / $banyakNilai, 2) : null;
            $rId = $rombelPerSiswa[$pdId]->rombongan_belajar_id;

            $barisSiswa[] = [
                'peserta_didik_id' => $pdId,
                'nama' => strtoupper($item->nama),
                'no_induk' => $item->no_induk ?? '-',
                'nisn' => $item->nisn ?? '-',
                'photo' => $item->photo ? '/storage/' . $item->photo : '/images/avatars/blank-profile.png',
                'rombongan_belajar_id' => $rId,
                'rombel' => $namaRombelMap[$rId] ?? '-',
                'per_semester' => $nilaiPerSemester,
                'semester_kosong' => $semesterKosong,
                'lengkap' => count($semesterKosong) === 0,
                'ada_manual' => $adaManual,
                'total_nilai' => round($totalNilai, 2),
                'banyak_nilai' => $banyakNilai,
                'rata_rata' => $rataRata,
                'peringkat' => null,
                'status' => 'tidak_eligible',
                'is_seri_batas' => false,
                'keputusan_panitia' => null,
                'detail_mapel' => $detailMapel,
            ];
        }

        $totalSiswaJurusan = count($barisSiswa);
        $persenKuota = max(0.0, min(100.0, $persenKuota));
        $kuotaMentah = $totalSiswaJurusan * ($persenKuota / 100.0);
        $kuota = $pembulatan === 'bawah' ? (int) floor($kuotaMentah) : (int) ceil($kuotaMentah);
        $kuota = max(0, min($totalSiswaJurusan, $kuota));

        // Pisahkan kandidat yang berhak ikut pemeringkatan kuota vs tidak memenuhi syarat
        $kandidat = [];
        $nonKandidat = [];
        foreach ($barisSiswa as $row) {
            if ($row['rata_rata'] === null || ($wajibLengkap && !$row['lengkap'])) {
                $row['status'] = $row['rata_rata'] === null ? 'belum_ada_nilai' : 'belum_lengkap';
                $nonKandidat[] = $row;
            } else {
                $kandidat[] = $row;
            }
        }

        // Urutkan kandidat: rata_rata (2 desimal) DESC, total_nilai DESC, nama ASC
        usort($kandidat, function ($a, $b) {
            $cmp = $b['rata_rata'] <=> $a['rata_rata'];
            if ($cmp !== 0) return $cmp;
            $cmp = $b['total_nilai'] <=> $a['total_nilai'];
            if ($cmp !== 0) return $cmp;
            return strcmp($a['nama'], $b['nama']);
        });

        // Urutkan nonKandidat: rata_rata DESC (nullable di bawah), nama ASC
        usort($nonKandidat, function ($a, $b) {
            $ra = $a['rata_rata'] ?? -1;
            $rb = $b['rata_rata'] ?? -1;
            $cmp = $rb <=> $ra;
            if ($cmp !== 0) return $cmp;
            return strcmp($a['nama'], $b['nama']);
        });

        // Berikan peringkat (competition ranking pada 2 angka desimal)
        $prevRata = null;
        $prevRank = 0;
        foreach ($kandidat as $idx => &$row) {
            if ($prevRata !== null && $row['rata_rata'] === $prevRata) {
                $row['peringkat'] = $prevRank;
            } else {
                $row['peringkat'] = $idx + 1;
                $prevRank = $idx + 1;
                $prevRata = $row['rata_rata'];
            }
        }
        unset($row);

        // Penentuan Status Eligible + Deteksi Nilai Seri di Batas Kuota (pada 2 angka desimal)
        $infoSeri = null;
        $jumlahKandidat = count($kandidat);

        if ($kuota === 0) {
            foreach ($kandidat as &$row) {
                $row['status'] = 'tidak_eligible';
            }
            unset($row);
        } elseif ($jumlahKandidat <= $kuota) {
            foreach ($kandidat as &$row) {
                $row['status'] = 'eligible';
            }
            unset($row);
        } else {
            $nilaiBatas = $kandidat[$kuota - 1]['rata_rata'];
            $nilaiSesudah = $kandidat[$kuota]['rata_rata'];

            if ($nilaiBatas !== null && $nilaiBatas === $nilaiSesudah) {
                // Ada nilai seri tepat di batas kuota
                $pastiEligible = 0;
                $grupSeri = [];
                foreach ($kandidat as $idx => &$row) {
                    if ($row['rata_rata'] > $nilaiBatas) {
                        $row['status'] = 'eligible';
                        $pastiEligible++;
                    } elseif ($row['rata_rata'] < $nilaiBatas) {
                        $row['status'] = 'tidak_eligible';
                    } else {
                        $row['is_seri_batas'] = true;
                        $pdId = $row['peserta_didik_id'];
                        $keputusan = $keputusanMap[$pdId] ?? null;
                        $row['keputusan_panitia'] = $keputusan;
                        if ($keputusan === 'eligible') {
                            $row['status'] = 'eligible';
                        } elseif ($keputusan === 'tidak_eligible') {
                            $row['status'] = 'tidak_eligible';
                        } else {
                            $row['status'] = 'seri';
                        }
                        $grupSeri[] = $idx;
                    }
                }
                unset($row);

                $sisaSlot = $kuota - $pastiEligible;
                $dipilihPanitia = 0;
                $belumDiputuskan = 0;
                foreach ($grupSeri as $idx) {
                    if ($kandidat[$idx]['keputusan_panitia'] === 'eligible') {
                        $dipilihPanitia++;
                    } elseif ($kandidat[$idx]['keputusan_panitia'] === null) {
                        $belumDiputuskan++;
                    }
                }

                // Di dalam grup seri, tampilkan yang dipilih panitia di atas yang belum/tidak dipilih
                $seriSlice = array_map(fn ($idx) => $kandidat[$idx], $grupSeri);
                usort($seriSlice, function ($a, $b) {
                    $bobot = fn ($k) => match ($k) {
                        'eligible' => 0,
                        null => 1,
                        default => 2,
                    };
                    $cmp = $bobot($a['keputusan_panitia']) <=> $bobot($b['keputusan_panitia']);
                    if ($cmp !== 0) return $cmp;
                    $cmp = $b['total_nilai'] <=> $a['total_nilai'];
                    if ($cmp !== 0) return $cmp;
                    return strcmp($a['nama'], $b['nama']);
                });
                foreach ($grupSeri as $pos => $idx) {
                    $kandidat[$idx] = $seriSlice[$pos];
                }

                $infoSeri = [
                    'nilai_batas' => $nilaiBatas,
                    'jumlah_seri' => count($grupSeri),
                    'sisa_kuota' => $sisaSlot,
                    'dipilih_panitia' => $dipilihPanitia,
                    'belum_diputuskan' => $belumDiputuskan,
                ];
            } else {
                // Tidak ada seri di batas kuota
                foreach ($kandidat as $idx => &$row) {
                    $row['status'] = $idx < $kuota ? 'eligible' : 'tidak_eligible';
                }
                unset($row);
            }
        }

        $semuaSiswa = array_merge($kandidat, $nonKandidat);

        // Ringkasan tingkat jurusan (sebelum filter rombel)
        $jumlahEligible = count(array_filter($semuaSiswa, fn ($s) => $s['status'] === 'eligible'));
        $jumlahSeri = count(array_filter($semuaSiswa, fn ($s) => $s['status'] === 'seri'));
        $jumlahBelumLengkap = count(array_filter($semuaSiswa, fn ($s) => !$s['lengkap']));

        // Filter tampilan per rombel (peringkat & status jurusan tetap utuh)
        $siswaTampil = $rombonganBelajarId
            ? array_values(array_filter($semuaSiswa, fn ($s) => $s['rombongan_belajar_id'] === $rombonganBelajarId))
            : $semuaSiswa;

        return [
            'semester' => $semester ? ['semester_id' => $semester->semester_id, 'nama' => $semester->nama] : null,
            'jurusan' => $jurusan ? ['jurusan_sp_id' => $jurusan->jurusan_sp_id, 'nama' => $jurusan->nama_jurusan_sp] : null,
            'tingkat' => $tingkat,
            'kolom' => $kolom,
            'rombel' => $rombelList->map(fn ($r) => [
                'rombongan_belajar_id' => $r->rombongan_belajar_id,
                'nama' => $r->nama,
            ])->values()->all(),
            'filter_rombel_id' => $rombonganBelajarId,
            'filter_rombel_nama' => $rombonganBelajarId ? ($namaRombelMap[$rombonganBelajarId] ?? null) : null,
            'pengaturan' => [
                'persen_kuota' => $persenKuota,
                'pembulatan' => $pembulatan,
                'wajib_lengkap' => $wajibLengkap,
            ],
            'ringkasan' => [
                'total_siswa' => $totalSiswaJurusan,
                'kuota_mentah' => round($kuotaMentah, 2),
                'kuota' => $kuota,
                'jumlah_eligible' => $jumlahEligible,
                'jumlah_seri' => $jumlahSeri,
                'jumlah_belum_lengkap' => $jumlahBelumLengkap,
                'tampil_siswa' => count($siswaTampil),
            ],
            'info_seri' => $infoSeri,
            'siswa' => $siswaTampil,
        ];
    }

    private function hasilKosong($semester, $jurusan, int $tingkat, array $kolom, $rombelList, float $persenKuota, string $pembulatan, bool $wajibLengkap): array
    {
        return [
            'semester' => $semester ? ['semester_id' => $semester->semester_id, 'nama' => $semester->nama] : null,
            'jurusan' => $jurusan ? ['jurusan_sp_id' => $jurusan->jurusan_sp_id, 'nama' => $jurusan->nama_jurusan_sp] : null,
            'tingkat' => $tingkat,
            'kolom' => $kolom,
            'rombel' => $rombelList->map(fn ($r) => [
                'rombongan_belajar_id' => $r->rombongan_belajar_id,
                'nama' => $r->nama,
            ])->values()->all(),
            'filter_rombel_id' => null,
            'filter_rombel_nama' => null,
            'pengaturan' => [
                'persen_kuota' => $persenKuota,
                'pembulatan' => $pembulatan,
                'wajib_lengkap' => $wajibLengkap,
            ],
            'ringkasan' => [
                'total_siswa' => 0,
                'kuota_mentah' => 0,
                'kuota' => 0,
                'jumlah_eligible' => 0,
                'jumlah_seri' => 0,
                'jumlah_belum_lengkap' => 0,
                'tampil_siswa' => 0,
            ],
            'info_seri' => null,
            'siswa' => [],
        ];
    }
}
