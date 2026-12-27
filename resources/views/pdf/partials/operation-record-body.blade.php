@php
    $admittingUnit = $admission->department ?: ($admission->consultant ?: '');
    $procedureDateStr = $admission->procedure_at?->format('d.m.Y h:i a')
        ?? ($admission->admission_at?->format('d.m.Y') ?? '');
    $procedureSummary = trim((string) ($admission->procedure_done ?? ''));

    $primaryDoctor = $isMedical
        ? ($admission->consultant ?: '')
        : ($admission->surgeon ?: ($admission->consultant ?: ''));
    $assistantName = $isMedical
        ? ($admission->assisted_by ?: ($admission->assistant ?: ''))
        : ($admission->assisted_surgeon ?: ($admission->assisted_by ?: ($admission->assistant ?: '')));
    $anaesthesiaVal = $admission->anaesthesia_type
        ?: ($isNatDel ? 'Local Infiltration / None' : ($isMedical ? 'Nil' : 'Spinal'));
    $signDoc = $isMedical ? $admission->consultant : ($admission->surgeon ?: $admission->consultant);
    $doctorStamp = $admission->getDoctorStampFor($signDoc);

    $hasExtraTeamRow = !empty($admission->ot_technician) || !empty($admission->assisted_anaesthetist);
    $procCombined = trim(($admission->procedure_done ?? '') . ' ' . ($admission->procedure_name ?? ''));
    $isLscs = (bool) preg_match('/\b(lscs|caesarean|cesarean|c-section)\b/i', $procCombined);
    $showPediatricianRow = $admission->isDelivery() || $isLscs || !empty($admission->pediatrician_name);
    $pairExtraWithPediatrics = $showPediatricianRow && ((bool) $admission->ot_technician xor (bool) $admission->assisted_anaesthetist);
    $showSeparateExtraRow = $hasExtraTeamRow && !$pairExtraWithPediatrics;
    $teamExtraRowsCount = ($showPediatricianRow ? 1 : 0) + ($showSeparateExtraRow ? 1 : 0);
    $procedureDetailMinHeight = $teamExtraRowsCount >= 2 ? 290 : ($teamExtraRowsCount === 1 ? 320 : 350);
    $hasMetrics = !empty($admission->blood_loss_ml) || !empty($admission->specimen) || !empty($admission->drain);

    // Move trailing "MATERIALS FORWARDED TO PATHOLOGY..." / "SPECIMEN SENT..." block out of procedure_note
    // into Page 2's dedicated "Materials Forwarded to HPE / C&S / OTHERS" box without mutating DB data.
    $rawProcNote = trim((string) ($admission->procedure_note ?? ''));
    $extractedMaterials = '';
    if ($rawProcNote !== '' && preg_match('/\r?\n[ \t]*((?:MATERIALS?\s+FORWARDED(?:\s+TO\s+[^\r\n:]*)?|SPECIMEN(?:S)?\s+(?:SENT|FORWARDED)[^\r\n:]*)\s*:?)[ \t]*\r?\n+([\s\S]+)$/i', $rawProcNote, $matMatch, PREG_OFFSET_CAPTURE)) {
        $extractedMaterials = trim($matMatch[2][0]);
        $rawProcNote = rtrim(substr($rawProcNote, 0, $matMatch[0][1]));
    }
    $materialsText = collect([
        trim((string) ($admission->specimen ?? '')),
        $extractedMaterials,
    ])->filter(fn ($v) => $v !== '')->unique(fn ($v) => strtolower(trim($v)))->implode("\n");

    $noteParagraphs = $rawProcNote !== ''
        ? array_values(array_filter(preg_split('/\r?\n[ \t]*\r?\n+/', $rawProcNote), fn ($p) => trim($p) !== ''))
        : [];

    $postopOrderItems = [];
    $rawPostopOrders = trim((string) ($admission->postoperative_orders ?? ''));
    if ($rawPostopOrders !== '') {
        foreach (preg_split('/\r\n|\r|\n/', $rawPostopOrders) as $line) {
            $cleaned = trim((string) preg_replace('/^(?:[*•\-–—]+|\(\d+\)|#?\d+[\.\)\-:])\s*/u', '', trim($line)));
            if ($cleaned === '') {
                continue;
            }
            if (str_contains($cleaned, '|')) {
                $parts = array_values(array_filter(array_map('trim', explode('|', $cleaned)), fn ($p) => $p !== ''));
                $cleaned = implode(' — ', $parts);
            }
            if ($cleaned !== '') {
                $postopOrderItems[] = $cleaned;
            }
        }
    }
