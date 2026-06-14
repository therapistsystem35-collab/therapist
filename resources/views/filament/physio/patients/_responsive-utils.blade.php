{{--
    Tailwind utility-class polyfill for the patients section.
    Styles live in public/css/filament/Physio/Patient/responsive-utils.css
--}}
@once
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/responsive-utils.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/responsive-utils.css')) }}">
@endonce
