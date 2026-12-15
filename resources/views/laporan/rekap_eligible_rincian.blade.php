@php
    $kolom = $hasil['kolom'] ?? [];
    $siswa = $hasil['siswa'] ?? [];
    $totalKolom = 8 + count($kolom);
@endphp
<table>
    <tr>
        <td colspan="{{ $totalKolom }}" style="font-weight: bold; font-size: 14px;">
            RINCIAN NILAI PER MATA PELAJARAN (REKAP ELIGIBLE)
        </td>
    </tr>
    <tr>
        <td colspan="{{ $totalKolom }}">
            {{ $sekolah->nama ?? '-' }} |
            Jurusan: {{ $hasil['jurusan']['nama'] ?? '-' }} |
            Tingkat: {{ $hasil['tingkat'] ?? '-' }}
            @if (!empty($hasil['filter_rombel_nama']))
                | Rombel: {{ $hasil['filter_rombel_nama'] }}
            @endif
            | Semester: {{ collect($kolom)->pluck('label')->implode(', ') }}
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
            <th style="font-weight: bold; border: 1px solid #000;">Status</th>
            <th style="font-weight: bold; border: 1px solid #000;">Mata Pelajaran</th>
            @foreach ($kolom as $k)
                <th style="font-weight: bold; border: 1px solid #000;">{{ $k['label'] }}</th>
            @endforeach
            <th style="font-weight: bold; border: 1px solid #000;">Rata-rata Mapel</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($siswa as $row)
            @php
                $statusTxt = match ($row['status']) {
                    'eligible' => 'ELIGIBLE',
                    'seri' => 'SERI',
                    'belum_lengkap' => 'BELUM LENGKAP',
                    'belum_ada_nilai' => 'BELUM ADA NILAI',
                    default => 'TIDAK ELIGIBLE',
                };
                $mapelList = $row['detail_mapel'] ?? [];
            @endphp
            @if (count($mapelList))
                @foreach ($mapelList as $m)
                    <tr>
                        <td style="border: 1px solid #000;">{{ $row['peringkat'] ?? '-' }}</td>
                        <td style="border: 1px solid #000;">{{ $row['nama'] }}</td>
                        <td style="border: 1px solid #000;">{{ $row['nisn'] }}</td>
                        <td style="border: 1px solid #000;">{{ $row['no_induk'] }}</td>
                        <td style="border: 1px solid #000;">{{ $row['rombel'] }}</td>
                        <td style="border: 1px solid #000;">{{ $statusTxt }}</td>
                        <td style="border: 1px solid #000;">{{ $m['nama'] }}</td>
                        @foreach ($kolom as $k)
                            @php $v = $m['nilai'][$k['kunci']] ?? null; @endphp
                            <td style="border: 1px solid #000;">{{ $v !== null ? number_format($v, 2, '.', '') : '' }}</td>
                        @endforeach
                        <td style="border: 1px solid #000;">{{ $m['rata_rata'] !== null ? number_format($m['rata_rata'], 2, '.', '') : '' }}</td>
                    </tr>
                @endforeach
            @else
                <tr>
                    <td style="border: 1px solid #000;">{{ $row['peringkat'] ?? '-' }}</td>
                    <td style="border: 1px solid #000;">{{ $row['nama'] }}</td>
                    <td style="border: 1px solid #000;">{{ $row['nisn'] }}</td>
                    <td style="border: 1px solid #000;">{{ $row['no_induk'] }}</td>
                    <td style="border: 1px solid #000;">{{ $row['rombel'] }}</td>
                    <td style="border: 1px solid #000;">{{ $statusTxt }}</td>
                    <td style="border: 1px solid #000;">(Belum ada nilai pada semester terpilih)</td>
                    @foreach ($kolom as $k)
                        <td style="border: 1px solid #000;"></td>
                    @endforeach
                    <td style="border: 1px solid #000;"></td>
                </tr>
            @endif
        @endforeach
    </tbody>
</table>
