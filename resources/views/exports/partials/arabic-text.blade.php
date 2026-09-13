{{-- Amiri + .arabic-text for clinical DomPDF reports that use @arabicText. --}}
{!! \App\Core\Export\ArabicTextShaper::fontFaceCss() !!}

    /* Applied only where Arabic text was detected — see arabicText Blade directive. */
    .arabic-text {
        font-family: 'Amiri', 'DejaVu Sans', sans-serif;
        /* Pinned to normal/bold Amiri faces only — other weights fall back without glyphs. */
        font-weight: normal;
        direction: rtl;
        unicode-bidi: embed;
        text-align: right;
        white-space: pre-line;
        word-break: break-word;
    }
    .arabic-text--mixed {
        direction: ltr;
        text-align: left;
    }
