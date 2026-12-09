@php
    $records = $records ?? collect();
    $metrics = $metrics ?? [
        'total_inpatients' => 0,
        'active_in_ward' => 0,
        'discharged_count' => 0,
        'avg_stay_days' => 0,
        'insurance_count' => 0,
        'cash_count' => 0,
    ];
    $filters = $filters ?? [];
    $periodLabel = $periodLabel ?? 'All Historical Dates';

    $activeScopeTags = array_values(array_filter([
        !empty($filters['stay_status']) && $filters['stay_status'] !== 'all'
            ? 'Stay: ' . ($filters['stay_status'] === 'in_admission' ? 'Active In-Ward Only' : 'Discharged Only')
            : null,
        !empty($filters['consultant']) ? 'Doctor: ' . $filters['consultant'] : null,
        !empty($filters['surgery_type']) ? 'Workflow: ' . strtoupper((string) $filters['surgery_type']) : null,
        !empty($filters['format']) ? 'Format: ' . strtoupper(\App\Models\Admission::formatDisplayLabel($filters['format'])) : null,
        !empty($filters['payment_mode']) ? 'Payment: ' . ucfirst((string) $filters['payment_mode']) : null,
        !empty($filters['search']) ? 'Search: ' . $filters['search'] : null,
    ]));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Guru Hospital — Inpatient Report ({{ $periodLabel }})</title>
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
        .hospital-title { font-size: {{ !empty($isPdf) ? '14pt' : '19px' }}; font-weight: 700; color: #1e3a8a; margin: 0 0 2px 0; }
        .report-subtitle { font-size: {{ !empty($isPdf) ? '9pt' : '12.5px' }}; color: #475569; margin: 0; }
        .header-right { text-align: right; font-size: {{ !empty($isPdf) ? '8pt' : '11.5px' }}; color: #334155; line-height: 1.45; }
        .period-pill {
            display: inline-block;
            background: #eff6ff;
            color: #1e3a8a;
            border: 1px solid #bfdbfe;
            border-radius: 6px;
            padding: 3px 10px;
            font-weight: 700;
            font-size: {{ !empty($isPdf) ? '8.5pt' : '12px' }};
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
            font-size: {{ !empty($isPdf) ? '7.5pt' : '10.5px' }};
            font-weight: 600;
            color: #334155;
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
            padding: 8px 12px;
            background: #f8fafc;
        }
        .kpi-lbl {
            font-size: {{ !empty($isPdf) ? '7.5pt' : '10px' }};
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748b;
        }
        .kpi-val {
            font-size: {{ !empty($isPdf) ? '13pt' : '18px' }};
            font-weight: 700;
            color: #0f172a;
            margin-top: 2px;
        }
        table.rep-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: {{ !empty($isPdf) ? '8.2pt' : '11.5px' }};
        }
        table.rep-table thead { display: table-header-group; }
        table.rep-table tbody tr { break-inside: avoid; page-break-inside: avoid; }
        table.rep-table th {
            background: #1e3a8a;
            color: #ffffff;
            text-align: left;
            font-size: {{ !empty($isPdf) ? '7.5pt' : '10.5px' }};
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: {{ !empty($isPdf) ? '5px 5px' : '8px 8px' }};
            border: 1px solid #172554;
        }
        table.rep-table td {
            padding: {{ !empty($isPdf) ? '5px 5px' : '8px 8px' }};
            border: 1px solid #cbd5e1;
            vertical-align: top;
            word-wrap: break-word;
            line-height: 1.38;
        }
        table.rep-table tbody tr:nth-child(even) td { background: #f8fafc; }
        .pt-name { font-weight: 700; color: #0f172a; font-size: {{ !empty($isPdf) ? '8.8pt' : '12px' }}; margin-bottom: 2px; }
        .meta-line { font-size: {{ !empty($isPdf) ? '7.6pt' : '11px' }}; color: #475569; }
        .mono { font-family: Consolas, 'Courier New', monospace; color: #0f172a; font-weight: 600; }
        .badge {
            display: inline-block;
            padding: 1.5px 6px;
            border-radius: 4px;
            font-size: {{ !empty($isPdf) ? '7.2pt' : '10px' }};
            font-weight: 700;
            text-transform: uppercase;
        }
        .badge-active { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
        .badge-disch { background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; }
        .badge-neutral { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .footer-bar {
            margin-top: 12px;
            padding-top: 8px;
            border-top: 1px solid #cbd5e1;
            display: flex;
            justify-content: space-between;
            font-size: {{ !empty($isPdf) ? '8pt' : '11px' }};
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
                <h1 class="hospital-title">GURU HOSPITAL — INPATIENT REPORT</h1>
                <p class="report-subtitle">Inpatient Admissions, Active Ward Census, Length of Stay &amp; Clinical Case Register</p>
            </div>
        </div>
        <div class="header-right">
            <div class="period-pill">{{ $periodLabel }}</div>
            <div>Generated: {{ now('Asia/Kolkata')->format('d.m.Y h:i A') }} IST &bull; Total Stays: <strong>{{ $metrics['total_inpatients'] }}</strong></div>
        </div>
    </div>

    @if(!empty($activeScopeTags))
        <div class="scope-bar">
            @foreach($activeScopeTags as $tag)
                <span class="scope-tag">{{ $tag }}</span>
            @endforeach
        </div>
    @endif

    <div class="kpi-strip">
        <div class="kpi-card">
            <div class="kpi-lbl">Total Inpatient Stays</div>
            <div class="kpi-val">{{ $metrics['total_inpatients'] }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Currently In-Ward</div>
            <div class="kpi-val" style="color: #15803d;">{{ $metrics['active_in_ward'] }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Discharged</div>
            <div class="kpi-val" style="color: #0369a1;">{{ $metrics['discharged_count'] }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Avg. Stay Duration</div>
            <div class="kpi-val" style="color: #1e3a8a;">{{ $metrics['avg_stay_days'] > 0 ? $metrics['avg_stay_days'] . ' Days' : '—' }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Insurance / Cash</div>
            <div class="kpi-val">{{ $metrics['insurance_count'] }} <span style="font-size: 11px; font-weight: 400; color: #64748b;">Ins / {{ $metrics['cash_count'] }} Cash</span></div>
        </div>
    </div>

    <table class="rep-table">
        <thead>
            <tr>
                <th style="width: 4%; text-align: center;">S.No</th>
                <th style="width: 17%;">Patient / UHID / IP / MRD</th>
                <th style="width: 16%;">Department / Doctor</th>
                <th style="width: 16%;">Admission &amp; Stay</th>
                <th style="width: 15%;">Workflow &amp; Format</th>
                <th style="width: 22%;">Diagnosis / ICD &amp; Vitals</th>
                <th style="width: 10%;">Stay Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($records as $idx => $item)
                @php
                    $vitalsText = collect([
                        $item->vital_bp ? 'BP: ' . $item->vital_bp : null,
                        $item->vital_pulse ? 'PR: ' . $item->vital_pulse : null,
                        $item->vital_spo2 ? 'SpO2: ' . $item->vital_spo2 : null,
                    ])->filter()->implode(' | ');
                @endphp
                <tr>
                    <td style="text-align: center; font-weight: 700;">{{ $idx + 1 }}</td>
                    <td>
                        <div class="pt-name">{{ $item->patient_name }}</div>
                        <div class="meta-line">UHID: <span class="mono">{{ $item->uhid }}</span></div>
                        <div class="meta-line">IP: <span class="mono">{{ $item->ip_no }}</span> &bull; MRD: <span class="mono">{{ $item->resolved_mrd_no }}</span></div>
                        @if($item->age || $item->sex || $item->contact)
                            <div class="meta-line">{{ collect([$item->age ? $item->age . ' Yrs' : null, $item->sex, $item->contact])->filter()->implode(' • ') }}</div>
                        @endif
                    </td>
                    <td>
                        <div style="font-weight: 600;">{{ $item->consultant ?: ($item->surgeon ?: '—') }}</div>
                        <div class="meta-line">{{ $item->department ?: '—' }}</div>
                    </td>
                    <td>
                        <div class="meta-line"><strong>Admit:</strong> {{ $item->admission_at ? $item->admission_at->format('d.m.Y h:i A') : '—' }}</div>
                        <div class="meta-line" style="margin-top: 2px;">
                            <strong>Disch:</strong> {{ $item->discharge_at ? $item->discharge_at->format('d.m.Y h:i A') : 'Active In-Ward' }}
                        </div>
                        @if($item->stay_days)
                            <div class="meta-line" style="margin-top: 2px;">Stay: <strong>{{ $item->stay_days }} day(s)</strong></div>
                        @endif
                    </td>
                    <td>
                        <div><span class="badge badge-neutral">{{ strtoupper((string) $item->surgery_type) }}</span></div>
                        <div class="meta-line" style="margin-top: 3px; font-weight: 600;">{{ strtoupper(\App\Models\Admission::formatDisplayLabel($item->format)) }}</div>
                        @if($item->payment_summary && $item->payment_summary !== '—')
                            <div class="meta-line">{{ $item->payment_summary }}</div>
                        @endif
                    </td>
                    <td>
                        <div style="font-weight: 600; color: #0f172a;">{{ $item->diagnosis ?: '—' }}</div>
                        @if($item->icd_code)
                            <div class="meta-line"><strong>ICD:</strong> <span class="mono">{{ $item->icd_code }}</span></div>
                        @endif
                        @if($vitalsText !== '')
                            <div class="meta-line" style="margin-top: 2px;">{{ $vitalsText }}</div>
                        @endif
                    </td>
                    <td>
                        @if(empty($item->discharge_at))
                            <span class="badge badge-active">In Admission</span>
                        @else
                            <span class="badge badge-disch">Discharged</span>
                        @endif
                        <div class="meta-line" style="margin-top: 3px;">{{ strtoupper(str_replace('_', ' ', (string) $item->status)) }}</div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" style="text-align: center; padding: 28px; color: #64748b;">
                        No inpatient records matched the selected filter criteria.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer-bar">
        <div>Guru Hospital — Inpatient Admissions &amp; Census Register</div>
        <div>Showing all {{ $records->count() }} record(s)</div>
    </div>
</div>
</body>
</html>
