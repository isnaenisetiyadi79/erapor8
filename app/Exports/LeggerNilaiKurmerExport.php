<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use App\Models\PesertaDidik;
use App\Models\Pembelajaran;
use App\Models\RombonganBelajar;
use App\Models\Semester;

class LeggerNilaiKurmerExport implements FromView, ShouldAutoSize, WithEvents
{
    use Exportable;

    protected bool $sempit = false;
    protected int $jumlahMapel = 0;
    protected bool $adaMapelPilihan = false;

    /** Warna baris peringkat 1–3 di Excel (hijau, biru, kuning — dibuat muda agar teks tetap terbaca). */
    const WARNA_PERINGKAT = [
        1 => '#C6EFCE',
        2 => '#BDD7EE',
        3 => '#FFEB9C',
    ];

    public function query(array $data)
    {
        $this->rombongan_belajar = $data['rombongan_belajar'];
        $this->rombongan_belajar_id = $data['rombongan_belajar_id'];
        $this->merdeka = $data['merdeka'];
        $this->sekolah_id = $data['sekolah_id'];
		$this->semester_id = $data['semester_id'];
		$this->urut = $data['urut'] ?? 'nama';
		$this->sempit = (bool) ($data['sempit'] ?? false);

        return $this;
    }
	public function view(): View
    {
        $data_siswa = PesertaDidik::whereHas('anggota_rombel', function($query){
            $query->where('rombongan_belajar_id', $this->rombongan_belajar_id);
        })->with([
            'agama',
            'anggota_rombel' => function($query){
                $query->where('rombongan_belajar_id', $this->rombongan_belajar_id);
                $query->with(['absensi']);
            },
            'anggota_pilihan' => function($query){
                $query->where('semester_id', $this->semester_id);
            }
        ])->orderByRaw('LOWER(nama) ASC')->get();
        // Nilai dimuat sekaligus per mapel reguler rombel ini (mapel pilihan digabung di 1 kolom akhir).
        $relasi_nilai = $this->merdeka ? 'all_nilai_akhir_kurmer' : 'all_nilai_akhir_pengetahuan';
		$all_pembelajaran = Pembelajaran::with(['rombongan_belajar', 'mata_pelajaran', $relasi_nilai])->where(function($query){
            $query->where('rombongan_belajar_id', $this->rombongan_belajar_id);
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            $query->whereNull('induk_pembelajaran_id');
        })->orderBy('kelompok_id', 'asc')->orderBy('no_urut', 'asc')->get();

        $pilihan = \App\Services\LeggerMapelPilihan::untukSiswa(
            $data_siswa->pluck('peserta_didik_id')->all(),
            $this->sekolah_id,
            $this->semester_id,
            (bool) $this->merdeka,
        );

        $this->jumlahMapel = $all_pembelajaran->count();
        $this->adaMapelPilihan = $pilihan['ada'];

        $semester = Semester::find($this->semester_id);
		$params = array(
			'baris' => $this->susunBaris($data_siswa, $all_pembelajaran, $relasi_nilai, $pilihan['per_siswa']),
			'all_pembelajaran'	=> $all_pembelajaran,
            'ada_mapel_pilihan' => $pilihan['ada'],
            'rombongan_belajar' => RombonganBelajar::with(['sekolah'])->find($this->rombongan_belajar_id),
            'merdeka' => $this->merdeka,
            'tahun_ajaran' => $semester->nama,
            'warna_peringkat' => self::WARNA_PERINGKAT,
		);
		return view('laporan.legger_nilai_kurmer', $params);
    }

