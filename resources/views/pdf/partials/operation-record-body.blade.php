@php
    $admittingUnit = $admission->department ?: ($admission->consultant ?: '');
    $procedureDateStr = $admission->procedure_at?->format('d.m.Y h:i a')
        ?? ($admission->admission_at?->format('d.m.Y') ?? '');
    $procedureMain = $admission->procedure_name
        ?: ($isNatDel
            ? 'NORMAL VAGINAL DELIVERY'
            : ($isMedical
                ? ($admission->procedure_done ?: 'MEDICAL / CONSERVATIVE MANAGEMENT')
                : 'ELECTIVE LSCS'));
    $procedureDoneExtra = trim((string) ($admission->procedure_done ?? ''));
    $showProcedureDoneExtra = $procedureDoneExtra !== ''
        && strcasecmp($procedureDoneExtra, trim((string) $procedureMain)) !== 0;

    $primaryDoctor = $isMedical
        ? ($admission->consultant ?: '')
        : ($admission->surgeon ?: ($admission->consultant ?: ''));
    $assistantName = $isMedical
        ? ($admission->assisted_by ?: ($admission->assistant ?: ''))
        : ($admission->assisted_surgeon ?: ($admission->assisted_by ?: ($admission->assistant ?: '')));
    $anaesthesiaVal = $admission->anaesthesia_type
        ?: ($isNatDel ? 'Local Infiltration / None' : ($isMedical ? 'Nil' : 'Spinal'));
    $signDoc = $isMedical ? $admission->consultant : ($admission->surgeon ?: $admission->consultant);
    $hasExtraTeamRow = !empty($admission->ot_technician) || !empty($admission->assisted_anaesthetist);
    $procCombined = trim(($admission->procedure_done ?? '') . ' ' . ($admission->procedure_name ?? ''));
    $isLscs = (bool) preg_match('/\b(lscs|caesarean|cesarean|c-section)\b/i', $procCombined);
    $showPediatricianRow = $admission->isDelivery() || $isLscs || !empty($admission->pediatrician_name);
    $pairExtraWithPediatrics = $showPediatricianRow && ((bool) $admission->ot_technician xor (bool) $admission->assisted_anaesthetist);
    $showSeparateExtraRow = $hasExtraTeamRow && !$pairExtraWithPediatrics;
    $teamExtraRowsCount = ($showPediatricianRow ? 1 : 0) + ($showSeparateExtraRow ? 1 : 0);
    $procedureDetailMinHeight = $teamExtraRowsCount >= 2 ? 300 : ($teamExtraRowsCount === 1 ? 330 : 360);
    $doctorStamp = $admission->doctor_stamp_details;
    $hasMetrics = !empty($admission->blood_loss_ml) || !empty($admission->specimen) || !empty($admission->drain);
@endphp

@if($isNatDel || $isMedical)
    <div style="text-align: center; margin: 0 0 8px 0; font-size: 9.5pt; font-weight: 700; color: #000a80; letter-spacing: 0.6px; text-transform: uppercase;">
        {{ $isNatDel ? 'LABOUR / DELIVERY NOTES' : 'MEDICAL / CLINICAL PROCEDURE NOTES' }}
    </div>
@endif

