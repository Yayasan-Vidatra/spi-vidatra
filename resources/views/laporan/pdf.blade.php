{{-- PDF laporan gabungan (US-60). Isinya sama dengan H-19 (Laporan/Show.jsx); kaki halaman ditulis ReportPdf. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $report['kind'] }}: {{ $report['title'] }}</title>
    <style>
        @page { margin: 40px 42px 56px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; line-height: 1.4; color: #1a2233; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; word-wrap: break-word; }
        .kepala td { vertical-align: middle; padding-bottom: 10px; border-bottom: 1px solid #00309a; }
        .kepala .logo { width: 44px; }
        .kepala img { width: 34px; height: 34px; }
        .lembaga { font-size: 9px; font-weight: bold; }
        .rahasia { text-align: right; font-size: 9px; font-weight: bold; color: #a3261c; }
        h1 { font-size: 15px; margin: 14px 0 2px; }
        .jenis { color: #5a6373; font-size: 9px; margin: 0 0 10px; }
        h2 { font-size: 11px; margin: 18px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #cfd5df; page-break-after: avoid; }
        h3 { font-size: 9px; margin: 10px 0 3px; page-break-after: avoid; }
        .fakta td { padding: 2px 0; }
        .fakta .label { width: 120px; color: #5a6373; }
        .angka { margin-top: 10px; }
        .angka td { border: 1px solid #cfd5df; padding: 5px 6px; }
        .angka .nilai { font-size: 12px; font-weight: bold; }
        .kecil { color: #5a6373; font-size: 7.5px; }
        .catatan { margin: 2px 0 4px; color: #5a6373; }
        .data { table-layout: fixed; margin-bottom: 4px; }
        .data th { background: #eef1f6; font-size: 8px; padding: 4px 5px; border: 1px solid #cfd5df; }
        .data td { padding: 4px 5px; border: 1px solid #dfe3ea; }
        .data tr { page-break-inside: avoid; }
        .sukses { color: #14693a; }
        .peringatan { color: #8a4b00; }
        .bahaya { color: #a3261c; font-weight: bold; }
    </style>
</head>
<body>
    <table class="kepala">
        <tr>
            <td class="logo"><img src="{{ $logo }}" alt=""></td>
            <td><span class="lembaga">Satuan Pengawas Internal</span><br>Yayasan Vidatra</td>
            @if ($report['has_confidential'])
                <td class="rahasia">RAHASIA</td>
            @endif
        </tr>
    </table>

    <h1>{{ $report['title'] }}</h1>
    <p class="jenis">{{ $report['kind'] }} · Keadaan per {{ $exportedAt }}</p>

    <table class="fakta">
        @foreach ($report['facts'] as $fact)
            <tr><td class="label">{{ $fact['label'] }}</td><td>{!! nl2br(e($fact['value'])) !!}</td></tr>
        @endforeach
    </table>

    <table class="angka">
        <tr>
            @foreach ($report['totals'] as $total)
                <td><span class="nilai">{{ $total['value'] }}</span><br><span class="kecil">{{ $total['label'] }}</span></td>
            @endforeach
        </tr>
    </table>
    @if ($report['totals_note'])
        <p class="catatan">{{ $report['totals_note'] }}</p>
    @endif

    @foreach ($report['sections'] as $section)
        <h2>{{ $section['title'] }}</h2>
        @foreach ($section['tables'] as $table)
            @if ($table['title'])
                <h3>{{ $table['title'] }}</h3>
            @endif
            @foreach ($table['notes'] as $note)
                <p class="catatan">{{ $note }}</p>
            @endforeach
            @if ($table['rows'] !== [])
                <table class="data">
                    <thead>
                        <tr>
                            @foreach ($table['columns'] as $index => $column)
                                <th @if ($index === 0) style="width: 34%" @endif>{{ $column }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($table['rows'] as $row)
                            <tr>
                                {{-- Sesedikit mungkin elemen: tiap elemen memakan memori saat PDF disusun. --}}
                                @foreach ($row as $cell)
                                    <td>@if ($cell['tone'])<span class="{{ $cell['tone'] }}">{{ $cell['text'] }}</span>@else{{ $cell['text'] }}@endif @if ($cell['notes'] !== [])<br><span class="kecil">{!! implode('<br>', array_map(e(...), $cell['notes'])) !!}</span>@endif</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @elseif ($table['empty'])
                <p class="catatan">{{ $table['empty'] }}</p>
            @endif
        @endforeach
    @endforeach
</body>
</html>
