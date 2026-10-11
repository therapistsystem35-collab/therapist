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

    /* Cards: 1px light border, no fills; 14pt between cards, 10pt between the sections inside one. */
    .ep-card { border: 1px solid #E5E7EB; padding: 10pt 11pt; margin-bottom: 14pt; }
    .ep-card--keep { page-break-inside: avoid; }
    /* Taller than a page body: it cannot be kept whole, so it starts on a fresh page and breaks only where it must. */
    .ep-card--long { page-break-before: always; }
    .ep-section { margin-top: 10pt; }
    .ep-label { line-height: 1; font-size: 9pt; color: #6B7280; text-transform: uppercase; letter-spacing: 0.06em; margin-bottom: 4pt; }
    .ep-muted { color: #6B7280; }

    /* Top row: media about 150pt wide on the left, number, name and dose on the right. */
    /* base-styles gives every table 9pt text and a top margin; the top row is body text. */
    .ep-top { width: 100%; border-collapse: collapse; page-break-inside: avoid; font-size: 11pt; margin-top: 0; }
    .ep-top td { vertical-align: top; padding: 0; border-bottom: 0; }
    .ep-top-media { width: 152pt; padding-right: 12pt !important; }
    .ep-media img { border: 1px solid #E5E7EB; }
    .ep-strip { width: auto; border-collapse: collapse; margin-top: 0; }
    .ep-strip td { text-align: center; vertical-align: top; padding: 0 3px 0 0; border-bottom: 0; }
    .ep-frame-label { line-height: 1; font-size: 9pt; color: #6B7280; padding-top: 2px; }
    .ep-name { font-size: 14pt; font-weight: bold; color: #1F2937; line-height: 1.15; }
    .ep-number { color: #1a6b9e; }
    .ep-dose-line { margin-top: 4pt; line-height: 1.2; }
    .ep-empty { margin-top: 4pt; color: #6B7280; }

    .ep-desc { line-height: 1.2; }
    /* Steps: 11pt, 4pt apart, number hanging in its own column. */
    .ep-step { margin-bottom: 4pt; line-height: 1.2; }
    .ep-step-n { float: left; width: 18px; font-weight: bold; color: #1a6b9e; }
    .ep-step-t { margin-left: 18px; }
    .ep-step--rtl .ep-step-n { float: right; text-align: right; }
    .ep-step--rtl .ep-step-t { margin-left: 0; margin-right: 18px; }
    .ep-rtl { text-align: right; }
    .ep-clear { clear: both; }

    .ep-equipment { font-size: 9.5pt; color: #6B7280; line-height: 1; }
    .ep-note { page-break-inside: avoid; border-left: 1.5pt solid #1a6b9e; padding: 1px 0 1px 8px; line-height: 1.2; }

    /* Buttons: last, compact, left aligned; each one a real link annotation. */
    .ep-button { display: inline-block; border: 1px solid #1a6b9e; color: #1a6b9e; font-size: 10pt; font-weight: bold; text-decoration: none; padding: 3pt 9pt; margin-right: 6pt; }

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
        <div class="ep-howto-line">Tap Play animation to see the movement and save it to your phone.</div>
        <div class="ep-howto-line">If pain gets worse, stop and call us.</div>
    </div>

    @foreach ($exercises as $exercise)
        @php($media = $exercise['media'])
        <div @class(['ep-card', 'ep-card--keep' => $exercise['keepTogether'], 'ep-card--long' => ! $exercise['keepTogether']])>
            <table class="ep-top">
                <tr>
                    @if ($media !== null)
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
                    @endif
                    <td>
                        <div class="ep-name"><span class="ep-number">{{ $exercise['number'] }}.</span> @arabicText($exercise['name'])</div>
                        @foreach ($exercise['doseLines'] as $line)
                            <div class="ep-dose-line">{{ $line }}</div>
                        @endforeach
                        @if ($exercise['isEmpty'])
                            <div class="ep-empty">Your therapist will show you how to do this one.</div>
                        @endif
                    </td>
                </tr>
            </table>

            @if ($exercise['description'] !== null)
                <div class="ep-section ep-desc">
                    @include('exports.partials.text-lines', ['text' => $exercise['description'], 'chars' => $charsFor(0)])
                </div>
            @endif

            @if ($exercise['steps'] !== [])
                <div class="ep-section">
                    <div class="ep-label">How to do it</div>
                    @foreach ($exercise['steps'] as $step)
                        @php($stepIsRtl = \App\Core\Export\ArabicTextShaper::containsArabic($step))
                        <div @class(['ep-step', 'ep-step--rtl' => $stepIsRtl])>
                            <div class="ep-step-n">{{ $loop->iteration }}.</div>
                            <div @class(['ep-step-t', 'ep-rtl' => $stepIsRtl])>@arabicTextWrapped($step, $charsFor(18))</div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($exercise['equipment'] !== null)
                <div class="ep-section ep-equipment">Equipment: @arabicText($exercise['equipment'])</div>
            @endif

            @if ($exercise['notes'] !== null)
                <div class="ep-section ep-note">
                    <div class="ep-label">Note from your therapist</div>
                    @include('exports.partials.text-lines', ['text' => $exercise['notes'], 'chars' => $charsFor(12)])
                </div>
            @endif

            @if ($exercise['playUrl'] !== null || $exercise['videoUrl'] !== null)
                <div class="ep-section">
                    @if ($exercise['playUrl'] !== null)
                        <a class="ep-button" href="{{ $exercise['playUrl'] }}">Play animation</a>
                    @endif
                    @if ($exercise['videoUrl'] !== null)
                        <a class="ep-button" href="{{ $exercise['videoUrl'] }}">Watch how to do it</a>
                    @endif
                </div>
            @endif
        </div>
    @endforeach
</div>
</body>
</html>
