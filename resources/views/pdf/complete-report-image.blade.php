@php
    $records = $records ?? collect();
    $metrics = $metrics ?? [];
    $abstract = $abstract ?? [];
    $viewMode = $viewMode ?? 'both';
    $section = $section ?? 'all';
    $filters = $filters ?? [];
    $periodLabel = $periodLabel ?? 'All Historical Dates';

    $showAbstract = $viewMode !== 'detailed';
    $showDetailed = $viewMode !== 'abstract';

    $headingTitle = match ($viewMode) {
        'abstract' => 'GURU HOSPITAL — EXECUTIVE ABSTRACT REPORT',
        'detailed' => 'GURU HOSPITAL — DETAILED CASE REGISTER',
        default => 'GURU HOSPITAL — COMPLETE REPORT (ABSTRACT & DETAILED)',
    };

    $activeScopeTags = array_values(array_filter([
        !empty($filters['consultant']) ? 'Doctor: ' . $filters['consultant'] : null,
        !empty($filters['surgery_type']) ? 'Surgery Type: ' . strtoupper(\App\Services\CompleteReportService::workflowLabel((string) $filters['surgery_type'])) : null,
        !empty($filters['format']) ? 'Format: ' . strtoupper(\App\Models\Admission::formatDisplayLabel($filters['format'])) : null,
        !empty($filters['payment_mode']) ? 'Payment: ' . ucfirst((string) $filters['payment_mode']) : null,
        !empty($filters['search']) ? 'Search: ' . $filters['search'] : null,
        $section !== 'all' ? 'Detail Slice: ' . strtoupper($section) : null,
    ]));

    $workflows = $abstract['workflows'] ?? [];
    $procedures = $abstract['procedures'] ?? [];
    $formats = $abstract['formats'] ?? [];
    $payments = $abstract['payments'] ?? [];
    $statuses = $abstract['statuses'] ?? [];
    $consultants = $abstract['consultants'] ?? [];
    $obstetric = $abstract['obstetric'] ?? [];
    $deliverySummary = $abstract['delivery_summary'] ?? [];
    $deliveryRows = $abstract['delivery_rows'] ?? [];
    $birthRows = $abstract['birth_rows'] ?? [];
    $trends = $abstract['trends'] ?? ['label' => 'Admission Trend', 'rows' => []];

    $watermarkPath = public_path('images/guru-logo-emblem.png');
    $watermarkDataUri = !empty($isPdf) && is_file($watermarkPath)
        ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($watermarkPath))
        : null;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>{{ $headingTitle }} ({{ $periodLabel }})</title>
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
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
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
            border-bottom: 2.5px solid #1e3a8a;
            padding-bottom: 10px;
            margin-bottom: 12px;
        }
        .header-left { display: flex; align-items: center; gap: 14px; }
        .header-logo { height: 46px; width: auto; object-fit: contain; }
        .hospital-title { font-size: {{ !empty($isPdf) ? '13.5pt' : '18.5px' }}; font-weight: 700; color: #1e3a8a; margin: 0 0 2px 0; }
        .report-subtitle { font-size: {{ !empty($isPdf) ? '8.5pt' : '12px' }}; color: #475569; margin: 0; }
        .header-right { text-align: right; font-size: {{ !empty($isPdf) ? '7.8pt' : '11.2px' }}; color: #334155; line-height: 1.45; }
        .period-pill {
            display: inline-block;
            background: #eff6ff;
            color: #1e3a8a;
            border: 1px solid #bfdbfe;
            border-radius: 6px;
            padding: 3px 10px;
            font-weight: 700;
            font-size: {{ !empty($isPdf) ? '8.2pt' : '11.5px' }};
            margin-bottom: 3px;
        }
        .scope-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-bottom: 10px;
        }
        .scope-tag {
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 999px;
            padding: 2px 9px;
            font-size: {{ !empty($isPdf) ? '7.2pt' : '10.2px' }};
            font-weight: 600;
            color: #334155;
        }
        .part-banner {
            background: #eff6ff;
            border-left: 4px solid #1e3a8a;
            padding: 6px 10px;
            font-size: {{ !empty($isPdf) ? '9pt' : '13px' }};
            font-weight: 700;
            color: #1e3a8a;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            margin: 12px 0 10px 0;
        }
        .page-break {
            {{ !empty($isPdf) ? 'page-break-before: always; break-before: page;' : 'margin-top: 22px; padding-top: 16px; border-top: 2px dashed #cbd5e1;' }}
        }
        .kpi-strip {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 8px;
            margin-bottom: 12px;
        }
        .kpi-card {
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            padding: 7px 10px;
            background: #f8fafc;
        }
        .kpi-lbl {
            font-size: {{ !empty($isPdf) ? '6.8pt' : '9.5px' }};
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
        }
        .kpi-val {
            font-size: {{ !empty($isPdf) ? '13pt' : '18px' }};
            font-weight: 700;
            color: #0f172a;
            margin-top: 2px;
        }
        .kpi-sub {
            font-size: {{ !empty($isPdf) ? '6.5pt' : '9.5px' }};
            color: #64748b;
            margin-top: 1px;
        }
        .abstract-grid-2 {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 10px;
        }
        .summary-box {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            overflow: hidden;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .summary-box-title {
            background: #1e3a8a;
            color: #ffffff;
            padding: 5px 8px;
            font-size: {{ !empty($isPdf) ? '7.4pt' : '10.5px' }};
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        table.sum-table {
            width: 100%;
            border-collapse: collapse;
            font-size: {{ !empty($isPdf) ? '7.5pt' : '11px' }};
        }
        table.sum-table th {
            background: #f1f5f9;
            color: #334155;
            font-weight: 700;
            text-align: left;
            padding: 4px 6px;
            border-bottom: 1px solid #cbd5e1;
            font-size: {{ !empty($isPdf) ? '6.8pt' : '9.8px' }};
            text-transform: uppercase;
        }
        table.sum-table td {
            padding: 4px 6px;
            border-bottom: 1px solid #e2e8f0;
        }
        table.sum-table tr:last-child td { border-bottom: none; }
        table.sum-table .num { text-align: right; font-variant-numeric: tabular-nums; }
        table.rep-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: {{ !empty($isPdf) ? '7.2pt' : '10.8px' }};
        }
        table.rep-table thead { display: table-header-group; }
        table.rep-table tbody tr { break-inside: avoid; page-break-inside: avoid; }
        table.rep-table th {
            background: #1e3a8a;
            color: #ffffff;
            text-align: left;
            font-size: {{ !empty($isPdf) ? '6.6pt' : '9.6px' }};
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            padding: {{ !empty($isPdf) ? '4px 4px' : '7px 6px' }};
            border: 1px solid #172554;
        }
        table.rep-table td {
            padding: {{ !empty($isPdf) ? '4px 4px' : '6px 6px' }};
            border: 1px solid #cbd5e1;
            vertical-align: top;
            word-wrap: break-word;
            line-height: 1.35;
        }
        table.rep-table tbody tr:nth-child(even) td { background: #f8fafc; }
        .pt-name { font-weight: 700; color: #0f172a; margin-bottom: 1px; }
        .meta-line { font-size: {{ !empty($isPdf) ? '6.6pt' : '9.8px' }}; color: #475569; }
        .mono { font-family: Consolas, 'Courier New', monospace; color: #0f172a; font-weight: 600; }
        .badge {
            display: inline-block;
            padding: 1px 5px;
            border-radius: 4px;
            font-size: {{ !empty($isPdf) ? '6.2pt' : '9px' }};
            font-weight: 700;
            text-transform: uppercase;
            margin: 0 2px 2px 0;
        }
        .badge-active { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
        .badge-disch { background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; }
        .badge-cancel { background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; }
        .badge-neutral { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .footer-bar {
            margin-top: 12px;
            padding-top: 8px;
            border-top: 1px solid #cbd5e1;
            display: flex;
            justify-content: space-between;
            font-size: {{ !empty($isPdf) ? '7.2pt' : '10.2px' }};
            color: #64748b;
        }
        .pdf-watermark {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 115mm;
            height: 115mm;
            display: flex;
            align-items: center;
            justify-content: center;
            pointer-events: none;
            z-index: 9999;
            opacity: 0.08;
        }
        .pdf-watermark img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }
    </style>
</head>
<body>
@if(!empty($watermarkDataUri))
    <div class="pdf-watermark" aria-hidden="true">
        <img src="{{ $watermarkDataUri }}" alt="" />
    </div>
@endif
<div class="report-sheet">
    <div class="header-band">
        <div class="header-left">
            @if(!empty($logoDataUri))
                <img src="{{ $logoDataUri }}" alt="Guru Hospital" class="header-logo" />
            @endif
            <div>
                <h1 class="hospital-title">{{ $headingTitle }}</h1>
                <p class="report-subtitle">Executive Hospital Census Abstract, Clinical Breakdown &amp; Full Patient Case Register (Admission Cohort)</p>
            </div>
        </div>
        <div class="header-right">
            <div class="period-pill">{{ $periodLabel }}</div>
            <div>Generated: {{ now('Asia/Kolkata')->format('d.m.Y h:i A') }} IST &bull; Cohort: <strong>{{ $metrics['total_cases'] ?? 0 }}</strong> Cases</div>
        </div>
    </div>

    @if(!empty($activeScopeTags))
        <div class="scope-bar">
            @foreach($activeScopeTags as $tag)
                <span class="scope-tag">{{ $tag }}</span>
            @endforeach
        </div>
    @endif

    @if($showAbstract)
        <div class="part-banner">Part A — Executive Abstract &amp; Summary</div>

        <div class="kpi-strip">
            <div class="kpi-card">
                <div class="kpi-lbl">Total Admissions</div>
                <div class="kpi-val">{{ $metrics['total_cases'] ?? 0 }}</div>
                <div class="kpi-sub">Ins: {{ $metrics['insurance_count'] ?? 0 }} &bull; Cash: {{ $metrics['cash_count'] ?? 0 }}</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-lbl">Discharged</div>
                <div class="kpi-val" style="color:#0369a1;">{{ $metrics['discharged_count'] ?? 0 }}</div>
                <div class="kpi-sub">At Request: {{ $metrics['at_request_count'] ?? 0 }}</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-lbl">Active In-Ward</div>
                <div class="kpi-val" style="color:#15803d;">{{ $metrics['active_in_ward'] ?? 0 }}</div>
                <div class="kpi-sub">Excludes Cancelled</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-lbl">Cancelled</div>
                <div class="kpi-val" style="color:#b91c1c;">{{ $metrics['cancelled_count'] ?? 0 }}</div>
                <div class="kpi-sub">Denied / Not Willing</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-lbl">Total Births</div>
                <div class="kpi-val" style="color:#7e22ce;">{{ $metrics['babies_total'] ?? 0 }}</div>
                <div class="kpi-sub">M: {{ $metrics['babies_male'] ?? 0 }} &bull; F: {{ $metrics['babies_female'] ?? 0 }}</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-lbl">Avg. Stay (Days)</div>
                <div class="kpi-val">{{ number_format((float) ($metrics['avg_stay_days'] ?? 0), 1) }}</div>
                <div class="kpi-sub">MRD Signed: {{ $metrics['mrd_signed_count'] ?? 0 }}</div>
            </div>
        </div>

        @php
            $chartRows = $trends['chart_rows'] ?? ($trends['rows'] ?? []);
            $chartPeak = $trends['peak'] ?? null;
            $chartPeakVal = (int) ($chartPeak['admissions'] ?? 0);
            $chartMax = 0;
            foreach ($chartRows as $cr) {
                $chartMax = max($chartMax, (int) ($cr['admissions'] ?? 0));
            }
            if ($chartMax <= 4) {
                $chartAxisTop = max(4, $chartMax);
            } elseif ($chartMax <= 10) {
                $chartAxisTop = (int) (ceil($chartMax / 2) * 2);
            } elseif ($chartMax <= 25) {
                $chartAxisTop = (int) (ceil($chartMax / 5) * 5);
            } else {
                $chartAxisTop = (int) (ceil($chartMax / 10) * 10);
            }
            $chartMid = (int) round($chartAxisTop / 2);
            $chartCount = count($chartRows);
            $chartUnit = ($trends['granularity'] ?? 'day') === 'day' ? 'day' : 'month';
            $chartHeightPx = !empty($isPdf) ? 98 : 138;
        @endphp
        @if($chartCount > 0)
            <div class="summary-box" style="margin-bottom:10px;">
                <div class="summary-box-title" style="display:flex;justify-content:space-between;align-items:center;">
                    <span>Admission Graph ({{ ($trends['granularity'] ?? 'day') === 'day' ? 'Daily' : 'Monthly' }})</span>
                    <span style="font-weight:400;text-transform:none;letter-spacing:0;">
                        Total: <strong>{{ $metrics['total_cases'] ?? 0 }}</strong>
                        @if($chartPeak)
                            &bull; Peak: <strong>{{ $chartPeak['admissions'] }}</strong> ({{ $chartPeak['label'] }})
                        @endif
                        &bull; Avg: <strong>{{ number_format((float) ($trends['average'] ?? 0), 1) }}</strong> / {{ $chartUnit }}
                    </span>
                </div>
                <div style="padding:10px 12px 8px 10px;display:flex;align-items:stretch;gap:6px;background:#ffffff;">
                    <div style="width:24px;height:{{ $chartHeightPx }}px;margin-top:14px;display:flex;flex-direction:column;justify-content:space-between;text-align:right;font-size:{{ !empty($isPdf) ? '6.2pt' : '9px' }};color:#64748b;line-height:1;">
                        <span>{{ $chartAxisTop }}</span>
                        <span>{{ $chartMid }}</span>
                        <span>0</span>
                    </div>
                    <div style="flex:1;position:relative;">
                        <div style="position:absolute;left:0;right:0;top:14px;height:{{ $chartHeightPx }}px;border-top:1px solid #e2e8f0;border-bottom:1px solid #94a3b8;">
                            <div style="position:absolute;left:0;right:0;top:50%;border-top:1px dashed #cbd5e1;"></div>
                        </div>
                        <div style="display:grid;grid-template-columns:repeat({{ $chartCount }}, minmax(0, 1fr));gap:{{ $chartCount > 24 ? '2px' : '5px' }};position:relative;z-index:1;">
                            @foreach($chartRows as $ci => $cr)
                                @php
                                    $cVal = (int) ($cr['admissions'] ?? 0);
                                    $cBarH = $cVal > 0 ? max(3, (int) round(($cVal / $chartAxisTop) * ($chartHeightPx - 2))) : 0;
                                    $cIsPeak = $chartPeakVal > 0 && $cVal === $chartPeakVal;
                                    $cShort = $cr['short_label'] ?? $cr['label'];
                                    $cShowLbl = $chartCount <= 31 || ($ci % (int) ceil($chartCount / 24) === 0) || ($ci === $chartCount - 1);
                                @endphp
                                <div style="display:grid;grid-template-rows:14px {{ $chartHeightPx }}px 16px;align-items:end;justify-items:center;">
                                    <span style="font-size:{{ !empty($isPdf) ? '5.8pt' : '8.5px' }};font-weight:700;line-height:14px;color:{{ $cIsPeak ? '#059669' : '#0f172a' }};">{{ $cVal > 0 ? $cVal : '' }}</span>
                                    <div style="width:100%;height:{{ $chartHeightPx }}px;display:flex;align-items:flex-end;justify-content:center;">
                                        @if($cVal > 0)
                                            <div style="width:{{ $chartCount > 24 ? '72%' : '56%' }};max-width:28px;min-width:4px;height:{{ $cBarH }}px;border-radius:3px 3px 0 0;background:{{ $cIsPeak ? 'linear-gradient(180deg,#059669,#34d399)' : 'linear-gradient(180deg,#1e3a8a,#3b82f6)' }};"></div>
                                        @else
                                            <div style="width:40%;max-width:12px;height:1.5px;background:#e2e8f0;"></div>
                                        @endif
                                    </div>
                                    <span style="font-size:{{ !empty($isPdf) ? ($chartCount > 24 ? '5.2pt' : '5.8pt') : '8.5px' }};line-height:16px;white-space:nowrap;color:{{ $cIsPeak ? '#0f172a' : '#64748b' }};font-weight:{{ $cIsPeak ? '700' : '400' }};">{{ $cShowLbl ? $cShort : '' }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <div class="abstract-grid-2">
            <div class="summary-box">
                <div class="summary-box-title">1. Surgery Type / Clinical Workflow Breakdown</div>
                <table class="sum-table">
                    <thead>
                        <tr>
                            <th>Surgery Type / Workflow</th>
                            <th class="num">Total</th>
                            <th class="num">%</th>
                            <th class="num">Disch.</th>
                            <th class="num">Active</th>
                            <th class="num">Cancel</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($workflows as $row)
                            <tr>
                                <td><strong>{{ $row['label'] }}</strong></td>
                                <td class="num">{{ $row['total'] }}</td>
                                <td class="num">{{ $row['pct'] }}%</td>
                                <td class="num">{{ $row['discharged'] }}</td>
                                <td class="num">{{ $row['active'] }}</td>
                                <td class="num">{{ $row['cancelled'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="summary-box">
                <div class="summary-box-title">2. Discharge Summary Format Breakdown</div>
                <table class="sum-table">
                    <thead>
                        <tr>
                            <th>Format</th>
                            <th class="num">Count</th>
                            <th class="num">% Share</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($formats as $row)
                            <tr>
                                <td>
                                    <strong @if($row['key'] === 'cancelled') style="color:#b91c1c;" @endif>{{ $row['label'] }}</strong>
                                </td>
                                <td class="num">{{ $row['total'] }}</td>
                                <td class="num">{{ $row['pct'] }}%</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="summary-box">
                <div class="summary-box-title">3. Payment / Insurance Breakdown</div>
                <table class="sum-table">
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th class="num">Count</th>
                            <th class="num">% Share</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($payments as $row)
                            <tr>
                                <td>{{ $row['label'] }}</td>
                                <td class="num">{{ $row['total'] }}</td>
                                <td class="num">{{ $row['pct'] }}%</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="summary-box">
                <div class="summary-box-title">4. Document Status &amp; Obstetric Abstract</div>
                <table class="sum-table">
                    <thead>
                        <tr>
                            <th>Document Status</th>
                            <th class="num">Count</th>
                            <th class="num">%</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($statuses as $row)
                            <tr>
                                <td>{{ $row['label'] }}</td>
                                <td class="num">{{ $row['total'] }}</td>
                                <td class="num">{{ $row['pct'] }}%</td>
                            </tr>
                        @endforeach
                        <tr style="background:#faf5ff;">
                            <td colspan="3" style="font-size:{{ !empty($isPdf) ? '7pt' : '10px' }}; color:#581c87;">
                                <strong>Obstetric Summary:</strong>
                                {{ $obstetric['total_deliveries'] ?? 0 }} Deliveries &bull;
                                {{ $obstetric['babies_total'] ?? 0 }} Babies (M: {{ $obstetric['male'] ?? 0 }}, F: {{ $obstetric['female'] ?? 0 }}) &bull;
                                Twins+: {{ $obstetric['multiple_births_count'] ?? 0 }} &bull;
                                Avg Wt: {{ number_format((float) ($obstetric['avg_birth_weight_kg'] ?? 0), 2) }} kg
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="abstract-grid-2">
            <div class="summary-box">
                <div class="summary-box-title">5. Consultant / Doctor-Wise Workload</div>
                <table class="sum-table">
                    <thead>
                        <tr>
                            <th>Doctor</th>
                            <th class="num">Total</th>
                            <th class="num">Del.</th>
                            <th class="num">Surg.</th>
                            <th class="num">Uro.</th>
                            <th class="num">Med.</th>
                            <th class="num">Obs.</th>
                            <th class="num">Act.</th>
                            <th class="num">Can.</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($consultants as $doc)
                            <tr>
                                <td><strong>{{ $doc['name'] }}</strong></td>
                                <td class="num">{{ $doc['total'] }}</td>
                                <td class="num">{{ $doc['delivery'] }}</td>
                                <td class="num">{{ $doc['surgical'] }}</td>
                                <td class="num">{{ $doc['urology'] ?? 0 }}</td>
                                <td class="num">{{ $doc['medical'] }}</td>
                                <td class="num">{{ $doc['observation'] }}</td>
                                <td class="num">{{ $doc['active'] }}</td>
                                <td class="num">{{ $doc['cancelled'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" style="text-align:center;color:#64748b;">No records for selected period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="summary-box">
                <div class="summary-box-title">6. {{ $trends['label'] ?? 'Period Trend' }}</div>
                <table class="sum-table">
                    <thead>
                        <tr>
                            <th>Period</th>
                            <th class="num">Adm.</th>
                            <th class="num">Disch.</th>
                            <th class="num">Act.</th>
                            <th class="num">Can.</th>
                            <th class="num">Del.</th>
                            <th class="num">Surg.</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($trends['rows'] ?? [] as $tr)
                            <tr>
                                <td>{{ $tr['label'] }}</td>
                                <td class="num"><strong>{{ $tr['admissions'] }}</strong></td>
                                <td class="num">{{ $tr['discharged'] }}</td>
                                <td class="num">{{ $tr['active'] }}</td>
                                <td class="num">{{ $tr['cancelled'] }}</td>
                                <td class="num">{{ $tr['deliveries'] }}</td>
                                <td class="num">{{ $tr['surgeries'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" style="text-align:center;color:#64748b;">No records for selected period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="summary-box" style="margin-bottom:10px;">
            <div class="summary-box-title">7. Procedure / Surgery Type Summary ({{ count($procedures) }} Distinct)</div>
            <table class="sum-table">
                <thead>
                    <tr>
                        <th>Procedure / Surgery Done</th>
                        <th>Surgery Type / Workflow</th>
                        <th class="num">Total</th>
                        <th class="num">% Share</th>
                        <th class="num">Disch.</th>
                        <th class="num">Active</th>
                        <th class="num">Cancel</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($procedures as $proc)
                        <tr>
                            <td><strong>{{ $proc['name'] }}</strong></td>
                            <td>{{ $proc['surgery_type_label'] }}</td>
                            <td class="num"><strong>{{ $proc['total'] }}</strong></td>
                            <td class="num">{{ $proc['pct'] }}%</td>
                            <td class="num">{{ $proc['discharged'] }}</td>
                            <td class="num">{{ $proc['active'] }}</td>
                            <td class="num">{{ $proc['cancelled'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" style="text-align:center;color:#64748b;">No procedures recorded for selected period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="summary-box" style="margin-bottom:10px;">
            <div class="summary-box-title">8. Delivery &amp; Obstetric Report Summary (Primi / G2–G5 / MTP / Twins — by Birth Date)</div>
            <table class="sum-table">
                <thead>
                    <tr>
                        <th>Category</th>
                        <th class="num">Total</th>
                        <th class="num">LSCS</th>
                        <th class="num">Normal</th>
                        <th class="num">MTP</th>
                        <th class="num">Other</th>
                        <th class="num">Twins</th>
                        <th class="num">Babies</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($deliverySummary['categories'] ?? [] as $cat)
                        <tr>
                            <td><strong>{{ $cat['label'] }}</strong></td>
                            <td class="num"><strong>{{ $cat['total'] }}</strong></td>
                            <td class="num">{{ $cat['lscs'] }}</td>
                            <td class="num">{{ $cat['normal'] }}</td>
                            <td class="num">{{ $cat['mtp'] }}</td>
                            <td class="num">{{ $cat['other_mode'] }}</td>
                            <td class="num">{{ $cat['twins'] }}</td>
                            <td class="num">{{ $cat['babies'] }}</td>
                        </tr>
                    @endforeach
                    <tr style="background:#fdf2f8;">
                        <td colspan="8" style="font-size:{{ !empty($isPdf) ? '7pt' : '10px' }}; color:#831843;">
                            <strong>Totals:</strong>
                            {{ $deliverySummary['total_deliveries'] ?? 0 }} Deliveries &bull;
                            LSCS: {{ $deliverySummary['modes']['lscs'] ?? 0 }} &bull;
                            Normal: {{ $deliverySummary['modes']['normal'] ?? 0 }} &bull;
                            MTP: {{ $deliverySummary['modes']['mtp'] ?? 0 }} &bull;
                            Twins: {{ $deliverySummary['twins_count'] ?? 0 }} &bull;
                            Babies: {{ $deliverySummary['total_babies'] ?? 0 }} (Boy: {{ $deliverySummary['male_babies'] ?? 0 }}, Girl: {{ $deliverySummary['female_babies'] ?? 0 }}) &bull;
                            Avg Birth Wt: {{ number_format((float) ($deliverySummary['avg_birth_weight_kg'] ?? 0), 2) }} kg
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif

    @if($showDetailed)
        <div class="{{ $showAbstract ? 'page-break' : '' }}">
            <div class="part-banner">Part B — Detailed Case Register ({{ $records->count() }} {{ $records->count() === 1 ? 'Record' : 'Records' }})</div>

            <table class="rep-table">
                <thead>
                    <tr>
                        <th style="width:3%;">#</th>
                        <th style="width:14%;">Patient / Identifiers</th>
                        <th style="width:12%;">Admission / Discharge</th>
                        <th style="width:13%;">Consultant / Dept</th>
                        <th style="width:12%;">Surgery Type / Format / Pay</th>
                        <th style="width:18%;">Diagnosis / ICD / Procedure</th>
                        <th style="width:12%;">Babies / Vitals</th>
                        <th style="width:8%;">Follow-Up</th>
                        <th style="width:8%;">Status / MRD</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($records->values() as $idx => $adm)
                        @php
                            $isCancel = $adm->isCancelled();
                            $isDisch = !empty($adm->discharge_at);
                            $babyList = [];
                            foreach ($adm->newborns as $baby) {
                                $babyList[] = trim(($baby->sex ?: 'Baby') . ($baby->birth_weight_kg ? ' ' . number_format((float) $baby->birth_weight_kg, 2) . ' kg' : ''));
                            }
                            $admitVitals = implode(' · ', array_filter([
                                $adm->vital_bp ? 'BP ' . $adm->vital_bp : null,
                                $adm->vital_pulse ? 'PR ' . $adm->vital_pulse : null,
                                $adm->vital_spo2 ? 'SpO2 ' . $adm->vital_spo2 : null,
                            ]));
                        @endphp
                        <tr>
                            <td>{{ $idx + 1 }}</td>
                            <td>
                                <div class="pt-name">{{ $adm->patient_name }}</div>
                                <div class="meta-line">{{ $adm->age ? $adm->age . ' Yrs / ' : '' }}{{ $adm->sex ?: '—' }}</div>
                                <div class="meta-line"><span class="mono">{{ $adm->uhid }}</span> &bull; <span class="mono">{{ $adm->ip_no }}</span></div>
                                @if($adm->resolved_mrd_no)
                                    <div class="meta-line">MRD: {{ $adm->resolved_mrd_no }}</div>
                                @endif
                                @if($adm->contact)
                                    <div class="meta-line">{{ $adm->contact }}</div>
                                @endif
                            </td>
                            <td>
                                <div><strong>In:</strong> {{ $adm->admission_at?->format('d.m.Y h:i A') ?? '—' }}</div>
                                @if($isCancel && !$isDisch)
                                    <div style="margin-top:2px;"><span class="badge badge-cancel">Cancelled</span></div>
                                @elseif($isDisch)
                                    <div class="meta-line"><strong>Out:</strong> {{ $adm->discharge_at?->format('d.m.Y h:i A') }}</div>
                                    <div class="meta-line">{{ $adm->stay_days }} day(s)</div>
                                @else
                                    <div style="margin-top:2px;"><span class="badge badge-active">Active In-Ward</span></div>
                                    @if($adm->stay_days)
                                        <div class="meta-line">Day {{ $adm->stay_days }}</div>
                                    @endif
                                @endif
                            </td>
                            <td>
                                <div><strong>{{ $adm->consultant ?: '—' }}</strong></div>
                                @if($adm->department)
                                    <div class="meta-line">{{ $adm->department }}</div>
                                @endif
                                @if($adm->ward_room_no)
                                    <div class="meta-line">{{ $adm->ward_room_no }}</div>
                                @endif
                            </td>
                            <td>
                                <span class="badge badge-neutral">{{ \App\Services\CompleteReportService::workflowLabel((string) $adm->surgery_type) }}</span>
                                <span class="badge {{ $isCancel ? 'badge-cancel' : 'badge-disch' }}">{{ \App\Models\Admission::formatDisplayLabel($adm->format) }}</span>
                                @if($adm->payment_summary && $adm->payment_summary !== '—')
                                    <div class="meta-line">{{ $adm->payment_summary }}</div>
                                @endif
                            </td>
                            <td>
                                <div>{{ $adm->diagnosis ?: '—' }}</div>
                                @if($adm->icd_code)
                                    <div class="meta-line"><strong>ICD:</strong> {{ $adm->icd_code }}</div>
                                @endif
                                @if($adm->procedure_done ?: $adm->procedure_name)
                                    <div class="meta-line"><strong>Proc:</strong> {{ $adm->procedure_done ?: $adm->procedure_name }}</div>
                                @endif
                                @if($adm->surgeon && $adm->surgeon !== $adm->consultant)
                                    <div class="meta-line"><strong>Surgeon:</strong> {{ $adm->surgeon }}</div>
                                @endif
                            </td>
                            <td>
                                @if(!empty($babyList))
                                    <div class="meta-line"><strong>Babies:</strong> {{ implode('; ', $babyList) }}</div>
                                @endif
                                @if($admitVitals)
                                    <div class="meta-line">{{ $admitVitals }}</div>
                                @endif
                                @if(empty($babyList) && !$admitVitals)
                                    <span class="meta-line">—</span>
                                @endif
                            </td>
                            <td>
                                @if($adm->resolved_review_date)
                                    <div class="meta-line"><strong>Rev:</strong> {{ $adm->resolved_review_date }}</div>
                                @endif
                                @if($adm->suture_removal_date)
                                    <div class="meta-line"><strong>Sut:</strong> {{ \Carbon\Carbon::parse($adm->suture_removal_date)->format('d.m.Y') }}</div>
                                @endif
                                @if($adm->stent_removal_date)
                                    <div class="meta-line"><strong>Stent:</strong> {{ \Carbon\Carbon::parse($adm->stent_removal_date)->format('d.m.Y') }}</div>
                                @endif
                                @if(!$adm->resolved_review_date && !$adm->suture_removal_date && !$adm->stent_removal_date)
                                    <span class="meta-line">—</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge badge-neutral">{{ str_replace('_', ' ', (string) $adm->status) }}</span>
                                @if($adm->mrd_incharge_name)
                                    <div class="meta-line">{{ $adm->mrd_incharge_name }}</div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" style="text-align:center; padding:18px; color:#64748b;">
                                No admissions matched the selected period and filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(in_array($section, ['all', 'delivery'], true))
            <div class="page-break">
                <div class="part-banner">Part C — Delivery Report ({{ count($deliveryRows) }} {{ count($deliveryRows) === 1 ? 'Delivery' : 'Deliveries' }} &bull; by Birth Date &amp; Time)</div>
                <table class="rep-table">
                    <thead>
                        <tr>
                            <th style="width:3%;">#</th>
                            <th style="width:16%;">Mother / Identifiers</th>
                            <th style="width:14%;">Birth / Delivery Time</th>
                            <th style="width:13%;">Category / Mode</th>
                            <th style="width:22%;">Diagnosis / Procedure</th>
                            <th style="width:16%;">Obstetrician / Pediatrician</th>
                            <th style="width:8%;">Babies</th>
                            <th style="width:8%;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($deliveryRows as $idx => $dr)
                            <tr>
                                <td>{{ $idx + 1 }}</td>
                                <td>
                                    <div class="pt-name">{{ $dr['patient_name'] }}</div>
                                    <div class="meta-line">{{ $dr['age'] ? $dr['age'] . ' Yrs' : '—' }}@if($dr['contact']) &bull; {{ $dr['contact'] }}@endif</div>
                                    <div class="meta-line"><span class="mono">{{ $dr['uhid'] }}</span> &bull; <span class="mono">{{ $dr['ip_no'] }}</span></div>
                                </td>
                                <td>
                                    <div class="meta-line"><strong>Birth:</strong> {{ $dr['delivery_at'] ? \Carbon\Carbon::parse($dr['delivery_at'])->format('d.m.Y h:i A') : '—' }}</div>
                                    <div class="meta-line"><strong>Adm:</strong> {{ $dr['admission_at'] ? \Carbon\Carbon::parse($dr['admission_at'])->format('d.m.Y') : '—' }}</div>
                                    @if($dr['discharge_at'])
                                        <div class="meta-line"><strong>Disch:</strong> {{ \Carbon\Carbon::parse($dr['discharge_at'])->format('d.m.Y') }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge badge-disch">{{ $dr['category_label'] }}</span>
                                    <span class="badge badge-neutral">{{ $dr['delivery_mode_label'] }}</span>
                                    @if($dr['is_twins'])
                                        <span class="badge badge-active">Twins</span>
                                    @endif
                                </td>
                                <td>
                                    <div>{{ $dr['diagnosis'] ?: '—' }}</div>
                                    @if($dr['procedure_done'])
                                        <div class="meta-line"><strong>Proc:</strong> {{ $dr['procedure_done'] }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div><strong>{{ $dr['doctor'] }}</strong></div>
                                    @if($dr['pediatrician'])
                                        <div class="meta-line">Ped: {{ $dr['pediatrician'] }}</div>
                                    @endif
                                </td>
                                <td><strong>{{ $dr['babies_count'] }}</strong></td>
                                <td>
                                    @if($dr['cancelled'])
                                        <span class="badge badge-cancel">Cancelled</span>
                                    @else
                                        <span class="badge badge-neutral">{{ str_replace('_', ' ', (string) $dr['status']) }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" style="text-align:center; padding:14px; color:#64748b;">No delivery cases for the selected period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div style="margin-top:16px; {{ !empty($isPdf) && count($birthRows) > 0 ? 'page-break-inside: avoid;' : '' }}">
                <div class="part-banner">Part D — Birth Details Register ({{ count($birthRows) }} {{ count($birthRows) === 1 ? 'Baby' : 'Babies' }} &bull; by Birth Date &amp; Time)</div>
                <table class="rep-table">
                    <thead>
                        <tr>
                            <th style="width:3%;">#</th>
                            <th style="width:12%;">Baby Sex / Weight</th>
                            <th style="width:13%;">Birth Date &amp; Time</th>
                            <th style="width:18%;">Mother Details</th>
                            <th style="width:12%;">Mode / Category</th>
                            <th style="width:10%;">APGAR (1/5)</th>
                            <th style="width:16%;">Birth Vaccines / Care</th>
                            <th style="width:16%;">Obstetrician / Pediatrician</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($birthRows as $idx => $br)
                            @php
                                $badgeCls = $br['sex_label'] === 'Boy' ? 'badge-disch' : ($br['sex_label'] === 'Girl' ? 'badge-cancel' : 'badge-neutral');
                            @endphp
                            <tr>
                                <td>{{ $idx + 1 }}</td>
                                <td>
                                    <span class="badge {{ $badgeCls }}">{{ $br['sex_label'] }}</span>
                                    @if($br['is_twins'])
                                        <span class="badge badge-active">Twins</span>
                                    @endif
                                    <div class="meta-line"><strong>Birth:</strong> {{ $br['birth_weight_kg'] !== null ? number_format((float) $br['birth_weight_kg'], 2) . ' kg' : '—' }}</div>
                                    @if($br['discharge_weight_kg'] !== null)
                                        <div class="meta-line"><strong>Disch:</strong> {{ number_format((float) $br['discharge_weight_kg'], 2) . ' kg' }}</div>
                                    @endif
                                </td>
                                <td>{{ $br['birth_at'] ? \Carbon\Carbon::parse($br['birth_at'])->format('d.m.Y h:i A') : '—' }}</td>
                                <td>
                                    <div class="pt-name">{{ $br['mother_name'] }}</div>
                                    <div class="meta-line">{{ $br['mother_age'] ? $br['mother_age'] . ' Yrs' : '—' }}@if($br['contact']) &bull; {{ $br['contact'] }}@endif</div>
                                    <div class="meta-line"><span class="mono">{{ $br['uhid'] }}</span> &bull; <span class="mono">{{ $br['ip_no'] }}</span></div>
                                </td>
                                <td>
                                    <div class="meta-line"><strong>{{ $br['category_label'] }}</strong></div>
                                    <div class="meta-line">{{ $br['delivery_mode_label'] }}</div>
                                </td>
                                <td>{{ ($br['apgar_1_min'] || $br['apgar_5_min']) ? (($br['apgar_1_min'] ?: '—') . ' / ' . ($br['apgar_5_min'] ?: '—')) : '—' }}</td>
                                <td>
                                    @if($br['birth_vaccines_text'])
                                        <div class="meta-line">{{ $br['birth_vaccines_text'] }}</div>
                                    @endif
                                    @if($br['neonatal_care'])
                                        <div class="meta-line">{{ $br['neonatal_care'] }}</div>
                                    @endif
                                    @if($br['notes'])
                                        <div class="meta-line">{{ $br['notes'] }}</div>
                                    @endif
                                    @if(!$br['birth_vaccines_text'] && !$br['neonatal_care'] && !$br['notes'])
                                        <span class="meta-line">—</span>
                                    @endif
                                </td>
                                <td>
                                    <div><strong>{{ $br['doctor'] }}</strong></div>
                                    @if($br['pediatrician'])
                                        <div class="meta-line">Ped: {{ $br['pediatrician'] }}</div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" style="text-align:center; padding:14px; color:#64748b;">No newborn birth records for the selected period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    <div class="footer-bar">
        <span>Guru Hospital, Dharmapuri — Confidential Clinical &amp; Administrative Register</span>
        <span>Period: {{ $periodLabel }} &bull; Generated {{ now('Asia/Kolkata')->format('d.m.Y h:i A') }} IST</span>
    </div>
</div>
</body>
</html>
