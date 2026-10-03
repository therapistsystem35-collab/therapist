@props(['href'])
{{-- Page-scoped CSS: paint after shell; must not hold the FOUC/nav gate. --}}
<link
    rel="stylesheet"
    href="{{ asset($href) }}?v={{ filemtime(public_path($href)) }}"
    data-tl-css-defer
>
