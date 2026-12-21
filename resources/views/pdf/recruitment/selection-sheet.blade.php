<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Selection Evaluation Sheet — {{ $application->application_no }}</title>
    @include('pdf.recruitment._styles')
</head>
<body>
    @include('pdf.recruitment._header', ['badge' => 'SELECTION', 'refNo' => $application->application_no, 'docDate' => $application->interview_at?->format('d.m.Y') ?? now('Asia/Kolkata')->format('d.m.Y')])
    <div class="doc-title">Interview &amp; Selection Evaluation Sheet</div>

    <div class="section-hdr">1. Candidate Summary</div>
    <table class="kv-table">
        <tr>
            <td style="width:40%;"><span class="lbl">Candidate Name</span><span class="val">{{ $application->full_name }}</span></td>
            <td style="width:30%;"><span class="lbl">Position Applied</span><span class="val">{{ $application->position_applied }}</span></td>
            <td style="width:30%;"><span class="lbl">Department</span><span class="val">{{ $application->department }}</span></td>
        </tr>
        <tr>
            <td><span class="lbl">Qualification / Reg. No.</span><span class="val">{{ $application->qualification ?: '—' }}{{ $application->registration_no ? ' ('.$application->registration_no.')' : '' }}</span></td>
            <td><span class="lbl">Experience</span><span class="val">{{ $application->experience_years !== null ? $application->experience_years.' Yr(s)' : '—' }}</span></td>
            <td><span class="lbl">Contact</span><span class="val">{{ $application->phone }}</span></td>
        </tr>
    </table>

    <div class="section-hdr">2. Screening Record</div>
    <div class="note-box">
        <strong>Shortlisted At:</strong> {{ $application->shortlisted_at?->format('d.m.Y h:i A') ?: '—' }}
        @if($application->shortlistedByUser) &bull; <strong>By:</strong> {{ $application->shortlistedByUser->name }} @endif
        <br>
        {{ $application->screening_notes ?: 'No screening remarks recorded.' }}
    </div>

    <div class="section-hdr">3. Interview Details &amp; Scoring Matrix</div>
    <table class="kv-table">
        <tr>
            <td style="width:33%;"><span class="lbl">Interview Date &amp; Time</span><span class="val">{{ $application->interview_at?->format('d.m.Y h:i A') ?: '—' }}</span></td>
            <td style="width:27%;"><span class="lbl">Mode</span><span class="val">{{ $application->interview_mode ?: '—' }}</span></td>
            <td style="width:40%;"><span class="lbl">Interviewer / Panel</span><span class="val">{{ $application->interviewer_name ?: '—' }}</span></td>
        </tr>
    </table>

    <table class="kv-table">
        <thead>
            <tr>
                <th style="width:60%;">Evaluation Criterion</th>
                <th style="width:20%; text-align:center;">Max Score</th>
                <th style="width:20%; text-align:center;">Score Awarded</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Clinical / Technical Competence &amp; Role Knowledge</td>
                <td style="text-align:center;">10</td>
                <td style="text-align:center; font-weight:700;">{{ $application->score_technical !== null ? $application->score_technical : '—' }}</td>
            </tr>
            <tr>
                <td>Communication, Professionalism &amp; Patient Care Attitude</td>
                <td style="text-align:center;">10</td>
                <td style="text-align:center; font-weight:700;">{{ $application->score_communication !== null ? $application->score_communication : '—' }}</td>
            </tr>
            <tr>
                <td>Relevant Hospital / Work Experience Fit</td>
                <td style="text-align:center;">10</td>
                <td style="text-align:center; font-weight:700;">{{ $application->score_experience !== null ? $application->score_experience : '—' }}</td>
            </tr>
            <tr>
                <td>Education, Licensing &amp; Credential Verification</td>
                <td style="text-align:center;">10</td>
                <td style="text-align:center; font-weight:700;">{{ $application->score_credentials !== null ? $application->score_credentials : '—' }}</td>
            </tr>
            <tr style="background:#f1f5f9;">
                <td style="font-weight:800;">TOTAL SCORE</td>
                <td style="text-align:center; font-weight:800;">40</td>
                <td style="text-align:center; font-weight:800; color:#0F5C63;">{{ $application->total_score !== null ? $application->total_score.' / 40' : '—' }}</td>
            </tr>
        </tbody>
    </table>

    <div class="section-hdr">4. Selection Decision &amp; Remarks</div>
    <table class="kv-table">
        <tr>
            <td style="width:35%;">
                <span class="lbl">Final Decision</span>
                <span class="val">{{ $application->selection_decision ? (\App\Models\StaffApplication::SELECTION_DECISIONS[$application->selection_decision] ?? ucfirst($application->selection_decision)) : 'Pending' }}</span>
            </td>
            <td style="width:35%;">
                <span class="lbl">Selected Date</span>
                <span class="val">{{ $application->selected_at?->format('d.m.Y h:i A') ?: '—' }}</span>
            </td>
            <td style="width:30%;">
                <span class="lbl">Decision Recorded By</span>
                <span class="val">{{ $application->selectedByUser?->name ?: '—' }}</span>
            </td>
        </tr>
        <tr>
            <td colspan="3">
                <span class="lbl">Panel Remarks / Conditions</span>
                <span class="val-plain">{{ $application->selection_remarks ?: '—' }}</span>
            </td>
        </tr>
    </table>

    <div class="sig-row">
        <div class="sig-col">
            <div class="sig-line">Interviewer / Panel Member Signature</div>
        </div>
        <div class="sig-col-right">
            <div class="sig-line">Administrator / Approving Authority</div>
        </div>
    </div>

    <div class="disclaimer">Draft HR selection record pending authorised committee signature and retention in staff personal file.</div>
</body>
</html>
