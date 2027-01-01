@php
    $schema = $report['schema'] ?? [];
    $values = $report['values'] ?? [];
    $computed = $report['computed'] ?? [];
    $institutionName = $report['institution_name'] ?? 'GURU HOSPITAL, DHARMAPURI';
    $monthLabel = $report['month_label'] ?? '';
    $remarks = trim((string) ($report['remarks'] ?? ''));

    $fwByPage = collect($schema['fw_sections'] ?? [])->groupBy('page');
    $delByPage = collect($schema['delivery_sections'] ?? [])->groupBy('page');
    $demoByPage = collect($schema['demographic_sections'] ?? [])->groupBy('page');
    $mtpByPage = collect($schema['mtp_sections'] ?? [])->groupBy('page');

    $covDel = $schema['coverage_delivered'] ?? [];
    $covAb = $schema['coverage_abortions'] ?? [];
    $isPdf = !empty($isPdf);

    $val = static fn (string $sid, string $rk, string $col): int => (int) ($values["{$sid}.{$rk}.{$col}"] ?? 0);
    $rowTot = static fn (string $sid, string $rk): int => (int) ($computed['row_totals']["{$sid}.{$rk}"] ?? 0);
    $secSub = static fn (string $sid, string $rk): array => $computed['sections'][$sid]['subtotal_rows'][$rk] ?? ['cols' => [], 'total' => 0];
    $secTot = static fn (string $sid, string $tk): array => $computed['sections'][$sid]['totals'][$tk] ?? ['cols' => [], 'total' => 0];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Family Welfare Monthly Progress Report — {{ $monthLabel }}</title>
    <style>
        @if(is_file(public_path('fonts/OpenSans-Regular.ttf')))
        @font-face {
            font-family: 'Open Sans';
            font-style: normal;
            font-weight: 400;
            src: url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/OpenSans-Regular.ttf'))) }}') format('truetype');
        }
        @endif
        @if(is_file(public_path('fonts/OpenSans-Bold.ttf')))
        @font-face {
            font-family: 'Open Sans';
            font-style: normal;
            font-weight: 700;
            src: url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/OpenSans-Bold.ttf'))) }}') format('truetype');
        }
        @endif

        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        html, body {
            margin: 0;
            padding: 0;
            background: {{ $isPdf ? '#ffffff' : '#f1f5f9' }};
            font-family: 'Open Sans', Arial, sans-serif;
            color: #000000;
            font-size: {{ $isPdf ? '8pt' : '11.5px' }};
            line-height: 1.25;
        }
        .report-sheet {
            width: {{ $isPdf ? '100%' : '1180px' }};
            margin: 0 auto;
            background: #ffffff;
            padding: {{ $isPdf ? '0' : '22px 28px' }};
        }
        .page-break {
            {{ $isPdf ? 'page-break-before: always; break-before: page;' : 'margin-top: 26px; padding-top: 20px; border-top: 2px dashed #94a3b8;' }}
        }
        .gov-header {
            text-align: center;
            border: 1.5px solid #000000;
            border-bottom: none;
            padding: 6px 8px;
            background: #f8fafc;
        }
        .gov-header-title {
            font-size: {{ $isPdf ? '9.8pt' : '14px' }};
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            margin: 0;
        }
        .gov-header-sub {
            font-size: {{ $isPdf ? '8.5pt' : '12px' }};
            font-weight: 700;
            margin: 2px 0 0 0;
        }
        .meta-bar {
            width: 100%;
            border-collapse: collapse;
            border: 1.5px solid #000000;
            border-bottom: none;
        }
        .meta-bar td {
            padding: 5px 8px;
            font-size: {{ $isPdf ? '8.2pt' : '11.8px' }};
            font-weight: 700;
            border: 1px solid #000000;
            background: #ffffff;
        }
        .section-heading {
            text-align: center;
            font-size: {{ $isPdf ? '9pt' : '12.8px' }};
            font-weight: 700;
            margin: 10px 0 4px 0;
            color: #000000;
        }
        .section-heading.first { margin-top: 0; }
        table.fw-tbl {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 5px;
            table-layout: fixed;
        }
        table.fw-tbl th,
        table.fw-tbl td {
            border: 1px solid #000000;
            padding: {{ $isPdf ? '2.2px 4px' : '4px 6px' }};
            vertical-align: middle;
            word-wrap: break-word;
            font-size: {{ $isPdf ? '6.9pt' : '11px' }};
            line-height: 1.18;
        }
        table.fw-tbl th {
            background: #e2e8f0;
            font-weight: 700;
            text-align: center;
        }
        .sl-col { width: 6%; text-align: center; }
        .part-col { width: 64%; text-align: left; }
        .val-col { width: 10%; text-align: center; font-variant-numeric: tabular-nums; }
        .tot-col { width: 10%; text-align: center; font-weight: 700; font-variant-numeric: tabular-nums; }
        .single-col { width: 30%; text-align: center; font-variant-numeric: tabular-nums; }
        .row-sec-title td {
            font-weight: 700;
            background: #f1f5f9;
        }
        .row-header td {
            font-weight: 700;
            background: #f8fafc;
        }
        .row-total td {
            font-weight: 700;
            background: #f1f5f9;
        }
        .row-bold td {
            font-weight: 700;
        }
        .indent {
            padding-left: 14px !important;
        }
        .repeat-head td {
            font-weight: 700;
            text-align: center;
            background: #e2e8f0;
        }
        .demo-tbl th, .demo-tbl td {
            font-size: {{ $isPdf ? '6.2pt' : '9.8px' }};
            padding: {{ $isPdf ? '2.3px 2px' : '4px 3px' }};
            text-align: center;
            word-wrap: normal;
            overflow-wrap: normal;
        }
        .demo-tbl td.lbl-left { text-align: left; padding-left: 4px; }
        .demo-tbl .demo-lbl-col { width: 22%; }
        .demo-tbl .demo-sl-col { width: 4%; font-weight: 700; }
        .cov-tbl th, .cov-tbl td {
            font-size: {{ $isPdf ? '5.7pt' : '9.5px' }};
            padding: {{ $isPdf ? '2.5px 1.5px' : '4px 3px' }};
            text-align: center;
            word-wrap: normal;
            overflow-wrap: normal;
        }
        .cov-tbl td.lbl-left { text-align: left; padding-left: 4px; }
        .cov-tbl .cov-cat-col { width: 10.4%; }
        .sig-grid {
            display: table;
            width: 100%;
            margin-top: 24px;
            table-layout: fixed;
        }
        .sig-cell {
            display: table-cell;
            text-align: center;
            vertical-align: bottom;
            padding: 0 12px;
            font-size: {{ $isPdf ? '7.8pt' : '11px' }};
        }
        .sig-line {
            border-top: 1px solid #000000;
            padding-top: 4px;
            margin-top: 28px;
            font-weight: 700;
        }
        .remarks-box {
            border: 1px solid #000000;
            padding: 5px 8px;
            margin-top: 10px;
            font-size: {{ $isPdf ? '7.3pt' : '10.6px' }};
        }
        .scope-note {
            font-size: {{ $isPdf ? '6.6pt' : '9.8px' }};
            color: #334155;
            text-align: right;
            margin-top: 2px;
        }
        tr { page-break-inside: avoid; break-inside: avoid; }
        .avoid-break { page-break-inside: avoid; break-inside: avoid; }
        .mini-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: {{ $isPdf ? '7pt' : '10px' }};
            color: #334155;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 3px;
            margin-bottom: 6px;
        }
        .logo-sm { height: 22px; width: auto; object-fit: contain; }
    </style>
