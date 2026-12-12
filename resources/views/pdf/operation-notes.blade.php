<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>GURU HOSPITAL — Operation Theatre Notes — {{ $admission->patient_name }} ({{ $admission->ip_no }})</title>
    <style>
        @font-face {
            font-family: 'Nirmala';
            font-style: normal;
            font-weight: normal;
            src: url('{{ str_replace('\\', '/', public_path('fonts/Nirmala.ttf')) }}') format('truetype');
        }
        @font-face {
            font-family: 'Nirmala';
            font-style: normal;
            font-weight: bold;
            src: url('{{ str_replace('\\', '/', public_path('fonts/NirmalaB.ttf')) }}') format('truetype');
        }
        @page {
            size: A4 portrait;
            margin: 12mm 15mm 18mm 15mm;
        }
        body {
            font-family: 'Nirmala', 'DejaVu Sans', 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 10px;
            line-height: 1.45;
            color: #111;
            margin: 0;
            padding: 0;
        }
        .letterhead-space {
            height: 40mm;
            width: 100%;
        }
        .ot-title {
            text-align: center;
            margin-top: 2px;
            margin-bottom: 12px;
            font-size: 13pt;
            font-weight: bold;
            text-decoration: underline;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #000;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10pt;
        }
        .meta-table td {
            padding: 3px 2px;
            vertical-align: top;
        }
        .section-label {
            font-weight: bold;
            font-size: 10pt;
            margin-top: 8px;
            margin-bottom: 2px;
            color: #111;
        }
        .section-text {
            text-align: justify;
            line-height: 1.45;
            font-size: 10pt;
            margin-bottom: 6px;
        }
        .watermark {
            position: fixed;
            top: 40%;
            left: 15%;
            transform: rotate(-30deg);
            font-size: 55px;
            color: rgba(220, 53, 69, 0.10);
            font-weight: bold;
            text-transform: uppercase;
            z-index: -1000;
        }
        .signature-block {
            text-align: right;
            margin-top: 22px;
            padding-top: 8px;
            page-break-inside: avoid;
        }
    </style>
</head>
<body>

@php
    $isNatDel = $admission->isNaturalDelivery();
    $isMedical = $admission->isMedical();
@endphp
<!-- ========================================== -->
<!-- 2. OPERATION THEATRE / DELIVERY NOTES      -->
<!-- ========================================== -->
<div class="letterhead-space"></div>

<div class="ot-title">{{ $isNatDel ? 'LABOUR / DELIVERY NOTES' : ($isMedical ? 'MEDICAL / CLINICAL PROCEDURE NOTES' : 'OPERATION THEATRE NOTES') }}</div>

<table class="meta-table" style="margin-bottom: 4px;">
    <tr>
        <td style="font-weight: bold; width: 16%;">NAME</td>
        <td style="font-weight: bold; width: 3%; text-align: center;">:</td>
        <td style="width: 33%;">{{ $admission->patient_name }}</td>
        <td style="font-weight: bold; width: 15%;">IP.NO</td>
        <td style="font-weight: bold; width: 3%; text-align: center;">:</td>
        <td style="width: 30%;">{{ $admission->ip_no }}</td>
    </tr>
    <tr>
        <td style="font-weight: bold;">AGE/SEX</td>
        <td style="font-weight: bold; text-align: center;">:</td>
        <td>{{ $admission->age ? $admission->age . ' / ' . ($admission->sex ?? 'Female') : ($admission->sex ?? 'Female') }}</td>
        <td style="font-weight: bold;">UHID NO</td>
        <td style="font-weight: bold; text-align: center;">:</td>
        <td>{{ $admission->uhid }}</td>
    </tr>
    <tr>
        <td style="font-weight: bold;">CONSULTANT</td>
        <td style="font-weight: bold; text-align: center;">:</td>
        <td>{{ $admission->consultant ?: ((!$isMedical ? $admission->surgeon : '') ?: '') }}</td>
        <td style="font-weight: bold;">PHONE</td>
        <td style="font-weight: bold; text-align: center;">:</td>
        <td>{{ $admission->contact ?? '' }}</td>
    </tr>
    <tr>
        <td style="font-weight: bold;">ICD CODE</td>
        <td style="font-weight: bold; text-align: center;">:</td>
        <td>{{ $admission->icd_code ?? '' }}</td>
        <td style="font-weight: bold;">DATE</td>
        <td style="font-weight: bold; text-align: center;">:</td>
        <td>{{ $admission->procedure_at?->format('d.m.Y') ?? ($admission->admission_at?->format('d.m.Y') ?? now()->format('d.m.Y')) }}</td>
    </tr>
