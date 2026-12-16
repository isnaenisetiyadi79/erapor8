<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Excel 10 Besar (Top N Custom) Siswa Terbaik Sekolah:
 *  - Sheet 1: Peringkat Terbaik (siap cetak pengumuman / piagam)
 *  - Sheet 2: Nilai Belum Lengkap (jika ada siswa yang mapelnya belum terisi semua)
 */
class SepuluhBesarExport implements WithMultipleSheets
{
    public function __construct(
        private readonly array $hasil,
    ) {}

    public function sheets(): array
    {
        $params = [
            'hasil' => $this->hasil,
            'sekolah' => $this->hasil['sekolah'] ?? null,
        ];

        $sheets = [
            new RekapEligibleSheet('Peringkat Terbaik', 'laporan.sepuluh_besar', $params, ['C', 'D']),
        ];

        if (!empty($this->hasil['belum_lengkap'])) {
            $sheets[] = new RekapEligibleSheet('Nilai Belum Lengkap', 'laporan.sepuluh_besar_belum_lengkap', $params, ['C']);
        }

        return $sheets;
    }
}