{{-- BOX 1: PATIENT INFORMATION --}}
<div style="border: 1.4px solid #000a80; border-radius: 11px; padding: 9px 14px; margin-bottom: 10px; font-family: 'Nirmala', 'DejaVu Sans', Arial, 'Helvetica Neue', Helvetica, sans-serif;">
    <table style="width: 100%; border-collapse: collapse; font-size: 9.5pt; table-layout: fixed;">
        <tr>
            <td style="width: 41%; padding: 2px 8px 10px 0; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80;">Name :</span>
                <span style="font-weight: 700; color: #111; margin-left: 4px;">{{ $admission->patient_name }}</span>
            </td>
            <td style="width: 27%; padding: 2px 8px 10px 0; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80;">UHID No. :</span>
                <span style="color: #111; margin-left: 4px;">{{ $admission->uhid }}</span>
            </td>
            <td style="width: 14%; padding: 2px 6px 10px 0; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80;">Age :</span>
                <span style="color: #111; margin-left: 4px;">{{ $admission->age }}</span>
            </td>
            <td style="width: 18%; padding: 2px 0 10px 0; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80;">Sex :</span>
                <span style="color: #111; margin-left: 4px;">{{ $admission->sex ?? '' }}</span>
            </td>
        </tr>
        <tr>
            <td style="padding: 4px 8px 2px 0; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80;">Admitting Unit :</span>
                <span style="color: #111; margin-left: 4px;">{{ $admittingUnit }}</span>
            </td>
            <td style="padding: 4px 8px 2px 0; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80;">IP No. :</span>
                <span style="color: #111; margin-left: 4px;">{{ $admission->ip_no }}</span>
            </td>
            <td style="padding: 4px 6px 2px 0; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80;">Ward :</span>
            </td>
            <td style="padding: 4px 0 2px 0; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80;">Room / Bed No. :</span>
                @if(!empty($admission->ward_room_no))
                    <span style="color: #111; margin-left: 3px;">{{ $admission->ward_room_no }}</span>
                @endif
            </td>
        </tr>
    </table>
</div>

{{-- BOX 2: DIAGNOSIS --}}
<div style="border: 1.4px solid #000a80; border-radius: 11px; padding: 8px 14px; min-height: 76px; margin-bottom: 10px; font-family: 'Nirmala', 'DejaVu Sans', Arial, 'Helvetica Neue', Helvetica, sans-serif;">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="font-weight: 700; font-size: 9.8pt; color: #000a80; padding: 0;">Diagnosis</td>
            @if(!empty($admission->icd_code))
                <td style="text-align: right; font-size: 8.8pt; color: #000a80; padding: 0;">
                    <strong>ICD Code :</strong> <span style="color: #111;">{{ $admission->icd_code }}</span>
                </td>
            @endif
        </tr>
    </table>
    @if(!empty($admission->diagnosis))
        <div style="margin-top: 6px; font-size: 10pt; font-weight: 600; color: #111; line-height: 1.4; white-space: pre-line;">{{ $admission->diagnosis }}</div>
    @endif
</div>

{{-- BOX 3: OPERATIVE PROCEDURE --}}
<div style="border: 1.4px solid #000a80; border-radius: 11px; padding: 8px 14px; min-height: 86px; margin-bottom: 10px; font-family: 'Nirmala', 'DejaVu Sans', Arial, 'Helvetica Neue', Helvetica, sans-serif;">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="font-weight: 700; font-size: 9.8pt; color: #000a80; padding: 0;">
                {{ $isNatDel ? 'Mode of Delivery / Procedure' : ($isMedical ? 'Clinical / Medical Procedure' : 'Operative Procedure') }}
            </td>
            <td style="text-align: right; font-size: 9.3pt; color: #000a80; padding: 0; white-space: nowrap;">
                <strong>Date :</strong>
                <span style="color: #111; font-weight: 600; margin-left: 4px;">{{ $procedureDateStr }}</span>
            </td>
        </tr>
    </table>
    <div style="margin-top: 6px; font-size: 10pt; font-weight: 700; color: #111; line-height: 1.4;">{{ $procedureMain }}</div>
    @if($showProcedureDoneExtra)
        <div style="margin-top: 3px; font-size: 9.5pt; color: #222; line-height: 1.35;">{{ $procedureDoneExtra }}</div>
    @endif
</div>

