{{-- DomPDF logo — base64 embed from ExportLogoHelper (crisp at print resolution). --}}
@if (($logoDataUri ?? '') !== '')
    <img
        src="{{ $logoDataUri }}"
        class="logo"
        alt="TheraLink"
        width="{{ \App\Core\Export\ExportLogoHelper::DISPLAY_WIDTH }}"
        height="{{ \App\Core\Export\ExportLogoHelper::DISPLAY_HEIGHT }}"
    >
@endif