</head>
<body>
<div class="report-sheet">

    {{-- ======================== PAGE 1 ======================== --}}
    <div>
        <div class="gov-header">
            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                <div style="width:70px; text-align:left;">
                    @if(!empty($logoDataUri))
                        <img src="{{ $logoDataUri }}" alt="Guru Hospital" style="height:28px; width:auto; object-fit:contain;" />
                    @endif
                </div>
                <div style="flex:1;">
                    <p class="gov-header-title">INSTITUTIONAL MONTHLY PROGRESS REPORT ON FAMILY WELFARE PROGRAMME</p>
                    <p class="gov-header-sub">(PRIVATE FACILITIES)</p>
                </div>
                <div style="width:70px; text-align:right; font-size:{{ $isPdf ? '6.5pt' : '9.5px' }}; color:#334155;">
                    During the<br/>Month Only
                </div>
            </div>
        </div>
        <table class="meta-bar">
            <tr>
                <td style="width:66%;">Name of the Institution: {{ $institutionName }}</td>
                <td style="width:34%;">Month: {{ $monthLabel }}</td>
            </tr>
        </table>

        <table class="fw-tbl">
            <colgroup>
                <col style="width:6%;" />
                <col style="width:64%;" />
                <col style="width:10%;" />
                <col style="width:10%;" />
                <col style="width:10%;" />
            </colgroup>
            <thead>
                <tr>
                    <th class="sl-col" rowspan="2">Sl. No.</th>
                    <th rowspan="2">Particulars</th>
                    <th colspan="3">During the Month</th>
                </tr>
                <tr>
                    <th class="val-col">Rural</th>
                    <th class="val-col">Urban</th>
                    <th class="tot-col">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($fwByPage->get(1, collect()) as $section)
                    @php
                        $sid = $section['id'];
                        $cols = $section['columns'];
                    @endphp
                    @if(!empty($section['repeat_header']))
                        <tr class="repeat-head">
                            <td class="sl-col">{{ $section['sl'] }}</td>
                            <td style="text-align:left;">{{ $section['title'] }}</td>
                            <td class="val-col">{{ $cols[0]['label'] }}</td>
                            <td class="val-col">{{ $cols[1]['label'] }}</td>
                            <td class="tot-col">Total</td>
                        </tr>
                    @elseif(!empty($section['title']))
                        <tr class="row-sec-title">
                            <td class="sl-col">{{ $section['sl'] }}</td>
                            <td colspan="4">{{ $section['title'] }}</td>
                        </tr>
                    @endif

                    @foreach($section['rows'] as $row)
                        @php $rk = $row['key']; @endphp
                        @if(!empty($row['is_total']))
                            @php $sub = $secSub($sid, $rk); @endphp
                            <tr class="row-total">
                                <td class="sl-col">{{ $row['sl'] }}</td>
                                <td>{{ $row['label'] }}</td>
                                <td class="val-col" style="text-align:center;">{{ $sub['cols'][$cols[0]['key']] ?? 0 }}</td>
                                <td class="val-col" style="text-align:center;">{{ $sub['cols'][$cols[1]['key']] ?? 0 }}</td>
                                <td class="tot-col">{{ $sub['total'] ?? 0 }}</td>
                            </tr>
                        @else
                            <tr class="{{ !empty($row['bold']) ? 'row-bold' : '' }}">
                                <td class="sl-col">{{ $row['sl'] }}</td>
                                <td>{{ $row['label'] }}</td>
                                <td class="val-col">{{ $val($sid, $rk, $cols[0]['key']) }}</td>
                                <td class="val-col">{{ $val($sid, $rk, $cols[1]['key']) }}</td>
                                <td class="tot-col">{{ $rowTot($sid, $rk) }}</td>
                            </tr>
                        @endif
                    @endforeach

                    @foreach($section['totals'] as $tot)
                        @php $td = $secTot($sid, $tot['key']); @endphp
                        <tr class="row-total">
                            <td class="sl-col">{{ $tot['sl'] }}</td>
                            <td>{{ $tot['label'] }}</td>
                            <td class="val-col">{{ $td['cols'][$cols[0]['key']] ?? 0 }}</td>
                            <td class="val-col">{{ $td['cols'][$cols[1]['key']] ?? 0 }}</td>
                            <td class="tot-col">{{ $td['total'] ?? 0 }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- ======================== PAGE 2 ======================== --}}
    <div class="page-break">
        <div class="mini-header">
            <span><strong>{{ $institutionName }}</strong> — Family Welfare Monthly Progress Report</span>
            <span>Month: <strong>{{ $monthLabel }}</strong> (During the Month)</span>
        </div>

        <table class="fw-tbl">
            <colgroup>
                <col style="width:6%;" />
                <col style="width:64%;" />
                <col style="width:10%;" />
                <col style="width:10%;" />
                <col style="width:10%;" />
            </colgroup>
            <thead>
                <tr>
                    <th class="sl-col" rowspan="2">Sl. No.</th>
                    <th rowspan="2">Particulars</th>
                    <th colspan="3">During the Month</th>
                </tr>
                <tr>
                    <th class="val-col">Rural</th>
                    <th class="val-col">Urban</th>
                    <th class="tot-col">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($fwByPage->get(2, collect()) as $section)
                    @php
                        $sid = $section['id'];
                        $cols = $section['columns'];
                    @endphp
                    @if(!empty($section['title']))
                        <tr class="row-sec-title">
                            <td class="sl-col">{{ $section['sl'] }}</td>
                            <td colspan="4">{{ $section['title'] }}</td>
                        </tr>
                    @endif
                    @foreach($section['rows'] as $row)
                        @php $rk = $row['key']; @endphp
                        <tr class="{{ !empty($row['bold']) ? 'row-bold' : '' }}">
                            <td class="sl-col">{{ $row['sl'] }}</td>
                            <td>{{ $row['label'] }}</td>
                            <td class="val-col">{{ $val($sid, $rk, $cols[0]['key']) }}</td>
                            <td class="val-col">{{ $val($sid, $rk, $cols[1]['key']) }}</td>
                            <td class="tot-col">{{ $rowTot($sid, $rk) }}</td>
                        </tr>
                    @endforeach
                    @foreach($section['totals'] as $tot)
                        @php $td = $secTot($sid, $tot['key']); @endphp
                        <tr class="row-total">
                            <td class="sl-col">{{ $tot['sl'] }}</td>
                            <td>{{ $tot['label'] }}</td>
                            <td class="val-col">{{ $td['cols'][$cols[0]['key']] ?? 0 }}</td>
                            <td class="val-col">{{ $td['cols'][$cols[1]['key']] ?? 0 }}</td>
                            <td class="tot-col">{{ $td['total'] ?? 0 }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>

        <div class="section-heading">Institutional Delivery Report</div>
        <table class="fw-tbl">
            <colgroup>
                <col style="width:6%;" />
                <col style="width:64%;" />
                <col style="width:10%;" />
                <col style="width:10%;" />
                <col style="width:10%;" />
            </colgroup>
            <thead>
                <tr>
                    <th class="sl-col" rowspan="2">Sl. No.</th>
                    <th rowspan="2">Particulars</th>
                    <th colspan="3">During the Month</th>
                </tr>
                <tr>
                    <th class="val-col">Male</th>
                    <th class="val-col">Female</th>
                    <th class="tot-col">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($delByPage->get(2, collect()) as $section)
                    @php
                        $sid = $section['id'];
                        $cols = $section['columns'];
                    @endphp
                    <tr class="row-sec-title">
                        <td class="sl-col">{{ $section['sl'] }}</td>
                        <td colspan="4">{{ $section['title'] }}</td>
                    </tr>
                    @foreach($section['rows'] as $row)
                        <tr>
                            <td class="sl-col">{{ $row['sl'] }}</td>
                            <td>{{ $row['label'] }}</td>
                            <td class="val-col">{{ $val($sid, $row['key'], 'male') }}</td>
                            <td class="val-col">{{ $val($sid, $row['key'], 'female') }}</td>
                            <td class="tot-col">{{ $rowTot($sid, $row['key']) }}</td>
                        </tr>
                    @endforeach
                    @foreach($section['totals'] as $tot)
                        @php $td = $secTot($sid, $tot['key']); @endphp
                        <tr class="row-total">
                            <td class="sl-col"></td>
                            <td>{{ $tot['label'] }}</td>
                            <td class="val-col">{{ $td['cols']['male'] ?? 0 }}</td>
                            <td class="val-col">{{ $td['cols']['female'] ?? 0 }}</td>
                            <td class="tot-col">{{ $td['total'] ?? 0 }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- ======================== PAGE 3 ======================== --}}
    <div class="page-break">
        <div class="mini-header">
            <span><strong>{{ $institutionName }}</strong> — Institutional Delivery &amp; Demographic Classification</span>
            <span>Month: <strong>{{ $monthLabel }}</strong> (During the Month)</span>
        </div>

        <table class="fw-tbl">
            <colgroup>
                <col style="width:6%;" />
                <col style="width:64%;" />
                <col style="width:10%;" />
                <col style="width:10%;" />
                <col style="width:10%;" />
            </colgroup>
            <thead>
                <tr>
                    <th class="sl-col">Sl. No.</th>
                    <th>Particulars</th>
                    <th class="val-col">Male</th>
                    <th class="val-col">Female</th>
                    <th class="tot-col">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($delByPage->get(3, collect()) as $section)
                    @php
                        $sid = $section['id'];
                        $isSingle = !empty($section['single_column']);
                    @endphp
                    @if($isSingle)
                        <tr class="row-sec-title">
                            <td class="sl-col"></td>
                            <td>{{ $section['title'] }}</td>
                            <td colspan="3" style="text-align:center;">During the Month</td>
                        </tr>
                        @foreach($section['rows'] as $row)
                            <tr>
                                <td class="sl-col">{{ $row['sl'] }}</td>
                                <td>{{ $row['label'] }}</td>
                                <td colspan="3" style="text-align:center; font-variant-numeric:tabular-nums;">{{ $val($sid, $row['key'], 'count') }}</td>
                            </tr>
                        @endforeach
                        @foreach($section['totals'] as $tot)
                            @php $td = $secTot($sid, $tot['key']); @endphp
                            <tr class="row-total">
                                <td class="sl-col"></td>
                                <td>{{ $tot['label'] }}</td>
                                <td colspan="3" style="text-align:center;">{{ $td['total'] ?? 0 }}</td>
                            </tr>
                        @endforeach
                    @else
                        <tr class="row-sec-title">
                            <td class="sl-col">{{ $section['sl'] }}</td>
                            <td colspan="4">{{ $section['title'] }}</td>
                        </tr>
                        @foreach($section['rows'] as $row)
                            <tr>
                                <td class="sl-col">{{ $row['sl'] }}</td>
                                <td>{{ $row['label'] }}</td>
                                <td class="val-col">{{ $val($sid, $row['key'], 'male') }}</td>
                                <td class="val-col">{{ $val($sid, $row['key'], 'female') }}</td>
                                <td class="tot-col">{{ $rowTot($sid, $row['key']) }}</td>
                            </tr>
                        @endforeach
                        @foreach($section['totals'] as $tot)
                            @php $td = $secTot($sid, $tot['key']); @endphp
                            <tr class="row-total">
                                <td class="sl-col"></td>
                                <td>{{ $tot['label'] }}</td>
                                <td class="val-col">{{ $td['cols']['male'] ?? 0 }}</td>
                                <td class="val-col">{{ $td['cols']['female'] ?? 0 }}</td>
                                <td class="tot-col">{{ $td['total'] ?? 0 }}</td>
                            </tr>
                        @endforeach
                    @endif
                @endforeach
            </tbody>
        </table>

        <div class="section-heading">Institutional Family Welfare Acceptors - Demographic classification</div>
        @foreach($demoByPage->get(3, collect()) as $section)
            @php
                $sid = $section['id'];
                $cols = $section['columns'];
                $dData = $computed['demographics'][$sid] ?? ['rows' => [], 'totals' => []];
            @endphp
            <table class="fw-tbl demo-tbl avoid-break">
                <colgroup>
                    <col style="width:4%;" />
                    <col style="width:20%;" />
                    <col style="width:7.5%;" />
                    <col style="width:6.5%;" />
                    <col style="width:9.5%;" />
                    <col style="width:6.5%;" />
                    <col style="width:12%;" />
                    <col style="width:9%;" />
                    <col style="width:7.5%;" />
                    <col style="width:7.5%;" />
                    <col style="width:10%;" />
                </colgroup>
                <thead>
                    <tr>
                        <th class="demo-sl-col" rowspan="3">{{ $section['sl'] }}</th>
                        <th class="demo-lbl-col" rowspan="3">{{ $section['title'] }}</th>
                        <th colspan="9">DURING THE MONTH</th>
                    </tr>
                    <tr>
                        <th colspan="5">Sterilisation</th>
                        <th colspan="4">IUCD</th>
                    </tr>
                    <tr>
                        @foreach($cols as $c)
                            <th>{{ $c['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($section['rows'] as $row)
                        @php $rv = $dData['rows'][$row['key']] ?? []; @endphp
                        <tr class="{{ !empty($row['is_total']) ? 'row-total' : '' }}">
                            <td></td>
                            <td class="lbl-left">{{ $row['label'] }}</td>
                            @foreach($cols as $c)
                                <td style="{{ !empty($c['computed']) ? 'font-weight:700; background:#f8fafc;' : '' }}">{{ (int) ($rv[$c['key']] ?? 0) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    @foreach($section['totals'] as $tot)
                        @php $tv = $dData['totals'][$tot['key']] ?? []; @endphp
                        <tr class="row-total">
                            <td></td>
                            <td class="lbl-left">{{ $tot['label'] }}</td>
                            @foreach($cols as $c)
                                <td>{{ (int) ($tv[$c['key']] ?? 0) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    </div>

    {{-- ======================== PAGE 4 ======================== --}}
    <div class="page-break">
        <div class="mini-header">
            <span><strong>{{ $institutionName }}</strong> — Demographic Classification &amp; MTP Report</span>
            <span>Month: <strong>{{ $monthLabel }}</strong> (During the Month)</span>
        </div>

        @foreach($demoByPage->get(4, collect()) as $section)
            @php
                $sid = $section['id'];
                $cols = $section['columns'];
                $dData = $computed['demographics'][$sid] ?? ['rows' => [], 'totals' => []];
            @endphp
            <table class="fw-tbl demo-tbl avoid-break">
                <colgroup>
                    <col style="width:4%;" />
                    <col style="width:20%;" />
                    <col style="width:7.5%;" />
                    <col style="width:6.5%;" />
                    <col style="width:9.5%;" />
                    <col style="width:6.5%;" />
                    <col style="width:12%;" />
                    <col style="width:9%;" />
                    <col style="width:7.5%;" />
                    <col style="width:7.5%;" />
                    <col style="width:10%;" />
                </colgroup>
                <thead>
                    <tr>
                        <th class="demo-sl-col" rowspan="3">{{ $section['sl'] }}</th>
                        <th class="demo-lbl-col" rowspan="3">{{ $section['title'] }}</th>
                        <th colspan="9">DURING THE MONTH</th>
                    </tr>
                    <tr>
                        <th colspan="5">Sterilisation</th>
                        <th colspan="4">IUCD</th>
                    </tr>
                    <tr>
                        @foreach($cols as $c)
                            <th>{{ $c['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($section['rows'] as $row)
                        @php $rv = $dData['rows'][$row['key']] ?? []; @endphp
                        <tr class="{{ !empty($row['is_total']) ? 'row-total' : '' }}">
                            <td></td>
                            <td class="lbl-left">{{ $row['label'] }}</td>
                            @foreach($cols as $c)
                                <td style="{{ !empty($c['computed']) ? 'font-weight:700; background:#f8fafc;' : '' }}">{{ (int) ($rv[$c['key']] ?? 0) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    @foreach($section['totals'] as $tot)
                        @php $tv = $dData['totals'][$tot['key']] ?? []; @endphp
                        <tr class="row-total">
                            <td></td>
                            <td class="lbl-left">{{ $tot['label'] }}</td>
                            @foreach($cols as $c)
                                <td>{{ (int) ($tv[$c['key']] ?? 0) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach

        <div class="section-heading">Medical Termination of Pregnancy [MTP]</div>
        <table class="fw-tbl">
            <colgroup>
                <col style="width:6%;" />
                <col style="width:64%;" />
                <col style="width:10%;" />
                <col style="width:10%;" />
                <col style="width:10%;" />
            </colgroup>
            <thead>
                <tr>
                    <th class="sl-col" rowspan="2">Sl. No</th>
                    <th rowspan="2">Details</th>
                    <th colspan="3">During the Month</th>
                </tr>
                <tr>
                    <th class="val-col">Rural</th>
                    <th class="val-col">Urban</th>
                    <th class="tot-col">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($mtpByPage->get(4, collect()) as $section)
                    @php $sid = $section['id']; @endphp
                    @if(!empty($section['title']))
                        <tr class="row-sec-title">
                            <td class="sl-col">{{ $section['sl'] }}</td>
                            <td colspan="4">{{ $section['title'] }}</td>
                        </tr>
                    @endif
                    @foreach($section['rows'] as $row)
                        @if(!empty($row['is_header']))
                            <tr class="row-header">
                                <td class="sl-col">{{ $row['sl'] }}</td>
                                <td colspan="4">{{ $row['label'] }}</td>
                            </tr>
                        @else
                            <tr class="{{ !empty($row['bold']) ? 'row-bold' : '' }}">
                                <td class="sl-col">{{ $row['sl'] }}</td>
                                <td class="{{ !empty($row['indent']) ? 'indent' : '' }}">{{ $row['label'] }}</td>
                                <td class="val-col">{{ $val($sid, $row['key'], 'rural') }}</td>
                                <td class="val-col">{{ $val($sid, $row['key'], 'urban') }}</td>
                                <td class="tot-col">{{ $rowTot($sid, $row['key']) }}</td>
                            </tr>
                        @endif
                    @endforeach
                    @foreach($section['totals'] as $tot)
                        @php $td = $secTot($sid, $tot['key']); @endphp
                        <tr class="row-total">
                            <td class="sl-col"></td>
                            <td>{{ $tot['label'] }}</td>
                            <td class="val-col">{{ $td['cols']['rural'] ?? 0 }}</td>
                            <td class="val-col">{{ $td['cols']['urban'] ?? 0 }}</td>
                            <td class="tot-col">{{ $td['total'] ?? 0 }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- ======================== PAGE 5 ======================== --}}
    <div class="page-break">
        <div class="mini-header">
            <span><strong>{{ $institutionName }}</strong> — Medical Termination of Pregnancy [MTP] (Contd.)</span>
            <span>Month: <strong>{{ $monthLabel }}</strong> (During the Month)</span>
        </div>

        <table class="fw-tbl">
            <colgroup>
                <col style="width:6%;" />
                <col style="width:64%;" />
                <col style="width:10%;" />
                <col style="width:10%;" />
                <col style="width:10%;" />
            </colgroup>
            <thead>
                <tr>
                    <th class="sl-col" rowspan="2">Sl. No</th>
                    <th rowspan="2">Details</th>
                    <th colspan="3">During the Month</th>
                </tr>
                <tr>
                    <th class="val-col">Rural</th>
                    <th class="val-col">Urban</th>
                    <th class="tot-col">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($mtpByPage->get(5, collect()) as $section)
                    @php $sid = $section['id']; @endphp
                    @if(!empty($section['title']))
                        <tr class="row-sec-title">
                            <td class="sl-col">{{ $section['sl'] }}</td>
                            <td colspan="4">{{ $section['title'] }}</td>
                        </tr>
                    @endif
                    @foreach($section['rows'] as $row)
                        @php $rk = $row['key']; @endphp
                        @if(!empty($row['is_header']))
                            <tr class="row-header">
                                <td class="sl-col">{{ $row['sl'] }}</td>
                                <td colspan="4">{{ $row['label'] }}</td>
                            </tr>
                        @elseif(!empty($row['is_total']))
                            @php $sub = $secSub($sid, $rk); @endphp
                            <tr class="row-total">
                                <td class="sl-col"></td>
                                <td>{{ $row['label'] }}</td>
                                <td class="val-col">{{ $sub['cols']['rural'] ?? 0 }}</td>
                                <td class="val-col">{{ $sub['cols']['urban'] ?? 0 }}</td>
                                <td class="tot-col">{{ $sub['total'] ?? 0 }}</td>
                            </tr>
                        @else
                            <tr>
                                <td class="sl-col">{{ $row['sl'] }}</td>
                                <td>{{ $row['label'] }}</td>
                                <td class="val-col">{{ $val($sid, $rk, 'rural') }}</td>
                                <td class="val-col">{{ $val($sid, $rk, 'urban') }}</td>
                                <td class="tot-col">{{ $rowTot($sid, $rk) }}</td>
                            </tr>
                        @endif
                    @endforeach
                    @foreach($section['totals'] as $tot)
                        @php $td = $secTot($sid, $tot['key']); @endphp
                        <tr class="row-total">
                            <td class="sl-col"></td>
                            <td>{{ $tot['label'] }}</td>
                            <td class="val-col">{{ $td['cols']['rural'] ?? 0 }}</td>
                            <td class="val-col">{{ $td['cols']['urban'] ?? 0 }}</td>
                            <td class="tot-col">{{ $td['total'] ?? 0 }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- ======================== PAGE 6 (ONLY DURING THE MONTH) ======================== --}}
    <div class="page-break">
        <div class="mini-header">
            <span><strong>{{ $institutionName }}</strong> — MTP Complications &amp; Family Welfare Coverage</span>
            <span>Month: <strong>{{ $monthLabel }}</strong> (During the Month)</span>
        </div>

        <table class="fw-tbl">
            <colgroup>
                <col style="width:6%;" />
                <col style="width:64%;" />
                <col style="width:10%;" />
                <col style="width:10%;" />
                <col style="width:10%;" />
            </colgroup>
            <thead>
                <tr>
                    <th class="sl-col" rowspan="2">Sl. No</th>
                    <th rowspan="2">Details</th>
                    <th colspan="3">During the Month</th>
                </tr>
                <tr>
                    <th class="val-col">Rural</th>
                    <th class="val-col">Urban</th>
                    <th class="tot-col">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($mtpByPage->get(6, collect()) as $section)
                    @php $sid = $section['id']; @endphp
                    @foreach($section['rows'] as $row)
                        <tr class="row-bold">
                            <td class="sl-col">{{ $row['sl'] }}</td>
                            <td>{{ $row['label'] }}</td>
                            <td class="val-col">{{ $val($sid, $row['key'], 'rural') }}</td>
                            <td class="val-col">{{ $val($sid, $row['key'], 'urban') }}</td>
                            <td class="tot-col">{{ $rowTot($sid, $row['key']) }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>

        @php
            $cdId = $covDel['id'];
            $cdCols = $covDel['columns'];
            $cdData = $computed['coverage'][$cdId] ?? ['rows' => [], 'total' => []];
        @endphp
        <div class="section-heading" style="margin-top:16px;">{{ $covDel['title'] }}</div>
        <table class="fw-tbl avoid-break">
            <thead>
                <tr>
                    <th rowspan="2" style="width:24%;">Category</th>
                    <th rowspan="2" style="width:13%;">Total Deliveries</th>
                    <th rowspan="2" style="width:13%;">Sterilisation</th>
                    <th rowspan="2" style="width:12%;">PPIUCD</th>
                    <th colspan="2">No. of delivered mothers initiated FW method under</th>
                    <th rowspan="2" style="width:14%;">Total Coverage</th>
                </tr>
                <tr>
                    <th style="width:12%;">CHHAYA</th>
                    <th style="width:12%;">CONDOM</th>
                </tr>
            </thead>
            <tbody>
                @foreach($covDel['rows'] as $row)
                    @php $rv = $cdData['rows'][$row['key']] ?? []; @endphp
                    <tr>
                        <td style="font-weight:600;">{{ $row['label'] }}</td>
                        @foreach($cdCols as $c)
                            <td style="text-align:center; {{ !empty($c['computed']) ? 'font-weight:700; background:#f8fafc;' : '' }}">{{ (int) ($rv[$c['key']] ?? 0) }}</td>
                        @endforeach
                    </tr>
                @endforeach
                <tr class="row-total">
                    <td>Total</td>
                    @foreach($cdCols as $c)
                        <td style="text-align:center;">{{ (int) ($cdData['total'][$c['key']] ?? 0) }}</td>
                    @endforeach
                </tr>
            </tbody>
        </table>

        @php
            $caId = $covAb['id'];
            $caCols = $covAb['columns'];
            $caData = $computed['coverage'][$caId] ?? ['rows' => [], 'total' => []];
        @endphp
        <div class="section-heading" style="margin-top:18px;">{{ $covAb['title'] }}</div>
        <table class="fw-tbl cov-tbl avoid-break">
            <colgroup>
                <col style="width:10.4%;" />
                <col style="width:6.8%;" />
                <col style="width:5.3%;" />
                <col style="width:5.3%;" />
                <col style="width:6.0%;" />
                <col style="width:6.6%;" />
                <col style="width:7.8%;" />
                <col style="width:7.0%;" />
                <col style="width:6.8%;" />
                <col style="width:5.3%;" />
                <col style="width:5.3%;" />
                <col style="width:6.0%;" />
                <col style="width:6.6%;" />
                <col style="width:7.8%;" />
                <col style="width:7.0%;" />
            </colgroup>
            <thead>
                <tr>
                    <th class="cov-cat-col" rowspan="3">Category</th>
                    <th colspan="7">FW coverage in MTP (Induced Abortions)</th>
                    <th colspan="7">FW coverage in Abortions (Other than MTP)</th>
                </tr>
                <tr>
                    <th rowspan="2" style="width:6.8%;">Total MTP</th>
                    <th colspan="6">Coverage among Induced abortions (MTP)</th>
                    <th rowspan="2" style="width:6.8%;">Other than MTP</th>
                    <th colspan="6">Coverage among Other than MTP</th>
                </tr>
                <tr>
                    <th style="width:5.5%;">Ster.</th>
                    <th style="width:5.5%;">IUCD</th>
                    <th style="width:6%;">Antara</th>
                    <th style="width:6.4%;">Chhaya</th>
                    <th style="width:7.6%;">Condom</th>
                    <th style="width:7%;">Total Cov.</th>
                    <th style="width:5.5%;">Ster.</th>
                    <th style="width:5.5%;">IUCD</th>
                    <th style="width:6%;">Antara</th>
                    <th style="width:6.4%;">Chhaya</th>
                    <th style="width:7.6%;">Condom</th>
                    <th style="width:7%;">Total Cov.</th>
                </tr>
            </thead>
            <tbody>
                @foreach($covAb['rows'] as $row)
                    @php $rv = $caData['rows'][$row['key']] ?? []; @endphp
                    <tr>
                        <td class="lbl-left" style="font-weight:600;">{{ $row['label'] }}</td>
                        @foreach($caCols as $c)
                            <td style="{{ !empty($c['computed']) ? 'font-weight:700; background:#f8fafc;' : '' }}">{{ (int) ($rv[$c['key']] ?? 0) }}</td>
                        @endforeach
                    </tr>
                @endforeach
                <tr class="row-total">
                    <td class="lbl-left">Total</td>
                    @foreach($caCols as $c)
                        <td>{{ (int) ($caData['total'][$c['key']] ?? 0) }}</td>
                    @endforeach
                </tr>
            </tbody>
        </table>

        @if($remarks !== '')
            <div class="remarks-box">
                <strong>Remarks:</strong> {{ $remarks }}
            </div>
        @endif

        <div class="scope-note">
            Report Scope: <strong>During the Month ({{ $monthLabel }}) Only</strong> &bull;
            Deliveries &amp; births counted by birth date &amp; time; procedures counted by procedure/admission date.
            Generated on {{ now(config('app.timezone') ?: 'Asia/Kolkata')->format('d.m.Y h:i A') }}.
        </div>

        <div class="sig-grid avoid-break">
            <div class="sig-cell">
                <div class="sig-line">Prepared By (MRD / Staff Nurse)</div>
            </div>
            <div class="sig-cell">
                <div class="sig-line">Medical Officer / Consultant</div>
            </div>
            <div class="sig-cell">
                <div class="sig-line">Hospital Seal &amp; Date</div>
            </div>
        </div>
    </div>

</div>
</body>
</html>
