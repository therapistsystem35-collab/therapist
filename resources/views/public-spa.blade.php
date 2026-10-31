{{--
  Batch J1 — public React shadow host (not panel spa.blade.php).
  Live marketing stays on classic Blade until per-route flip (J6).
--}}
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $direction }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>TheraLink — public React preview ({{ $page }} / {{ $locale }})</title>
    @include('partials.favicon')
    <link rel="preload" href="{{ asset('fonts/manrope/manrope-latin-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    @foreach ($stylesheets as $sheet)
        <link rel="stylesheet" href="{{ asset($sheet) }}?v={{ filemtime(public_path($sheet)) }}">
    @endforeach
    @vite(['resources/js/public/main.tsx'])
</head>
<body class="tl-public-react-preview" data-public-page="{{ $page }}">
    @include('partials.public-nav')

    <div id="public-react-root"></div>

    @include('partials.public-footer')

    <script>
        window.__PUBLIC_REACT__ = @json($boot);
    </script>
</body>
</html>