</table>

<table class="meta-table" style="margin-top: 2px; margin-bottom: 4px;">
    <tr>
        <td style="font-weight: bold; width: 16%;">ADDRESS</td>
        <td style="font-weight: bold; width: 3%; text-align: center;">:</td>
        <td style="width: 81%;">{{ $admission->address ?? '' }}</td>
    </tr>
    <tr>
        <td style="font-weight: bold;">{{ $isNatDel ? 'DELIVERY DATE' : ($isMedical ? 'PROCEDURE DATE' : 'DATE OF SURGERY') }}</td>
        <td style="font-weight: bold; text-align: center;">:</td>
        <td>{{ $admission->procedure_at?->format('d.m.Y h:i a') ?? '' }}</td>
    </tr>
</table>

<table class="meta-table" style="margin-top: 6px; margin-bottom: 4px;">
    <tr>
        <td style="font-weight: bold; width: 16%;">DIAGNOSIS</td>
        <td style="font-weight: bold; width: 3%; text-align: center;">:</td>
        <td style="width: 81%;">{{ $admission->diagnosis }}</td>
    </tr>
    <tr>
        <td style="font-weight: bold;">{{ $isNatDel ? 'MODE OF DELIVERY' : ($isMedical ? 'CLINICAL PROCEDURE DONE' : 'PROCEDURE DONE') }}</td>
        <td style="font-weight: bold; text-align: center;">:</td>
        <td>{{ $admission->procedure_done ?? ($admission->procedure_name ?? '') }}</td>
    </tr>
</table>

<table class="meta-table" style="margin-top: 6px; margin-bottom: 6px;">
    <tr>
        <td style="font-weight: bold; width: 16%;">{{ $isNatDel ? 'DELIVERY' : ($isMedical ? 'MEDICAL PROCEDURE' : 'SURGERY') }}</td>
        <td style="font-weight: bold; width: 3%; text-align: center;">:</td>
        <td colspan="4" style="font-weight: bold;">{{ $admission->procedure_name ?: ($isNatDel ? 'NORMAL VAGINAL DELIVERY' : ($isMedical ? ($admission->procedure_done ?: 'MEDICAL / CONSERVATIVE MANAGEMENT') : 'ELECTIVE LSCS')) }}</td>
    </tr>
    <tr>
        <td style="font-weight: bold; width: 16%;">{{ $isNatDel ? 'DELIVERED BY' : ($isMedical ? 'ATTENDING PHYSICIAN' : 'SURGEON') }}</td>
        <td style="font-weight: bold; width: 3%; text-align: center;">:</td>
        <td style="width: 33%;">{{ $isMedical ? ($admission->consultant ?: '') : ($admission->surgeon ?: ($admission->consultant ?: '')) }}</td>
        <td style="font-weight: bold; width: 15%;">ANESTHETIST</td>
        <td style="font-weight: bold; width: 3%; text-align: center;">:</td>
        <td style="width: 30%;">{{ $admission->anaesthetist ?? '' }}</td>
    </tr>
    <tr>
        <td style="font-weight: bold;">{{ $isNatDel ? 'ASSISTED BY / S/N' : ($isMedical ? 'CLINICAL STAFF / S/N' : 'ASSISTANT BY S/N') }}</td>
        <td style="font-weight: bold; text-align: center;">:</td>
        <td>{{ $isMedical ? ($admission->assisted_by ?: ($admission->staff_nurse ?: ($admission->assistant ?: ''))) : ($admission->assisted_surgeon ?: ($admission->assisted_by ?: ($admission->staff_nurse ?: ($admission->assistant ?: '')))) }}</td>
        <td style="font-weight: bold;">{{ $isNatDel ? 'ANALGESIA / LA' : ($isMedical ? 'SEDATION / ANALGESIA' : 'ANESTHESIA TYPE') }}</td>
        <td style="font-weight: bold; text-align: center;">:</td>
        <td>{{ $admission->anaesthesia_type ?: ($isNatDel ? 'Local Infiltration / None' : ($isMedical ? 'Nil' : 'Spinal')) }}</td>
    </tr>
    @if($admission->ot_technician || $admission->assisted_anaesthetist || ((!$isMedical && $admission->assisted_surgeon) && $admission->staff_nurse))
    <tr>
        <td style="font-weight: bold;">{{ (!$isMedical && $admission->assisted_surgeon) && $admission->staff_nurse ? 'STAFF NURSE' : ($admission->ot_technician ? 'OT TECHNICIAN' : 'ASST. ANAESTHETIST') }}</td>
        <td style="font-weight: bold; text-align: center;">:</td>
        <td>{{ (!$isMedical && $admission->assisted_surgeon) && $admission->staff_nurse ? $admission->staff_nurse : ($admission->ot_technician ?: $admission->assisted_anaesthetist) }}</td>
        @if($admission->assisted_anaesthetist && ($admission->ot_technician || ((!$isMedical && $admission->assisted_surgeon) && $admission->staff_nurse)))
            <td style="font-weight: bold;">ASST. ANESTHETIST</td>
            <td style="font-weight: bold; text-align: center;">:</td>
            <td>{{ $admission->assisted_anaesthetist }}</td>
        @else
            <td></td><td></td><td></td>
        @endif
    </tr>
    @endif