@endphp

@if($isNatDel || $isMedical)
    <div style="text-align: center; margin: 0 0 6px 0; font-size: 9.5pt; font-weight: 700; color: #000a80; letter-spacing: 0.6px; text-transform: uppercase;">
        {{ $isNatDel ? 'LABOUR / DELIVERY NOTES' : 'MEDICAL / CLINICAL PROCEDURE NOTES' }}
    </div>
@endif

{{-- BOX 1: PATIENT INFORMATION --}}
<div style="border: 1.4px solid #000a80; border-radius: 11px; padding: 7px 12px; margin-bottom: 7px; font-family: 'Nirmala', 'DejaVu Sans', Arial, 'Helvetica Neue', Helvetica, sans-serif;">
    <table style="width: 100%; border-collapse: collapse; font-size: 9.2pt; table-layout: fixed;">
        <tr>
            <td style="width: 39%; padding: 2px 6px 7px 0; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80;">Name :</span>
                <span style="font-weight: 700; color: #111; margin-left: 3px;">{{ $admission->patient_name }}</span>
            </td>
            <td style="width: 28%; padding: 2px 6px 7px 0; vertical-align: top; white-space: nowrap;">
                <span style="font-weight: 700; color: #000a80;">UHID No. :</span>
                <span style="color: #111; margin-left: 3px;">{{ $admission->uhid }}</span>
            </td>
            <td style="width: 13%; padding: 2px 4px 7px 0; vertical-align: top; white-space: nowrap;">
                <span style="font-weight: 700; color: #000a80;">Age :</span>
                <span style="color: #111; margin-left: 3px;">{{ $admission->age }}</span>
            </td>
            <td style="width: 20%; padding: 2px 0 7px 0; vertical-align: top; white-space: nowrap;">
                <span style="font-weight: 700; color: #000a80;">Sex :</span>
                <span style="color: #111; margin-left: 3px;">{{ $admission->sex ?? '' }}</span>
            </td>
        </tr>
        <tr>
            <td style="padding: 2px 6px 2px 0; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80;">Admitting Unit :</span>
                <span style="color: #111; margin-left: 3px;">{{ $admittingUnit }}</span>
            </td>
            <td style="padding: 2px 6px 2px 0; vertical-align: top; white-space: nowrap;">
                <span style="font-weight: 700; color: #000a80;">IP No. :</span>
                <span style="color: #111; margin-left: 3px;">{{ $admission->ip_no }}</span>
            </td>
            <td style="padding: 2px 4px 2px 0; vertical-align: top; white-space: nowrap;">
                <span style="font-weight: 700; color: #000a80;">Ward :</span>
            </td>
            <td style="padding: 2px 0 2px 0; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80; white-space: nowrap;">Room / Bed No. :</span>
                @if(!empty($admission->ward_room_no))
                    <span style="color: #111; margin-left: 3px;">{{ $admission->ward_room_no }}</span>
                @endif
            </td>
        </tr>
    </table>
</div>

{{-- BOX 2: DIAGNOSIS --}}
<div style="border: 1.4px solid #000a80; border-radius: 11px; padding: 6px 12px; min-height: 58px; margin-bottom: 7px; font-family: 'Nirmala', 'DejaVu Sans', Arial, 'Helvetica Neue', Helvetica, sans-serif;">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="font-weight: 700; font-size: 9.5pt; color: #000a80; padding: 0;">Diagnosis</td>
            @if(!empty($admission->icd_code))
                <td style="text-align: right; font-size: 8.6pt; color: #000a80; padding: 0; white-space: nowrap;">
                    <strong>ICD Code :</strong> <span style="color: #111;">{{ $admission->icd_code }}</span>
                </td>
            @endif
        </tr>
    </table>
    @if(!empty($admission->diagnosis))
        <div style="margin-top: 4px; font-size: 9.8pt; font-weight: 600; color: #111; line-height: 1.35; white-space: pre-line;">{{ $admission->diagnosis }}</div>
    @endif
    @if(!empty($admission->post_operative_diagnosis))
        <div style="margin-top: 4px; padding-top: 3px; border-top: 0.8px dashed #cbd5e1; font-size: 9.1pt; color: #111; line-height: 1.35; white-space: pre-line;">
            <strong style="color: #000a80;">Post Operative Diagnosis :</strong> {{ $admission->post_operative_diagnosis }}
        </div>
    @endif
