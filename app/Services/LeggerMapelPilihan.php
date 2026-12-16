<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Mengambil nilai Mata Pelajaran Pilihan (jenis_rombel = 16) untuk daftar siswa pada satu semester,
 * tanpa mensyaratkan guru_id atau jurusan_id rombel pilihan sama dengan rombel reguler.
 * Dipakai bersama oleh WalasController, MonitoringController, dan LeggerNilaiKurmerExport.
 */
class LeggerMapelPilihan
{
    /**
     * @param  string[]  $pdIds
     * @return array{ada: bool, per_siswa: array<string, array<int, array{pembelajaran_id: string, nama: string, nilai: mixed}>>}
     */
    public static function untukSiswa(array $pdIds, string $sekolahId, string $semesterId, bool $merdeka = true): array
    {
        if (!$pdIds) {
            return ['ada' => false, 'per_siswa' => []];
        }

        // Mapel pilihan Kurikulum Merdeka memakai kompetensi_id = 4 (K13: 1)
        $kompetensiId = $merdeka ? 4 : 1;

        $rows = DB::table('anggota_rombel as a')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'a.rombongan_belajar_id')
            ->join('pembelajaran as p', 'p.rombongan_belajar_id', '=', 'r.rombongan_belajar_id')
            ->leftJoin('nilai_akhir as n', function ($join) use ($kompetensiId) {
                $join->on('n.pembelajaran_id', '=', 'p.pembelajaran_id')
                    ->on('n.anggota_rombel_id', '=', 'a.anggota_rombel_id')
                    ->where('n.kompetensi_id', '=', $kompetensiId)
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
                'n.nilai',
            ]);

        $perSiswa = [];
        foreach ($rows as $row) {
            $perSiswa[$row->peserta_didik_id][] = [
                'pembelajaran_id' => $row->pembelajaran_id,
                'nama' => $row->nama_mata_pelajaran,
                'nilai' => is_numeric($row->nilai) ? (float) $row->nilai : null,
            ];
        }

        return [
            'ada' => count($perSiswa) > 0,
            'per_siswa' => $perSiswa,
        ];
    }

    /**
     * Saring nilai pada mapel agama agar setiap siswa hanya menampilkan & menghitung
     * nilai dari 1 mapel agama yang sesuai dengan agamanya (aturan sama dengan Cetak Rapor & Transkrip).
     * Dipakai oleh WalasController::unduh_legger() dan MonitoringController::get_legger().
     */
    public static function filterNilaiAgama($pembelajaranList, $siswaList): void
    {
        $agamaPerAnggota = [];
        foreach ($siswaList as $siswa) {
            $arId = $siswa->anggota_rombel?->anggota_rombel_id;
            if ($arId) {
                $agamaPerAnggota[$arId] = $siswa->agama?->nama;
            }
        }

        $relasiList = ['all_nilai_akhir_kurmer', 'all_nilai_akhir_pengetahuan', 'all_nilai_akhir_keterampilan', 'all_nilai_akhir_pk'];

        foreach ($pembelajaranList as $pembelajaran) {
            if (!in_array($pembelajaran->mata_pelajaran_id, mapel_agama())) {
                continue;
            }
            $namaMapelAgama = $pembelajaran->mata_pelajaran?->nama ?? $pembelajaran->nama_mata_pelajaran;

            foreach ($relasiList as $relasi) {
                if (!$pembelajaran->relationLoaded($relasi)) {
                    continue;
                }
                $tersaring = $pembelajaran->{$relasi}->filter(function ($nilai) use ($agamaPerAnggota, $namaMapelAgama) {
                    $agamaSiswa = $agamaPerAnggota[$nilai->anggota_rombel_id] ?? null;
                    if (!$agamaSiswa || !$namaMapelAgama) {
                        return false;
                    }
                    return filter_pembelajaran_agama($agamaSiswa, $namaMapelAgama);
                })->values();
                $pembelajaran->setRelation($relasi, $tersaring);
            }
        }
    }
}