    /**
     * Satu baris leger per siswa: nilai tiap mapel, mapel pilihan, total, peringkat & gaya warna sel.
     *
     * Peringkat unik (1, 2, 3, ... tanpa dobel) memakai tie-breaker identik dengan LeggerTabel.vue:
     * Total (DESC) → Alpa (ASC) → Izin (ASC) → Sakit (ASC) → Nilai Terendah (DESC) → Nama (ASC).
     * Siswa yang belum punya nilai satu pun tidak diberi peringkat.
     * Urutan baris: nama (bawaan, seperti leger lama) atau peringkat bila diminta (?urut=peringkat).
     */
    private function susunBaris(Collection $data_siswa, Collection $all_pembelajaran, string $relasi_nilai, array $pilihanPerSiswa = []): array
    {
        $peta_nilai = $all_pembelajaran->mapWithKeys(fn ($pembelajaran) => [
            $pembelajaran->pembelajaran_id => $pembelajaran->{$relasi_nilai}->keyBy('anggota_rombel_id'),
        ]);
        $baris = [];
        foreach ($data_siswa as $siswa) {
            $nilai = [];
            $total = 0;
            $nilai_min = NULL;
            $ada_nilai = FALSE;
            foreach ($all_pembelajaran as $pembelajaran) {
                $cocokAgama = true;
                if (in_array($pembelajaran->mata_pelajaran_id, mapel_agama())) {
                    $namaMapelAgama = $pembelajaran->mata_pelajaran?->nama ?? $pembelajaran->nama_mata_pelajaran;
                    $cocokAgama = $siswa->agama && $namaMapelAgama
                        && filter_pembelajaran_agama($siswa->agama->nama, $namaMapelAgama);
                }
                $anggota = ($pembelajaran->rombongan_belajar->jenis_rombel == 1) ? $siswa->anggota_rombel : $siswa->anggota_pilihan;
                $nilai_akhir = ($cocokAgama && $anggota) ? $peta_nilai[$pembelajaran->pembelajaran_id]->get($anggota->anggota_rombel_id) : NULL;
                if ($nilai_akhir && is_numeric($nilai_akhir->nilai)) {
                    $angka = (float) $nilai_akhir->nilai;
                    $total += $angka;
                    $nilai_min = $nilai_min === NULL ? $angka : min($nilai_min, $angka);
                    $ada_nilai = TRUE;
                }
                $nilai[] = $nilai_akhir ? $nilai_akhir->nilai : '-';
            }

            // Mapel Pilihan (Opsi A: 1 kolom di akhir, ikut masuk Total & Peringkat)
            $daftarPilihan = $pilihanPerSiswa[$siswa->peserta_didik_id] ?? [];
            $namaPilihanList = [];
            $nilaiPilihanList = [];
            foreach ($daftarPilihan as $mp) {
                $namaPilihanList[] = $mp['nama'];
                if ($mp['nilai'] !== NULL) {
                    $angka = (float) $mp['nilai'];
                    $total += $angka;
                    $nilai_min = $nilai_min === NULL ? $angka : min($nilai_min, $angka);
                    $ada_nilai = TRUE;
                    $nilaiPilihanList[] = $angka;
                }
            }
            $namaPilihan = count($namaPilihanList) ? implode(', ', $namaPilihanList) : '-';
            $nilaiPilihan = count($nilaiPilihanList) === 1
                ? $nilaiPilihanList[0]
                : (count($nilaiPilihanList) > 1 ? implode(', ', $nilaiPilihanList) : '-');

            $absensi = $siswa->anggota_rombel?->absensi;
            $baris[] = [
                'nama' => $siswa->nama,
                'nisn' => $siswa->nisn,
                'nilai' => $nilai,
                'pilihan_nama' => $namaPilihan,
                'pilihan_nilai' => $nilaiPilihan,
                'total' => $ada_nilai ? round($total, 2) : NULL,
                'nilai_min' => $nilai_min,
                'peringkat' => NULL,
                'gaya' => '',
                'sakit' => $absensi ? $absensi->sakit : '-',
                'izin' => $absensi ? $absensi->izin : '-',
                'alpa' => $absensi ? $absensi->alpa : '-',
                'sakit_num' => ($absensi && is_numeric($absensi->sakit) && $absensi->sakit > 0) ? (int) $absensi->sakit : 0,
                'izin_num' => ($absensi && is_numeric($absensi->izin) && $absensi->izin > 0) ? (int) $absensi->izin : 0,
                'alpa_num' => ($absensi && is_numeric($absensi->alpa) && $absensi->alpa > 0) ? (int) $absensi->alpa : 0,
            ];
        }

        // Peringkat unik (1, 2, 3, ...) tanpa dobel:
        // Total DESC → Alpa ASC → Izin ASC → Sakit ASC → Nilai Terendah DESC → Nama ASC
        $indeks_kandidat = [];
        foreach ($baris as $i => $item) {
            if ($item['total'] !== NULL) {
                $indeks_kandidat[] = $i;
            }
        }
        usort($indeks_kandidat, function ($ia, $ib) use ($baris) {
            $a = $baris[$ia];
            $b = $baris[$ib];
            return ($b['total'] <=> $a['total'])
                ?: ($a['alpa_num'] <=> $b['alpa_num'])
                ?: ($a['izin_num'] <=> $b['izin_num'])
                ?: ($a['sakit_num'] <=> $b['sakit_num'])
                ?: (($b['nilai_min'] ?? -INF) <=> ($a['nilai_min'] ?? -INF))
                ?: strcasecmp((string) $a['nama'], (string) $b['nama']);
        });
        foreach ($indeks_kandidat as $pos => $i) {
            $peringkat = $pos + 1;
            $baris[$i]['peringkat'] = $peringkat;
            $baris[$i]['gaya'] = isset(self::WARNA_PERINGKAT[$peringkat]) ? 'background-color: ' . self::WARNA_PERINGKAT[$peringkat] : '';
        }

        if ($this->urut === 'peringkat') {
            usort($baris, fn ($a, $b) => ($a['peringkat'] ?? PHP_INT_MAX) <=> ($b['peringkat'] ?? PHP_INT_MAX));
        }
        return $baris;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                // Siap cetak: Landscape + Fit to 1 Page Wide
                $pageSetup = $sheet->getPageSetup();
                $pageSetup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
                $pageSetup->setFitToPage(true);
                $pageSetup->setFitToWidth(1);
                $pageSetup->setFitToHeight(0);

                // Jika toggle "Sempitkan Kolom" ON: putar header kolom mapel 90° (rotate up) & sempitkan kolom nilai
                if ($this->sempit && $this->jumlahMapel > 0) {
                    // Header tabel di legger_nilai_kurmer.blade.php berada pada baris ke-6
                    // Kolom A=No (1), B=NAMA (2), C=NISN (3), D..=Mapel (4 .. 3 + jumlahMapel)
                    $barisHeader = 6;
                    $kolomPutar = range(4, 3 + $this->jumlahMapel);

                    // Jika ada Mapel Pilihan: kolom (3 + jumlahMapel + 1) = MAPEL PILIHAN (horizontal),
                    // kolom (3 + jumlahMapel + 2) = NILAI PILIHAN (ikut sempit & rotate up)
                    if ($this->adaMapelPilihan) {
                        $kolomPutar[] = 3 + $this->jumlahMapel + 2;
                    }

                    $sheet->getRowDimension($barisHeader)->setRowHeight(120);

                    foreach ($kolomPutar as $idx) {
                        $huruf = Coordinate::stringFromColumnIndex($idx);
                        $sheet->getStyle("{$huruf}{$barisHeader}")->getAlignment()
                            ->setTextRotation(90)
                            ->setWrapText(true)
                            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                            ->setVertical(Alignment::VERTICAL_BOTTOM);
                        $sheet->getColumnDimension($huruf)->setAutoSize(false);
                        $sheet->getColumnDimension($huruf)->setWidth(6);
                    }
                }
            },
        ];
    }
}