</div>

{{-- BOX 3: OPERATIVE PROCEDURE --}}
<div style="border: 1.4px solid #000a80; border-radius: 11px; padding: 6px 12px; min-height: 64px; margin-bottom: 7px; font-family: 'Nirmala', 'DejaVu Sans', Arial, 'Helvetica Neue', Helvetica, sans-serif;">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="font-weight: 700; font-size: 9.5pt; color: #000a80; padding: 0;">
                {{ $isNatDel ? 'Mode of Delivery / Procedure' : ($isMedical ? 'Clinical / Medical Procedure' : 'Operative Procedure') }}
            </td>
            <td style="text-align: right; font-size: 9.1pt; color: #000a80; padding: 0; white-space: nowrap;">
                <strong>Date :</strong>
                <span style="color: #111; font-weight: 600; margin-left: 4px;">{{ $procedureDateStr }}</span>
            </td>
        </tr>
    </table>
    @if($procedureSummary !== '')
        <div style="margin-top: 4px; font-size: 9.8pt; font-weight: 700; color: #111; line-height: 1.35;">{{ $procedureSummary }}</div>
    @endif
</div>

{{-- TEAM & ANAESTHESIA GRID --}}
<table style="width: 100%; border-collapse: collapse; margin-bottom: 7px; font-size: 9.1pt; font-family: 'Nirmala', 'DejaVu Sans', Arial, 'Helvetica Neue', Helvetica, sans-serif; table-layout: fixed;">
    <tr>
        <td style="width: 19%; font-weight: 700; color: #000a80; padding: 5px 7px; border-right: 1.2px solid #000a80; border-bottom: 1.2px solid #000a80; vertical-align: middle;">
            {{ $isNatDel ? 'DELIVERED BY' : ($isMedical ? 'ATTENDING PHYSICIAN' : 'Surgeon') }}
        </td>
        <td style="width: 31%; color: #111; padding: 5px 8px; border-right: 1.2px solid #000a80; border-bottom: 1.2px solid #000a80; vertical-align: middle;">
            {{ $primaryDoctor }}
        </td>
        <td style="width: 19%; font-weight: 700; color: #000a80; padding: 5px 7px; border-bottom: 1.2px solid #000a80; vertical-align: middle; white-space: nowrap;">
            Anaesthetist
        </td>
        <td style="width: 31%; color: #111; padding: 5px 8px; border-bottom: 1.2px solid #000a80; vertical-align: middle;">
            {{ $admission->anaesthetist ?? '' }}
        </td>
    </tr>
    <tr>
        <td style="font-weight: 700; color: #000a80; padding: 5px 7px; border-right: 1.2px solid #000a80; border-bottom: 1.2px solid #000a80; vertical-align: middle;">
            {{ $isNatDel ? 'Assisted By' : ($isMedical ? 'Clinical Staff' : 'Assistant') }}
        </td>
        <td style="color: #111; padding: 5px 8px; border-right: 1.2px solid #000a80; border-bottom: 1.2px solid #000a80; vertical-align: middle;">
            {{ $assistantName }}
        </td>
        <td style="font-weight: 700; color: #000a80; padding: 5px 7px; border-bottom: 1.2px solid #000a80; vertical-align: middle; white-space: nowrap;">
            Anaesthesia
        </td>
        <td style="color: #111; padding: 5px 8px; border-bottom: 1.2px solid #000a80; vertical-align: middle;">
            {{ $anaesthesiaVal }}
        </td>
    </tr>
    <tr>
        <td style="font-weight: 700; color: #000a80; padding: 5px 7px; border-right: 1.2px solid #000a80;{{ ($showPediatricianRow || $showSeparateExtraRow) ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle; white-space: nowrap;">
            TQ Time
        </td>
        <td style="color: #111; padding: 5px 8px; border-right: 1.2px solid #000a80;{{ ($showPediatricianRow || $showSeparateExtraRow) ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle;">
            &nbsp;
        </td>
        <td style="font-weight: 700; color: #000a80; padding: 5px 7px;{{ ($showPediatricianRow || $showSeparateExtraRow) ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle; white-space: nowrap;">
            Nurse
        </td>
        <td style="color: #111; padding: 5px 8px;{{ ($showPediatricianRow || $showSeparateExtraRow) ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle;">
            {{ $admission->staff_nurse ?? '' }}
        </td>
    </tr>
    @if($showPediatricianRow)
    <tr>
        <td style="font-weight: 700; color: #000a80; padding: 5px 7px; border-right: 1.2px solid #000a80;{{ $showSeparateExtraRow ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle; white-space: nowrap;">
            Pediatrician
        </td>
        <td style="color: #111; padding: 5px 8px;{{ $pairExtraWithPediatrics ? ' border-right: 1.2px solid #000a80;' : '' }}{{ $showSeparateExtraRow ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle;"@if(!$pairExtraWithPediatrics) colspan="3"@endif>
            {{ $admission->pediatrician_name ?? '' }}
        </td>
        @if($pairExtraWithPediatrics)
            <td style="font-weight: 700; color: #000a80; padding: 5px 7px;{{ $showSeparateExtraRow ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle; white-space: nowrap;">
                {{ !empty($admission->ot_technician) ? 'OT Technician' : 'Asst. Anaesthetist' }}
            </td>
            <td style="color: #111; padding: 5px 8px;{{ $showSeparateExtraRow ? ' border-bottom: 1.2px solid #000a80;' : '' }} vertical-align: middle;">
                {{ !empty($admission->ot_technician) ? $admission->ot_technician : $admission->assisted_anaesthetist }}
            </td>
        @endif
    </tr>
    @endif
    @if($showSeparateExtraRow)
    <tr>
        <td style="font-weight: 700; color: #000a80; padding: 5px 7px; border-right: 1.2px solid #000a80; vertical-align: middle; white-space: nowrap;">
            OT Technician
        </td>
        <td style="color: #111; padding: 5px 8px; border-right: 1.2px solid #000a80; vertical-align: middle;">
            {{ $admission->ot_technician ?? '' }}
        </td>
        <td style="font-weight: 700; color: #000a80; padding: 5px 7px; vertical-align: middle; white-space: nowrap;">
            Asst. Anaesthetist
        </td>
        <td style="color: #111; padding: 5px 8px; vertical-align: middle;">
            {{ $admission->assisted_anaesthetist ?? '' }}
        </td>
    </tr>
    @endif
