<div class="hdr-wrap">
    @if(!empty($logoBase64))
        <div class="hdr-logo">
            <img src="{{ $logoBase64 }}" alt="Guru Hospital">
        </div>
    @endif
    <div class="hdr-center">
        <div class="hdr-name">GURU HOSPITAL</div>
        <div class="hdr-addr">
            32, A/2, Antony Street, Nethaji Bypass Road, Govt. Medical College Hospital Opp., Dharmapuri - 636 701.<br>
            Ph: 04342-262266 &bull; Cell: 7418084266
        </div>
    </div>
    <div class="hdr-meta">
        <div class="hdr-badge">{{ $badge ?? 'HR RECORD' }}</div>
        <div><strong>Ref:</strong> {{ $refNo ?? $application->application_no }}</div>
        <div><strong>Date:</strong> {{ $docDate ?? now('Asia/Kolkata')->format('d.m.Y') }}</div>
    </div>
</div>
