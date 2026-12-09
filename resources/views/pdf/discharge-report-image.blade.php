@php
    $records = $records ?? collect();
    $metrics = $metrics ?? [
        'total_discharges' => 0,
        'avg_stay_days' => 0,
        'approved_generated_count' => 0,
        'at_request_count' => 0,
        'insurance_count' => 0,
        'cash_count' => 0,
    ];
    $filters = $filters ?? [];
    $periodLabel = $periodLabel ?? 'All Historical Dates';

    $activeScopeTags = array_values(array_filter([
        !empty($filters['consultant']) ? 'Doctor: ' . $filters['consultant'] : null,
        !empty($filters['surgery_type']) ? 'Workflow: ' . strtoupper((string) $filters['surgery_type']) : null,
        !empty($filters['format']) ? 'Format: ' . strtoupper(\App\Models\Admission::formatDisplayLabel($filters['format'])) : null,
        !empty($filters['status']) ? 'Approval: ' . strtoupper(str_replace('_', ' ', (string) $filters['status'])) : null,
        !empty($filters['payment_mode']) ? 'Payment: ' . ucfirst((string) $filters['payment_mode']) : null,
        !empty($filters['search']) ? 'Search: ' . $filters['search'] : null,
    ]));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Guru Hospital — Discharge Report ({{ $periodLabel }})</title>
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
            border-bottom: 2.5px solid #065f46;
            padding-bottom: 10px;
            margin-bottom: 12px;
        }
        .header-left { display: flex; align-items: center; gap: 14px; }
        .header-logo { height: 46px; width: auto; object-fit: contain; }
        .hospital-title { font-size: {{ !empty($isPdf) ? '14pt' : '19px' }}; font-weight: 700; color: #065f46; margin: 0 0 2px 0; }
        .report-subtitle { font-size: {{ !empty($isPdf) ? '9pt' : '12.5px' }}; color: #475569; margin: 0; }
        .header-right { text-align: right; font-size: {{ !empty($isPdf) ? '8pt' : '11.5px' }}; color: #334155; line-height: 1.45; }
        .period-pill {
            display: inline-block;
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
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
            background: #065f46;
            color: #ffffff;
            text-align: left;
            font-size: {{ !empty($isPdf) ? '7.5pt' : '10.5px' }};
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: {{ !empty($isPdf) ? '5px 5px' : '8px 8px' }};
            border: 1px solid #064e3b;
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
        .badge-ok { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
        .badge-warn { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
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
                <h1 class="hospital-title">GURU HOSPITAL — DISCHARGE REPORT</h1>
                <p class="report-subtitle">Discharged Patients Clinical Summary, Stay Duration, Discharge Vitals &amp; Follow-Up Register</p>
            </div>
        </div>
        <div class="header-right">
            <div class="period-pill">{{ $periodLabel }}</div>
            <div>Generated: {{ now('Asia/Kolkata')->format('d.m.Y h:i A') }} IST &bull; Total Discharges: <strong>{{ $metrics['total_discharges'] }}</strong></div>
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
            <div class="kpi-lbl">Total Discharges</div>
            <div class="kpi-val" style="color: #065f46;">{{ $metrics['total_discharges'] }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Avg. Length of Stay</div>
            <div class="kpi-val">{{ $metrics['avg_stay_days'] > 0 ? $metrics['avg_stay_days'] . ' Days' : '—' }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Approved / Ready PDFs</div>
            <div class="kpi-val" style="color: #15803d;">{{ $metrics['approved_generated_count'] }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">At Request Cases</div>
            <div class="kpi-val" style="color: #92400e;">{{ $metrics['at_request_count'] }}</div>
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
                <th style="width: 15%;">DOA &rarr; DOD (LOS)</th>
                <th style="width: 21%;">Diagnosis / Procedure / Doctor</th>
                <th style="width: 16%;">Discharge Condition &amp; Vitals</th>
                <th style="width: 17%;">Advice &amp; Follow-Up</th>
                <th style="width: 10%;">MRD / Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($records as $idx => $item)
                @php
                    $dischVitals = collect([
                        $item->discharge_bp ? 'BP: ' . $item->discharge_bp : null,
                        $item->discharge_pulse ? 'PR: ' . $item->discharge_pulse : null,
                        $item->discharge_spo2 ? 'SpO2: ' . $item->discharge_spo2 : null,
                    ])->filter()->implode(' | ');
                    $proc = $item->procedure_done ?: $item->procedure_name;
                @endphp
                <tr>
                    <td style="text-align: center; font-weight: 700;">{{ $idx + 1 }}</td>
                    <td>
                        <div class="pt-name">{{ $item->patient_name }}</div>
                        <div class="meta-line">UHID: <span class="mono">{{ $item->uhid }}</span></div>
                        <div class="meta-line">IP: <span class="mono">{{ $item->ip_no }}</span> &bull; MRD: <span class="mono">{{ $item->resolved_mrd_no }}</span></div>
                        <div class="meta-line">{{ strtoupper(\App\Models\Admission::formatDisplayLabel($item->format)) }}</div>
                    </td>
                    <td>
                        <div class="meta-line"><strong>In:</strong> {{ $item->admission_at ? $item->admission_at->format('d.m.Y') : '—' }}</div>
                        <div class="meta-line" style="margin-top: 2px;"><strong>Out:</strong> {{ $item->discharge_at ? $item->discharge_at->format('d.m.Y h:i A') : '—' }}</div>
                        @if($item->stay_days)
                            <div class="meta-line" style="margin-top: 2px;">Stay: <strong>{{ $item->stay_days }} day(s)</strong></div>
                        @endif
                    </td>
                    <td>
                        <div style="font-weight: 600;">{{ $item->diagnosis ?: '—' }}</div>
                        @if($proc)
                            <div class="meta-line" style="margin-top: 2px;"><strong>Proc:</strong> {{ $proc }}</div>
                        @endif
                        <div class="meta-line"><strong>Doc:</strong> {{ $item->consultant ?: ($item->surgeon ?: '—') }}</div>
                    </td>
                    <td>
                        <div style="font-weight: 600;">{{ $item->discharge_condition ?: '—' }}</div>
                        @if($dischVitals !== '')
                            <div class="meta-line" style="margin-top: 2px;">{{ $dischVitals }}</div>
                        @endif
                    </td>
                    <td>
                        @if($item->follow_up)
                            <div style="font-weight: 600;">{{ $item->follow_up }}</div>
                        @endif
                        @if($item->resolved_review_date)
                            <div class="meta-line">Review: {{ $item->resolved_review_date }}</div>
                        @endif
                        @if($item->discharge_advice)
                            <div class="meta-line" style="margin-top: 2px;">{{ \Illuminate\Support\Str::limit($item->discharge_advice, 110) }}</div>
                        @endif
                    </td>
                    <td>
                        <span class="badge {{ $item->format === 'discharge_at_request' ? 'badge-warn' : 'badge-ok' }}">
                            {{ strtoupper(str_replace('_', ' ', (string) $item->status)) }}
                        </span>
                        @if($item->mrd_incharge_name)
                            <div class="meta-line" style="margin-top: 3px;"><strong>MRD:</strong> {{ $item->mrd_incharge_name }}</div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" style="text-align: center; padding: 28px; color: #64748b;">
                        No discharge records matched the selected filter criteria.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer-bar">
        <div>Guru Hospital — Discharged Patients Clinical Summary Register</div>
        <div>Showing all {{ $records->count() }} record(s)</div>
    </div>
</div>
</body>
</html>
