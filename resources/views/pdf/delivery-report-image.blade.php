@php
    $rows = $rows ?? [];
    $categoryBreakdown = $categoryBreakdown ?? [];
    $monthlyBreakdown = $monthlyBreakdown ?? [];
    $metrics = $metrics ?? [
        'total_cases' => 0,
        'primi_count' => 0,
        'g2_count' => 0,
        'g3_count' => 0,
        'g4_count' => 0,
        'g5_count' => 0,
        'mtp_count' => 0,
        'twins_count' => 0,
        'lscs_count' => 0,
        'normal_count' => 0,
        'sterilisation_count' => 0,
        'total_babies' => 0,
        'male_babies' => 0,
        'female_babies' => 0,
    ];
    $periodLabel = $periodLabel ?? 'All Dates';
    $categoryLabel = $categoryLabel ?? 'All Categories';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Guru Hospital — Delivery Report ({{ $categoryLabel }})</title>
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
        @if(!empty($isPdf))
        @page {
            size: A4 landscape;
            margin: 9mm 9mm 13mm 9mm;
        }
        @endif
        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        html, body {
            margin: 0;
            padding: 0;
            background: {{ !empty($isPdf) ? '#ffffff' : '#f8fafc' }};
            font-family: 'Open Sans', 'Segoe UI', Arial, sans-serif;
            color: #0f172a;
            -webkit-font-smoothing: antialiased;
        }
        .report-sheet {
            width: {{ !empty($isPdf) ? '100%' : '1580px' }};
            background: #ffffff;
            padding: {{ !empty($isPdf) ? '0' : '24px 28px 22px 28px' }};
        }
        .header-band {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2.5px solid #9d174d;
            padding-bottom: 10px;
            margin-bottom: 12px;
        }
        .header-left { display: flex; align-items: center; gap: 14px; }
        .header-logo { height: 46px; width: auto; object-fit: contain; }
        .hospital-title { font-size: {{ !empty($isPdf) ? '14.5pt' : '19px' }}; font-weight: 700; color: #9d174d; letter-spacing: -0.01em; margin: 0 0 2px 0; }
        .report-subtitle { font-size: {{ !empty($isPdf) ? '9pt' : '12.5px' }}; color: #475569; margin: 0; }
        .header-right { text-align: right; font-size: {{ !empty($isPdf) ? '8pt' : '11.5px' }}; color: #334155; line-height: 1.45; }
        .period-pill {
            display: inline-block;
            background: #fdf2f8;
            color: #9d174d;
            border: 1px solid #fbcfe8;
            border-radius: 6px;
            padding: 3px 10px;
            font-weight: 700;
            font-size: {{ !empty($isPdf) ? '8.5pt' : '12px' }};
            margin-bottom: 3px;
        }

        .kpi-strip {
            display: grid;
            grid-template-columns: repeat(8, minmax(0, 1fr));
            gap: 8px;
            margin-bottom: 14px;
        }
        .kpi-card {
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: {{ !empty($isPdf) ? '6px 8px' : '9px 10px' }};
            background: #f8fafc;
        }
        .kpi-lbl { font-size: {{ !empty($isPdf) ? '6.8pt' : '10px' }}; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; }
        .kpi-val { font-size: {{ !empty($isPdf) ? '12.5pt' : '18px' }}; font-weight: 700; color: #0f172a; margin-top: 2px; }
        .kpi-sub { font-size: {{ !empty($isPdf) ? '6.8pt' : '10px' }}; color: #64748b; margin-top: 1px; }

        .section-title {
            font-size: {{ !empty($isPdf) ? '9.5pt' : '13px' }};
            font-weight: 700;
            color: #0f172a;
            margin: 0 0 6px 0;
        }
        table.summary-table,
        table.detail-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: {{ !empty($isPdf) ? '7.8pt' : '11px' }};
            margin-bottom: 14px;
        }
        table.summary-table thead,
        table.detail-table thead { display: table-header-group; }
        table.summary-table tbody tr,
        table.detail-table tbody tr { break-inside: avoid; page-break-inside: avoid; }
        table.summary-table th,
        table.detail-table th {
            background: #831843;
            color: #ffffff;
            text-align: left;
            font-size: {{ !empty($isPdf) ? '7pt' : '10px' }};
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            padding: {{ !empty($isPdf) ? '4px 6px' : '7px 8px' }};
            border: 1px solid #6b1236;
        }
        table.summary-table td,
        table.detail-table td {
            padding: {{ !empty($isPdf) ? '4px 6px' : '7px 8px' }};
            border: 1px solid #cbd5e1;
            vertical-align: top;
            word-wrap: break-word;
            line-height: 1.35;
        }
        table.summary-table tbody tr:nth-child(even) td,
        table.detail-table tbody tr:nth-child(even) td { background: #f8fafc; }
        table.summary-table tfoot td {
            background: #fdf2f8;
            font-weight: 700;
            border: 1px solid #cbd5e1;
            padding: {{ !empty($isPdf) ? '4px 6px' : '7px 8px' }};
        }

        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .pt-name { font-weight: 700; color: #0f172a; font-size: {{ !empty($isPdf) ? '8pt' : '11.5px' }}; }
        .meta-line { font-size: {{ !empty($isPdf) ? '7pt' : '10px' }}; color: #475569; margin-top: 1px; }
        .mono { font-family: Consolas, 'Courier New', monospace; font-weight: 600; color: #0f172a; }

        .cat-badge {
            display: inline-block;
            border-radius: 5px;
            padding: 2px 7px;
            font-size: {{ !empty($isPdf) ? '7pt' : '10px' }};
            font-weight: 700;
            text-transform: uppercase;
        }
        .cat-primi { background: #fce7f3; color: #9d174d; border: 1px solid #f9a8d4; }
        .cat-g2 { background: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc; }
        .cat-g3 { background: #ede9fe; color: #6d28d9; border: 1px solid #c4b5fd; }
        .cat-g4 { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
        .cat-g5 { background: #ffedd5; color: #9a3412; border: 1px solid #fdba74; }
        .cat-mtp { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        .cat-twins { background: #f3e8ff; color: #6b21a8; border: 1px solid #d8b4fe; }
        .cat-other { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }

        .footer-bar {
            margin-top: 8px;
            padding-top: 7px;
            border-top: 1px solid #cbd5e1;
            display: flex;
            justify-content: space-between;
            font-size: {{ !empty($isPdf) ? '7.5pt' : '10.5px' }};
            color: #64748b;
        }
    </style>
</head>
<body>
<div class="report-sheet">
    <div class="header-band">
        <div class="header-left">
            @if(!empty($logoDataUri))
                <img src="{{ $logoDataUri }}" alt="Guru Hospital" class="header-logo" />
            @endif
            <div>
                <h1 class="hospital-title">GURU HOSPITAL — DELIVERY &amp; OBSTETRIC CLASSIFICATION REPORT</h1>
                <p class="report-subtitle">Obstetric Census Register by Primi, G2, G3, G4, G5, MTP &amp; Twins with Delivery Mode Breakdown</p>
            </div>
        </div>
        <div class="header-right">
            <div class="period-pill">{{ $periodLabel }} &bull; {{ $categoryLabel }}</div>
            <div>Generated: {{ now('Asia/Kolkata')->format('d.m.Y h:i A') }} IST</div>
        </div>
    </div>

    <div class="kpi-strip">
        <div class="kpi-card">
            <div class="kpi-lbl">Total Cases</div>
            <div class="kpi-val">{{ $metrics['total_cases'] }}</div>
            <div class="kpi-sub">{{ $metrics['total_babies'] }} Babies ({{ $metrics['male_babies'] }}M/{{ $metrics['female_babies'] }}F)</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Primi (G1)</div>
            <div class="kpi-val" style="color: #9d174d;">{{ $metrics['primi_count'] }}</div>
            <div class="kpi-sub">Primigravida</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">G2 Cases</div>
            <div class="kpi-val" style="color: #0369a1;">{{ $metrics['g2_count'] }}</div>
            <div class="kpi-sub">Gravida 2</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">G3 Cases</div>
            <div class="kpi-val" style="color: #6d28d9;">{{ $metrics['g3_count'] }}</div>
            <div class="kpi-sub">Gravida 3</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">G4 Cases</div>
            <div class="kpi-val" style="color: #92400e;">{{ $metrics['g4_count'] }}</div>
            <div class="kpi-sub">Gravida 4</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">G5 Cases</div>
            <div class="kpi-val" style="color: #9a3412;">{{ $metrics['g5_count'] }}</div>
            <div class="kpi-sub">Gravida 5 / 5+</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">MTP Cases</div>
            <div class="kpi-val" style="color: #991b1b;">{{ $metrics['mtp_count'] }}</div>
            <div class="kpi-sub">Med. Termination</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Twins Cases</div>
            <div class="kpi-val" style="color: #6b21a8;">{{ $metrics['twins_count'] ?? 0 }}</div>
            <div class="kpi-sub">Twin Deliveries</div>
        </div>
    </div>

    <div class="section-title">1. Category-Wise Delivery, MTP &amp; Twins Summary Matrix</div>
    <table class="summary-table">
        <thead>
            <tr>
                <th style="width: 23%;">Obstetric Classification</th>
                <th class="num" style="width: 9%;">Total</th>
                <th class="num" style="width: 8%;">Share %</th>
                <th class="num" style="width: 10%;">LSCS</th>
                <th class="num" style="width: 11%;">Normal / FTND</th>
                <th class="num" style="width: 10%;">MTP / Evac.</th>
                <th class="num" style="width: 9%;">Twins</th>
                <th class="num" style="width: 9%;">Steril.</th>
                <th class="num" style="width: 11%;">Babies (M/F)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($categoryBreakdown as $item)
                <tr>
                    <td>
                        <span class="cat-badge cat-{{ $item['key'] }}">{{ $item['label'] }}</span>
                        <span class="meta-line" style="margin-left: 6px;">{{ $item['description'] }}</span>
                    </td>
                    <td class="num"><strong>{{ $item['total'] }}</strong></td>
                    <td class="num">{{ number_format($item['share_pct'], 1) }}%</td>
                    <td class="num">{{ $item['lscs_count'] }}</td>
                    <td class="num">{{ $item['normal_count'] }}</td>
                    <td class="num">{{ $item['mtp_mode_count'] }}</td>
                    <td class="num" style="color: #6b21a8; font-weight: 700;">{{ $item['twins_count'] ?? 0 }}</td>
                    <td class="num">{{ $item['sterilisation_count'] }}</td>
                    <td class="num">{{ $item['babies_count'] }} ({{ $item['male_babies'] }}M / {{ $item['female_babies'] }}F)</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td>TOTAL MATCHING RECORDS</td>
                <td class="num">{{ $metrics['total_cases'] }}</td>
                <td class="num">{{ $metrics['total_cases'] > 0 ? '100.0%' : '0.0%' }}</td>
                <td class="num">{{ $metrics['lscs_count'] }}</td>
                <td class="num">{{ $metrics['normal_count'] }}</td>
                <td class="num">{{ $metrics['mtp_count'] }}</td>
                <td class="num" style="color: #6b21a8;">{{ $metrics['twins_count'] ?? 0 }}</td>
                <td class="num">{{ $metrics['sterilisation_count'] }}</td>
                <td class="num">{{ $metrics['total_babies'] }} ({{ $metrics['male_babies'] }}M / {{ $metrics['female_babies'] }}F)</td>
            </tr>
            @if(!empty($twinsSummary))
                <tr style="background: #faf5ff;">
                    <td>
                        <span class="cat-badge cat-twins">Twins Subset</span>
                        <span class="meta-line" style="margin-left: 6px;">Multiple birth cases across Primi / G2–G5</span>
                    </td>
                    <td class="num">{{ $twinsSummary['total'] ?? 0 }}</td>
                    <td class="num">{{ number_format($twinsSummary['share_pct'] ?? 0, 1) }}%</td>
                    <td class="num">{{ $twinsSummary['lscs_count'] ?? 0 }}</td>
                    <td class="num">{{ $twinsSummary['normal_count'] ?? 0 }}</td>
                    <td class="num">{{ $twinsSummary['mtp_mode_count'] ?? 0 }}</td>
                    <td class="num">{{ $twinsSummary['twins_count'] ?? 0 }}</td>
                    <td class="num">{{ $twinsSummary['sterilisation_count'] ?? 0 }}</td>
                    <td class="num">{{ $twinsSummary['babies_count'] ?? 0 }} ({{ $twinsSummary['male_babies'] ?? 0 }}M / {{ $twinsSummary['female_babies'] ?? 0 }}F)</td>
                </tr>
            @endif
        </tfoot>
    </table>

    @if(!empty($monthlyBreakdown))
        <div class="section-title">2. Month-Wise Obstetric Breakdown (Primi, G2, G3, G4, G5, MTP &amp; Twins)</div>
        <table class="summary-table">
            <thead>
                <tr>
                    <th style="width: 17%;">Month</th>
                    <th class="num" style="width: 7%;">Total</th>
                    <th class="num" style="width: 7%;">Primi</th>
                    <th class="num" style="width: 6%;">G2</th>
                    <th class="num" style="width: 6%;">G3</th>
                    <th class="num" style="width: 6%;">G4</th>
                    <th class="num" style="width: 6%;">G5</th>
                    <th class="num" style="width: 7%;">MTP</th>
                    <th class="num" style="width: 7%;">Twins</th>
                    <th class="num" style="width: 8%;">LSCS</th>
                    <th class="num" style="width: 9%;">Normal</th>
                    <th class="num" style="width: 14%;">Babies (M / F)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($monthlyBreakdown as $mb)
                    <tr style="{{ ($filters['month'] ?? 'all') === $mb['month_key'] ? 'background: #fdf2f8; font-weight: 700;' : '' }}">
                        <td><strong>{{ $mb['month_label'] }}</strong></td>
                        <td class="num"><strong>{{ $mb['total_cases'] }}</strong></td>
                        <td class="num">{{ $mb['primi_count'] }}</td>
                        <td class="num">{{ $mb['g2_count'] }}</td>
                        <td class="num">{{ $mb['g3_count'] }}</td>
                        <td class="num">{{ $mb['g4_count'] }}</td>
                        <td class="num">{{ $mb['g5_count'] }}</td>
                        <td class="num" style="color: #991b1b;">{{ $mb['mtp_count'] }}</td>
                        <td class="num" style="color: #6b21a8; font-weight: 700;">{{ $mb['twins_count'] }}</td>
                        <td class="num">{{ $mb['lscs_count'] }}</td>
                        <td class="num">{{ $mb['normal_count'] }}</td>
                        <td class="num">{{ $mb['babies_count'] }} ({{ $mb['male_babies'] }}M / {{ $mb['female_babies'] }}F)</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="section-title">{{ !empty($monthlyBreakdown) ? '3.' : '2.' }} Patient-Wise Obstetric &amp; MTP Case Register ({{ count($rows) }} Records)</div>
    <table class="detail-table">
        <thead>
            <tr>
                <th style="width: 4%; text-align: center;">S.No</th>
                <th style="width: 11%;">Category</th>
                <th style="width: 18%;">Mother Details</th>
                <th style="width: 13%;">Dates (DOA / Proc / DOD)</th>
                <th style="width: 20%;">Obstetric Diagnosis &amp; ICD</th>
                <th style="width: 16%;">Procedure / Mode</th>
                <th style="width: 10%;">Obstetric Team</th>
                <th style="width: 8%;">Babies</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $idx => $row)
                <tr>
                    <td style="text-align: center;">{{ $idx + 1 }}</td>
                    <td>
                        <span class="cat-badge cat-{{ $row['category'] }}">{{ $row['category_label'] }}</span>
                        @if(!empty($row['is_twins']))
                            <span class="cat-badge cat-twins" style="margin-top: 2px;">Twins</span>
                        @endif
                        @if(!empty($row['is_mtp']) && !empty($row['gravida_label']))
                            <div class="meta-line">Gravida: {{ $row['gravida_label'] }}</div>
                        @endif
                        @if(!empty($row['has_sterilisation']))
                            <div class="meta-line" style="color: #0369a1; font-weight: 700;">+ Sterilisation</div>
                        @endif
                    </td>
                    <td>
                        <div class="pt-name">{{ $row['patient_name'] }}</div>
                        <div class="meta-line">
                            @if(!empty($row['age'])) {{ $row['age'] }} Yrs &bull; @endif
                            UHID: <span class="mono">{{ $row['uhid'] ?: '—' }}</span>
                        </div>
                        <div class="meta-line">
                            IP: <span class="mono">{{ $row['ip_no'] ?: '—' }}</span> &bull;
                            MRD: <span class="mono">{{ $row['mrd_no'] ?: '—' }}</span>
                        </div>
                    </td>
                    <td>
                        @if(!empty($row['admission_date_display']))
                            <div class="meta-line">DOA: {{ $row['admission_date_display'] }}</div>
                        @endif
                        @if(!empty($row['delivery_date_display']))
                            <div class="meta-line">Del: <strong>{{ $row['delivery_date_display'] }}</strong></div>
                        @endif
                        @if(!empty($row['discharge_date_display']))
                            <div class="meta-line">DOD: {{ $row['discharge_date_display'] }}</div>
                        @endif
                    </td>
                    <td>
                        <div style="font-weight: 600;">{{ $row['diagnosis'] ?: '—' }}</div>
                        @if(!empty($row['icd_code']))
                            <div class="meta-line">ICD: <span class="mono">{{ $row['icd_code'] }}</span></div>
                        @endif
                    </td>
                    <td>
                        <div style="font-weight: 700;">{{ $row['procedure_done'] ?: '—' }}</div>
                        <div class="meta-line">{{ $row['delivery_mode_label'] }}</div>
                    </td>
                    <td>
                        <div class="meta-line" style="color: #0f172a; font-weight: 600;">{{ $row['surgeon'] ?: '—' }}</div>
                        @if(!empty($row['pediatrician_name']))
                            <div class="meta-line">Ped: {{ $row['pediatrician_name'] }}</div>
                        @endif
                    </td>
                    <td>
                        @if($row['babies_count'] > 0)
                            <div class="pt-name">{{ $row['babies_count'] }} Baby</div>
                            <div class="meta-line">{{ $row['male_babies'] }}M / {{ $row['female_babies'] }}F</div>
                        @elseif(!empty($row['is_mtp']))
                            <div class="meta-line" style="color: #991b1b;">MTP</div>
                        @else
                            <div class="meta-line">—</div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" style="text-align: center; padding: 20px; color: #64748b;">
                        No obstetric / delivery / MTP records match the selected filters.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer-bar">
        <div>Guru Hospital &mdash; Delivery &amp; MTP Report (Primi, G2, G3, G4, G5, MTP, Twins)</div>
        <div>
            Total: {{ $metrics['total_cases'] }} &bull;
            Primi: {{ $metrics['primi_count'] }} &bull;
            G2: {{ $metrics['g2_count'] }} &bull;
            G3: {{ $metrics['g3_count'] }} &bull;
            G4: {{ $metrics['g4_count'] }} &bull;
            G5: {{ $metrics['g5_count'] }} &bull;
            MTP: {{ $metrics['mtp_count'] }} &bull;
            Twins: {{ $metrics['twins_count'] ?? 0 }}
        </div>
    </div>
</div>
</body>
</html>
