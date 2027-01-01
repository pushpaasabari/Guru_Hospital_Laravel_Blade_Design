@php
    $deliveries = $deliveries ?? collect();
    $metrics = $metrics ?? [
        'total_deliveries' => 0,
        'total_babies' => 0,
        'male_babies' => 0,
        'female_babies' => 0,
        'avg_weight_kg' => 0,
        'lscs_count' => 0,
        'normal_count' => 0,
    ];
    $filters = $filters ?? [];
    $periodLabel = $periodLabel ?? 'All Dates';

    $activeScopeTags = array_values(array_filter([
        !empty($filters['doctor']) ? 'Doctor: ' . $filters['doctor'] : null,
        !empty($filters['baby_sex']) ? 'Gender: ' . ucfirst((string) $filters['baby_sex']) : null,
        !empty($filters['delivery_type']) ? 'Type: ' . $filters['delivery_type'] : null,
        !empty($filters['search']) ? 'Search: ' . $filters['search'] : null,
    ]));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Guru Hospital — Birth Report ({{ $periodLabel }})</title>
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
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 14px;
        }
        .kpi-card {
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: {{ !empty($isPdf) ? '6px 10px' : '9px 12px' }};
            background: #f8fafc;
        }
        .kpi-lbl { font-size: {{ !empty($isPdf) ? '7pt' : '10px' }}; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; }
        .kpi-val { font-size: {{ !empty($isPdf) ? '13pt' : '18px' }}; font-weight: 700; color: #0f172a; margin-top: 2px; }
        .kpi-sub { font-size: {{ !empty($isPdf) ? '7pt' : '10px' }}; color: #64748b; margin-top: 1px; }

        table.birth-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: {{ !empty($isPdf) ? '8pt' : '11.5px' }};
        }
        table.birth-table thead { display: table-header-group; }
        table.birth-table tbody tr { break-inside: avoid; page-break-inside: avoid; }
        table.birth-table th {
            background: #831843;
            color: #ffffff;
            text-align: left;
            font-size: {{ !empty($isPdf) ? '7.2pt' : '10.5px' }};
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            padding: {{ !empty($isPdf) ? '5px 6px' : '8px 9px' }};
            border: 1px solid #6b1236;
            vertical-align: middle;
        }
        table.birth-table td {
            padding: {{ !empty($isPdf) ? '5px 6px' : '8px 9px' }};
            border: 1px solid #cbd5e1;
            vertical-align: top;
            word-wrap: break-word;
            line-height: 1.38;
        }
        table.birth-table tbody tr:nth-child(even) td { background: #f8fafc; }

        .col-sno { width: 5%; text-align: center; }
        .col-mother { width: 21%; }
        .col-dates { width: 14%; }
        .col-proc { width: 24%; }
        .col-baby { width: 27%; }
        .col-status { width: 9%; }

        .pt-name { font-weight: 700; color: #0f172a; font-size: {{ !empty($isPdf) ? '8.4pt' : '12px' }}; }
        .meta-line { font-size: {{ !empty($isPdf) ? '7.2pt' : '10.5px' }}; color: #475569; margin-top: 2px; }
        .mono { font-family: Consolas, 'Courier New', monospace; font-weight: 600; color: #0f172a; }

        .baby-row {
            margin-bottom: 3px;
            font-size: {{ !empty($isPdf) ? '7.4pt' : '11px' }};
        }
        .baby-row:last-child { margin-bottom: 0; }
        .sex-badge {
            display: inline-block;
            border-radius: 4px;
            padding: 1px 6px;
            font-size: {{ !empty($isPdf) ? '6.8pt' : '10px' }};
            font-weight: 700;
            text-transform: uppercase;
            margin-right: 4px;
        }
        .sex-boy { background: #dbeafe; color: #1d4ed8; border: 1px solid #93c5fd; }
        .sex-girl { background: #ffe4e6; color: #be123c; border: 1px solid #fda4af; }
        .sex-other { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }

        .status-badge {
            display: inline-block;
            border-radius: 4px;
            padding: 2px 6px;
            font-size: {{ !empty($isPdf) ? '6.8pt' : '10px' }};
            font-weight: 700;
            text-transform: uppercase;
            background: #f1f5f9;
            color: #334155;
            border: 1px solid #cbd5e1;
        }
        .footer-bar {
            margin-top: 12px;
            padding-top: 8px;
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
                <h1 class="hospital-title">GURU HOSPITAL — BIRTH REPORT</h1>
                <p class="report-subtitle">
                    Maternal Delivery Outcomes, Live Births Register &amp; Neonatal Metrics
                    @if(!empty($activeScopeTags))
                        &bull; {{ implode(' • ', $activeScopeTags) }}
                    @endif
                </p>
            </div>
        </div>
        <div class="header-right">
            <div class="period-pill">{{ $periodLabel }}</div>
            <div>Generated: {{ now('Asia/Kolkata')->format('d.m.Y h:i A') }} IST</div>
        </div>
    </div>

    <div class="kpi-strip">
        <div class="kpi-card">
            <div class="kpi-lbl">Total Deliveries</div>
            <div class="kpi-val">{{ $metrics['total_deliveries'] }}</div>
            <div class="kpi-sub">Maternal cases</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Total Live Births</div>
            <div class="kpi-val" style="color: #9d174d;">{{ $metrics['total_babies'] }}</div>
            <div class="kpi-sub">Newborn infants</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Gender Ratio</div>
            <div class="kpi-val">
                <span style="color: #0369a1;">{{ $metrics['male_babies'] }}M</span>
                /
                <span style="color: #be123c;">{{ $metrics['female_babies'] }}F</span>
            </div>
            <div class="kpi-sub">Male / Female</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Mode of Delivery</div>
            <div class="kpi-val">
                <span>{{ $metrics['lscs_count'] }}</span> <span style="font-size: 11px; color: #64748b;">LSCS</span>
                /
                <span style="color: #15803d;">{{ $metrics['normal_count'] }}</span> <span style="font-size: 11px; color: #64748b;">Normal</span>
            </div>
            <div class="kpi-sub">Caesarean vs Vaginal</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Avg. Birth Weight</div>
            <div class="kpi-val">{{ !empty($metrics['avg_weight_kg']) && $metrics['avg_weight_kg'] > 0 ? $metrics['avg_weight_kg'] . ' kg' : '—' }}</div>
            <div class="kpi-sub">Newborn mean weight</div>
        </div>
    </div>

    <table class="birth-table">
        <thead>
            <tr>
                <th class="col-sno" style="text-align: center;">S.No</th>
                <th class="col-mother">Mother Details</th>
                <th class="col-dates">Birth Date &amp; Time</th>
                <th class="col-proc">Procedure / Obstetrician</th>
                <th class="col-baby">Newborn Baby Details</th>
                <th class="col-status">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($deliveries as $index => $item)
                @php
                    $firstBirthAt = $item->newborns?->firstWhere('birth_at', '!=', null)?->birth_at;
                    $deliveryDt = $firstBirthAt ?: ($item->procedure_at ?: $item->admission_at);
                    $deliveryDisplay = $deliveryDt ? \Carbon\Carbon::parse($deliveryDt)->format('d.m.Y h:i A') : '—';
                    $admitDisplay = $item->admission_at ? \Carbon\Carbon::parse($item->admission_at)->format('d.m.Y h:i A') : null;
                    $dischargeDisplay = $item->discharge_at ? \Carbon\Carbon::parse($item->discharge_at)->format('d.m.Y') : null;
                @endphp
                <tr>
                    <td class="col-sno" style="text-align: center; font-weight: 700;">{{ $index + 1 }}</td>
                    <td>
                        <div class="pt-name">{{ $item->patient_name }}</div>
                        <div class="meta-line">
                            UHID: <span class="mono">{{ $item->uhid ?: '—' }}</span> &bull;
                            IP: <span class="mono">{{ $item->ip_no ?: '—' }}</span>
                            @if(!empty($item->age))
                                &bull; {{ $item->age }} Yrs
                            @endif
                        </div>
                    </td>
                    <td>
                        <div style="font-weight: 700; color: #0f172a;">{{ $deliveryDisplay }}</div>
                        @if($admitDisplay)
                            <div class="meta-line">Adm: {{ $admitDisplay }}</div>
                        @endif
                        @if($dischargeDisplay)
                            <div class="meta-line">Discharged: {{ $dischargeDisplay }}</div>
                        @endif
                    </td>
                    <td>
                        <div style="font-weight: 700; color: #0f172a;">{{ $item->procedure_done ?: ($item->procedure_name ?: 'Delivery') }}</div>
                        <div class="meta-line">
                            Obs: {{ $item->surgeon ?: ($item->consultant ?: '—') }}
                            @if(!empty($item->pediatrician_name))
                                | Ped: {{ $item->pediatrician_name }}
                            @endif
                        </div>
                    </td>
                    <td>
                        @if($item->newborns && $item->newborns->count() > 0)
                            @foreach($item->newborns as $baby)
                                @php
                                    $normSex = strtolower(trim((string) ($baby->sex ?? '')));
                                    $isMale = in_array($normSex, ['male', 'boy'], true);
                                    $isFemale = in_array($normSex, ['female', 'girl'], true);
                                    $sexClass = $isMale ? 'sex-boy' : ($isFemale ? 'sex-girl' : 'sex-other');
                                    $sexLabel = $isMale ? 'Boy' : ($isFemale ? 'Girl' : (trim((string) ($baby->sex ?? '')) ?: 'Not Recorded'));
                                @endphp
                                <div class="baby-row">
                                    <span class="sex-badge {{ $sexClass }}">{{ $sexLabel }}</span>
                                    <strong>{{ $baby->birth_weight_kg ? number_format((float) $baby->birth_weight_kg, 2) . ' kg' : '—' }}</strong>
                                    @if(!empty($baby->apgar_1_min) || !empty($baby->apgar_5_min))
                                        <span class="meta-line">(APGAR: {{ $baby->apgar_1_min ?: '—' }}/{{ $baby->apgar_5_min ?: '—' }})</span>
                                    @endif
                                    @if(!empty($baby->birth_at))
                                        <span class="meta-line">&bull; {{ \Carbon\Carbon::parse($baby->birth_at)->format('d.m.Y h:i A') }}</span>
                                    @endif
                                    @if(!empty($baby->neonatal_care))
                                        <div class="meta-line">Care: {{ $baby->neonatal_care }}</div>
                                    @endif
                                </div>
                            @endforeach
                        @else
                            <span class="meta-line" style="font-style: italic;">No newborn record</span>
                        @endif
                    </td>
                    <td>
                        <span class="status-badge">{{ strtoupper(str_replace('_', ' ', (string) $item->status)) }}</span>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" style="text-align: center; padding: 24px; color: #64748b;">
                        No birth or delivery records found matching the selected filters.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer-bar">
        <div>Guru Hospital &mdash; Clinical Birth &amp; Newborn Register</div>
        <div>
            Deliveries: {{ $metrics['total_deliveries'] }} &bull;
            Live Births: {{ $metrics['total_babies'] }} ({{ $metrics['male_babies'] }}M / {{ $metrics['female_babies'] }}F) &bull;
            LSCS: {{ $metrics['lscs_count'] }} &bull;
            Normal: {{ $metrics['normal_count'] }}
        </div>
    </div>
</div>
</body>
</html>
