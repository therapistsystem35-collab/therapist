{{--
    Shared TheraLink PDF header.

    Required variables (passed from the caller):
      - $header   array{therapistName: string, subtitle: string, logoDataUri: string}

    The logo data URI is built server-side and base64-embedded so dompdf never
    has to resolve a public URL during render. If the icon ships with a black
    background and looks bad in print, the controller can pass an empty
    `logoDataUri` and only the therapist/subtitle block will render.
--}}
<table width="100%" style="border-collapse:collapse;border-bottom:2px solid #1a6b9e;margin-bottom:16px;">
    <tr>
        <td style="vertical-align:middle;padding:0 0 10px 0;">
            @if(! empty($header['logoDataUri']))
                <img
                    src="{{ $header['logoDataUri'] }}"
                    alt="TheraLink"
                    style="height:110px;vertical-align:middle;"
                />
            @endif
        </td>
        <td style="vertical-align:middle;padding:0 0 10px 0;text-align:right;">
            <div style="font-family: DejaVu Sans, sans-serif;font-size:13px;font-weight:bold;color:#374151;">
                {{ $header['therapistName'] }}
            </div>
            <div style="font-family: DejaVu Sans, sans-serif;font-size:11px;color:#6b7280;margin-top:2px;">
                {{ $header['subtitle'] }}
            </div>
        </td>
    </tr>
</table>
