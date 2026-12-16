<?php

namespace App\Http\Controllers;

use App\Exports\RekapEligibleExport;
use App\Models\JurusanSp;
use App\Models\PesertaDidik;
use App\Models\RekapEligibleKeputusan;
use App\Models\RombonganBelajar;
use App\Models\Semester;
use App\Services\RekapEligibleService;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class RekapEligibleController extends Controller
{
    public function __construct(private readonly RekapEligibleService $service) {}

    /** GET /api/rekap-eligible — daftar semester yang memiliki rombel + opsi kolom default. */
    public function index()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        $sekolahId = request()->user()->sekolah_id;

        $semesterIds = RombonganBelajar::where('sekolah_id', $sekolahId)
            ->where('jenis_rombel', 1)
            ->distinct()
            ->pluck('semester_id');

        $semester = Semester::whereIn('semester_id', $semesterIds)
            ->orderByDesc('semester_id')
            ->get(['semester_id', 'nama']);

        return response()->json([
            'semester' => $semester,
            'daftar_kolom' => RekapEligibleService::DAFTAR_SEMESTER,
        ]);
    }

    /** GET /api/rekap-eligible/opsi?semester_id= — daftar tingkat & jurusan yang ada di semester tersebut. */
    public function opsi()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        $sekolahId = request()->user()->sekolah_id;
        $semesterId = (string) request()->semester_id;

        $rombel = RombonganBelajar::where('sekolah_id', $sekolahId)
            ->where('semester_id', $semesterId)
            ->where('jenis_rombel', 1)
            ->whereNotNull('jurusan_sp_id')
            ->get(['tingkat', 'jurusan_sp_id']);

        $tingkat = $rombel->pluck('tingkat')->unique()->sort()->values()->all();

        $jurusanIds = $rombel->pluck('jurusan_sp_id')->unique()->all();
        $jurusanNama = JurusanSp::whereIn('jurusan_sp_id', $jurusanIds)
            ->pluck('nama_jurusan_sp', 'jurusan_sp_id')
            ->all();

        // Kelompokkan jurusan per tingkat agar dropdown jurusan selalu relevan dengan tingkat terpilih
        $jurusanPerTingkat = [];
        foreach ($tingkat as $t) {
            $jIds = $rombel->where('tingkat', $t)->pluck('jurusan_sp_id')->unique()->values();
            $jurusanPerTingkat[$t] = $jIds->map(fn ($id) => [
                'jurusan_sp_id' => $id,
                'nama' => $jurusanNama[$id] ?? '-',
            ])->sortBy('nama')->values()->all();
        }

        return response()->json([
            'tingkat' => $tingkat,
            'jurusan_per_tingkat' => $jurusanPerTingkat,
        ]);
    }

    /** GET /api/rekap-eligible/data — hitung rekap & peringkat siswa eligible per jurusan. */
    public function data()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        $sekolahId = request()->user()->sekolah_id;
        $semesterId = (string) request()->semester_id;
        $tingkat = (int) request()->tingkat;
        $jurusanSpId = (string) request()->jurusan_sp_id;
        $kolom = $this->parseKolom(request()->kolom);
        $persen = (float) request()->input('persen', 40);
        $pembulatan = request()->input('pembulatan', 'atas') === 'bawah' ? 'bawah' : 'atas';
        $wajibLengkap = filter_var(request()->input('wajib_lengkap', false), FILTER_VALIDATE_BOOLEAN);
        $rombelId = request()->filled('rombongan_belajar_id') ? (string) request()->rombongan_belajar_id : null;

        if (!$semesterId || !$tingkat || !$jurusanSpId) {
            return response()->json([
                'color' => 'error',
                'title' => 'Parameter belum lengkap',
                'text' => 'Pilih Tahun Pelajaran, Tingkat, dan Jurusan terlebih dahulu.',
            ], 422);
        }

        $hasil = $this->service->hitung(
            sekolahId: $sekolahId,
            semesterId: $semesterId,
            tingkat: $tingkat,
            jurusanSpId: $jurusanSpId,
            kolomDipilih: $kolom,
            persenKuota: $persen,
            pembulatan: $pembulatan,
            wajibLengkap: $wajibLengkap,
            rombonganBelajarId: $rombelId,
            sertakanDetailMapel: false,
        );

        return response()->json($hasil);
    }

    /** GET /api/rekap-eligible/detail?peserta_didik_id=&kolom= — rincian nilai per mapel & semester untuk 1 siswa. */
    public function detail()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        $sekolahId = request()->user()->sekolah_id;
        $pdId = (string) request()->peserta_didik_id;
        $kolom = $this->service->normalisasiKolom($this->parseKolom(request()->kolom));

        $ada = PesertaDidik::where('sekolah_id', $sekolahId)->where('peserta_didik_id', $pdId)->exists();
        if (!$ada) {
            return response()->json(['color' => 'error', 'title' => 'Gagal!', 'text' => 'Peserta didik tidak ditemukan.'], 404);
        }

        $t = $this->service->transkripService()->untukSiswa([$pdId], $sekolahId)[$pdId] ?? null;
        if (!$t) {
            return response()->json(['color' => 'error', 'title' => 'Gagal!', 'text' => 'Data nilai siswa tidak ditemukan.'], 404);
        }

        // Gabungkan kolom yang dipilih user dengan kolom yang memang sudah ada pada transkrip siswa (agar edit nilai mudah)
        $kolomTerpilihKunci = array_column($kolom, 'kunci');

        return response()->json([
            'siswa' => [
                'peserta_didik_id' => $t['siswa']->peserta_didik_id,
                'nama' => $t['siswa']->nama,
                'no_induk' => $t['siswa']->no_induk,
                'nisn' => $t['siswa']->nisn,
            ],
            'kolom' => $kolom,
            'kolom_kunci' => $kolomTerpilihKunci,
            'mapel' => collect($t['mapel'])->map(fn ($m) => [
                'mata_pelajaran_id' => $m['mata_pelajaran_id'],
                'nama' => $m['nama'],
                'kelompok' => $m['kelompok'],
                'nilai' => $m['nilai'],
                'rapor' => $m['rapor'],
                'manual' => $m['manual'],
            ])->values(),
        ]);
    }

    /** POST /api/rekap-eligible/simpan-nilai — simpan nilai manual (mis. siswa pindahan) ke transkrip_nilai_manual. */
    public function simpan_nilai()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        $data = request()->validate([
            'peserta_didik_id' => ['required', 'string'],
            'nilai' => ['present', 'array'],
            'nilai.*.mata_pelajaran_id' => ['required', 'integer'],
            'nilai.*.kunci' => ['required', 'string', 'regex:/^\d{1,2}-[12]$/'],
            'nilai.*.nilai' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [
            'nilai.*.nilai.numeric' => 'Nilai harus berupa angka.',
            'nilai.*.nilai.min' => 'Nilai paling kecil 0.',
            'nilai.*.nilai.max' => 'Nilai paling besar 100.',
        ]);

        $sekolahId = request()->user()->sekolah_id;
        $ada = PesertaDidik::where('sekolah_id', $sekolahId)->where('peserta_didik_id', $data['peserta_didik_id'])->exists();
        if (!$ada) {
            return response()->json(['color' => 'error', 'title' => 'Gagal!', 'text' => 'Peserta didik tidak ditemukan.'], 404);
        }

        $hasil = $this->service->transkripService()->simpanIsian($sekolahId, $data['peserta_didik_id'], array_map(fn ($i) => [
            'mata_pelajaran_id' => (int) $i['mata_pelajaran_id'],
            'kunci' => $i['kunci'],
            'nilai' => isset($i['nilai']) && $i['nilai'] !== '' ? (float) $i['nilai'] : null,
        ], $data['nilai']));

        return response()->json([
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => "Nilai berhasil disimpan ({$hasil['disimpan']} disimpan/diubah, {$hasil['dihapus']} dikembalikan ke nilai rapor).",
        ]);
    }

    /** POST /api/rekap-eligible/keputusan — simpan keputusan panitia saat terjadi nilai seri di batas kuota. */
    public function simpan_keputusan()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        $data = request()->validate([
            'semester_id' => ['required', 'string', 'max:5'],
            'tingkat' => ['required', 'integer', 'min:7', 'max:13'],
            'jurusan_sp_id' => ['required', 'string'],
            'peserta_didik_id' => ['required', 'string'],
            'status' => ['nullable', 'in:eligible,tidak_eligible'],
        ]);

        $sekolahId = request()->user()->sekolah_id;
        $kunci = [
            'sekolah_id' => $sekolahId,
            'semester_id' => $data['semester_id'],
            'tingkat' => $data['tingkat'],
            'jurusan_sp_id' => $data['jurusan_sp_id'],
            'peserta_didik_id' => $data['peserta_didik_id'],
        ];

        if (empty($data['status'])) {
            RekapEligibleKeputusan::where($kunci)->delete();
            $pesan = 'Keputusan panitia untuk siswa tersebut dikembalikan ke status seri.';
        } else {
            RekapEligibleKeputusan::updateOrCreate($kunci, ['status' => $data['status']]);
            $label = $data['status'] === 'eligible' ? 'Eligible' : 'Tidak Eligible';
            $pesan = "Keputusan panitia disimpan: {$label}.";
        }

        return response()->json([
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => $pesan,
        ]);
    }

    /** GET /downloads/rekap-eligible/{sekolah_id} — unduh Excel 2 sheet (Rekap Peringkat + Rincian Mapel). */
    public function excel(string $sekolah_id)
    {
        $semesterId = (string) request()->semester_id;
        $tingkat = (int) request()->tingkat;
        $jurusanSpId = (string) request()->jurusan_sp_id;
        $kolom = $this->parseKolom(request()->kolom);
        $persen = (float) request()->input('persen', 40);
        $pembulatan = request()->input('pembulatan', 'atas') === 'bawah' ? 'bawah' : 'atas';
        $wajibLengkap = filter_var(request()->input('wajib_lengkap', false), FILTER_VALIDATE_BOOLEAN);
        $rombelId = request()->filled('rombongan_belajar_id') ? (string) request()->rombongan_belajar_id : null;

        abort_unless($semesterId && $tingkat && $jurusanSpId, 422, 'Parameter unduh rekap eligible tidak lengkap.');

        $hasil = $this->service->hitung(
            sekolahId: $sekolah_id,
            semesterId: $semesterId,
            tingkat: $tingkat,
            jurusanSpId: $jurusanSpId,
            kolomDipilih: $kolom,
            persenKuota: $persen,
            pembulatan: $pembulatan,
            wajibLengkap: $wajibLengkap,
            rombonganBelajarId: $rombelId,
            sertakanDetailMapel: true,
        );

        $kop = $this->service->transkripService()->identitasSekolah($sekolah_id);
        $namaJurusan = $hasil['jurusan']['nama'] ?? 'Jurusan';
        $namaRombel = $hasil['filter_rombel_nama'] ? ' - ' . $hasil['filter_rombel_nama'] : '';
        $namaFile = Str::slug("rekap-eligible-kelas-{$tingkat}-{$namaJurusan}{$namaRombel}") . '.xlsx';

        return Excel::download(
            new RekapEligibleExport($hasil, $kop['sekolah']),
            $namaFile
        );
    }

    private function parseKolom($raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && trim($raw) !== '') {
            return array_filter(array_map('trim', explode(',', $raw)));
        }
        return ['10-1', '10-2', '11-1', '11-2', '12-1'];
    }

    private function bukanAdmin()
    {
        $user = request()->user();
        $periode = Semester::where('periode_aktif', 1)->value('nama');
        if (!$user || !$periode || !$user->hasRole(['admin', 'waka'], $periode)) {
            return response()->json([
                'color' => 'error',
                'title' => 'Akses ditolak',
                'text' => 'Fitur Rekap Nilai & Eligible hanya dapat diakses oleh Administrator dan Waka Kurikulum.',
            ], 403);
        }
        return null;
    }
}
