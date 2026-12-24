@php
    $otBadgeLabel = !empty($isNatDel)
        ? 'DELIVERY RECORD'
        : (!empty($isMedical) ? 'PROCEDURE RECORD' : 'OPERATION RECORD');
    $otEmblemPath = public_path('images/guru-logo-emblem.png');
    $otEmblemSrc = file_exists($otEmblemPath)
        ? 'data:image/png;base64,' . base64_encode(file_get_contents($otEmblemPath))
        : '';
@endphp
<table style="width: 100%; border-collapse: collapse; margin-top: 0; margin-bottom: 10px;">
    <tr>
        <td style="vertical-align: middle; width: 60%; padding: 0;">
            <table style="border-collapse: collapse;">
                <tr>
                    @if($otEmblemSrc)
                        <td style="vertical-align: middle; padding: 0 10px 0 0;">
                            <img src="{{ $otEmblemSrc }}" alt="Guru Hospital Emblem" style="width: 58px; height: 58px; display: block;" />
                        </td>
                    @endif
                    <td style="vertical-align: middle; text-align: center; padding: 0;">
                        <div style="font-family: Arial, 'Helvetica Neue', Helvetica, sans-serif; font-size: 20pt; font-weight: 800; color: #000a80; letter-spacing: 0.4px; line-height: 1.05; white-space: nowrap;">
                            GURU HOSPITAL
                        </div>
                        <div style="font-family: Arial, 'Helvetica Neue', Helvetica, sans-serif; font-size: 11.5pt; font-weight: 700; color: #000a80; letter-spacing: 0.6px; margin-top: 2px; white-space: nowrap;">
                            DHARMAPURI - 636 701
                        </div>
                    </td>
                </tr>
            </table>
        </td>
        <td style="vertical-align: middle; text-align: right; width: 40%; padding: 0;">
            <span style="display: inline-block; background-color: #ddedfc; border: 2px solid #000a80; border-radius: 999px; padding: 8px 22px; font-family: Arial, 'Helvetica Neue', Helvetica, sans-serif; font-size: 15pt; font-weight: 800; color: #000a80; letter-spacing: 0.4px; text-transform: uppercase; white-space: nowrap;">
                {{ $otBadgeLabel }}
            </span>
        </td>
    </tr>
</table>
