@php
    $list = $hasil['belum_lengkap'] ?? [];
@endphp
<table>
    <tr>
        <td colspan="7" style="font-weight: bold; font-size: 14px;">
            DAFTAR SISWA BELUM LENGKAP NILAI — {{ $hasil['semester']['nama'] ?? '-' }}
        </td>
    </tr>
    <tr>
        <td colspan="7">
            {{ $sekolah->nama ?? '-' }} | Total siswa belum lengkap nilai: {{ count($list) }}
        </td>
    </tr>
    <tr><td colspan="7"></td></tr>
    <thead>
        <tr>
            <th style="font-weight: bold; border: 1px solid #000;">No</th>
            <th style="font-weight: bold; border: 1px solid #000;">Nama Peserta Didik</th>
            <th style="font-weight: bold; border: 1px solid #000;">NISN</th>
            <th style="font-weight: bold; border: 1px solid #000;">Rombel</th>
            <th style="font-weight: bold; border: 1px solid #000;">Jurusan</th>
            <th style="font-weight: bold; border: 1px solid #000;">Terisi / Total</th>
            <th style="font-weight: bold; border: 1px solid #000;">Mata Pelajaran Belum Dinilai</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($list as $idx => $row)
            <tr>
                <td style="border: 1px solid #000;">{{ $idx + 1 }}</td>
                <td style="border: 1px solid #000;">{{ $row['nama'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['nisn'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['rombel'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['jurusan'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['jumlah_mapel_terisi'] }}/{{ $row['jumlah_mapel_total'] }}</td>
                <td style="border: 1px solid #000;">{{ implode(', ', $row['mapel_kosong'] ?? []) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