{{-- TEAM & ANAESTHESIA GRID --}}
<table style="width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 9.4pt; font-family: 'Nirmala', 'DejaVu Sans', Arial, 'Helvetica Neue', Helvetica, sans-serif; table-layout: fixed;">
    <tr>
        <td style="width: 16%; font-weight: 700; color: #000a80; padding: 6px 8px; border-right: 1.2px solid #000a80; border-bottom: 1.2px solid #000a80; vertical-align: middle;">
            {{ $isNatDel ? 'DELIVERED BY' : ($isMedical ? 'ATTENDING PHYSICIAN' : 'Surgeon') }}
        </td>
        <td style="width: 34%; color: #111; padding: 6px 10px; border-right: 1.2px solid #000a80; border-bottom: 1.2px solid #000a80; vertical-align: middle;">
            {{ $primaryDoctor }}
        </td>
        <td style="width: 16%; font-weight: 700; color: #000a80; padding: 6px 8px; border-bottom: 1.2px solid #000a80; vertical-align: middle;">
            Anaesthetist
        </td>
        <td style="width: 34%; color: #111; padding: 6px 10px; border-bottom: 1.2px solid #000a80; vertical-align: middle;">
            {{ $admission->anaesthetist ?? '' }}
        </td>
    </tr>
    <tr>
        <td style="font-weight: 700; color: #000a80; padding: 6px 8px; border-right: 1.2px solid #000a80; border-bottom: 1.2px solid #000a80; vertical-align: middle;">
            {{ $isNatDel ? 'Assisted By' : ($isMedical ? 'Clinical Staff' : 'Assistant') }}
        </td>
        <td style="color: #111; padding: 6px 10px; border-right: 1.2px solid #000a80; border-bottom: 1.2px solid #000a80; vertical-align: middle;">
            {{ $assistantName }}
        </td>
        <td style="font-weight: 700; color: #000a80; padding: 6px 8px; border-bottom: 1.2px solid #000a80; vertical-align: middle;">
            Anaesthesia
        </td>
        <td style="color: #111; padding: 6px 10px; border-bottom: 1.2px solid #000a80; vertical-align: middle;">
            {{ $anaesthesiaVal }}
        </td>
    </tr>
    <tr>
        <td style="font-weight: 700; color: #000a80; padding: 6px 8px; border-right: 1.2px solid #000a80;{{ ($showPediatricianRow || $showSeparateExtraRow) ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle;">
            TQ Time
        </td>
        <td style="color: #111; padding: 6px 10px; border-right: 1.2px solid #000a80;{{ ($showPediatricianRow || $showSeparateExtraRow) ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle;">
            &nbsp;
        </td>
        <td style="font-weight: 700; color: #000a80; padding: 6px 8px;{{ ($showPediatricianRow || $showSeparateExtraRow) ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle;">
            Nurse
        </td>
        <td style="color: #111; padding: 6px 10px;{{ ($showPediatricianRow || $showSeparateExtraRow) ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle;">
            {{ $admission->staff_nurse ?? '' }}
        </td>
    </tr>
    @if($showPediatricianRow)
    <tr>
        <td style="font-weight: 700; color: #000a80; padding: 6px 8px; border-right: 1.2px solid #000a80;{{ $showSeparateExtraRow ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle;">
            Pediatrician
        </td>
        <td style="color: #111; padding: 6px 10px;{{ $pairExtraWithPediatrics ? ' border-right: 1.2px solid #000a80;' : '' }}{{ $showSeparateExtraRow ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle;"@if(!$pairExtraWithPediatrics) colspan="3"@endif>
            {{ $admission->pediatrician_name ?? '' }}
        </td>
        @if($pairExtraWithPediatrics)
            <td style="font-weight: 700; color: #000a80; padding: 6px 8px;{{ $showSeparateExtraRow ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle;">
                {{ !empty($admission->ot_technician) ? 'OT Technician' : 'Asst. Anaesthetist' }}
            </td>
            <td style="color: #111; padding: 6px 10px;{{ $showSeparateExtraRow ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle;">
                {{ !empty($admission->ot_technician) ? $admission->ot_technician : $admission->assisted_anaesthetist }}
            </td>
        @endif
    </tr>
    @endif
    @if($showSeparateExtraRow)
    <tr>
        <td style="font-weight: 700; color: #000a80; padding: 6px 8px; border-right: 1.2px solid #000a80; vertical-align: middle;">
            OT Technician
        </td>
        <td style="color: #111; padding: 6px 10px; border-right: 1.2px solid #000a80; vertical-align: middle;">
            {{ $admission->ot_technician ?? '' }}
        </td>
        <td style="font-weight: 700; color: #000a80; padding: 6px 8px; vertical-align: middle;">
            Asst. Anaesthetist
        </td>
        <td style="color: #111; padding: 6px 10px; vertical-align: middle;">
            {{ $admission->assisted_anaesthetist ?? '' }}
        </td>
    </tr>
    @endif
