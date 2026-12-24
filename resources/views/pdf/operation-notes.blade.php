<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>GURU HOSPITAL — Operation Record — {{ $admission->patient_name }} ({{ $admission->ip_no }})</title>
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
            margin: 10mm 13mm 10mm 13mm;
        }
        body {
            font-family: 'Nirmala', 'DejaVu Sans', Arial, 'Helvetica Neue', Helvetica, sans-serif;
            font-size: 10pt;
            line-height: 1.4;
            color: #111;
            margin: 0;
            padding: 0;
        }
    </style>
</head>
<body>

@php
    $isNatDel = $admission->isNaturalDelivery();
    $isMedical = $admission->isMedical();
@endphp
<!-- ========================================== -->
<!-- 2. OPERATION RECORD / DELIVERY NOTES       -->
<!-- ========================================== -->
@include('pdf.partials.operation-record-header', ['isNatDel' => $isNatDel, 'isMedical' => $isMedical])
@include('pdf.partials.operation-record-body', ['admission' => $admission, 'isNatDel' => $isNatDel, 'isMedical' => $isMedical])

</body>
</html>
