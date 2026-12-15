<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\Sekolah;
use App\Models\StatusPenilaian;
use App\Models\TujuanPembelajaran;
use App\Models\RombonganBelajar;
use App\Models\Pembelajaran;
use App\Models\AnggotaRombel;
use App\Models\DeskripsiMataPelajaran;
use App\Models\Absensi;
use App\Models\NilaiAkhir;
use App\Models\PesertaDidik;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        if($user->hasRole(['admin', 'tu'], request()->periode_aktif)){
            $data = $this->dashboard_admin();
        } elseif($user->hasRole('guru', request()->periode_aktif)){
            $data = $this->dashboard_guru();
        } elseif($user->hasRole('siswa', request()->periode_aktif)){
            $data = $this->dashboard_siswa();
        } else {
            $data = $this->dashboard_user();
        }
        return response()->json($data);
    }
    public function status_penilaian(){
      $insert = 0;
      if(request()->has('rombongan_belajar_id')){
         $rombel = RombonganBelajar::find(request()->rombongan_belajar_id);
         $rombel->kunci_nilai = (request()->status) ? 0 : 1;
         $insert = $rombel->save();
      } else {
         $insert = StatusPenilaian::updateOrCreate(
            [
               'sekolah_id' => request()->sekolah_id,
               'semester_id' => request()->semester_id,
            ],
            ['status' => (request()->status) ? 1 : 0]
         );
      }
      if($insert){
         $data = [
             'color' => 'success',
             'title' => 'Berhasil',
             'text' => 'Status Penilaian berhasil di simpan',
             'status' => (request()->status) ? 0 : 1,
         ];
     } else {
         $data = [
             'color' => 'error',
             'title' => 'Gagal',
             'text' => 'Status Penilaian gagal disimpan. Silahkan coba beberapa saat lagi!',
             'status' => (request()->status) ? 0 : 1,
         ];
     }
     return response()->json($data);
   }
    private function dashboard_admin(){
        $sekolah = Sekolah::with(['kepala_sekolah' => function($query){
            $query->where('semester_id', request()->semester_id);
        }])->withCount([
            'ptk' => function($query){
                $query->where('is_dapodik', 1);
                $query->whereDoesntHave('ptk_keluar', function($query){
                $query->where('semester_id', request()->semester_id);
            });
            },
            'pd_aktif' => function($query){
                $query->where('semester_id', request()->semester_id);
                $query->whereHas('rombongan_belajar', function($query){
                    $query->where('jenis_rombel', 1);
                });
            },
            'nilai_akhir' => function($query){
                $query->whereHas('pembelajaran', function($query){
                    $query->where('sekolah_id', request()->sekolah_id);
                    $query->where('semester_id', request()->semester_id);
                });
            },
            'cp' => function($query){
                $query->whereHas('pembelajaran', function($query){
                    $query->where('sekolah_id', request()->sekolah_id);
                    $query->where('semester_id', request()->semester_id);
                });
            },
            'nilai_projek' => function($query){
                $query->whereHas('anggota_rombel', function($query){
                    $query->where('sekolah_id', request()->sekolah_id);
                    $query->where('semester_id', request()->semester_id);
                });
                $query->whereNotNull('rencana_budaya_kerja_id');
            }
        ])->find(request()->sekolah_id);
        $status_penilaian = StatusPenilaian::firstOrCreate(
            [
                'sekolah_id' => request()->sekolah_id,
                'semester_id' => request()->semester_id,
            ],
            ['status' => 1]
        );
         $tp = TujuanPembelajaran::where(function($query){
            $query->whereHas('cp', function($query){
               $query->whereHas('pembelajaran', function($query){
                  $query->where('sekolah_id', request()->sekolah_id);
                  $query->where('semester_id', request()->semester_id);
               });
            });
            $query->orWhereHas('kd', function($query){
                  $query->whereHas('pembelajaran', function($query){
                  $query->where('sekolah_id', request()->sekolah_id);
                  $query->where('semester_id', request()->semester_id);
               });
            });
         })->count();
         $data = [
            'sekolah' => $sekolah,
            'rekap' => [
                [
                'data' => 'PTK',
                'jml' => $sekolah->ptk_count,
                'icon' => 'user-graduate',
                'variant' => 'info',
                'html' => '',
                ],
                [
                'data' => 'Peserta Didik',
                'jml' => $sekolah->pd_aktif_count,
                'icon' => 'children',
                'variant' => 'warning',
                'html' => '',
                ],
                [
                'data' => 'CP',
                'jml' => $sekolah->cp_count,
                'icon' => 'list-check',
                'variant' => 'success',
                'html' => 'Jumlah Mata Pelajaran yang telah di input Deskripsi Capaian Pembelajaran',
                ],
                [
                'data' => 'TP',
                'jml' => $tp,
                  'icon' => 'spell-check',
                  'variant' => 'error',
                  'html' => 'Jumlah Tujuan Pembelajaran yang telah di input oleh PTKa',
                ],
                [
                'data' => 'Nilai Akhir',
                'jml' => $sekolah->nilai_akhir_count,
                'icon' => 'list-check',
                'variant' => 'primary',
                'html' => 'Jumlah Nilai Akhir yang siap dicetak',
                ],
                [
                'data' => 'Nilai Projek',
                'jml' => $sekolah->nilai_projek_count,
                'icon' => 'list-check',
                'variant' => 'error',
                'html' => 'Jumlah Peserta Didik yang telah dinilai P5',
                ],
            ],
            'app' => [
                'app_name' => config('app.name'),
                'app_version' => get_setting('app_version'),
                'db_version' => get_setting('db_version'),
                'status_penilaian' => ($status_penilaian->status) ? TRUE: FALSE
            ],
            'text_wa' => urlencode('Mohon bantuan terkait e-Rapor SMK'."\n".'NPSN:'.$sekolah->npsn),
            'helpdesk' => [
                [
                'nama' => 'Wahyudin',
                'hp' => '628156441864',
                'instansi' => 'SMKN 1 Tangerang',
                ],
                [
                'nama' => 'Ahmad Aripin',
                'hp' => '6281229997730',
                'instansi' => 'SMK Ariya Metta Tangerang'
                ],
                [
                'nama' => 'Ikhsan Wijaya',
                'hp' => '6282174508706',
                'instansi' => 'SMKN 1 Lubuk Sikaping',
                ],
                [
                'nama' => 'Adhi Prasetya',
                'hp' => '6285643935009',
                'instansi' => 'SMK Muhammadiyah 1 Temon',
                ],
                [
                'nama' => 'Bambang Hermanto',
                'hp' => '6281356723484',
                'instansi' => 'SMK Budi Luhur Sintang',
                ],
                [
                'nama' => 'Djoko Poernomo',
                'hp' => '628119890509',
                'instansi' => 'SMKN 51 Jakarta',
                ],
                [
                'nama' => 'Muhamad Nazmudin',
                'hp' => '6285651414221',
                'instansi' => 'SMK Negeri 1 Cilimus',
                ],
                [
                'nama' => 'Didik Harianto',
                'hp' => '6285258636767',
                'instansi' => 'SMKN 1 Kraksaan'
                ],
                [
                'nama' => 'Iwan Sutisna',
                'hp' => '6285258636767',
                'instansi' => 'SMKN 1 Lemahabang'
                ],
            ],
        ];
        return $data;
    }
    private function kondisi(){
      return function($query){
         $query->withCount([
            'anggota_rombel',
            'pd_pkl',
            'pd_pkl as pd_pkl_dinilai' => function($query){
               $query->has('nilai_pkl');
            }
          ]);
          $query->orderBy('mata_pelajaran_id');
          $query->where('semester_id', request()->semester_id);
          $query->where('sekolah_id', request()->sekolah_id);
          $query->where('guru_id', request()->guru_id);
          $query->whereNotNull('kelompok_id');
          $query->whereNotNull('no_urut');
          $query->orWhere('guru_pengajar_id', request()->guru_id);
          $query->where('semester_id', request()->semester_id);
          $query->where('sekolah_id', request()->sekolah_id);
          $query->whereNotNull('kelompok_id');
          $query->whereNotNull('no_urut');
      };
    }
    private function dashboard_guru(){
        $data_rombel = RombonganBelajar::withCount('anggota_rombel')->withWhereHas('pembelajaran', $this->kondisi())->with(['wali_kelas' => function($query){
         $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
      }])->orderBy('tingkat')->get();
      $result = [];
      $no = 1;
      foreach($data_rombel as $rombel){
         foreach($rombel->pembelajaran as $pembelajaran){
            $result[] = [
               'no' => $no++,
               'pembelajaran_id' => $pembelajaran->pembelajaran_id,
               'rombongan_belajar_id' => $pembelajaran->rombongan_belajar_id,
               'mata_pelajaran_id' => $pembelajaran->mata_pelajaran_id,
               'induk_pembelajaran_id' => $pembelajaran->induk_pembelajaran_id,
               'nama_mata_pelajaran' => $pembelajaran->nama_mata_pelajaran,
               'rombel' => $rombel->nama,
               'wali_kelas' => ($rombel->wali_kelas) ? $rombel->wali_kelas->nama_lengkap : '-',
               'pd' => $pembelajaran->anggota_rombel_count,
               'pd_dinilai' => $this->anggota_dinilai($pembelajaran->pembelajaran_id, $pembelajaran->rombongan_belajar_id),
               'kkm' => $pembelajaran->kkm,
               'kelompok_id' => $pembelajaran->kelompok_id,
               'semester_id' => $pembelajaran->semester_id,
               'pd_pkl_count' => $pembelajaran->pd_pkl_count,
               'pd_pkl_dinilai' => $pembelajaran->pd_pkl_dinilai,
            ];
         }
      }
      return ['pembelajaran' => $result];
    }
    private function dashboard_siswa(){
        $user = auth()->user();
        $peserta_didik_id = $user->peserta_didik_id;
        $sekolah_id = request()->sekolah_id ?: $user->sekolah_id;
        $semester_id = request()->semester_id;

        if (!$peserta_didik_id) {
            return [
                'pd' => null,
                'rombel' => null,
                'pembelajaran' => [],
                'ringkasan' => [
                    'total_mapel' => 0,
                    'dinilai' => 0,
                    'rata_rata' => null,
                ],
                'kehadiran' => [
                    'sakit' => 0,
                    'izin' => 0,
                    'alpa' => 0,
                ],
                'ekskul' => [],
                'prakerin' => [],
                'kokurikuler' => null,
                'catatan_walas' => null,
                'cetak' => null,
            ];
        }

        $pd = PesertaDidik::with([
            'agama',
            'kelas' => function($query) use ($semester_id){
                $query->where('rombongan_belajar.semester_id', $semester_id);
                $query->where('jenis_rombel', 1);
                $query->with(['kurikulum', 'wali_kelas', 'jurusan_sp', 'semester']);
            },
            'anggota_rombel' => function($query) use ($semester_id){
                $query->where('semester_id', $semester_id);
                $query->whereHas('rombongan_belajar', function($q){
                    $q->where('jenis_rombel', 1);
                });
            },
            'ekskul' => function($query) use ($semester_id){
                $query->where('semester_id', $semester_id);
                $query->with([
                    'rombongan_belajar' => function($q){
                        $q->select('rombongan_belajar_id', 'nama');
                    },
                    'single_nilai_ekstrakurikuler',
                ]);
            },
            'kehadiran' => function($query) use ($semester_id){
                $query->where('semester_id', $semester_id);
            },
            'kokurikuler' => function($query) use ($semester_id){
                $query->where('semester_id', $semester_id);
            },
            'catatan_walas' => function($query) use ($semester_id){
                $query->where('semester_id', $semester_id);
            },
            'prakerin' => function($query) use ($semester_id){
                $query->where('semester_id', $semester_id);
            },
        ])->find($peserta_didik_id);

        if (!$pd) {
            return [
                'pd' => null,
                'rombel' => null,
                'pembelajaran' => [],
                'ringkasan' => [
                    'total_mapel' => 0,
                    'dinilai' => 0,
                    'rata_rata' => null,
                ],
                'kehadiran' => [
                    'sakit' => 0,
                    'izin' => 0,
                    'alpa' => 0,
                ],
                'ekskul' => [],
                'prakerin' => [],
                'kokurikuler' => null,
                'catatan_walas' => null,
                'cetak' => null,
            ];
        }

        $set_pembelajaran = Pembelajaran::where(function($query) use ($sekolah_id, $semester_id, $peserta_didik_id){
            $query->whereNull('induk_pembelajaran_id');
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            $query->whereHas('rombongan_belajar', function($q) use ($sekolah_id, $semester_id, $peserta_didik_id){
                $q->where('sekolah_id', $sekolah_id);
                $q->where('semester_id', $semester_id);
                $q->whereHas('anggota_rombel', function($ar) use ($peserta_didik_id){
                    $ar->where('peserta_didik_id', $peserta_didik_id);
                });
                $q->whereIn('jenis_rombel', [1, 16]);
            });
        })->with([
            'kelompok',
            'mata_pelajaran',
            'guru' => function($query){
                $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
            },
            'pengajar' => function($query){
                $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
            },
            'rombongan_belajar' => function($query){
                $query->select('rombongan_belajar_id', 'nama', 'jenis_rombel');
            },
            'nilai_akhir_kurmer' => function($query) use ($peserta_didik_id){
                $query->whereHas('anggota_rombel', function($q) use ($peserta_didik_id){
                    $q->where('peserta_didik_id', $peserta_didik_id);
                });
            },
            'nilai_akhir_pengetahuan' => function($query) use ($peserta_didik_id){
                $query->whereHas('anggota_rombel', function($q) use ($peserta_didik_id){
                    $q->where('peserta_didik_id', $peserta_didik_id);
                });
            },
            'nilai_akhir_keterampilan' => function($query) use ($peserta_didik_id){
                $query->whereHas('anggota_rombel', function($q) use ($peserta_didik_id){
                    $q->where('peserta_didik_id', $peserta_didik_id);
                });
            },
            'single_deskripsi_mata_pelajaran' => function($query) use ($peserta_didik_id){
                $query->whereHas('anggota_rombel', function($q) use ($peserta_didik_id){
                    $q->where('peserta_didik_id', $peserta_didik_id);
                });
                $query->where('asal', 0);
            },
        ])->orderBy('kelompok_id')->orderBy('no_urut')->get();

        $merdeka = $pd->kelas?->kurikulum ? merdeka($pd->kelas->kurikulum->nama_kurikulum) : true;
        $daftar_nilai = [];
        $nilai_terisi = [];
        $no = 1;

        foreach ($set_pembelajaran as $item) {
            if (in_array($item->mata_pelajaran_id, mapel_agama())) {
                if (!$pd->agama || !$item->mata_pelajaran || !filter_pembelajaran_agama($pd->agama->nama, $item->mata_pelajaran->nama)) {
                    continue;
                }
            }

            if ($merdeka) {
                $nilai_akhir = $item->nilai_akhir_kurmer ? (int) round($item->nilai_akhir_kurmer->nilai) : null;
            } else {
                $nilai_akhir = $item->nilai_akhir_pengetahuan ? (int) round($item->nilai_akhir_pengetahuan->nilai) : null;
            }
            $nilai_keterampilan = !$merdeka && $item->nilai_akhir_keterampilan
                ? (int) round($item->nilai_akhir_keterampilan->nilai)
                : null;

            if (!is_null($nilai_akhir)) {
                $nilai_terisi[] = $nilai_akhir;
            }

            $daftar_nilai[] = [
                'no' => $no++,
                'pembelajaran_id' => $item->pembelajaran_id,
                'kelompok' => $item->kelompok?->nama_kelompok ?? 'Mata Pelajaran',
                'nama_mata_pelajaran' => $item->nama_mata_pelajaran,
                'is_pilihan' => $item->rombongan_belajar?->jenis_rombel == 16,
                'guru' => $item->pengajar?->nama_lengkap ?? $item->guru?->nama_lengkap ?? '-',
                'nilai_akhir' => $nilai_akhir,
                'nilai_keterampilan' => $nilai_keterampilan,
                'deskripsi_pengetahuan' => $item->single_deskripsi_mata_pelajaran?->deskripsi_pengetahuan,
                'deskripsi_keterampilan' => $item->single_deskripsi_mata_pelajaran?->deskripsi_keterampilan,
            ];
        }

        $ekskul = [];
        foreach ($pd->ekskul as $item) {
            $ekskul[] = [
                'nama' => $item->rombongan_belajar?->nama ?? '-',
                'predikat' => $item->single_nilai_ekstrakurikuler?->nilai_ekstrakurikuler ?? null,
                'deskripsi' => $item->single_nilai_ekstrakurikuler?->deskripsi_ekskul ?? '-',
            ];
        }

        $prakerin = [];
        foreach ($pd->prakerin as $item) {
            $prakerin[] = [
                'mitra' => $item->mitra_prakerin ?? '-',
                'lokasi' => $item->lokasi_prakerin ?? '-',
                'lama' => $item->lama_prakerin ?? '-',
                'keterangan' => $item->keterangan_prakerin ?? '-',
            ];
        }

        return [
            'pd' => [
                'peserta_didik_id' => $pd->peserta_didik_id,
                'nama' => $pd->nama,
                'no_induk' => $pd->no_induk,
                'nisn' => $pd->nisn,
                'photo' => $pd->photo,
                'agama' => $pd->agama?->nama ?? '-',
            ],
            'rombel' => $pd->kelas ? [
                'rombongan_belajar_id' => $pd->kelas->rombongan_belajar_id,
                'anggota_rombel_id' => $pd->anggota_rombel?->anggota_rombel_id,
                'nama' => $pd->kelas->nama,
                'tingkat' => $pd->kelas->tingkat,
                'fase' => $pd->kelas->tingkat == 10 ? 'E' : 'F',
                'kurikulum' => $pd->kelas->kurikulum?->nama_kurikulum ?? '-',
                'wali_kelas' => $pd->kelas->wali_kelas?->nama_lengkap ?? '-',
                'jurusan' => $pd->kelas->jurusan_sp?->nama_jurusan_sp ?? '-',
            ] : null,
            'merdeka' => $merdeka,
            'pembelajaran' => $daftar_nilai,
            'ringkasan' => [
                'total_mapel' => count($daftar_nilai),
                'dinilai' => count($nilai_terisi),
                'rata_rata' => count($nilai_terisi) ? round(array_sum($nilai_terisi) / count($nilai_terisi), 2) : null,
            ],
            'kehadiran' => [
                'sakit' => (int) ($pd->kehadiran?->sakit ?? 0),
                'izin' => (int) ($pd->kehadiran?->izin ?? 0),
                'alpa' => (int) ($pd->kehadiran?->alpa ?? 0),
            ],
            'ekskul' => $ekskul,
            'prakerin' => $prakerin,
            'kokurikuler' => $pd->kokurikuler?->uraian_deskripsi,
            'catatan_walas' => $pd->catatan_walas?->uraian_deskripsi,
            'cetak' => $pd->kelas ? [
                'peserta_didik_id' => $pd->peserta_didik_id,
                'anggota_rombel_id' => $pd->anggota_rombel?->anggota_rombel_id,
                'sekolah_id' => $sekolah_id,
                'semester_id' => $semester_id,
                'merdeka' => $merdeka,
                'is_ppa' => is_ppa($semester_id),
                'is_new_ppa' => is_new_ppa($semester_id),
                'rapor_pts' => (bool) config('erapor.rapor_pts'),
            ] : null,
        ];
    }
    private function dashboard_user(){
        return [];
    }
   public function wali_matpil(){
      $rombel = RombonganBelajar::withCount('anggota_rombel')->where(function($query){
         $query->where('jenis_rombel', 16);
         $query->where('guru_id', request()->guru_id);
         $query->where('semester_id', request()->semester_id);
         $query->where('sekolah_id', request()->sekolah_id);
      })->first();
      $result = [];
      if($rombel){
         $pembelajaran = Pembelajaran::where(function($query) use ($rombel){
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            $query->where('rombongan_belajar_id', $rombel->rombongan_belajar_id);
            /*$query->whereHas('rombongan_belajar', function($query){
               $query->where('jenis_rombel', 1);
               $query->where('guru_id', request()->guru_id);
               $query->where('semester_id', request()->semester_id);
               $query->where('sekolah_id', request()->sekolah_id);
            });*/
         })->with([
            'guru' => function($query){
               $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
               }, 
            'pengajar' => function($query){
               $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
            },
         ])->withCount([
            'pd_pkl',
            'pd_pkl as pd_pkl_dinilai' => function($query){
               $query->has('nilai_pkl');
            }
          ])->orderBy('mata_pelajaran_id')->get();
         $no = 1;
         $result = [];
         foreach($pembelajaran as $item){
            $result[] = [
               'no' => $no++,
               'pembelajaran_id' => $item->pembelajaran_id,
               'mata_pelajaran_id' => $item->mata_pelajaran_id,
               'induk_pembelajaran_id' => $item->induk_pembelajaran_id,
               'rombongan_belajar_id' => $item->rombongan_belajar_id,
               'nama_mata_pelajaran' => $item->nama_mata_pelajaran,
               'guru' => ($item->pengajar) ? $item->pengajar->nama_lengkap : $item->guru->nama_lengkap,
               'pd' => $rombel->anggota_rombel_count,
               'pd_dinilai' => $this->anggota_dinilai($item->pembelajaran_id, $item->rombongan_belajar_id),
               'kkm' => $item->kkm,
               'kelompok_id' => $item->kelompok_id,
               'semester_id' => $item->semester_id,
               'pd_pkl_count' => $item->pd_pkl_count,
               'pd_pkl_dinilai' => $item->pd_pkl_dinilai,
            ];
         }
         return response()->json([
         'pembelajaran' => $result, 
         'rombel' => $rombel,
      ]);
      }
   }
   public function wali(){
      $rombel = RombonganBelajar::withCount('anggota_rombel')->where(function($query){
         $query->where('jenis_rombel', 1);
         $query->where('guru_id', request()->guru_id);
         $query->where('semester_id', request()->semester_id);
         $query->where('sekolah_id', request()->sekolah_id);
      })->first();
      $result = [];
      $result_pilihan = [];
      $rombel_pilihan = '';
      if($rombel){
         //$rombel = $rombel->nama;
         $pembelajaran = Pembelajaran::where(function($query){
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            $query->whereHas('rombongan_belajar', function($query){
               $query->where('jenis_rombel', 1);
               $query->where('guru_id', request()->guru_id);
               $query->where('semester_id', request()->semester_id);
               $query->where('sekolah_id', request()->sekolah_id);
            });
         })->with([
            'guru' => function($query){
               $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
               }, 
            'pengajar' => function($query){
               $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
            },
         ])->withCount([
            'pd_pkl',
            'pd_pkl as pd_pkl_dinilai' => function($query){
               $query->has('nilai_pkl');
            }
          ])->orderBy('mata_pelajaran_id')->get();
         $no = 1;
         $result = [];
         foreach($pembelajaran as $item){
            $result[] = [
               'no' => $no++,
               'pembelajaran_id' => $item->pembelajaran_id,
               'mata_pelajaran_id' => $item->mata_pelajaran_id,
               'induk_pembelajaran_id' => $item->induk_pembelajaran_id,
               'rombongan_belajar_id' => $item->rombongan_belajar_id,
               'nama_mata_pelajaran' => $item->nama_mata_pelajaran,
               'guru' => ($item->pengajar) ? $item->pengajar->nama_lengkap : $item->guru->nama_lengkap,
               'pd' => $rombel->anggota_rombel_count,
               'pd_dinilai' => $this->anggota_dinilai($item->pembelajaran_id, $item->rombongan_belajar_id),
               'kkm' => $item->kkm,
               'kelompok_id' => $item->kelompok_id,
               'semester_id' => $item->semester_id,
               'pd_pkl_count' => $item->pd_pkl_count,
               'pd_pkl_dinilai' => $item->pd_pkl_dinilai,
            ];
         }
         /*$pembelajaran_pilihan = Pembelajaran::where(function($query){
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            $query->whereHas('rombongan_belajar', function($query){
               $query->where('jenis_rombel', 16);
               $query->where('guru_id', request()->guru_id);
               $query->where('semester_id', request()->semester_id);
               $query->where('sekolah_id', request()->sekolah_id);
            });
         })->with([
            'guru' => function($query){
               $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
               }, 
            'pengajar' => function($query){
               $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
            },
            'rombongan_belajar' => function($query){
               $query->select('rombongan_belajar_id', 'nama');
            },
         ])->withCount(['anggota_rombel'])->orderBy('mata_pelajaran_id')->get();
         $no = 1;
         $result_pilihan = [];
         $rombel_pilihan = '';
         foreach($pembelajaran_pilihan as $item_pilihan){
            $result_pilihan[] = [
               'no' => $no++,
               'pembelajaran_id' => $item_pilihan->pembelajaran_id,
               'mata_pelajaran_id' => $item_pilihan->mata_pelajaran_id,
               'induk_pembelajaran_id' => $item_pilihan->induk_pembelajaran_id,
               'rombongan_belajar_id' => $item_pilihan->rombongan_belajar_id,
               'nama_mata_pelajaran' => $item_pilihan->nama_mata_pelajaran,
               'guru' => ($item_pilihan->pengajar) ? $item_pilihan->pengajar->nama_lengkap : $item_pilihan->guru->nama_lengkap,
               'rombel' => $item_pilihan->rombongan_belajar->nama,
               'wali_kelas' => ($item_pilihan->rombongan_belajar->wali_kelas) ? $item_pilihan->rombongan_belajar->wali_kelas->nama_lengkap : '-',
               'pd' => $item_pilihan->anggota_rombel_count,
               'pd_dinilai' => $this->anggota_dinilai($item_pilihan->pembelajaran_id, $item_pilihan->rombongan_belajar_id),
               'kkm' => $item_pilihan->kkm,
               'kelompok_id' => $item_pilihan->kelompok_id,
               'semester_id' => $item_pilihan->semester_id,
            ];
            $rombel_pilihan = $item_pilihan->rombongan_belajar;
         }*/
      }
      return response()->json([
         'pembelajaran' => $result, 
         'rombel' => $rombel,
         //'pembelajaran_pilihan' => $result_pilihan,
         //'rombel_pilihan' => $rombel_pilihan,
      ]);
   }
   public function anggota_dinilai($pembelajaran_id, $rombongan_belajar_id){
      $data = AnggotaRombel::whereHas('nilai_akhir', function($query) use ($pembelajaran_id, $rombongan_belajar_id){
         $query->where('rombongan_belajar_id', $rombongan_belajar_id);
         $query->where('pembelajaran_id', $pembelajaran_id);
      })->count();
      return $data;
   }
    public function detil_penilaian(){
        $pembelajaran = Pembelajaran::with([
            'induk' => function($query){
                $query->whereNotNull('kelompok_id');
                $query->whereNotNull('no_urut');
            }, 
            'rombongan_belajar' => function($query){
                $query->with([
                    'kurikulum',
                    'pd' => function($query){
                    $query->orderBy('nama');
                    $query->with([
                        'nilai_akhir_kurmer' => function($query){
                            $query->where('pembelajaran_id', request()->pembelajaran_id);
                            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                        },
                        'nilai_akhir_pengetahuan' => function($query){
                            $query->where('pembelajaran_id', request()->pembelajaran_id);
                            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                        },
                        'nilai_akhir_keterampilan' => function($query){
                            $query->where('pembelajaran_id', request()->pembelajaran_id);
                            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                        },
                        'deskripsi_mapel' => function($query){
                            $query->where('pembelajaran_id', request()->pembelajaran_id);
                            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                            $query->where('asal', 0);
                        },
                        'agama',
                    ]);
                },
                ]);
            },
            'pd_pkl' => function($query){
                $query->with([
                'pd' => function($query){
                    $query->with([
                        'nilai_akhir_kurmer' => function($query){
                            $query->where('pembelajaran_id', request()->pembelajaran_id);
                        },
                        'deskripsi_mapel' => function($query){
                            $query->where('pembelajaran_id', request()->pembelajaran_id);
                        },
                        'agama',
                    ]);
                },
                ]);
            }
        ])->withCount('tema')->find(request()->pembelajaran_id);
        $data_siswa = [];
        if($pembelajaran->mata_pelajaran_id == 800001000){
            foreach($pembelajaran->pd_pkl as $pd){
                $data_siswa[] = $pd->pd;
            }
            $data_siswa = collect($data_siswa);
            $data_siswa = $data_siswa->sortBy('nama');
            $data_siswa = $data_siswa->values()->all();
        } else {
            $data_siswa = $pembelajaran->rombongan_belajar->pd;
        }
        return response()->json([
            'pembelajaran' => $pembelajaran,
            'data_siswa' => $data_siswa,
            'merdeka' => merdeka($pembelajaran->rombongan_belajar->kurikulum->nama_kurikulum),
            'title' => 'Detil Penilaian Mata Pelajaran '.$pembelajaran->nama_mata_pelajaran,
            'is_ppa' => is_ppa($pembelajaran->semester_id),
        ]);
    }
    public function generate_nilai(){
      $pembelajaran = Pembelajaran::with([
         'rombongan_belajar' => function($query){
            $query->with(['pd' => function($query){
               $query->orderBy('nama');
               $query->with([
                  'nilai_akhir' => function($query){
                     $query->where('pembelajaran_id', request()->pembelajaran_id);
                     $query->where('kompetensi_id', 99);
                  },
                  'nilai_akhir_induk' => function($query){
                     $query->where('pembelajaran_id', request()->pembelajaran_id);
                  },
                  'nilai_akhir_kurmer' => function($query){
                     $query->where('pembelajaran_id', request()->pembelajaran_id);
                  },
                  'nilai_akhir_pengetahuan' => function($query){
                     $query->where('pembelajaran_id', request()->pembelajaran_id);
                  },
                  'deskripsi_mapel' => function($query){
                     $query->where('pembelajaran_id', request()->pembelajaran_id);
                     $query->where('asal', 0);
                  },
               ]);
            }]);
         },
         'pd_pkl' => function($query){
            $query->withWhereHas('anggota_rombel', function($query){
               $query->whereHas('rombongan_belajar', function($query){
                  $query->whereHas('pembelajaran', function($query){
                     $query->where('pembelajaran_id', request()->pembelajaran_id);
                  });
               });
            });
            $query->withWhereHas('nilai_pkl');
            $query->withSum('absensi_pkl as sakit', 'sakit');
            $query->withSum('absensi_pkl as izin', 'izin');
            $query->withSum('absensi_pkl as alpa', 'alpa');
         }
      ])->find(request()->pembelajaran_id);
      if($pembelajaran->mata_pelajaran_id == '800001000'){
         foreach($pembelajaran->pd_pkl as $pd){
            $nilai = [];
            $desc = [];
            foreach($pd->nilai_pkl as $nilai_pkl){
               $nilai[] = $nilai_pkl->nilai;
               $desc[] = $nilai_pkl->deskripsi;
            }
            if($desc){
               DeskripsiMataPelajaran::updateOrCreate(
                  [
                     'sekolah_id' => $pd->anggota_rombel->sekolah_id,
                     'anggota_rombel_id' => $pd->anggota_rombel->anggota_rombel_id,
                     'pembelajaran_id' => request()->pembelajaran_id,
                  ],
                  [
                     'deskripsi_pengetahuan' => collect(array_unique(array_filter($desc)))->implode(', '),
                     'last_sync' => now()->subDays(30),
                  ]
               );
            }
            Absensi::updateOrCreate(
               [
                  'sekolah_id' => $pd->anggota_rombel->sekolah_id,
                  'anggota_rombel_id' => $pd->anggota_rombel->anggota_rombel_id,
               ],
               [
                  'sakit' => $pd->sakit,
                  'izin' => $pd->izin,
                  'alpa' => $pd->alpa,
                  'last_sync' => now()->subDays(30),
               ]
            );
            NilaiAkhir::updateOrCreate(
               [
                  'sekolah_id' => $pd->anggota_rombel->sekolah_id,
                  'pembelajaran_id' => request()->pembelajaran_id,
                  'anggota_rombel_id' => $pd->anggota_rombel->anggota_rombel_id,
                  'kompetensi_id' => 4,
               ],
               [
                  'nilai' => number_format(collect(array_filter($nilai))->avg(), 0),
                  'last_sync' => now()->subDays(30),
               ]
            );
         }
         $data = [
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => 'Nilai Praktik Kerja Lapangan berhasil digenerate',
            'pd' => $pembelajaran->pd_pkl,
            'nilai' => $nilai,
            'desc' => $desc,
         ];
      } else {
         $sub_mapel = Pembelajaran::where('induk_pembelajaran_id', request()->pembelajaran_id)->get();
         if ($sub_mapel->isEmpty()) {
            return response()->json([
               'color' => 'warning',
               'title' => 'Perhatian!',
               'text' => 'Tidak ada sub mata pelajaran yang terdaftar pada mata pelajaran ini.',
            ]);
         }

         $rombonganBelajarId = request()->rombongan_belajar_id ?: $pembelajaran->rombongan_belajar_id;
         $anggotaList = AnggotaRombel::where('rombongan_belajar_id', $rombonganBelajarId)->get();
         $anggotaIds = $anggotaList->pluck('anggota_rombel_id')->all();
         $subIds = $sub_mapel->pluck('pembelajaran_id')->all();

         // Ambil semua nilai & deskripsi induk dan sub mapel secara batch (bebas N+1)
         $nilaiIndukBackup = NilaiAkhir::where('pembelajaran_id', $pembelajaran->pembelajaran_id)
            ->where('kompetensi_id', 99)
            ->whereIn('anggota_rombel_id', $anggotaIds)
            ->get()
            ->keyBy('anggota_rombel_id');

         $nilaiIndukAktif = NilaiAkhir::where('pembelajaran_id', $pembelajaran->pembelajaran_id)
            ->where('kompetensi_id', 4)
            ->whereIn('anggota_rombel_id', $anggotaIds)
            ->get()
            ->keyBy('anggota_rombel_id');

         $deskIndukBackup = DeskripsiMataPelajaran::where('pembelajaran_id', $pembelajaran->pembelajaran_id)
            ->where('asal', 1)
            ->whereIn('anggota_rombel_id', $anggotaIds)
            ->get()
            ->keyBy('anggota_rombel_id');

         $deskIndukAktif = DeskripsiMataPelajaran::where('pembelajaran_id', $pembelajaran->pembelajaran_id)
            ->where('asal', 0)
            ->whereIn('anggota_rombel_id', $anggotaIds)
            ->get()
            ->keyBy('anggota_rombel_id');

         $nilaiSubMap = NilaiAkhir::whereIn('pembelajaran_id', $subIds)
            ->where('kompetensi_id', 4)
            ->whereIn('anggota_rombel_id', $anggotaIds)
            ->get()
            ->groupBy('anggota_rombel_id');

         $deskSubMap = DeskripsiMataPelajaran::whereIn('pembelajaran_id', $subIds)
            ->where('asal', 0)
            ->whereIn('anggota_rombel_id', $anggotaIds)
            ->get()
            ->groupBy('anggota_rombel_id');

         $jumlahDiproses = 0;

         foreach ($anggotaList as $anggota) {
            $arId = $anggota->anggota_rombel_id;

            // 1. Backup & ambil nilai asli mapel induk (kompetensi_id = 99) agar generate ulang tidak double-average
            $nilaiIndukAsli = null;
            if ($nilaiIndukBackup->has($arId)) {
               $nilaiIndukAsli = $nilaiIndukBackup[$arId]->nilai;
            } elseif ($nilaiIndukAktif->has($arId)) {
               $nilaiIndukAsli = $nilaiIndukAktif[$arId]->nilai;
               NilaiAkhir::updateOrCreate(
                  [
                     'sekolah_id' => $anggota->sekolah_id,
                     'pembelajaran_id' => $pembelajaran->pembelajaran_id,
                     'anggota_rombel_id' => $arId,
                     'kompetensi_id' => 99,
                  ],
                  [
                     'nilai' => $nilaiIndukAsli,
                     'last_sync' => now()->subDays(30),
                  ]
               );
            }

            // 2. Backup & ambil deskripsi asli mapel induk (asal = 1) agar generate ulang tidak menumpuk
            $deskPengetahuanInduk = null;
            $deskKeterampilanInduk = null;
            if ($deskIndukBackup->has($arId)) {
               $deskPengetahuanInduk = $deskIndukBackup[$arId]->deskripsi_pengetahuan;
               $deskKeterampilanInduk = $deskIndukBackup[$arId]->deskripsi_keterampilan;
            } elseif ($deskIndukAktif->has($arId)) {
               $deskPengetahuanInduk = $deskIndukAktif[$arId]->deskripsi_pengetahuan;
               $deskKeterampilanInduk = $deskIndukAktif[$arId]->deskripsi_keterampilan;
               if ($deskPengetahuanInduk || $deskKeterampilanInduk) {
                  $this->save_desk(1, $anggota, [
                     'pengetahuan' => $deskPengetahuanInduk,
                     'keterampilan' => $deskKeterampilanInduk,
                  ]);
               }
            }

            // 3. Kumpulkan nilai terisi (induk asli + sub mapel terisi; nilai kosong TIDAK dipaksa 0)
            $daftarNilai = [];
            if (!is_null($nilaiIndukAsli) && $nilaiIndukAsli !== '') {
               $daftarNilai[] = (float) $nilaiIndukAsli;
            }
            $nilaiSubSiswa = $nilaiSubMap->get($arId, collect());
            foreach ($nilaiSubSiswa as $nSub) {
               if (!is_null($nSub->nilai) && $nSub->nilai !== '') {
                  $daftarNilai[] = (float) $nSub->nilai;
               }
            }

            if (count($daftarNilai) > 0) {
               $rataRata = (int) round(array_sum($daftarNilai) / count($daftarNilai));
               NilaiAkhir::updateOrCreate(
                  [
                     'sekolah_id' => $anggota->sekolah_id,
                     'pembelajaran_id' => $pembelajaran->pembelajaran_id,
                     'anggota_rombel_id' => $arId,
                     'kompetensi_id' => 4,
                  ],
                  [
                     'nilai' => $rataRata,
                     'last_sync' => now()->subDays(30),
                  ]
               );
               $jumlahDiproses++;
            }

            // 4. Gabungkan deskripsi pengetahuan & keterampilan dengan 1 awalan baku + koma rapi
            $potonganPengetahuan = [$deskPengetahuanInduk];
            $potonganKeterampilan = [$deskKeterampilanInduk];
            $deskSubSiswa = $deskSubMap->get($arId, collect());
            foreach ($deskSubSiswa as $dSub) {
               $potonganPengetahuan[] = $dSub->deskripsi_pengetahuan;
               $potonganKeterampilan[] = $dSub->deskripsi_keterampilan;
            }

            $hasilPengetahuan = $this->gabung_deskripsi($potonganPengetahuan, 'Menunjukkan penguasaan yang baik dalam ');
            $hasilKeterampilan = $this->gabung_deskripsi($potonganKeterampilan, 'Perlu ditingkatkan dalam ');

            if ($hasilPengetahuan !== null || $hasilKeterampilan !== null) {
               $this->save_desk(0, $anggota, [
                  'pengetahuan' => $hasilPengetahuan,
                  'keterampilan' => $hasilKeterampilan,
               ]);
            }
         }

         $data = [
            'color' => $jumlahDiproses > 0 ? 'success' : 'warning',
            'title' => $jumlahDiproses > 0 ? 'Berhasil!' : 'Perhatian!',
            'text' => $jumlahDiproses > 0
               ? "Nilai Sub Mapel berhasil digenerate untuk {$jumlahDiproses} peserta didik."
               : 'Belum ada nilai pada mapel induk maupun sub mapel untuk digenerate.',
         ];
      }
      return response()->json($data);
   }
   private function gabung_deskripsi(array $potongan, string $awalanBaku): ?string
   {
      $isiBaku = [];
      $isiBakuSeen = [];
      $kalimatBebas = [];
      $kalimatBebasSeen = [];
      $awalanLower = Str::lower($awalanBaku);
      $awalanLen = mb_strlen($awalanBaku);

      foreach ($potongan as $teks) {
         if ($teks === null) {
            continue;
         }
         $bersih = preg_replace('/\s+/', ' ', trim((string) $teks));
         $bersih = trim($bersih, " \t\n\r\0\x0B.");
         if ($bersih === '') {
            continue;
         }

         if (Str::startsWith(Str::lower($bersih), $awalanLower)) {
            $sisa = trim(mb_substr($bersih, $awalanLen), " \t\n\r\0\x0B.,;");
            if ($sisa === '') {
               continue;
            }
            $kunci = Str::lower($sisa);
            if (!isset($isiBakuSeen[$kunci])) {
               $isiBakuSeen[$kunci] = true;
               $isiBaku[] = $sisa;
            }
         } else {
            $kunci = Str::lower($bersih);
            if (!isset($kalimatBebasSeen[$kunci])) {
               $kalimatBebasSeen[$kunci] = true;
               $kalimatBebas[] = $bersih;
            }
         }
      }

      $bagian = [];
      if (count($isiBaku) > 0) {
         $bagian[] = $awalanBaku . implode(', ', $isiBaku) . '.';
      }
      foreach ($kalimatBebas as $bebas) {
         $bagian[] = $bebas . '.';
      }

      return count($bagian) > 0 ? implode(' ', $bagian) : null;
   }
   private function save_desk($asal, $anggota, $deskripsi){
      DeskripsiMataPelajaran::updateOrCreate(
         [
            'sekolah_id' => $anggota->sekolah_id,
            'anggota_rombel_id' => $anggota->anggota_rombel_id,
            'pembelajaran_id' => request()->pembelajaran_id,
            'asal' => $asal,
         ],
         [
            'deskripsi_pengetahuan' => $deskripsi['pengetahuan'],
            'deskripsi_keterampilan' => $deskripsi['keterampilan'],
            'last_sync' => now()->subDays(30),
         ]
      );
   }
}
