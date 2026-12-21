<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Staff Recruitment Dossier — {{ $application->application_no }}</title>
    @include('pdf.recruitment._styles')
</head>
<body>
    {{-- Page 1: Application Form --}}
    <div class="doc-page">
        @include('pdf.recruitment._header', ['badge' => '1 OF 4 • APPLICATION', 'refNo' => $application->application_no, 'docDate' => $application->application_date?->format('d.m.Y')])
        <div class="doc-title">Staff Employment Application Form</div>
        <div class="section-hdr">Position &amp; Personal Details</div>
        <table class="kv-table">
            <tr>
                <td style="width:34%;"><span class="lbl">Full Name</span><span class="val">{{ $application->full_name }}</span></td>
                <td style="width:33%;"><span class="lbl">Position / Department</span><span class="val">{{ $application->position_applied }} ({{ $application->department }})</span></td>
                <td style="width:33%;"><span class="lbl">Employment Type / Shift</span><span class="val">{{ $application->employment_type_label }} &bull; {{ $application->preferred_shift ?: 'General' }}</span></td>
            </tr>
            <tr>
                <td><span class="lbl">Gender / Age / DOB</span><span class="val">{{ $application->gender ?: '—' }}{{ $application->age ? ' / '.$application->age.' Yrs' : '' }}{{ $application->date_of_birth ? ' ('.$application->date_of_birth->format('d.m.Y').')' : '' }}</span></td>
                <td><span class="lbl">Phone / Email</span><span class="val">{{ $application->phone }}{{ $application->email ? ' | '.$application->email : '' }}</span></td>
                <td><span class="lbl">Source / Application Date</span><span class="val">{{ $application->source ?: '—' }} &bull; {{ $application->application_date?->format('d.m.Y') ?: '—' }}</span></td>
            </tr>
            <tr>
                <td colspan="3"><span class="lbl">Address</span><span class="val-plain">{{ $application->address ?: '—' }}</span></td>
            </tr>
            <tr>
                <td><span class="lbl">Qualification / Specialization</span><span class="val">{{ $application->qualification ?: '—' }}{{ $application->specialization ? ' — '.$application->specialization : '' }}</span></td>
                <td><span class="lbl">Experience / Employer</span><span class="val">{{ $application->experience_years !== null ? $application->experience_years.' Yr(s)' : '—' }}{{ $application->current_employer ? ' | '.$application->current_employer : '' }}</span></td>
                <td><span class="lbl">Registration No. / Council</span><span class="val">{{ $application->registration_no ?: '—' }}{{ $application->registration_council ? ' ('.$application->registration_council.')' : '' }}</span></td>
            </tr>
        </table>
        <div class="section-hdr">Emergency Contact, References &amp; Notes</div>
        <table class="kv-table">
            <tr>
                <td style="width:45%;"><span class="lbl">Emergency Contact</span><span class="val">{{ collect([$application->emergency_contact_name, $application->emergency_contact_phone])->filter()->implode(' — ') ?: '—' }}</span></td>
                <td style="width:55%;"><span class="lbl">References</span><span class="val-plain">{{ $application->references_info ?: '—' }}</span></td>
            </tr>
            <tr>
                <td colspan="2"><span class="lbl">Applicant Notes</span><span class="val-plain">{{ $application->applicant_notes ?: '—' }}</span></td>
            </tr>
        </table>
        <div class="sig-row">
            <div class="sig-col"><div class="sig-line">HR Receiving Signature</div></div>
            <div class="sig-col-right"><div class="sig-line">Applicant Signature</div></div>
        </div>
    </div>

    {{-- Page 2: Selection & Interview Sheet --}}
    <div class="doc-page">
        @include('pdf.recruitment._header', ['badge' => '2 OF 4 • SELECTION', 'refNo' => $application->application_no, 'docDate' => $application->interview_at?->format('d.m.Y') ?? now('Asia/Kolkata')->format('d.m.Y')])
        <div class="doc-title">Interview &amp; Selection Evaluation Sheet</div>
        <div class="note-box">
            <strong>Screening Notes:</strong> {{ $application->screening_notes ?: '—' }}
        </div>
        <table class="kv-table">
            <tr>
                <td style="width:33%;"><span class="lbl">Interview Date</span><span class="val">{{ $application->interview_at?->format('d.m.Y h:i A') ?: '—' }}</span></td>
                <td style="width:27%;"><span class="lbl">Mode</span><span class="val">{{ $application->interview_mode ?: '—' }}</span></td>
                <td style="width:40%;"><span class="lbl">Interviewer / Panel</span><span class="val">{{ $application->interviewer_name ?: '—' }}</span></td>
            </tr>
        </table>
        <table class="kv-table">
            <thead><tr><th>Criterion</th><th style="text-align:center;">Max</th><th style="text-align:center;">Score</th></tr></thead>
            <tbody>
                <tr><td>Clinical / Technical Competence</td><td style="text-align:center;">10</td><td style="text-align:center; font-weight:700;">{{ $application->score_technical ?? '—' }}</td></tr>
                <tr><td>Communication &amp; Attitude</td><td style="text-align:center;">10</td><td style="text-align:center; font-weight:700;">{{ $application->score_communication ?? '—' }}</td></tr>
                <tr><td>Relevant Experience Fit</td><td style="text-align:center;">10</td><td style="text-align:center; font-weight:700;">{{ $application->score_experience ?? '—' }}</td></tr>
                <tr><td>Education &amp; Credentials</td><td style="text-align:center;">10</td><td style="text-align:center; font-weight:700;">{{ $application->score_credentials ?? '—' }}</td></tr>
                <tr style="background:#f1f5f9;"><td><strong>TOTAL</strong></td><td style="text-align:center;"><strong>40</strong></td><td style="text-align:center;"><strong>{{ $application->total_score !== null ? $application->total_score.' / 40' : '—' }}</strong></td></tr>
            </tbody>
        </table>
        <div class="note-box">
            <strong>Selection Decision:</strong> {{ $application->selection_decision ? (\App\Models\StaffApplication::SELECTION_DECISIONS[$application->selection_decision] ?? $application->selection_decision) : 'Pending' }}<br>
            <strong>Remarks:</strong> {{ $application->selection_remarks ?: '—' }}
        </div>
        <div class="sig-row">
            <div class="sig-col"><div class="sig-line">Panel Signature</div></div>
            <div class="sig-col-right"><div class="sig-line">Approving Authority</div></div>
        </div>
    </div>

    {{-- Page 3: Pre-Employment Medical Fitness --}}
    <div class="doc-page">
        @include('pdf.recruitment._header', ['badge' => '3 OF 4 • MEDICAL FITNESS', 'refNo' => $application->fitness_cert_no ?: $application->application_no, 'docDate' => $application->fitness_exam_date?->format('d.m.Y') ?? now('Asia/Kolkata')->format('d.m.Y')])
        <div class="doc-title">Pre-Employment Medical Fitness Certificate</div>
        <table class="kv-table">
            <tr>
                <td style="width:20%;"><span class="lbl">Height</span><span class="val">{{ $application->fitness_height_cm !== null ? $application->fitness_height_cm.' cm' : '—' }}</span></td>
                <td style="width:20%;"><span class="lbl">Weight</span><span class="val">{{ $application->fitness_weight_kg !== null ? $application->fitness_weight_kg.' kg' : '—' }}</span></td>
                <td style="width:15%;"><span class="lbl">BMI</span><span class="val">{{ $application->fitness_bmi ?? '—' }}</span></td>
                <td style="width:15%;"><span class="lbl">Blood Group</span><span class="val">{{ $application->fitness_blood_group ?: '—' }}</span></td>
                <td style="width:30%;"><span class="lbl">BP / Pulse / SpO2</span><span class="val">{{ collect([$application->fitness_bp, $application->fitness_pulse, $application->fitness_spo2])->filter()->implode(' | ') ?: '—' }}</span></td>
            </tr>
            <tr>
                <td><span class="lbl">Vision (L/R)</span><span class="val">{{ ($application->fitness_vision_left ?: '—').' / '.($application->fitness_vision_right ?: '—') }}</span></td>
                <td><span class="lbl">Colour Vision</span><span class="val">{{ $application->fitness_color_vision ?: '—' }}</span></td>
                <td><span class="lbl">Hearing</span><span class="val">{{ $application->fitness_hearing ?: '—' }}</span></td>
                <td colspan="2"><span class="lbl">Hep B Status</span><span class="val">{{ $application->fitness_hep_b_status ?: '—' }}</span></td>
            </tr>
        </table>
        <table class="kv-table">
            <thead><tr><th style="width:45%;">Screening Investigation</th><th style="width:20%;">Status</th><th style="width:35%;">Remarks</th></tr></thead>
            <tbody>
                @foreach($labChecks as $item)
                    <tr>
                        <td>{{ $item['label'] }}</td>
                        <td><strong>{{ strtoupper($item['status'] === 'na' ? 'N/A' : $item['status']) }}</strong></td>
                        <td>{{ $item['notes'] !== '' ? $item['notes'] : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="verdict-box {{ $application->fitness_status }}">
            <strong>FITNESS VERDICT: {{ strtoupper($application->fitness_status_label) }}</strong>
            @if($application->fitness_restrictions)<br>Restrictions: {{ $application->fitness_restrictions }}@endif
            @if($application->fitness_recheck_date)<br>Re-check Date: {{ $application->fitness_recheck_date->format('d.m.Y') }}@endif
            @if($application->fitness_remarks)<br>Remarks: {{ $application->fitness_remarks }}@endif
        </div>
        <div class="sig-row">
            <div class="sig-col"><div class="sig-line">Candidate Signature</div></div>
            <div class="sig-col-right"><div class="sig-line">Examining Medical Officer &amp; Seal<br>{{ $application->fitness_doctor_name ?: '' }}</div></div>
        </div>
    </div>

    {{-- Page 4: Appointment & Onboarding Credential Checklist --}}
    <div class="doc-page">
        @include('pdf.recruitment._header', ['badge' => '4 OF 4 • APPOINTMENT & JOINING', 'refNo' => $application->appointment_no ?: $application->application_no, 'docDate' => $application->appointment_date?->format('d.m.Y') ?? now('Asia/Kolkata')->format('d.m.Y')])
        <div class="doc-title">Appointment Summary &amp; Joining Credential Checklist</div>
        <table class="kv-table">
            <tr>
                <td style="width:34%;"><span class="lbl">Designation</span><span class="val">{{ $application->appointed_designation ?: $application->position_applied }}</span></td>
                <td style="width:33%;"><span class="lbl">Department</span><span class="val">{{ $application->appointed_department ?: $application->department }}</span></td>
                <td style="width:33%;"><span class="lbl">Employee ID</span><span class="val">{{ $application->employee_code ?: 'Pending Joining' }}</span></td>
            </tr>
            <tr>
                <td><span class="lbl">Appointment Order No.</span><span class="val">{{ $application->appointment_no ?: '—' }}</span></td>
                <td><span class="lbl">Expected / Actual Joining</span><span class="val">{{ $application->expected_joining_date?->format('d.m.Y') ?: '—' }} / {{ $application->actual_joining_date?->format('d.m.Y') ?: '—' }}</span></td>
                <td><span class="lbl">Gross Salary / Induction</span><span class="val">{{ $application->offered_salary !== null ? 'Rs. '.number_format($application->offered_salary, 2) : '—' }} | {{ $application->induction_completed ? 'Completed' : 'Pending' }}</span></td>
            </tr>
        </table>
        <div class="section-hdr">Joining Credential Verification Checklist</div>
        <table class="kv-table">
            <thead><tr><th style="width:55%;">Document / Verification Item</th><th style="width:18%;">Status</th><th style="width:27%;">Notes</th></tr></thead>
            <tbody>
                @foreach($credentialChecklist as $item)
                    <tr>
                        <td>{{ $item['label'] }}</td>
                        <td><span class="pill {{ $item['verified'] ? 'pill-ok' : 'pill-warn' }}">{{ $item['verified'] ? 'VERIFIED' : 'PENDING' }}</span></td>
                        <td>{{ $item['notes'] !== '' ? $item['notes'] : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="sig-row">
            <div class="sig-col"><div class="sig-line">Employee Signature &amp; Date</div></div>
            <div class="sig-col-right"><div class="sig-line">HR / Authorized Signatory &amp; Seal</div></div>
        </div>
        <div class="disclaimer">Draft recruitment dossier generated by Guru Hospital system. Retain signed originals in the staff personal file.</div>
    </div>
</body>
</html>
