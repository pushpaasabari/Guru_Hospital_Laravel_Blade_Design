<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Medical Fitness Certificate — {{ $application->fitness_cert_no ?: $application->application_no }}</title>
    @include('pdf.recruitment._styles')
</head>
<body>
    @include('pdf.recruitment._header', ['badge' => 'MEDICAL FITNESS', 'refNo' => $application->fitness_cert_no ?: $application->application_no, 'docDate' => $application->fitness_exam_date?->format('d.m.Y') ?? now('Asia/Kolkata')->format('d.m.Y')])
    <div class="doc-title">Pre-Employment Medical Fitness Examination &amp; Certificate</div>

    <div class="section-hdr">1. Candidate Details</div>
    <table class="kv-table">
        <tr>
            <td style="width:40%;"><span class="lbl">Candidate Name</span><span class="val">{{ $application->full_name }}</span></td>
            <td style="width:20%;"><span class="lbl">Gender / Age</span><span class="val">{{ $application->gender ?: '—' }}{{ $application->age ? ' / '.$application->age.' Yrs' : '' }}</span></td>
            <td style="width:40%;"><span class="lbl">Application No. / Phone</span><span class="val">{{ $application->application_no }} &bull; {{ $application->phone }}</span></td>
        </tr>
        <tr>
            <td><span class="lbl">Proposed Designation</span><span class="val">{{ $application->appointed_designation ?: $application->position_applied }}</span></td>
            <td><span class="lbl">Department</span><span class="val">{{ $application->appointed_department ?: $application->department }}</span></td>
            <td><span class="lbl">Examining Date</span><span class="val">{{ $application->fitness_exam_date?->format('d.m.Y') ?: '—' }}</span></td>
        </tr>
    </table>

    <div class="section-hdr">2. Anthropometry, Vitals &amp; Sensory Assessment</div>
    <table class="kv-table">
        <tr>
            <td style="width:20%;"><span class="lbl">Height (cm)</span><span class="val">{{ $application->fitness_height_cm !== null ? $application->fitness_height_cm.' cm' : '—' }}</span></td>
            <td style="width:20%;"><span class="lbl">Weight (kg)</span><span class="val">{{ $application->fitness_weight_kg !== null ? $application->fitness_weight_kg.' kg' : '—' }}</span></td>
            <td style="width:15%;"><span class="lbl">BMI</span><span class="val">{{ $application->fitness_bmi !== null ? $application->fitness_bmi : '—' }}</span></td>
            <td style="width:15%;"><span class="lbl">Blood Group</span><span class="val">{{ $application->fitness_blood_group ?: '—' }}</span></td>
            <td style="width:30%;"><span class="lbl">BP / Pulse / SpO2</span><span class="val">{{ collect([$application->fitness_bp, $application->fitness_pulse, $application->fitness_spo2])->filter()->implode(' | ') ?: '—' }}</span></td>
        </tr>
        <tr>
            <td><span class="lbl">Vision (Left)</span><span class="val">{{ $application->fitness_vision_left ?: '—' }}</span></td>
            <td><span class="lbl">Vision (Right)</span><span class="val">{{ $application->fitness_vision_right ?: '—' }}</span></td>
            <td colspan="2"><span class="lbl">Colour Vision</span><span class="val">{{ $application->fitness_color_vision ?: '—' }}</span></td>
            <td><span class="lbl">Hearing</span><span class="val">{{ $application->fitness_hearing ?: '—' }}</span></td>
        </tr>
    </table>

    <div class="section-hdr">3. Clinical History &amp; Systemic Examination</div>
    <table class="kv-table">
        <tr>
            <td style="width:50%;"><span class="lbl">Past Medical / Surgical History</span><span class="val-plain">{{ $application->fitness_past_history ?: 'Nil significant reported' }}</span></td>
            <td style="width:50%;"><span class="lbl">Known Allergies / Current Medications</span><span class="val-plain">Allergies: {{ $application->fitness_allergies ?: 'Nil' }}&#10;Medications: {{ $application->fitness_current_meds ?: 'Nil' }}</span></td>
        </tr>
        <tr>
            <td><span class="lbl">General Physical Examination</span><span class="val-plain">{{ $application->fitness_general_exam ?: '—' }}</span></td>
            <td><span class="lbl">Systemic Exam (CVS / RS / CNS / Abdomen / MSK)</span><span class="val-plain">{{ $application->fitness_systemic_exam ?: '—' }}</span></td>
        </tr>
    </table>

    <div class="section-hdr">4. Screening Investigations &amp; Immunization Status</div>
    <table class="kv-table">
        <thead>
            <tr>
                <th style="width:45%;">Investigation / Screening Test</th>
                <th style="width:18%;">Status</th>
                <th style="width:37%;">Findings / Remarks</th>
            </tr>
        </thead>
        <tbody>
            @foreach($labChecks as $item)
                @php
                    $st = strtolower((string) ($item['status'] ?? 'pending'));
                    $pillClass = match ($st) {
                        'normal' => 'pill-ok',
                        'abnormal', 'reactive' => 'pill-bad',
                        'pending' => 'pill-warn',
                        default => '',
                    };
                @endphp
                <tr>
                    <td>{{ $item['label'] }}</td>
                    <td><span class="pill {{ $pillClass }}">{{ strtoupper($st === 'na' ? 'N/A' : $st) }}</span></td>
                    <td>{{ $item['notes'] !== '' ? $item['notes'] : '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="kv-table">
        <tr>
            <td style="width:38%;"><span class="lbl">Hepatitis B Vaccination Status</span><span class="val">{{ $application->fitness_hep_b_status ?: '—' }}</span></td>
            <td style="width:62%;"><span class="lbl">Other Immunizations / Booster Notes</span><span class="val-plain">{{ $application->fitness_immunization_notes ?: '—' }}</span></td>
        </tr>
    </table>

    <div class="verdict-box {{ $application->fitness_status }}">
        <div style="font-size: 7.5pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;">Medical Fitness Certification Verdict</div>
        <div style="font-size: 11.5pt; font-weight: 800; margin-top: 2px;">{{ strtoupper($application->fitness_status_label) }}</div>
        @if($application->fitness_restrictions)
            <div style="font-size: 8.6pt; margin-top: 3px;"><strong>Restrictions / Conditions:</strong> {{ $application->fitness_restrictions }}</div>
        @endif
        @if($application->fitness_recheck_date)
            <div style="font-size: 8.6pt; margin-top: 2px;"><strong>Re-Evaluation Due Date:</strong> {{ $application->fitness_recheck_date->format('d.m.Y') }}</div>
        @endif
        @if($application->fitness_remarks)
            <div style="font-size: 8.6pt; margin-top: 2px;"><strong>Doctor Remarks:</strong> {{ $application->fitness_remarks }}</div>
        @endif
    </div>

    <div class="sig-row">
        <div class="sig-col">
            <div class="sig-line">Candidate Signature (Consent &amp; Declaration)</div>
        </div>
        <div class="sig-col-right">
            <div class="sig-line">
                Examining Medical Officer Signature &amp; Seal<br>
                <strong>{{ $application->fitness_doctor_name ?: 'Authorized Medical Officer' }}</strong>
                @if($application->fitness_doctor_reg_no)<br>Reg. No: {{ $application->fitness_doctor_reg_no }}@endif
            </div>
        </div>
    </div>

    <div class="disclaimer">Confidential occupational health record. Valid only after physical examination, signature, and official seal by the authorised medical officer. Maintain access restriction in HR personnel file.</div>
</body>
</html>
