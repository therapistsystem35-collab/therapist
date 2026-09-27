@props([])

{{-- Chunky pushpin silhouette (tilted); fill follows currentColor for theme --}}
<svg
    xmlns="http://www.w3.org/2000/svg"
    viewBox="0 0 24 24"
    fill="currentColor"
    aria-hidden="true"
    {{ $attributes }}
>
    <g transform="rotate(45 12 12)">
        {{-- Cap --}}
        <rect x="6.5" y="1.5" width="11" height="3.25" rx="0.6" />
        {{-- Neck --}}
        <rect x="9.25" y="4.75" width="5.5" height="2.75" />
        {{-- Body / holder --}}
        <rect x="5.25" y="7.5" width="13.5" height="4.5" rx="0.7" />
        {{-- Needle --}}
        <path d="M10.85 12h2.3L12.65 22.25a.7.7 0 0 1-1.4 0L10.85 12Z" />
    </g>
</svg>
