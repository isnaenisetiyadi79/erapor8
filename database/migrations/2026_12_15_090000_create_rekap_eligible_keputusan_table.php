<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menyimpan keputusan panitia saat terjadi nilai seri (sama persis pada 2 angka desimal)
 * di batas kuota siswa eligible SNBP per sekolah × semester acuan × tingkat × jurusan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rekap_eligible_keputusan', function (Blueprint $table) {
            $table->uuid('rekap_eligible_keputusan_id')->primary();
            $table->uuid('sekolah_id');
            $table->string('semester_id', 5);
            $table->smallInteger('tingkat');
            $table->uuid('jurusan_sp_id');
            $table->uuid('peserta_didik_id');
            $table->string('status', 20); // 'eligible' | 'tidak_eligible'
            $table->string('catatan')->nullable();
            $table->timestamps();

            $table->unique(
                ['sekolah_id', 'semester_id', 'tingkat', 'jurusan_sp_id', 'peserta_didik_id'],
                'rekap_eligible_keputusan_unik'
            );
            $table->index(
                ['sekolah_id', 'semester_id', 'tingkat', 'jurusan_sp_id'],
                'rekap_eligible_keputusan_kelompok'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rekap_eligible_keputusan');
    }
};
