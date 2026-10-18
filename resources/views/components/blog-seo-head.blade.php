@props([
    'title', 'description', 'canonical', 'alternates' => [], 'robots' => 'index,follow',
    'type' => 'website', 'image' => null, 'imageWidth' => null, 'imageHeight' => null,
])
<title>{{ $title }}</title>
<meta name="description" content="{{ $description }}">
<meta name="robots" content="{{ $robots }}">
<link rel="canonical" href="{{ $canonical }}">
@foreach ($alternates as $language => $url)
    <link rel="alternate" hreflang="{{ $language }}" href="{{ $url }}">
@endforeach
<meta property="og:type" content="{{ $type }}">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:locale" content="{{ ($locale ?? app()->getLocale()) === 'ar' ? 'ar_LB' : 'en_US' }}">
<meta property="og:site_name" content="{{ config('app.name', 'TheraLink') }}">
@if ($image)
    <meta property="og:image" content="{{ $image }}">
    @if ($imageWidth)<meta property="og:image:width" content="{{ $imageWidth }}">@endif
    @if ($imageHeight)<meta property="og:image:height" content="{{ $imageHeight }}">@endif
@endif
<meta name="twitter:card" content="{{ $image ? 'summary_large_image' : 'summary' }}">
<meta name="twitter:title" content="{{ $title }}">
<meta name="twitter:description" content="{{ $description }}">
@if ($image)<meta name="twitter:image" content="{{ $image }}">@endif
@include('public.partials.organization-json-ld')
