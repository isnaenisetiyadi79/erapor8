<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Normalisasi & penggabungan deskripsi Capaian Kompetensi (Kompeten & Belum Kompeten):
 * - Melebur variasi awalan baku (Grup A & Grup B) menjadi 1 awalan di depan.
 * - Memecah pengulangan awalan meski berada di tengah teks (mis. dari backup lama).
 * - Membersihkan frasa pembuka CP/TP buku panduan (Grup C: "Pada akhir fase E/F...", "Peserta didik mampu/dapat...").
 * - Menjaga singkatan kapital (NAT, LAN, PHP, DNS, dll.) tetap huruf besar.
 */
class DeskripsiKompetensi
{
    public const AWALAN_KOMPETEN = 'Menunjukkan penguasaan yang baik dalam ';
    public const AWALAN_INKOMPETEN = 'Perlu ditingkatkan dalam ';

    public const VARIASI_KOMPETEN = [
        'Menunjukkan penguasaan yang baik dalam',
        'Menunjukkan penguasaan yang baik pada',
        'Menunjukkan penguasaan yang baik tentang',
        'Menunjukkan penguasaan dalam',
        'Menunjukkan penguasaan tentang',
    ];

    public const VARIASI_INKOMPETEN = [
        'Perlu ditingkatkan penguasaan tentang',
        'Perlu ditingkatkan penguasaan dalam',
        'Perlu ditingkatkan penguasaan pada',
        'Perlu ditingkatkan dalam',
        'Perlu ditingkatkan pada',
        'Perlu ditingkatkan tentang',
        'Perlu bimbingan dalam',
        'Perlu bantuan dalam',
    ];

    /**
     * Gabungkan beberapa potongan deskripsi (induk + sub mapel) menjadi 1 kalimat rapi.
     *
     * @param  array<int, string|null>  $potongan
     */
    public static function gabung(array $potongan, string $jenis): ?string
    {
        $awalanUtama = $jenis === 'kompeten' ? self::AWALAN_KOMPETEN : self::AWALAN_INKOMPETEN;
        $variasi = $jenis === 'kompeten' ? self::VARIASI_KOMPETEN : self::VARIASI_INKOMPETEN;

        // Urutkan dari yang terpanjang agar frasa panjang cocok lebih dulu
        usort($variasi, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $polaAwalan = implode('|', array_map(fn ($v) => preg_quote($v, '/'), $variasi));

        $isiBaku = [];
        $isiBakuSeen = [];
        $kalimatBebas = [];
        $kalimatBebasSeen = [];

        foreach ($potongan as $teks) {
            if ($teks === null) {
                continue;
            }
            $bersih = preg_replace('/\s+/u', ' ', trim((string) $teks));
            $bersih = trim($bersih, " \t\n\r\0\x0B.");
            if ($bersih === '') {
                continue;
            }

            // Pecah bila di dalam 1 string terdapat lebih dari 1 kemunculan awalan baku
            $segmenList = preg_split('/(?<=[\.\;\n])\s*(?=(?:' . $polaAwalan . ')\b)/iu', $bersih) ?: [$bersih];

            foreach ($segmenList as $segmen) {
                $segmen = trim($segmen, " \t\n\r\0\x0B.");
                if ($segmen === '') {
                    continue;
                }

                if (preg_match('/^(?:' . $polaAwalan . ')\s+(.+)$/iu', $segmen, $m)) {
                    $sisa = self::bersihkanFrasaTp($m[1]);
                    if ($sisa === '') {
                        continue;
                    }
                    $kunci = Str::lower($sisa);
                    if (!isset($isiBakuSeen[$kunci])) {
                        $isiBakuSeen[$kunci] = true;
                        $isiBaku[] = $sisa;
                    }
                } else {
                    $kunci = Str::lower($segmen);
                    if (!isset($kalimatBebasSeen[$kunci])) {
                        $kalimatBebasSeen[$kunci] = true;
                        $kalimatBebas[] = $segmen;
                    }
                }
            }
        }

        $bagian = [];
        if (count($isiBaku) > 0) {
            $bagian[] = $awalanUtama . implode(', ', $isiBaku) . '.';
        }
        foreach ($kalimatBebas as $bebas) {
            $bagian[] = $bebas . '.';
        }

        return count($bagian) > 0 ? implode(' ', $bagian) : null;
    }

    /**
     * Rapikan satu teks deskripsi (dipakai untuk mapel umum saat disimpan di PenilaianController).
     */
    public static function rapikan(?string $teks, string $jenis): ?string
    {
        if ($teks === null || trim($teks) === '') {
            return $teks;
        }
        return self::gabung([$teks], $jenis);
    }

    /**
     * Hapus frasa pembuka CP/TP buku panduan (Grup C) di awal teks maupun tepat setelah koma,
     * lalu turunkan kapital huruf pertama kata biasa (singkatan seperti NAT/LAN/PHP tetap kapital).
     */
    public static function bersihkanFrasaTp(string $teks): string
    {
        $teks = trim($teks, " \t\n\r\0\x0B.,;");
        if ($teks === '') {
            return '';
        }

        // Hapus variasi (case-insensitive):
        // 1. "Pada akhir fase [A-F][,] [peserta didik|siswa] [juga|diharapkan] [mampu|dapat]"
        // 2. "[peserta didik|siswa] [juga|diharapkan] [mampu|dapat]"
        // 3. "mampu" / "dapat" yang berdiri sendiri di awal TP
        // Berlaku di awal string (^) MAUPUN di tengah teks setelah titik (.), koma (,), atau titik koma (;)
        $frasaCp = '(?:pada\s+akhir\s+fase\s+[a-f]\s*,?\s*(?:(?:peserta\s+didik|siswa)\s+(?:(?:juga|diharapkan)\s+)*(?:mampu|dapat)\s+)?|(?:peserta\s+didik|siswa)\s+(?:(?:juga|diharapkan)\s+)*(?:mampu|dapat)\s+|(?:mampu|dapat)\s+)';
        // Di awal string → hapus
        $teks = preg_replace('/^' . $frasaCp . '/iu', '', $teks) ?? $teks;
        // Setelah titik / koma / titik koma (mis. ". Peserta didik juga dapat ...") → sambung dengan ", "
        $teks = preg_replace('/\s*[\.,;]\s*' . $frasaCp . '/iu', ', ', $teks) ?? $teks;

        // Bersihkan koma/spasi ganda yang mungkin tersisa
        $teks = preg_replace('/\s*,\s*,+\s*/u', ', ', $teks) ?? $teks;
        $teks = preg_replace('/\s+/u', ' ', trim($teks, " \t\n\r\0\x0B.,;")) ?? $teks;

        // Normalisasi huruf pertama tiap fragmen setelah koma (kecuali singkatan seperti NAT, LAN, PHP)
        $teks = preg_replace_callback('/(?:^|(?<=,\s))(\p{Lu})(\p{Ll})/u', fn ($m) => mb_strtolower($m[1]) . $m[2], $teks) ?? $teks;

        return $teks;
    }
}
