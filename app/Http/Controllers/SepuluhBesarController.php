<?php

namespace App\Http\Controllers;

use App\Exports\SepuluhBesarExport;
use App\Models\JurusanSp;
use App\Models\RombonganBelajar;
use App\Models\Semester;
use App\Services\SepuluhBesarService;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PDF;

class SepuluhBesarController extends Controller
{
    public function __construct(private readonly SepuluhBesarService $service) {}

    /** GET /api/sepuluh-besar — daftar tingkat & jurusan yang tersedia pada semester terpilih. */
    public function index()
    {
        if ($tolak = $this->bukanAdminAtauWaka()) {
            return $tolak;
        }
        $sekolahId = request()->user()->sekolah_id;
        $semesterId = (string) request()->input('semester_id', Semester::where('periode_aktif', 1)->value('semester_id'));

        $rombel = RombonganBelajar::where('sekolah_id', $sekolahId)
            ->where('semester_id', $semesterId)
            ->where('jenis_rombel', 1)
            ->get(['tingkat', 'jurusan_sp_id']);

        $tingkat = $rombel->pluck('tingkat')->unique()->sort()->values()->all();
        $jurusanIds = $rombel->pluck('jurusan_sp_id')->filter()->unique()->all();
        $jurusan = JurusanSp::whereIn('jurusan_sp_id', $jurusanIds)
            ->orderBy('nama_jurusan_sp')
            ->get(['jurusan_sp_id', 'nama_jurusan_sp as nama']);

        return response()->json([
            'tingkat' => $tingkat,
            'jurusan' => $jurusan,
        ]);
    }

    /** GET /api/sepuluh-besar/data — hitung peringkat siswa terbaik pada semester aktif. */
    public function data()
    {
        if ($tolak = $this->bukanAdminAtauWaka()) {
            return $tolak;
        }
        $sekolahId = request()->user()->sekolah_id;
        $hasil = $this->hitungDariRequest($sekolahId);
        // Jangan kirim objek eloquent sekolah penuh di JSON (cukup info dasar)
        unset($hasil['sekolah']);
        return response()->json($hasil);
    }

    /** GET /downloads/sepuluh-besar/{sekolah_id} — unduh Excel (.xlsx). */
    public function excel(string $sekolah_id)
    {
        $hasil = $this->hitungDariRequest($sekolah_id);
        $top = $hasil['pengaturan']['jumlah_top'];
        $smt = $hasil['semester']['nama'] ?? $hasil['semester']['semester_id'] ?? 'semester';
        $namaFile = Str::slug("peringkat-{$top}-besar-{$smt}") . '.xlsx';

        return Excel::download(new SepuluhBesarExport($hasil), $namaFile);
    }

    /** GET /cetak/sepuluh-besar/{sekolah_id} — cetak PDF siap pengumuman/piagam. */
    public function pdf(string $sekolah_id)
    {
        $hasil = $this->hitungDariRequest($sekolah_id);
        $top = $hasil['pengaturan']['jumlah_top'];
        $tanggal = Carbon::now()->translatedFormat('d F Y');

        $params = [
            'hasil' => $hasil,
            'sekolah' => $hasil['sekolah'],
            'tanggal' => $tanggal,
        ];

        $pdf = PDF::loadView('cetak.sepuluh_besar', $params, [], [
            'format' => 'A4',
            'orientation' => 'L',
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_top' => 12,
            'margin_bottom' => 12,
            'margin_header' => 5,
            'margin_footer' => 5,
        ]);
        $pdf->getMpdf()->defaultfooterfontsize = 7;
        $pdf->getMpdf()->defaultfooterline = 0;
        $judul = "Peringkat {$top} Besar - " . ($hasil['semester']['nama'] ?? '');
        $pdf->getMpdf()->SetFooter($judul . '|{PAGENO}|Dicetak dari ' . config('app.name') . ' v.' . get_setting('app_version'));

        return $pdf->stream(Str::slug($judul) . '.pdf');
    }

    private function hitungDariRequest(string $sekolahId): array
    {
        $semesterId = (string) request()->input('semester_id', Semester::where('periode_aktif', 1)->value('semester_id'));
        $mode = request()->input('mode', 'semua') === 'wakil' ? 'wakil' : 'semua';
        $wakil = (int) request()->input('wakil_per_rombel', 3);
        $jumlahTop = (int) request()->input('jumlah_top', 10);
        $tingkat = request()->filled('tingkat') ? (int) request()->input('tingkat') : null;
        $jurusanSpId = request()->filled('jurusan_sp_id') ? (string) request()->input('jurusan_sp_id') : null;
        $wajibLengkap = filter_var(request()->input('wajib_lengkap', true), FILTER_VALIDATE_BOOLEAN);

        return $this->service->hitung(
            sekolahId: $sekolahId,
            semesterId: $semesterId,
            mode: $mode,
            wakilPerRombel: $wakil,
            jumlahTop: $jumlahTop,
            tingkat: $tingkat,
            jurusanSpId: $jurusanSpId,
            wajibLengkap: $wajibLengkap,
        );
    }

    private function bukanAdminAtauWaka()
    {
        $user = request()->user();
        $periode = Semester::where('periode_aktif', 1)->value('nama');
        if (!$user || !$periode || !$user->hasRole(['admin', 'waka'], $periode)) {
            return response()->json([
                'color' => 'error',
                'title' => 'Akses ditolak',
                'text' => 'Fitur 10 Besar hanya dapat diakses oleh Administrator dan Waka Kurikulum.',
            ], 403);
        }
        return null;
    }
}
