@php
    $inter = [
        'regular' => public_path('fonts/inter/Inter-Regular.ttf'),
        'bold' => public_path('fonts/inter/Inter-SemiBold.ttf'),
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Your home exercise program</title>
<style>
    @include('exports.partials.base-styles', ['accent' => '#1a6b9e', 'bodyFontSize' => '11pt', 'bodyColor' => '#1F2937', 'logoWidth' => '121px'])
    @include('exports.partials.arabic-text')

    /* Inter has no semibold slot in dompdf (600 and up map to bold), so the bold face is the SemiBold file. */
    @font-face { font-family: 'Inter'; font-style: normal; font-weight: normal; src: url('file://{{ $inter['regular'] }}') format('truetype'); }
    @font-face { font-family: 'Inter'; font-style: normal; font-weight: bold; src: url('file://{{ $inter['bold'] }}') format('truetype'); }

    /* base-styles zeroes every margin with `*`, page margins included, so this needs !important. */
    @page { margin: 34pt 51pt 84pt 51pt !important; }
    body { font-family: 'Inter', 'DejaVu Sans', sans-serif; font-size: 11pt; color: #1F2937; line-height: 1; }
    .page { padding: 0; }

    .header { border-bottom: 0; padding-bottom: 0; margin-bottom: 14px; }
    .header-table td { border-bottom: 0; padding: 0; }
    .ep-head-right { text-align: right; font-size: 10pt; color: #4B5563; line-height: 1; }
    .ep-therapist { font-size: 11pt; font-weight: bold; color: #1F2937; }

    .ep-band { border-top: 2px solid #1a6b9e; border-bottom: 1px solid #E5E7EB; padding: 12px 0 11px 0; margin-bottom: 14px; }
    .ep-title { font-size: 20pt; font-weight: bold; color: #1F2937; line-height: 1; }
    .ep-subtitle { font-size: 11pt; color: #4B5563; margin-top: 3px; }

    .ep-howto { background: #E6F4F2; border-left: 3px solid #1a6b9e; padding: 5px 12px 3px 12px; margin-bottom: 10px; }
    .ep-howto-title { font-size: 11pt; font-weight: bold; color: #1F2937; margin-bottom: 1px; }
    .ep-howto-line { line-height: 1; }

    .ep-card { border: 1px solid #E5E7EB; padding: 2.5mm 3mm; margin-bottom: 2.5mm; }
    .ep-card--keep { page-break-inside: avoid; }
    /* Taller than a page body: it cannot be kept whole, so it starts on a fresh page and breaks only where it must. */
    .ep-card--long { page-break-before: always; }
    .ep-card-head { page-break-inside: avoid; margin-bottom: 4px; }
    .ep-badge { float: left; width: 26px; height: 20px; border-radius: 13px; background: #1a6b9e; color: #ffffff; text-align: center; font-size: 11pt; font-weight: bold; line-height: 1; padding-top: 5px; }
    .ep-name { margin-left: 36px; font-size: 14pt; font-weight: bold; color: #1F2937; line-height: 1; padding-top: 1px; }
    .ep-clear { clear: both; }

    .ep-top { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
    .ep-top td { vertical-align: top; padding: 0; border-bottom: 0; }
    .ep-top-media { text-align: left; }
    .ep-top-dose { padding-left: 10px; }
    .ep-media img { border: 1px solid #E5E7EB; }
    .ep-strip { border-collapse: collapse; }
    .ep-strip td { text-align: center; vertical-align: top; padding: 0 4px 0 0; border-bottom: 0; }
    .ep-frame-label { line-height: 1; font-size: 9pt; font-weight: bold; color: #4B5563; padding-top: 2px; }

    .ep-dose { background: #E6F4F2; padding: 5px 9px 4px 9px; }
    .ep-dose-title { line-height: 1; font-size: 9pt; font-weight: bold; color: #1a6b9e; text-transform: uppercase; letter-spacing: 0.06em; margin-bottom: 2px; }
    .ep-dose-item { margin-bottom: 2px; }
    .ep-dose-value { font-size: 13pt; font-weight: bold; color: #1F2937; line-height: 1; }
    .ep-label { line-height: 1; font-size: 9pt; color: #4B5563; text-transform: uppercase; letter-spacing: 0.06em; }
    .ep-dose-how { font-size: 11pt; font-weight: bold; color: #1F2937; line-height: 1; }
    /* No media: the dose box spans the card and its items run in a row. */
    .ep-wide { margin-bottom: 4px; }
    .ep-wide .ep-dose-item { float: left; margin-right: 22px; }
    .ep-wide .ep-dose-value { font-size: 14pt; }

    .ep-section-title { font-size: 11pt; font-weight: bold; color: #1F2937; margin-bottom: 2px; }
    .ep-desc { margin-bottom: 3px; }
    .ep-steps { margin-bottom: 4px; }
    .ep-step { margin-bottom: 2px; line-height: 1; }
    .ep-step-n { float: left; width: 22px; font-weight: bold; color: #1a6b9e; }
    .ep-step-t { margin-left: 22px; }
    .ep-step--rtl .ep-step-n { float: right; text-align: right; }
    .ep-step--rtl .ep-step-t { margin-left: 0; margin-right: 22px; }
    .ep-rtl { text-align: right; }

    .ep-extra { margin-bottom: 4px; }
    .ep-equipment { color: #374151; line-height: 1; }
    .ep-note { page-break-inside: avoid; border-left: 3px solid #1a6b9e; padding: 1px 0 1px 8px; margin-top: 3px; line-height: 1; }
    .ep-note .ep-label { color: #1a6b9e; }

    .ep-button-row { margin-top: 2px; }
    .ep-button { display: inline-block; background: #1a6b9e; color: #ffffff; font-size: 11pt; font-weight: bold; text-decoration: none; padding: 4px 14px; }

    .ep-footer { position: fixed; bottom: -76px; left: 0; right: 0; border-top: 1px solid #E5E7EB; padding-top: 6px; font-size: 9pt; color: #4B5563; line-height: 1.45; }
    .ep-footer-contact { color: #1F2937; }
    .ep-footer-tiny { font-size: 9pt; margin-top: 3px; }
</style>
</head>
<body>
@php
    $contactLine = trim($therapistName).($clinic['phone'] !== '' ? ' · '.$clinic['phone'] : '');
    // Arabic wraps by characters: 609 px is the text width inside a card, 6.6 px is the Amiri 11pt width per
    // character with headroom (6.3 px was measured at 10.5pt). A line that runs wider than this is re-wrapped
    // by dompdf, which puts its end above its start.
    $charsFor = static fn (int $padding): int => (int) floor((609 - $padding) / 6.6);
@endphp
<div class="ep-footer">
    <div class="ep-footer-contact">Questions? Contact @arabicText($contactLine)</div>
    @if ($clinic['address'] !== '')
        <div>@arabicText($clinic['address'])</div>
    @endif
    <div class="ep-footer-tiny">Confidential. Prepared for @arabicText($patientName). Generated {{ $generatedDate }}.</div>
</div>

<div class="page">
    @component('exports.partials.document-header', ['rightClass' => 'ep-head-right', 'logoDataUri' => $logoDataUri])
        <div class="ep-therapist">@arabicText($therapistName)</div>
        @if ($clinic['name'] !== '')
            <div>@arabicText($clinic['name'])</div>
        @endif
        @if ($clinic['phone'] !== '')
            <div>{{ $clinic['phone'] }}</div>
        @endif
    @endcomponent

    <div class="ep-band">
        <div class="ep-title">Your home exercise program</div>
        <div class="ep-subtitle">Prepared for @arabicText($patientName)@if ($sessionDate !== '') · {{ $sessionDate }}@endif</div>
    </div>

    <div class="ep-howto">
        <div class="ep-howto-title">How to use this program</div>
        <div class="ep-howto-line">Do the exercises in order and follow your dose.</div>
        <div class="ep-howto-line">Tap Watch how to do it, where you see it, to see the movement.</div>
        <div class="ep-howto-line">If pain gets worse, stop and call us.</div>
    </div>

    @foreach ($exercises as $exercise)
        @php
            $media = $exercise['media'];
            $hasDose = $exercise['dose'] !== [] || $exercise['frequency'] !== [];
        @endphp
        <div @class(['ep-card', 'ep-card--keep' => $exercise['keepTogether'], 'ep-card--long' => ! $exercise['keepTogether']])>
            <div class="ep-card-head">
                <div class="ep-badge">{{ $exercise['number'] }}</div>
                <div class="ep-name">@arabicText($exercise['name'])</div>
                <div class="ep-clear"></div>
            </div>

            @if ($media !== null)
                <table class="ep-top">
                    <tr>
                        <td class="ep-top-media">
                            <div class="ep-media">
                                @if ($media->isStrip)
                                    <table class="ep-strip">
                                        <tr>
                                            @foreach ($media->frames as $frame)
                                                <td>
                                                    <img src="{{ $frame['uri'] }}" width="{{ $frame['width'] }}" height="{{ $frame['height'] }}" alt="">
                                                    <div class="ep-frame-label">{{ $frame['label'] }}</div>
                                                </td>
                                            @endforeach
                                        </tr>
                                    </table>
                                @else
                                    <img src="{{ $media->frames[0]['uri'] }}" width="{{ $media->frames[0]['width'] }}" height="{{ $media->frames[0]['height'] }}" alt="">
                                @endif
                            </div>
                        </td>
                        @if ($hasDose)
                            <td class="ep-top-dose">@include('exports.partials.exercise-dose', ['exercise' => $exercise])</td>
                        @endif
                    </tr>
                </table>
            @elseif ($hasDose)
                <div class="ep-wide">
                    @include('exports.partials.exercise-dose', ['exercise' => $exercise])
                    <div class="ep-clear"></div>
                </div>
            @endif

            @if ($exercise['description'] !== null)
                <div class="ep-desc">
                    @include('exports.partials.text-lines', ['text' => $exercise['description'], 'chars' => $charsFor(0)])
                </div>
            @endif

            @if ($exercise['steps'] !== [])
                <div class="ep-steps">
                    <div class="ep-section-title">How to do it</div>
                    @foreach ($exercise['steps'] as $step)
                        @php($stepIsRtl = \App\Core\Export\ArabicTextShaper::containsArabic($step))
                        <div @class(['ep-step', 'ep-step--rtl' => $stepIsRtl])>
                            <div class="ep-step-n">{{ $loop->iteration }}.</div>
                            <div @class(['ep-step-t', 'ep-rtl' => $stepIsRtl])>@arabicTextWrapped($step, $charsFor(22))</div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($exercise['equipment'] !== null || $exercise['notes'] !== null)
                <div class="ep-extra">
                    @if ($exercise['equipment'] !== null)
                        <div class="ep-equipment">Equipment: @arabicText($exercise['equipment'])</div>
                    @endif
                    @if ($exercise['notes'] !== null)
                        <div class="ep-note">
                            <div class="ep-label">Note from your therapist</div>
                            @include('exports.partials.text-lines', ['text' => $exercise['notes'], 'chars' => $charsFor(12)])
                        </div>
                    @endif
                </div>
            @endif

            @if ($exercise['videoUrl'] !== null)
                <div class="ep-button-row"><a class="ep-button" href="{{ $exercise['videoUrl'] }}">Watch how to do it</a></div>
            @endif
        </div>
    @endforeach
</div>
</body>
</html>
