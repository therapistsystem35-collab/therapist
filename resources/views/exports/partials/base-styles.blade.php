{{--
  Shared DomPDF base styles. Include inside a <style> block.
  Props: accent, bodyFontSize, bodyColor, logoWidth, pagePadding,
         sectionMb, sectionTitleSize, tableFontSize, thFontSize, thPad, tdPad,
         headerPadBottom, headerMarginBottom
--}}
@php
    $accent = $accent ?? '#1a56db';
    $bodyFontSize = $bodyFontSize ?? '13px';
    $bodyColor = $bodyColor ?? '#111';
    $logoWidth = $logoWidth ?? '180px';
    $pagePadding = $pagePadding ?? '32px 36px';
    $sectionMb = $sectionMb ?? '16px';
    $sectionTitleSize = $sectionTitleSize ?? '11px';
    $tableFontSize = $tableFontSize ?? '12px';
    $thFontSize = $thFontSize ?? '11px';
    $thPad = $thPad ?? '5px 6px';
    $tdPad = $tdPad ?? '6px';
    $headerPadBottom = $headerPadBottom ?? '12px';
    $headerMarginBottom = $headerMarginBottom ?? '16px';
@endphp
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: DejaVu Sans, sans-serif; font-size: {{ $bodyFontSize }}; color: {{ $bodyColor }}; }

    .page { padding: {{ $pagePadding }}; }

    .header { width: 100%; border-bottom: 1.5px solid {{ $accent }}; padding-bottom: {{ $headerPadBottom }}; margin-bottom: {{ $headerMarginBottom }}; }
    .header-table { width: 100%; }
    .header-table td { vertical-align: top; }
    .logo { width: {{ $logoWidth }}; height: auto; }
    .clinic-info { text-align: right; font-size: 11px; color: #6b7280; line-height: 1.6; }
    .clinic-info .clinic-name { font-weight: bold; color: {{ $bodyColor }}; font-size: 13px; }
    .header-right { text-align: right; font-size: 10px; color: #6b7280; line-height: 1.5; }
    .header-right .title { font-size: 16px; font-weight: bold; color: {{ $bodyColor }}; }
    .header-right .therapist { font-size: 12px; color: #374151; font-weight: 600; margin-top: 4px; }

    .section { margin-bottom: {{ $sectionMb }}; page-break-inside: avoid; }
    .section-title {
        font-size: {{ $sectionTitleSize }}; font-weight: bold; color: #6b7280;
        text-transform: uppercase; letter-spacing: 0.06em;
        border-bottom: 0.5px solid #e5e7eb;
        padding-bottom: 4px; margin-bottom: 8px;
    }

    table { width: 100%; border-collapse: collapse; font-size: {{ $tableFontSize }}; margin-top: 4px; }
    th { text-align: left; color: #6b7280; font-weight: 600; padding: {{ $thPad }};
         border-bottom: 0.5px solid #e5e7eb; font-size: {{ $thFontSize }}; }
    td { padding: {{ $tdPad }}; border-bottom: 0.5px solid #f3f4f6; color: {{ $bodyColor }}; vertical-align: top; }

    .muted { color: #9ca3af; }
    .empty { font-size: 12px; color: #9ca3af; font-style: italic; margin-top: 4px; }

    /* Table-style confidential footer */
    table.footer {
        border-top: 0.5px solid #e5e7eb;
        padding-top: 8px;
        margin-top: 16px;
        font-size: 11px;
        color: #9ca3af;
        width: 100%;
    }
    table.footer td { padding: 0; border: none; font-size: 11px; color: #9ca3af; }

    /* Fixed bottom footer (ops reports) */
    div.footer {
        position: fixed; bottom: 0; left: 0; right: 0;
        text-align: center; font-size: 8px; color: #9ca3af;
        padding: 8px 32px;
    }
