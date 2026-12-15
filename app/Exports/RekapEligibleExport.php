<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Excel Rekap Nilai & Siswa Eligible (SNBP) dengan 2 sheet:
 *  1. "Rekap & Eligible": siap cetak untuk rapat pleno / pengumuman (urut peringkat jurusan).
 *  2. "Rincian Nilai Mapel": rincian nilai tiap mata pelajaran × semester terpilih per siswa (bantu input PDSS).
 */
class RekapEligibleExport implements WithMultipleSheets
{
    public function __construct(
        private readonly array $hasil,
        private readonly mixed $sekolah,
    ) {}

    public function sheets(): array
    {
        $params = [
            'hasil' => $this->hasil,
            'sekolah' => $this->sekolah,
        ];

        return [
            new RekapEligibleSheet('Rekap & Eligible', 'laporan.rekap_eligible_peringkat', $params, ['C', 'D']),
            new RekapEligibleSheet('Rincian Nilai Mapel', 'laporan.rekap_eligible_rincian', $params, ['C', 'D']),
        ];
    }
}