</table>

{{-- BOX 4: PROCEDURE IN DETAIL --}}
<div style="border: 1.4px solid #000a80; border-radius: 11px; padding: 10px 14px; min-height: {{ $procedureDetailMinHeight }}px; margin-bottom: 14px; font-family: 'Nirmala', 'DejaVu Sans', Arial, 'Helvetica Neue', Helvetica, sans-serif; font-size: 9.8pt; line-height: 1.45; color: #111;">
    <div style="font-weight: 700; font-size: 9.8pt; color: #000a80; margin-bottom: 8px;">Procedure in Detail</div>

    <div style="font-weight: 700; font-size: 9.2pt; color: #111; margin-bottom: 2px;">
        {{ $isNatDel ? 'DELIVERY NOTE :' : ($isMedical ? 'CLINICAL PROCEDURE NOTE :' : 'PROCEDURE NOTE :') }}
    </div>
    @if(!empty($admission->procedure_note))
        <div style="text-align: justify; line-height: 1.45; margin-bottom: 8px;">{!! nl2br(e($admission->procedure_note)) !!}</div>
    @endif

    @if(!empty($admission->incision))
        <div style="margin-top: 6px; margin-bottom: 6px;">
            <strong style="font-size: 9.2pt; color: #111;">{{ $isNatDel ? 'EPISIOTOMY / TEAR :' : ($isMedical ? 'APPROACH / ACCESS :' : 'INCISION :') }}</strong>
            <span>{!! nl2br(e($admission->incision)) !!}</span>
        </div>
    @endif

    @if(!empty($admission->findings))
        <div style="font-weight: 700; font-size: 9.2pt; color: #111; margin-top: 6px; margin-bottom: 2px;">FINDINGS :</div>
        <div style="text-align: justify; line-height: 1.45; margin-bottom: 6px;">{!! nl2br(e($admission->findings)) !!}</div>
    @endif

    @if(!empty($admission->complications))
        <div style="font-weight: 700; font-size: 9.2pt; color: #111; margin-top: 6px; margin-bottom: 2px;">COMPLICATIONS :</div>
        <div style="text-align: justify; line-height: 1.45; margin-bottom: 6px;">{!! nl2br(e($admission->complications)) !!}</div>
    @endif

    @if($hasMetrics)
        <table style="width: 100%; border-collapse: collapse; margin-top: 8px; margin-bottom: 6px; font-size: 9.4pt;">
            <tr>
                <td style="width: 35%; padding: 2px 6px 2px 0;">
                    <strong style="color: #000;">BLOOD LOSS (ML) :</strong>
                    <span>{{ $admission->blood_loss_ml ? $admission->blood_loss_ml . ' ml' : '' }}</span>
                </td>
                <td style="width: 35%; padding: 2px 6px 2px 0;">
                    <strong style="color: #000;">SPECIMEN :</strong>
                    <span>{{ $admission->specimen ?? '' }}</span>
                </td>
                <td style="width: 30%; padding: 2px 0;">
                    <strong style="color: #000;">DRAIN :</strong>
                    <span>{{ $admission->drain ?? '' }}</span>
                </td>
            </tr>
        </table>
    @endif

    @if($admission->isDelivery())
        <table style="width: 100%; border-collapse: collapse; margin-top: 8px; margin-bottom: 6px; font-size: 9.5pt;">
            <tr>
                <td style="font-weight: 700; width: 12%; vertical-align: top; padding: 2px 0;">BABY :</td>
                <td style="width: 88%; vertical-align: top; padding: 2px 0;">
                    @if($admission->newborns->isNotEmpty())
                        @foreach($admission->newborns as $baby)
                            <div style="margin-bottom: 4px;">
                                Alive {{ $baby->sex ?: 'newborn' }} baby on {{ $baby->birth_at?->format('d.m.Y @ h.iA') ?? ($admission->procedure_at?->format('d.m.Y @ h.iA') ?? '') }}<br>
                                Baby Weight {{ $baby->birth_weight_kg ? number_format($baby->birth_weight_kg, 3) . 'Kg' : '—' }}
                                @if($baby->neonatal_care)
                                    <span style="color: #555;">({{ $baby->neonatal_care }})</span>
                                @endif
                                @if($baby->notes)
                                    <div style="color: #333; font-size: 9pt;">Presentation / Notes: {{ $baby->notes }}</div>
                                @endif
                            </div>
                        @endforeach
                    @else
                        <div>Newborn details not recorded.</div>
                    @endif
                </td>
            </tr>
        </table>
    @endif