</table>

{{-- BOX 4: PROCEDURE IN DETAIL --}}
<div data-ot-detail="1" style="border: 1.4px solid #000a80; border-radius: 11px; padding: 8px 12px; min-height: {{ $procedureDetailMinHeight }}px; margin-bottom: 8px; font-family: 'Nirmala', 'DejaVu Sans', Arial, 'Helvetica Neue', Helvetica, sans-serif; font-size: 9.4pt; line-height: 1.38; color: #111;">
    <div style="font-weight: 700; font-size: 9.5pt; color: #000a80; margin-bottom: 5px;">Procedure in Detail</div>

    @foreach($noteParagraphs as $para)
        <div class="ot-flow-item" data-ot-split="paragraph" style="text-align: justify; line-height: 1.38; margin-bottom: 6px; white-space: pre-line;">{{ trim($para) }}</div>
    @endforeach

    @if(!empty($admission->incision))
        <div class="ot-flow-item" style="margin-top: 4px; margin-bottom: 4px;">
            <strong style="font-size: 8.9pt; color: #111;">{{ $isNatDel ? 'EPISIOTOMY / TEAR :' : ($isMedical ? 'APPROACH / ACCESS :' : 'INCISION :') }}</strong>
            <span>{!! nl2br(e($admission->incision)) !!}</span>
        </div>
    @endif

    @if(!empty($admission->findings))
        <div class="ot-flow-item" style="margin-top: 4px; margin-bottom: 4px;">
            <div style="font-weight: 700; font-size: 8.9pt; color: #111; margin-bottom: 1px;">FINDINGS :</div>
            <div style="text-align: justify; line-height: 1.38;">{!! nl2br(e($admission->findings)) !!}</div>
        </div>
    @endif

    @if(!empty($admission->complications))
        <div class="ot-flow-item" style="margin-top: 4px; margin-bottom: 4px;">
            <div style="font-weight: 700; font-size: 8.9pt; color: #111; margin-bottom: 1px;">COMPLICATIONS :</div>
            <div style="text-align: justify; line-height: 1.38;">{!! nl2br(e($admission->complications)) !!}</div>
        </div>
    @endif

    @if($hasMetrics)
        <div class="ot-flow-item" style="margin-top: 6px; margin-bottom: 4px;">
            <table style="width: 100%; border-collapse: collapse; font-size: 9pt;">
                <tr>
                    <td style="width: 35%; padding: 1px 6px 1px 0;">
                        <strong style="color: #000;">BLOOD LOSS (ML) :</strong>
                        <span>{{ $admission->blood_loss_ml ? $admission->blood_loss_ml . ' ml' : '' }}</span>
                    </td>
                    <td style="width: 35%; padding: 1px 6px 1px 0;">
                        <strong style="color: #000;">SPECIMEN :</strong>
                        <span>{{ $admission->specimen ?? '' }}</span>
                    </td>
                    <td style="width: 30%; padding: 1px 0;">
                        <strong style="color: #000;">DRAIN :</strong>
                        <span>{{ $admission->drain ?? '' }}</span>
                    </td>
                </tr>
            </table>
        </div>
    @endif

    @if($admission->isDelivery())
        <div class="ot-flow-item" style="margin-top: 6px; margin-bottom: 4px;">
            <table style="width: 100%; border-collapse: collapse; font-size: 9.2pt;">
                <tr>
                    <td style="font-weight: 700; width: 12%; vertical-align: top; padding: 1px 0;">BABY :</td>
                    <td style="width: 88%; vertical-align: top; padding: 1px 0;">
                        @if($admission->newborns->isNotEmpty())
                            @foreach($admission->newborns as $baby)
                                <div style="margin-bottom: 3px;">
                                    <strong>Sex:</strong> {{ $baby->sex ?: '—' }} &nbsp;|&nbsp;
                                    <strong>Birth Date &amp; Time:</strong> {{ $baby->birth_at?->format('d.m.Y @ h.iA') ?? ($admission->procedure_at?->format('d.m.Y @ h.iA') ?? '—') }} &nbsp;|&nbsp;
                                    <strong>Birth Weight (kg):</strong> {{ $baby->birth_weight_kg ? number_format($baby->birth_weight_kg, 3) . ' kg' : '—' }}
                                </div>
                            @endforeach
                        @else
                            <div>Newborn details not recorded.</div>
                        @endif
                    </td>
                </tr>
            </table>
        </div>
    @endif
