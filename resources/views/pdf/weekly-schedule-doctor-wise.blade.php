@php
    $doctorGroups = $doctorGroups ?? [];
    $weekDays = $weekDays ?? [];
    $weekSummary = $weekSummary ?? [
        'total' => 0,
        'stent_removal' => 0,
        'review' => 0,
        'suture_removal' => 0,
        'overdue' => 0,
        'today' => 0,
        'doctors_count' => 0,
    ];
    $filters = $calendar['filters'] ?? [];
    $activeDoctorFilter = trim((string) ($filters['doctor'] ?? ''));
    $activeTypeFilter = trim((string) ($filters['type'] ?? 'all'));
    $typeDisplay = match ($activeTypeFilter) {
        'stent_removal' => 'Stent Removal Only',
        'review' => 'Review / Follow-Up Only',
        'suture_removal' => 'Suture Removal Only',
        default => 'All Schedules (Stent • Review • Suture)',
    };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Guru Hospital — Weekly Doctor-Wise Schedule ({{ $calendar['weekLabel'] ?? '' }})</title>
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
            border-bottom: 2.5px solid #0f5c63;
            padding-bottom: 10px;
            margin-bottom: 12px;
        }
        .header-left { display: flex; align-items: center; gap: 14px; }
        .header-logo { height: 46px; width: auto; object-fit: contain; }
        .hospital-title { font-size: {{ !empty($isPdf) ? '14.5pt' : '19px' }}; font-weight: 700; color: #0f5c63; letter-spacing: -0.01em; margin: 0 0 2px 0; }
        .report-subtitle { font-size: {{ !empty($isPdf) ? '9pt' : '12.5px' }}; color: #475569; margin: 0; }
        .header-right { text-align: right; font-size: {{ !empty($isPdf) ? '8pt' : '11.5px' }}; color: #334155; line-height: 1.45; }
        .period-pill {
            display: inline-block;
            background: #e6f4f5;
            color: #0f5c63;
            border: 1px solid #b8dde0;
            border-radius: 6px;
            padding: 3px 10px;
            font-weight: 700;
            font-size: {{ !empty($isPdf) ? '8.5pt' : '12px' }};
            margin-bottom: 3px;
        }
        .kpi-strip {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 8px;
            margin-bottom: 14px;
        }
        .kpi-card {
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: {{ !empty($isPdf) ? '6px 10px' : '9px 12px' }};
            background: #f8fafc;
        }
        .kpi-lbl { font-size: {{ !empty($isPdf) ? '7pt' : '10px' }}; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; }
        .kpi-val { font-size: {{ !empty($isPdf) ? '13pt' : '18px' }}; font-weight: 700; color: #0f172a; margin-top: 2px; }
        .kpi-sub { font-size: {{ !empty($isPdf) ? '7pt' : '10px' }}; color: #64748b; margin-top: 1px; }

        .doctor-block {
            margin-bottom: 16px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            overflow: hidden;
            background: #ffffff;
        }
        .doctor-header-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #f1f5f9;
            border-bottom: 1px solid #cbd5e1;
            padding: {{ !empty($isPdf) ? '6px 10px' : '9px 12px' }};
            break-after: avoid;
            page-break-after: avoid;
        }
        .doctor-title {
            font-size: {{ !empty($isPdf) ? '10.5pt' : '14px' }};
            font-weight: 700;
            color: #0f172a;
        }
        .dept-pill {
            display: inline-block;
            background: #ffffff;
            color: #334155;
            border: 1px solid #cbd5e1;
            border-radius: 999px;
            padding: 1px 8px;
            font-size: {{ !empty($isPdf) ? '7.2pt' : '10.5px' }};
            font-weight: 700;
            margin-left: 8px;
        }
        .doc-counts {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }
        .pill-count {
            display: inline-block;
            border-radius: 999px;
            padding: 2px 8px;
            font-size: {{ !empty($isPdf) ? '7.2pt' : '10.5px' }};
            font-weight: 700;
        }
        .pill-total { background: #0f5c63; color: #ffffff; }
        .pill-stent { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
        .pill-review { background: #e0f2fe; color: #075985; border: 1px solid #7dd3fc; }
        .pill-suture { background: #d1fae5; color: #065f46; border: 1px solid #6ee7b7; }

        .doctor-week-strip {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            border-bottom: 1px solid #cbd5e1;
            background: #fafbfc;
            break-after: avoid;
            page-break-after: avoid;
        }
        .day-mini-cell {
            padding: {{ !empty($isPdf) ? '4px 6px' : '6px 8px' }};
            border-right: 1px solid #e2e8f0;
            font-size: {{ !empty($isPdf) ? '7pt' : '10px' }};
        }
        .day-mini-cell:last-child { border-right: none; }
        .day-mini-cell.has-items { background: #f0f9ff; }
        .day-mini-cell.is-today { background: #ecfeff; border-bottom: 2px solid #0891b2; }
        .day-mini-head {
            display: flex;
            justify-content: space-between;
            font-weight: 700;
            color: #334155;
            margin-bottom: 2px;
        }
        .day-mini-cnt {
            color: #0f5c63;
            font-weight: 700;
        }
        .day-mini-tags {
            color: #64748b;
            font-size: {{ !empty($isPdf) ? '6.5pt' : '9.5px' }};
            line-height: 1.25;
        }

        table.schedule-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: {{ !empty($isPdf) ? '7.8pt' : '11px' }};
        }
        table.schedule-table thead { display: table-header-group; }
        table.schedule-table tbody tr { break-inside: avoid; page-break-inside: avoid; }
        table.schedule-table th {
            background: #0f5c63;
            color: #ffffff;
            text-align: left;
            font-size: {{ !empty($isPdf) ? '7pt' : '10px' }};
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            padding: {{ !empty($isPdf) ? '4px 6px' : '7px 8px' }};
            border-right: 1px solid #0d4f55;
            vertical-align: middle;
        }
        table.schedule-table th:last-child { border-right: none; }
        table.schedule-table td {
            padding: {{ !empty($isPdf) ? '4px 6px' : '7px 8px' }};
            border-top: 1px solid #e2e8f0;
            border-right: 1px solid #e2e8f0;
            vertical-align: top;
            word-wrap: break-word;
            line-height: 1.35;
        }
        table.schedule-table td:last-child { border-right: none; }
        table.schedule-table tbody tr:nth-child(even) td { background: #f8fafc; }

        .col-date { width: 11%; }
        .col-type { width: 13%; }
        .col-patient { width: 19%; }
        .col-ids { width: 15%; }
        .col-contact { width: 13%; }
        .col-proc { width: 18%; }
        .col-notes { width: 11%; }

        .pt-name { font-weight: 700; color: #0f172a; font-size: {{ !empty($isPdf) ? '8.2pt' : '11.5px' }}; }
        .meta-line { font-size: {{ !empty($isPdf) ? '7pt' : '10px' }}; color: #475569; margin-top: 1px; }
        .mono { font-family: Consolas, 'Courier New', monospace; font-weight: 600; color: #0f172a; }
        .type-badge {
            display: inline-block;
            border-radius: 5px;
            padding: 2px 7px;
            font-size: {{ !empty($isPdf) ? '7pt' : '10px' }};
            font-weight: 700;
            text-transform: uppercase;
        }
        .type-stent_removal { background: #fef3c7; color: #92400e; border: 1px solid #f59e0b; }
        .type-review { background: #e0f2fe; color: #075985; border: 1px solid #38bdf8; }
        .type-suture_removal { background: #d1fae5; color: #065f46; border: 1px solid #10b981; }

        .flag-overdue { color: #b91c1c; font-weight: 700; font-size: {{ !empty($isPdf) ? '6.8pt' : '9.5px' }}; }
        .flag-today { color: #0369a1; font-weight: 700; font-size: {{ !empty($isPdf) ? '6.8pt' : '9.5px' }}; }
        .flag-est { color: #64748b; font-style: italic; font-size: {{ !empty($isPdf) ? '6.8pt' : '9.5px' }}; }

        .empty-box {
            border: 1px dashed #cbd5e1;
            border-radius: 10px;
            padding: 28px 20px;
            text-align: center;
            color: #64748b;
            font-size: 13px;
            background: #f8fafc;
        }
        .footer-bar {
            margin-top: 10px;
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
                <h1 class="hospital-title">GURU HOSPITAL — WEEKLY DOCTOR-WISE SCHEDULE</h1>
                <p class="report-subtitle">Follow-Up Schedule Calendar &bull; Stent Removal &bull; Clinical Review &bull; Suture Removal</p>
            </div>
        </div>
        <div class="header-right">
            <div class="period-pill">
                Week: {{ $calendar['weekLabel'] ?? '' }} &bull; {{ $activeDoctorFilter ?: 'All Doctors' }}
            </div>
            <div>Scope: {{ $typeDisplay }} &bull; Generated: {{ now('Asia/Kolkata')->format('d.m.Y h:i A') }} IST</div>
        </div>
    </div>

    <div class="kpi-strip">
        <div class="kpi-card">
            <div class="kpi-lbl">Total Weekly Visits</div>
            <div class="kpi-val">{{ $weekSummary['total'] }}</div>
            <div class="kpi-sub">Doctors Scheduled: {{ $weekSummary['doctors_count'] }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Stent Removal</div>
            <div class="kpi-val" style="color: #b45309;">{{ $weekSummary['stent_removal'] }}</div>
            <div class="kpi-sub">DJ Stent follow-ups</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Review / Follow-Up</div>
            <div class="kpi-val" style="color: #0369a1;">{{ $weekSummary['review'] }}</div>
            <div class="kpi-sub">OPD clinical reviews</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Suture Removal</div>
            <div class="kpi-val" style="color: #047857;">{{ $weekSummary['suture_removal'] }}</div>
            <div class="kpi-sub">Wound / suture check</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Due Today / Overdue</div>
            <div class="kpi-val" style="color: {{ $weekSummary['overdue'] > 0 ? '#b91c1c' : '#0f172a' }};">
                {{ $weekSummary['today'] }} <span style="font-size: 11px; font-weight: 400; color: #64748b;">Today</span>
                / {{ $weekSummary['overdue'] }} <span style="font-size: 11px; font-weight: 400; color: #64748b;">Overdue</span>
            </div>
            <div class="kpi-sub">Timezone: Asia/Kolkata (IST)</div>
        </div>
    </div>

    @forelse($doctorGroups as $group)
        <div class="doctor-block">
            <div class="doctor-header-bar">
                <div>
                    <span class="doctor-title">{{ $group['doctor_name'] }}</span>
                    @if(!empty($group['department']))
                        <span class="dept-pill">{{ $group['department'] }}</span>
                    @endif
                </div>
                <div class="doc-counts">
                    <span class="pill-count pill-total">{{ $group['total_count'] }} Scheduled</span>
                    @if($group['counts']['stent_removal'] > 0)
                        <span class="pill-count pill-stent">{{ $group['counts']['stent_removal'] }} Stent Removal</span>
                    @endif
                    @if($group['counts']['review'] > 0)
                        <span class="pill-count pill-review">{{ $group['counts']['review'] }} Review</span>
                    @endif
                    @if($group['counts']['suture_removal'] > 0)
                        <span class="pill-count pill-suture">{{ $group['counts']['suture_removal'] }} Suture Removal</span>
                    @endif
                </div>
            </div>

            <div class="doctor-week-strip">
                @foreach($weekDays as $day)
                    @php
                        $dc = $group['daily_counts'][$day['date']] ?? ['total' => 0, 'stent_removal' => 0, 'review' => 0, 'suture_removal' => 0];
                        $parts = [];
                        if ($dc['stent_removal'] > 0) $parts[] = $dc['stent_removal'] . ' Stent';
                        if ($dc['review'] > 0) $parts[] = $dc['review'] . ' Rev';
                        if ($dc['suture_removal'] > 0) $parts[] = $dc['suture_removal'] . ' Sut';
                    @endphp
                    <div class="day-mini-cell {{ $dc['total'] > 0 ? 'has-items' : '' }} {{ !empty($day['isToday']) ? 'is-today' : '' }}">
                        <div class="day-mini-head">
                            <span>{{ $day['dayShort'] }} {{ $day['label'] }}</span>
                            <span class="day-mini-cnt">{{ $dc['total'] > 0 ? $dc['total'] : '—' }}</span>
                        </div>
                        <div class="day-mini-tags">
                            {{ !empty($parts) ? implode(' · ', $parts) : 'No scheduled visits' }}
                        </div>
                    </div>
                @endforeach
            </div>

            <table class="schedule-table">
                <thead>
                    <tr>
                        <th class="col-date">Date &amp; Day</th>
                        <th class="col-type">Schedule Type</th>
                        <th class="col-patient">Patient Details</th>
                        <th class="col-ids">UHID / IP / MRD</th>
                        <th class="col-contact">Contact &amp; Attender</th>
                        <th class="col-proc">Procedure / Diagnosis</th>
                        <th class="col-notes">Discharge &amp; Note</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($group['events'] as $ev)
                        <tr>
                            <td>
                                <div class="pt-name">{{ $ev['scheduled_date_display'] }}</div>
                                <div class="meta-line">{{ $ev['day_full'] }}</div>
                                @if(!empty($ev['is_today']))
                                    <div class="flag-today">DUE TODAY</div>
                                @elseif(!empty($ev['is_overdue']))
                                    <div class="flag-overdue">OVERDUE</div>
                                @endif
                            </td>
                            <td>
                                <span class="type-badge type-{{ $ev['type'] }}">{{ $ev['type_label'] }}</span>
                                <div class="meta-line {{ !empty($ev['is_estimated']) ? 'flag-est' : '' }}">
                                    {{ $ev['source_note'] }}
                                </div>
                            </td>
                            <td>
                                <div class="pt-name">{{ $ev['patient_name'] }}</div>
                                <div class="meta-line">
                                    {{ implode(' • ', array_filter([$ev['age'] ? $ev['age'] . ' Yrs' : null, $ev['sex'] ?? null])) }}
                                </div>
                                <div class="meta-line">
                                    {{ strtoupper((string) ($ev['surgery_type'] ?? '')) }}
                                    @if(!empty($ev['format'])) &bull; {{ strtoupper(\App\Models\Admission::formatDisplayLabel((string) $ev['format'])) }} @endif
                                </div>
                            </td>
                            <td>
                                <div class="meta-line">UHID: <span class="mono">{{ $ev['uhid'] ?: '—' }}</span></div>
                                <div class="meta-line">IP: <span class="mono">{{ $ev['ip_no'] ?: '—' }}</span></div>
                                <div class="meta-line">MRD: <span class="mono">{{ $ev['mrd_no'] ?: '—' }}</span></div>
                            </td>
                            <td>
                                <div class="pt-name" style="font-size: {{ !empty($isPdf) ? '8pt' : '11px' }};">{{ $ev['contact'] ?: '—' }}</div>
                                @if(!empty($ev['attender_name']))
                                    <div class="meta-line">
                                        {{ $ev['attender_name'] }}{{ !empty($ev['attender_relation']) ? ' (' . $ev['attender_relation'] . ')' : '' }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                @if(!empty($ev['procedure_done']))
                                    <div style="font-weight: 700; color: #0f172a;">{{ $ev['procedure_done'] }}</div>
                                @endif
                                @if(!empty($ev['diagnosis']))
                                    <div class="meta-line">{{ $ev['diagnosis'] }}</div>
                                @endif
                            </td>
                            <td>
                                @if(!empty($ev['discharge_at']))
                                    <div class="meta-line">DOD: <strong>{{ $ev['discharge_at'] }}</strong></div>
                                @endif
                                @if(!empty($ev['follow_up']))
                                    <div class="meta-line">{{ $ev['follow_up'] }}</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @empty
        <div class="empty-box">
            No Stent Removal, Review, or Suture Removal visits are scheduled for {{ $calendar['weekLabel'] ?? 'the selected week' }}
            @if($activeDoctorFilter !== '') for <strong>{{ $activeDoctorFilter }}</strong> @endif.
        </div>
    @endforelse

    <div class="footer-bar">
        <div>Guru Hospital &mdash; Weekly Doctor-Wise Stent Removal, Review &amp; Suture Removal Schedule</div>
        <div>
            Week: {{ $calendar['weekLabel'] ?? '' }} &bull;
            Doctors: {{ $weekSummary['doctors_count'] }} &bull;
            Stent: {{ $weekSummary['stent_removal'] }} &bull;
            Review: {{ $weekSummary['review'] }} &bull;
            Suture: {{ $weekSummary['suture_removal'] }}
        </div>
    </div>
</div>
</body>
</html>