</div>

{{-- FOOTER NOTE & SIGNATURE --}}
<table style="width: 100%; border-collapse: collapse; margin-top: 4px; page-break-inside: avoid; font-family: 'Nirmala', 'DejaVu Sans', Arial, 'Helvetica Neue', Helvetica, sans-serif;">
    <tr>
        <td style="width: 64%; vertical-align: top; font-size: 8.5pt; color: #000a80; padding: 0 10px 0 2px;">
            Note: Pt. details, Date, Time &amp; Signature must be affixed in each and every order.
        </td>
        <td style="width: 36%; text-align: right; vertical-align: top; padding: 38px 2px 0 0;">
            <div style="font-weight: 700; font-size: 9.5pt; color: #000a80;">
                {{ $isNatDel ? 'OBSTETRICIAN / DOCTOR SEAL & SIGNATURE' : 'Signature of Doctor' }}
            </div>
            @if(!empty($doctorStamp))
                <div style="display: inline-block; margin-top: 6px; padding: 3px 9px; border: 1.2pt solid #1e3a8a; border-radius: 2px; text-align: center; background: transparent; color: #1e3a8a; line-height: 1.2; font-family: Arial, 'Helvetica Neue', Helvetica, sans-serif;">
                    <div style="font-size: 7.2pt; font-weight: 700; letter-spacing: 0.2px; text-transform: uppercase;">{{ $doctorStamp['name'] }}</div>
                    <div style="font-size: 6.7pt; font-weight: 600; letter-spacing: 0.2px;">{{ $doctorStamp['reg_no'] }}</div>
                    <div style="font-size: 6.7pt; font-weight: 600; letter-spacing: 0.1px;">{{ $doctorStamp['line1'] }}</div>
                    @if(!empty($doctorStamp['line2']))
                        <div style="font-size: 6.7pt; font-weight: 600; letter-spacing: 0.1px;">{{ $doctorStamp['line2'] }}</div>
                    @endif
                    <div style="font-size: 6.7pt; font-weight: 600; letter-spacing: 0.2px;">{{ $doctorStamp['location'] }}</div>
                </div>
            @elseif(!empty($signDoc))
                <div style="font-size: 8.3pt; color: #333; margin-top: 3px;">{{ $signDoc }}</div>
            @endif
        </td>
    </tr>
</table>