</div>

{{-- FOOTER NOTE & SIGNATURE --}}
<table data-ot-footer="1" style="width: 100%; border-collapse: collapse; margin-top: 2px; page-break-inside: avoid; font-family: 'Nirmala', 'DejaVu Sans', Arial, 'Helvetica Neue', Helvetica, sans-serif;">
    <tr>
        <td style="width: 60%; vertical-align: top; font-size: 8.3pt; color: #000a80; padding: 0 10px 0 2px;">
            Note: Pt. details, Date, Time &amp; Signature must be affixed in each and every order.
        </td>
        <td style="width: 40%; text-align: right; vertical-align: top; padding: 34px 2px 0 0;">
            <div style="font-weight: 700; font-size: 9.3pt; color: #000a80;">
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
<div data-ot-page="2" style="page-break-before: always; break-before: page; font-family: 'Nirmala', 'DejaVu Sans', Arial, 'Helvetica Neue', Helvetica, sans-serif;">
    {{-- TOP PATIENT STRIP --}}
    <table style="width: 100%; border-collapse: collapse; margin: 2px 0 10px 0; font-size: 9.2pt; table-layout: fixed;">
        <tr>
            <td style="width: 34%; padding: 2px 6px 2px 2px; vertical-align: top;">
                <span style="font-weight: 700; color: #000a80;">Name :</span>
                <span style="font-weight: 700; color: #111; margin-left: 3px;">{{ $admission->patient_name }}</span>
            </td>
            <td style="width: 40%; padding: 2px 6px 2px 0; vertical-align: top; white-space: nowrap;">
                <span style="font-weight: 700; color: #000a80;">UHID:</span>
                <span style="color: #111; margin-left: 3px;">{{ $admission->uhid ?? '' }}</span>
                <span style="color: #000a80; font-weight: 700; margin: 0 5px;">|</span>
                <span style="font-weight: 700; color: #000a80;">IP No:</span>
                <span style="color: #111; margin-left: 3px;">{{ $admission->ip_no ?? '' }}</span>
            </td>
            <td style="width: 11%; padding: 2px 4px 2px 0; vertical-align: top; white-space: nowrap;">
                <span style="font-weight: 700; color: #000a80;">Age :</span>
                <span style="color: #111; margin-left: 3px;">{{ $admission->age }}</span>
            </td>
            <td style="width: 15%; padding: 2px 2px 2px 0; vertical-align: top; white-space: nowrap;">
                <span style="font-weight: 700; color: #000a80;">Sex :</span>
                <span style="color: #111; margin-left: 3px;">{{ $admission->sex ?? '' }}</span>
            </td>
        </tr>
    </table>

    {{-- CONTINUATION LABEL & BOX (SHOWN ONLY WHEN PAGE 1 OVERFLOWS) --}}
    <div data-ot-contd-wrap="2" style="display: none;">
        <div style="font-weight: 700; font-size: 9.6pt; color: #000a80; margin: 0 0 6px 2px;">
            Procedure in Detail Contd........................
        </div>
        <div data-ot-detail="2" style="border: 1.4px solid #000a80; border-radius: 11px; padding: 10px 12px; margin-bottom: 12px; font-size: 9.4pt; line-height: 1.38; color: #111;">
            <span data-ot-empty-placeholder>&nbsp;</span>
        </div>
    </div>

    {{-- POSTOPERATIVE ORDERS BOX --}}
    <div style="border: 1.4px solid #000a80; border-radius: 11px; padding: 9px 12px; min-height: 185px; margin-bottom: 12px; font-size: 9.4pt; line-height: 1.4; color: #111;">
        <div style="font-weight: 700; font-size: 9.5pt; color: #000a80; margin-bottom: 6px;">
            Postoperative Orders
        </div>
        @if(!empty($postopOrderItems))
            <ul style="margin: 0; padding-left: 18px; list-style-type: disc; font-size: 9.3pt; color: #111;">
                @foreach($postopOrderItems as $orderItem)
                    <li style="margin-bottom: 3px; line-height: 1.4;">{{ $orderItem }}</li>
                @endforeach
            </ul>
        @endif
    </div>

    {{-- MATERIALS FORWARDED BOX --}}
    <div style="border: 1.4px solid #000a80; border-radius: 11px; padding: 9px 12px; min-height: 165px; margin-bottom: 12px; font-size: 9.5pt; line-height: 1.42; color: #111;">
        <div style="font-weight: 700; font-size: 9.5pt; color: #000a80; margin-bottom: 6px;">
            Materials Forwarded to HPE / C&amp;S / OTHERS
        </div>
        @if($materialsText !== '')
            <div style="font-size: 9.5pt; color: #111; line-height: 1.42; white-space: pre-line;">{{ $materialsText }}</div>
        @endif
    </div>

    {{-- NAME OF DOCTOR & SIGNATURE --}}
    <table style="width: 100%; border-collapse: collapse; margin: 4px 0 8px 0; page-break-inside: avoid;">
        <tr>
            <td style="width: 60%; padding: 0 10px 0 2px; vertical-align: top; font-size: 9.3pt;">
                <strong style="color: #000a80;">NAME OF DOCTOR :</strong>
                @if(!empty($signDoc))
                    <span style="color: #111; margin-left: 6px; font-weight: 600;">{{ $signDoc }}</span>
                @endif
            </td>
            <td style="width: 40%; text-align: right; padding: 34px 2px 0 0; vertical-align: top; font-size: 9.3pt;">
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
    <div style="font-size: 8.3pt; color: #000a80; padding-left: 2px; margin-top: 4px; page-break-inside: avoid;">
        Note: Pt. details, Date, Time &amp; Signature must be affixed in each and every order.
    </div>
</div>
