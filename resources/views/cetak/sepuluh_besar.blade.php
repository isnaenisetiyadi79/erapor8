<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: sans-serif; font-size: 10pt; color: #111; }
        .judul { text-align: center; margin-bottom: 10px; }
        .judul h2 { margin: 0; font-size: 14pt; text-transform: uppercase; }
        .judul h3 { margin: 3px 0 0 0; font-size: 11pt; font-weight: normal; }
        .meta { font-size: 9pt; margin-bottom: 10px; color: #333; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.data th, table.data td { border: 1px solid #333; padding: 5px 6px; font-size: 9pt; }
        table.data th { background-color: #eceff1; text-align: center; font-weight: bold; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .top1 { background-color: #e8f5e9; }
        .top2 { background-color: #e3f2fd; }
        .top3 { background-color: #fff8e1; }
        .ttd { width: 100%; margin-top: 24px; }
        .ttd td { vertical-align: top; font-size: 9.5pt; }
    </style>
</head>
<body>
@php
    $siswa = $hasil['siswa'] ?? [];
    $pengaturan = $hasil['pengaturan'] ?? [];
    $ringkasan = $hasil['ringkasan'] ?? [];
    $top = $pengaturan['jumlah_top'] ?? 10;
    $modeLabel = ($pengaturan['mode'] ?? 'semua') === 'wakil'
        ? 'Wakil Juara 1' . (($pengaturan['wakil_per_rombel'] ?? 3) > 1 ? '–' . $pengaturan['wakil_per_rombel'] : '') . ' per Rombel'
        : 'Semua Siswa';
    $kepsek = $sekolah?->kepala_sekolah;
@endphp

<div class="judul">
    <h2>DAFTAR PERINGKAT {{ $top }} BESAR SISWA TERBAIK</h2>
    <h3><strong>{{ strtoupper($sekolah->nama ?? '-') }}</strong></h3>
    <h3>Semester {{ $hasil['semester']['nama'] ?? '-' }}</h3>
</div>

<div class="meta">
    <strong>Mode Kandidat:</strong> {{ $modeLabel }} &nbsp;|&nbsp;
    <strong>Tingkat:</strong> {{ !empty($pengaturan['tingkat']) ? 'Kelas ' . $pengaturan['tingkat'] : 'Semua Tingkat' }} &nbsp;|&nbsp;
    <strong>Jurusan:</strong> {{ $pengaturan['jurusan_nama'] ?? 'Semua Jurusan' }} &nbsp;|&nbsp;
    <strong>Kandidat Sah:</strong> {{ $ringkasan['total_kandidat'] ?? 0 }} dari {{ $ringkasan['total_siswa'] ?? 0 }} siswa
</div>

<table class="data">
    <thead>
        <tr>
            <th style="width: 6%;">Peringkat</th>
            <th style="width: 22%;">Nama Peserta Didik</th>
            <th style="width: 11%;">NISN</th>
            <th style="width: 11%;">Rombel</th>
            <th style="width: 18%;">Jurusan</th>
            <th style="width: 8%;">Juara Kelas</th>
            <th style="width: 6%;">Mapel</th>
            <th style="width: 7%;">Total</th>
            <th style="width: 7%;">Rata-rata</th>
            <th style="width: 7%;">S / I / A</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($siswa as $row)
            @php
                $cls = $row['peringkat'] === 1 ? 'top1' : ($row['peringkat'] === 2 ? 'top2' : ($row['peringkat'] === 3 ? 'top3' : ''));
            @endphp
            <tr class="{{ $cls }}">
                <td class="text-center"><strong>{{ $row['peringkat'] }}</strong></td>
                <td>{{ $row['nama'] }}</td>
                <td class="text-center">{{ $row['nisn'] }}</td>
                <td class="text-center">{{ $row['rombel'] }}</td>
                <td>{{ $row['jurusan'] }}</td>
                <td class="text-center">{{ $row['peringkat_rombel'] ? 'Juara ' . $row['peringkat_rombel'] : '-' }}</td>
                <td class="text-center">{{ $row['jumlah_mapel_terisi'] }}/{{ $row['jumlah_mapel_total'] }}</td>
                <td class="text-right">{{ $row['total_nilai'] !== null ? number_format($row['total_nilai'], 2) : '-' }}</td>
                <td class="text-center"><strong>{{ $row['rata_rata'] !== null ? number_format($row['rata_rata'], 2) : '-' }}</strong></td>
                <td class="text-center">{{ $row['sakit'] }}/{{ $row['izin'] }}/{{ $row['alpa'] }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="10" class="text-center">Belum ada data siswa yang memenuhi kriteria peringkat.</td>
            </tr>
        @endforelse
    </tbody>
</table>

<table class="ttd">
    <tr>
        <td style="width: 65%;"></td>
        <td style="width: 35%;">
            {{ $sekolah?->kabupaten ?? '' }}, {{ $tanggal }}<br>
            Kepala Sekolah,<br><br><br><br>
            <strong><u>{{ $kepsek?->nama_lengkap ?? '........................................' }}</u></strong><br>
            @if ($kepsek?->nip)
                NIP. {{ $kepsek->nip }}
            @endif
        </td>
    </tr>
</table>
</body>
</html>