{{-- PAGE 2: CONTINUATION SHEET --}}
<div style="page-break-before: always; break-before: page; font-family: 'Nirmala', 'DejaVu Sans', Arial, 'Helvetica Neue', Helvetica, sans-serif;">
    {{-- TOP PATIENT STRIP --}}
    <table style="width: 100%; border-collapse: collapse; margin: 2px 0 16px 0; font-size: 9.5pt; table-layout: fixed;">
        <tr>
            <td style="width: 37%; padding: 2px 8px 2px 2px; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80;">Name :</span>
                <span style="font-weight: 700; color: #111; margin-left: 4px;">{{ $admission->patient_name }}</span>
            </td>
            <td style="width: 33%; padding: 2px 8px 2px 0; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80;">UHID / IP No. :</span>
                <span style="color: #111; margin-left: 4px;">{{ trim(($admission->uhid ?? '') . (($admission->uhid && $admission->ip_no) ? ' / ' : '') . ($admission->ip_no ?? '')) }}</span>
            </td>
            <td style="width: 14%; padding: 2px 6px 2px 0; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80;">Age :</span>
                <span style="color: #111; margin-left: 4px;">{{ $admission->age }}</span>
            </td>
            <td style="width: 16%; padding: 2px 2px 2px 0; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80;">Sex :</span>
                <span style="color: #111; margin-left: 4px;">{{ $admission->sex ?? '' }}</span>
            </td>
        </tr>
    </table>

    {{-- CONTINUATION LABEL & BOX --}}
    <div style="font-weight: 700; font-size: 9.8pt; color: #000a80; margin: 0 0 6px 2px;">
        Procedure in Detail Contd........................
    </div>
    <div style="border: 1.4px solid #000a80; border-radius: 11px; padding: 12px 14px; min-height: 470px; margin-bottom: 16px; font-size: 9.8pt; line-height: 1.45; color: #111;">
        &nbsp;
    </div>

    {{-- MATERIALS FORWARDED BOX --}}
    <div style="border: 1.4px solid #000a80; border-radius: 11px; padding: 10px 14px; min-height: 185px; margin-bottom: 12px; font-size: 9.8pt; line-height: 1.45; color: #111;">
        <div style="font-weight: 700; font-size: 9.6pt; color: #000a80; margin-bottom: 8px;">
            Materials Forwarded to HPE / C&amp;S / OTHERS
        </div>
        @if(!empty($admission->specimen))
            <div style="font-size: 9.8pt; color: #111; line-height: 1.45; white-space: pre-line;">{{ $admission->specimen }}</div>
        @endif
    </div>

    {{-- NAME OF DOCTOR & SIGNATURE --}}
    <table style="width: 100%; border-collapse: collapse; margin: 4px 0 10px 0; page-break-inside: avoid;">
        <tr>
            <td style="width: 60%; padding: 0 10px 0 2px; vertical-align: top; font-size: 9.5pt;">
                <strong style="color: #000a80;">NAME OF DOCTOR :</strong>
                @if(!empty($signDoc))
                    <span style="color: #111; margin-left: 6px; font-weight: 600;">{{ $signDoc }}</span>
                @endif
            </td>
            <td style="width: 40%; text-align: right; padding: 38px 2px 0 0; vertical-align: top; font-size: 9.5pt;">
                <strong style="color: #000a80;">SIGNATURE OF DOCTOR</strong>
                @if(!empty($doctorStamp))
                    <div style="margin-top: 6px; text-align: right;">
                        <div style="display: inline-block; padding: 3px 9px; border: 1.2pt solid #1e3a8a; border-radius: 2px; text-align: center; background: transparent; color: #1e3a8a; line-height: 1.2; font-family: Arial, 'Helvetica Neue', Helvetica, sans-serif;">
                            <div style="font-size: 7.2pt; font-weight: 700; letter-spacing: 0.2px; text-transform: uppercase;">{{ $doctorStamp['name'] }}</div>
                            <div style="font-size: 6.7pt; font-weight: 600; letter-spacing: 0.2px;">{{ $doctorStamp['reg_no'] }}</div>
                            <div style="font-size: 6.7pt; font-weight: 600; letter-spacing: 0.1px;">{{ $doctorStamp['line1'] }}</div>
                            @if(!empty($doctorStamp['line2']))
                                <div style="font-size: 6.7pt; font-weight: 600; letter-spacing: 0.1px;">{{ $doctorStamp['line2'] }}</div>
                            @endif
                            <div style="font-size: 6.7pt; font-weight: 600; letter-spacing: 0.2px;">{{ $doctorStamp['location'] }}</div>
                        </div>
                    </div>
                @endif
            </td>
        </tr>
    </table>

    {{-- FOOTER NOTE --}}
    <div style="font-size: 8.5pt; color: #000a80; padding-left: 2px; margin-top: 6px; page-break-inside: avoid;">
        Note: Pt. details, Date, Time &amp; Signature must be affixed in each and every order.
    </div>
</div>
