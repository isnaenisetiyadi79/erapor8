@php
    $siswa = $hasil['siswa'] ?? [];
    $pengaturan = $hasil['pengaturan'] ?? [];
    $ringkasan = $hasil['ringkasan'] ?? [];
    $top = $pengaturan['jumlah_top'] ?? 10;
    $modeLabel = ($pengaturan['mode'] ?? 'semua') === 'wakil'
        ? 'Wakil Juara 1' . (($pengaturan['wakil_per_rombel'] ?? 3) > 1 ? '–' . $pengaturan['wakil_per_rombel'] : '') . ' per Rombel'
        : 'Semua Siswa';
@endphp
<table>
    <tr>
        <td colspan="12" style="font-weight: bold; font-size: 14px;">
            DAFTAR PERINGKAT {{ $top }} BESAR SISWA TERBAIK
        </td>
    </tr>
    <tr>
        <td colspan="12" style="font-weight: bold;">
            {{ $sekolah->nama ?? '-' }} (NPSN: {{ $sekolah->npsn ?? '-' }})
        </td>
    </tr>
    <tr>
        <td colspan="12">
            Semester: {{ $hasil['semester']['nama'] ?? '-' }} |
            Mode Kandidat: {{ $modeLabel }} |
            Tingkat: {{ !empty($pengaturan['tingkat']) ? 'Kelas ' . $pengaturan['tingkat'] : 'Semua Tingkat' }} |
            Jurusan: {{ $pengaturan['jurusan_nama'] ?? 'Semua Jurusan' }}
        </td>
    </tr>
    <tr>
        <td colspan="12">
            Total Rombel: {{ $ringkasan['total_rombel'] ?? 0 }} |
            Total Siswa: {{ $ringkasan['total_siswa'] ?? 0 }} |
            Kandidat Sah: {{ $ringkasan['total_kandidat'] ?? 0 }} |
            Belum Lengkap Nilai: {{ $ringkasan['total_belum_lengkap'] ?? 0 }}
        </td>
    </tr>
    <tr><td colspan="12"></td></tr>
    <thead>
        <tr>
            <th style="font-weight: bold; border: 1px solid #000;">Peringkat</th>
            <th style="font-weight: bold; border: 1px solid #000;">Nama Peserta Didik</th>
            <th style="font-weight: bold; border: 1px solid #000;">NISN</th>
            <th style="font-weight: bold; border: 1px solid #000;">NIS</th>
            <th style="font-weight: bold; border: 1px solid #000;">Rombel</th>
            <th style="font-weight: bold; border: 1px solid #000;">Tingkat</th>
            <th style="font-weight: bold; border: 1px solid #000;">Jurusan</th>
            <th style="font-weight: bold; border: 1px solid #000;">Juara Rombel</th>
            <th style="font-weight: bold; border: 1px solid #000;">Jml Mapel</th>
            <th style="font-weight: bold; border: 1px solid #000;">Total Nilai</th>
            <th style="font-weight: bold; border: 1px solid #000;">Rata-rata</th>
            <th style="font-weight: bold; border: 1px solid #000;">Absensi (S/I/A)</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($siswa as $row)
            <tr>
                <td style="border: 1px solid #000; font-weight: bold;">{{ $row['peringkat'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['nama'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['nisn'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['no_induk'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['rombel'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['tingkat'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['jurusan'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['peringkat_rombel'] ? 'Juara ' . $row['peringkat_rombel'] : '-' }}</td>
                <td style="border: 1px solid #000;">{{ $row['jumlah_mapel_terisi'] }}/{{ $row['jumlah_mapel_total'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['total_nilai'] !== null ? number_format($row['total_nilai'], 2, '.', '') : '' }}</td>
                <td style="border: 1px solid #000; font-weight: bold;">{{ $row['rata_rata'] !== null ? number_format($row['rata_rata'], 2, '.', '') : '' }}</td>
                <td style="border: 1px solid #000;">{{ $row['sakit'] }}/{{ $row['izin'] }}/{{ $row['alpa'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
