@if($push ?? true)
    @push('styles')
        <x-external-stylesheet resource="tabler_icons_webfont" />
    @endpush
@else
    <x-external-stylesheet resource="tabler_icons_webfont" />
@endif
