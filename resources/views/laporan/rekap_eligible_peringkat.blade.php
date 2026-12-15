@php
    $kolom = $hasil['kolom'] ?? [];
    $siswa = $hasil['siswa'] ?? [];
    $ringkasan = $hasil['ringkasan'] ?? [];
    $pengaturan = $hasil['pengaturan'] ?? [];
    $totalKolom = 9 + count($kolom);
    $labelStatus = fn ($s) => match ($s['status']) {
        'eligible' => $s['keputusan_panitia'] === 'eligible' ? 'ELIGIBLE (PANITIA)' : 'ELIGIBLE',
        'seri' => 'SERI - KEPUTUSAN PANITIA',
        'belum_lengkap' => 'BELUM LENGKAP',
        'belum_ada_nilai' => 'BELUM ADA NILAI',
        default => $s['keputusan_panitia'] === 'tidak_eligible' ? 'TIDAK ELIGIBLE (PANITIA)' : 'TIDAK ELIGIBLE',
    };
@endphp
<table>
    <tr>
        <td colspan="{{ $totalKolom }}" style="font-weight: bold; font-size: 14px;">
            REKAP NILAI &amp; PEMERINGKATAN SISWA ELIGIBLE
        </td>
    </tr>
    <tr>
        <td colspan="{{ $totalKolom }}" style="font-weight: bold;">
            {{ $sekolah->nama ?? '-' }} (NPSN: {{ $sekolah->npsn ?? '-' }})
        </td>
    </tr>
    <tr>
        <td colspan="{{ $totalKolom }}">
            Jurusan / Konsentrasi Keahlian: {{ $hasil['jurusan']['nama'] ?? '-' }} |
            Tingkat: {{ $hasil['tingkat'] ?? '-' }}
            @if (!empty($hasil['filter_rombel_nama']))
                | Filter Rombel: {{ $hasil['filter_rombel_nama'] }}
            @endif
            | Tahun Pelajaran: {{ $hasil['semester']['nama'] ?? '-' }}
        </td>
    </tr>
    <tr>
        <td colspan="{{ $totalKolom }}">
            Semester Direkap: {{ collect($kolom)->pluck('label')->implode(', ') }} |
            Total Siswa Jurusan: {{ $ringkasan['total_siswa'] ?? 0 }} |
            Kuota: {{ $pengaturan['persen_kuota'] ?? 40 }}% ({{ ($pengaturan['pembulatan'] ?? 'atas') === 'bawah' ? 'bulat ke bawah' : 'bulat ke atas' }}) = {{ $ringkasan['kuota'] ?? 0 }} siswa |
            Eligible: {{ $ringkasan['jumlah_eligible'] ?? 0 }} siswa
        </td>
    </tr>
    <tr><td colspan="{{ $totalKolom }}"></td></tr>
    <thead>
        <tr>
            <th style="font-weight: bold; border: 1px solid #000;">Peringkat</th>
            <th style="font-weight: bold; border: 1px solid #000;">Nama Peserta Didik</th>
            <th style="font-weight: bold; border: 1px solid #000;">NISN</th>
            <th style="font-weight: bold; border: 1px solid #000;">NIS</th>
            <th style="font-weight: bold; border: 1px solid #000;">Rombel</th>
            @foreach ($kolom as $k)
                <th style="font-weight: bold; border: 1px solid #000;">{{ $k['label'] }}</th>
            @endforeach
            <th style="font-weight: bold; border: 1px solid #000;">Jumlah Nilai</th>
            <th style="font-weight: bold; border: 1px solid #000;">Banyak Nilai</th>
            <th style="font-weight: bold; border: 1px solid #000;">Rata-rata</th>
            <th style="font-weight: bold; border: 1px solid #000;">Status &amp; Keterangan</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($siswa as $row)
            <tr>
                <td style="border: 1px solid #000;">{{ $row['peringkat'] ?? '-' }}</td>
                <td style="border: 1px solid #000;">{{ $row['nama'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['nisn'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['no_induk'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['rombel'] }}</td>
                @foreach ($kolom as $k)
                    @php $v = $row['per_semester'][$k['kunci']]['rata_rata'] ?? null; @endphp
                    <td style="border: 1px solid #000;">{{ $v !== null ? number_format($v, 2, '.', '') : '' }}</td>
                @endforeach
                <td style="border: 1px solid #000;">{{ $row['banyak_nilai'] > 0 ? number_format($row['total_nilai'], 2, '.', '') : '' }}</td>
                <td style="border: 1px solid #000;">{{ $row['banyak_nilai'] }}</td>
                <td style="border: 1px solid #000; font-weight: bold;">{{ $row['rata_rata'] !== null ? number_format($row['rata_rata'], 2, '.', '') : '' }}</td>
                <td style="border: 1px solid #000;">
                    {{ $labelStatus($row) }}
                    @if (!empty($row['semester_kosong']))
                        (Kosong: {{ implode(', ', $row['semester_kosong']) }})
                    @endif
                </td>
            </tr>
        @endforeach
    </tbody>
</table>
