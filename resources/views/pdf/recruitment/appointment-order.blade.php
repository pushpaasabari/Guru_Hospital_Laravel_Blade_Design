<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Appointment Order — {{ $application->appointment_no ?: $application->application_no }}</title>
    @include('pdf.recruitment._styles')
</head>
<body>
    @include('pdf.recruitment._header', ['badge' => 'APPOINTMENT ORDER', 'refNo' => $application->appointment_no ?: $application->application_no, 'docDate' => $application->appointment_date?->format('d.m.Y') ?? now('Asia/Kolkata')->format('d.m.Y')])
    <div class="doc-title">Order of Appointment</div>

    <table class="kv-table" style="border:none;">
        <tr>
            <td style="border:none; padding: 2px 0; width: 65%;">
                <strong>To:</strong><br>
                <span style="font-size: 10.5pt; font-weight: 700;">{{ $application->full_name }}</span><br>
                @if($application->address){!! nl2br(e($application->address)) !!}<br>@endif
                Phone: {{ $application->phone }}@if($application->email) &bull; {{ $application->email }}@endif
            </td>
            <td style="border:none; padding: 2px 0; width: 35%; text-align:right;">
                <strong>Order No:</strong> {{ $application->appointment_no ?: 'DRAFT / PENDING' }}<br>
                <strong>Date:</strong> {{ $application->appointment_date?->format('d.m.Y') ?: now('Asia/Kolkata')->format('d.m.Y') }}<br>
                @if($application->employee_code)<strong>Emp ID:</strong> {{ $application->employee_code }}@endif
            </td>
        </tr>
    </table>

    <div class="letter-body">
        <p><strong>Sub: Appointment to the post of {{ $application->appointed_designation ?: $application->position_applied }} — {{ $application->appointed_department ?: $application->department }}</strong></p>
        <p>Dear {{ $application->full_name }},</p>
        <p>
            With reference to your application (<strong>{{ $application->application_no }}</strong>) and subsequent interview/selection process, the Management of <strong>Guru Hospital</strong> is pleased to offer you appointment as <strong>{{ $application->appointed_designation ?: $application->position_applied }}</strong> in the <strong>{{ $application->appointed_department ?: $application->department }}</strong> department on the terms and conditions set out below.
        </p>
    </div>

    <div class="section-hdr">Appointment Schedule &amp; Compensation Terms</div>
    <table class="kv-table">
        <tr>
            <td style="width:34%;"><span class="lbl">Designation</span><span class="val">{{ $application->appointed_designation ?: $application->position_applied }}</span></td>
            <td style="width:33%;"><span class="lbl">Department</span><span class="val">{{ $application->appointed_department ?: $application->department }}</span></td>
            <td style="width:33%;"><span class="lbl">Employment Type / Shift</span><span class="val">{{ $application->employment_type_label }} &bull; {{ $application->assigned_shift ?: ($application->preferred_shift ?: 'General') }}</span></td>
        </tr>
        <tr>
            <td><span class="lbl">Monthly Gross Remuneration</span><span class="val">{{ $application->offered_salary !== null ? 'Rs. '.number_format($application->offered_salary, 2).' / month' : 'As mutually agreed' }}</span></td>
            <td><span class="lbl">Expected Date of Joining</span><span class="val">{{ $application->expected_joining_date?->format('d.m.Y') ?: '—' }}</span></td>
            <td><span class="lbl">Reporting To</span><span class="val">{{ $application->reporting_to ?: 'Hospital Administrator / HOD' }}</span></td>
        </tr>
        <tr>
            <td><span class="lbl">Probation Period</span><span class="val">{{ $application->probation_months !== null ? $application->probation_months.' Month(s)' : '—' }}</span></td>
            <td><span class="lbl">Notice Period</span><span class="val">{{ $application->notice_period_days !== null ? $application->notice_period_days.' Day(s)' : '—' }}</span></td>
            <td><span class="lbl">Medical Fitness Clearance</span><span class="val">{{ $application->fitness_status_label }}{{ $application->fitness_cert_no ? ' ('.$application->fitness_cert_no.')' : '' }}</span></td>
        </tr>
    </table>

    @if($application->job_summary)
        <div class="section-hdr">Key Duties &amp; Job Summary</div>
        <div class="note-box">{{ $application->job_summary }}</div>
    @endif

    <div class="section-hdr">General Terms &amp; Conditions</div>
    <div class="note-box" style="font-size: 8.5pt;">{{ $application->appointment_terms ?: "1. This appointment is subject to verification of original educational, experience, identity, and council registration certificates.\n2. Continuation of appointment is subject to satisfactory pre-employment medical fitness clearance and adherence to hospital infection control, patient safety, and confidentiality policies.\n3. During the probation period, performance will be reviewed prior to confirmation.\n4. Either party may terminate employment by providing written notice or notice pay as specified above.\n5. You shall carry out assigned shifts and duties in accordance with Guru Hospital HR policies and applicable statutory guidelines." }}</div>

    <div class="letter-body">
        <p>Please sign and return a duplicate copy of this letter as a token of your acceptance of the above terms and conditions along with your joining credentials.</p>
    </div>

    <div class="sig-row">
        <div class="sig-col">
            <div style="font-size: 8pt; margin-bottom: 24px; color:#334155;">
                <strong>Candidate Acceptance:</strong> I accept this appointment order and agree to abide by the terms stated above.
                @if($application->offer_accepted_at)<br>Accepted Date: {{ $application->offer_accepted_at->format('d.m.Y') }}@endif
            </div>
            <div class="sig-line">Signature of Candidate &amp; Date</div>
        </div>
        <div class="sig-col-right">
            <div style="font-size: 8pt; margin-bottom: 24px; color:#334155;">
                For <strong>GURU HOSPITAL</strong>
            </div>
            <div class="sig-line">Authorized Signatory / Managing Director<br>(Stamp &amp; Signature)</div>
        </div>
    </div>

    <div class="disclaimer">Draft appointment order generated for review and execution by authorised hospital leadership. Not valid without official signature and seal.</div>
</body>
</html>