</table>

<div class="section-label">{{ $isNatDel ? 'DELIVERY NOTE :' : ($isMedical ? 'CLINICAL PROCEDURE NOTE :' : 'PROCEDURE NOTE :') }}</div>
@if($admission->procedure_note)
    <div class="section-text">{!! nl2br(e($admission->procedure_note)) !!}</div>
@endif

@if(!$isMedical || $admission->incision)
<div class="section-label" style="margin-top: 6px;">{{ $isNatDel ? 'EPISIOTOMY / TEAR :' : ($isMedical ? 'APPROACH / ACCESS :' : 'INCISION :') }} @if($admission->incision)<span style="font-weight: normal;">{!! nl2br(e($admission->incision)) !!}</span>@endif</div>
@endif

<div class="section-label">FINDINGS :</div>
@if($admission->findings)
    <div class="section-text">{!! nl2br(e($admission->findings)) !!}</div>
@endif

<div class="section-label">COMPLICATIONS :</div>
@if($admission->complications)
    <div class="section-text">{!! nl2br(e($admission->complications)) !!}</div>
@endif

<table class="meta-table" style="margin-top: 6px; margin-bottom: 6px;">
    <tr>
        <td style="width: 35%;">
            <strong style="color: #000;">BLOOD LOSS (ML) :</strong>
            <span>{{ $admission->blood_loss_ml ? $admission->blood_loss_ml . ' ml' : '' }}</span>
        </td>
        <td style="width: 35%;">
            <strong style="color: #000;">SPECIMEN :</strong>
            <span>{{ $admission->specimen ?? '' }}</span>
        </td>
        <td style="width: 30%;">
            <strong style="color: #000;">DRAIN :</strong>
            <span>{{ $admission->drain ?? '' }}</span>
        </td>
    </tr>
</table>

@if($admission->isDelivery())
<table class="meta-table" style="margin-top: 6px; margin-bottom: 6px;">
    <tr>
        <td style="font-weight: bold; width: 16%; vertical-align: top;">BABY</td>
        <td style="font-weight: bold; width: 3%; text-align: center; vertical-align: top;">:</td>
        <td style="width: 81%; vertical-align: top;">
            @if($admission->newborns->isNotEmpty())
                @foreach($admission->newborns as $i => $baby)
                    <div style="margin-bottom: 4px;">
                        Alive {{ $baby->sex ?: 'newborn' }} baby on {{ $baby->birth_at?->format('d.m.Y @ h.iA') ?? ($admission->procedure_at?->format('d.m.Y @ h.iA') ?? '') }}<br>
                        Baby Weight {{ $baby->birth_weight_kg ? number_format($baby->birth_weight_kg, 3) . 'Kg' : '—' }}
                        @if($baby->neonatal_care)
                            <span style="color: #555;">({{ $baby->neonatal_care }})</span>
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

<div class="section-label">{{ $isNatDel ? 'POST-DELIVERY ORDERS :' : ($isMedical ? 'CLINICAL / TREATMENT ORDERS :' : 'POST-OPERATIVE ORDERS :') }}</div>
@if($admission->postoperative_orders)
    <div class="section-text">{!! nl2br(e($admission->postoperative_orders)) !!}</div>
@endif

<div class="signature-block">
    <span style="font-weight: bold; font-size: 10.5pt; letter-spacing: 0.5px;">{{ $isNatDel ? 'OBSTETRICIAN / DOCTOR SEAL & SIGNATURE' : ($isMedical ? 'ATTENDING PHYSICIAN SEAL & SIGNATURE' : 'SURGEON SEAL & SIGNATURE') }}</span>
    @php $signDoc = $isMedical ? $admission->consultant : ($admission->surgeon ?: $admission->consultant); @endphp
    @if($signDoc)
        <div style="font-size: 9pt; color: #444; margin-top: 4px;">{{ $signDoc }}</div>
    @endif
</div>

</body>
</html>

