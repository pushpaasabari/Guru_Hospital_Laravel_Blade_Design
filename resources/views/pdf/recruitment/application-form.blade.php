<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Application Form — {{ $application->application_no }}</title>
    @include('pdf.recruitment._styles')
</head>
<body>
    @include('pdf.recruitment._header', ['badge' => 'APPLICATION', 'refNo' => $application->application_no, 'docDate' => $application->application_date?->format('d.m.Y')])
    <div class="doc-title">Staff Employment Application Form</div>

    <div class="section-hdr">1. Position &amp; Application Details</div>
    <table class="kv-table">
        <tr>
            <td style="width:34%;"><span class="lbl">Position Applied For</span><span class="val">{{ $application->position_applied }}</span></td>
            <td style="width:33%;"><span class="lbl">Department</span><span class="val">{{ $application->department }}</span></td>
            <td style="width:33%;"><span class="lbl">Employment Type / Shift</span><span class="val">{{ $application->employment_type_label }} &bull; {{ $application->preferred_shift ?: 'General' }}</span></td>
        </tr>
        <tr>
            <td><span class="lbl">Application Date</span><span class="val">{{ $application->application_date?->format('d.m.Y') ?: '—' }}</span></td>
            <td><span class="lbl">Source / Referral</span><span class="val">{{ $application->source ?: '—' }}</span></td>
            <td><span class="lbl">Expected Salary / Available From</span><span class="val">{{ $application->expected_salary !== null ? 'Rs. '.number_format($application->expected_salary, 0) : '—' }} / {{ $application->available_from?->format('d.m.Y') ?: '—' }}</span></td>
        </tr>
    </table>

    <div class="section-hdr">2. Personal &amp; Contact Information</div>
    <table class="kv-table">
        <tr>
            <td style="width:45%;"><span class="lbl">Full Name</span><span class="val">{{ $application->full_name }}</span></td>
            <td style="width:20%;"><span class="lbl">Gender</span><span class="val">{{ $application->gender ?: '—' }}</span></td>
            <td style="width:35%;"><span class="lbl">Date of Birth / Age</span><span class="val">{{ $application->date_of_birth?->format('d.m.Y') ?: '—' }}{{ $application->age ? ' ('.$application->age.' Yrs)' : '' }}</span></td>
        </tr>
        <tr>
            <td><span class="lbl">Mobile / Alternate Phone</span><span class="val">{{ $application->phone }}{{ $application->alternate_phone ? ' / '.$application->alternate_phone : '' }}</span></td>
            <td colspan="2"><span class="lbl">Email Address</span><span class="val">{{ $application->email ?: '—' }}</span></td>
        </tr>
        <tr>
            <td colspan="3"><span class="lbl">Residential Address</span><span class="val-plain">{{ $application->address ?: '—' }}</span></td>
        </tr>
        <tr>
            <td colspan="2"><span class="lbl">Emergency Contact Name</span><span class="val">{{ $application->emergency_contact_name ?: '—' }}</span></td>
            <td><span class="lbl">Emergency Contact Phone</span><span class="val">{{ $application->emergency_contact_phone ?: '—' }}</span></td>
        </tr>
    </table>

    <div class="section-hdr">3. Education, Registration &amp; Experience</div>
    <table class="kv-table">
        <tr>
            <td style="width:50%;"><span class="lbl">Qualification / Degree</span><span class="val">{{ $application->qualification ?: '—' }}</span></td>
            <td style="width:50%;"><span class="lbl">Specialization</span><span class="val">{{ $application->specialization ?: '—' }}</span></td>
        </tr>
        <tr>
            <td><span class="lbl">Total Experience</span><span class="val">{{ $application->experience_years !== null ? $application->experience_years.' Year(s)' : '—' }}</span></td>
            <td><span class="lbl">Current / Previous Employer</span><span class="val">{{ $application->current_employer ?: '—' }}</span></td>
        </tr>
        <tr>
            <td><span class="lbl">Professional / Council Reg. No.</span><span class="val">{{ $application->registration_no ?: '—' }}</span></td>
            <td><span class="lbl">Registering Council / Board</span><span class="val">{{ $application->registration_council ?: '—' }}</span></td>
        </tr>
    </table>

    <div class="section-hdr">4. References &amp; Applicant Notes</div>
    <table class="kv-table">
        <tr>
            <td style="width:50%;"><span class="lbl">References</span><span class="val-plain">{{ $application->references_info ?: '—' }}</span></td>
            <td style="width:50%;"><span class="lbl">Additional Notes</span><span class="val-plain">{{ $application->applicant_notes ?: '—' }}</span></td>
        </tr>
    </table>

    <div class="note-box" style="margin-top: 12px; font-size: 8.2pt;">
        <strong>Applicant Declaration:</strong> I hereby declare that the information furnished above is true and correct to the best of my knowledge. I understand that any false information or concealment of facts may result in rejection of my application or termination of employment.
    </div>

    <div class="sig-row">
        <div class="sig-col">
            <div class="sig-line">HR / Office Receiving Signature &amp; Date</div>
        </div>
        <div class="sig-col-right">
            <div class="sig-line">Signature of Applicant &amp; Date</div>
        </div>
    </div>

    <div class="disclaimer">Draft HR record generated by Guru Hospital system. Valid upon applicant and authorised signatory verification.</div>
</body>
</html>
