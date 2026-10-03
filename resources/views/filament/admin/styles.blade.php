<link rel="stylesheet" href="{{ asset('css/filament/shared/breadcrumb.css') }}?v={{ filemtime(public_path('css/filament/shared/breadcrumb.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/panel-page-search.css') }}?v={{ filemtime(public_path('css/filament/shared/panel-page-search.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/nationality-select.css') }}?v={{ filemtime(public_path('css/filament/shared/nationality-select.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/animated-cover.css') }}?v={{ filemtime(public_path('css/filament/shared/animated-cover.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/exercises-library.css') }}?v={{ filemtime(public_path('css/filament/shared/exercises-library.css')) }}">
@include('filament.shared.dashboard-brand-logo-styles')
@include('filament.shared.laralcn-sidebar-account-styles')
<link rel="stylesheet" href="{{ asset('css/filament/Admin/admin-panel.css') }}?v={{ filemtime(public_path('css/filament/Admin/admin-panel.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/pagination-footer.css') }}?v={{ filemtime(public_path('css/filament/shared/pagination-footer.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/empty-state.css') }}?v={{ filemtime(public_path('css/filament/shared/empty-state.css')) }}">
{{-- LaralCN-UI (sidebar-01): Vite Tailwind + theme tokens (no Flux) --}}
@vite(['resources/css/filament-panel.css'])
<link rel="stylesheet" href="{{ asset('css/filament/Admin/laralcn-sidebar.css') }}?v={{ filemtime(public_path('css/filament/Admin/laralcn-sidebar.css')) }}">
@include('filament.shared.scrollbar-styles')
@include('filament.shared.loading-styles', ['includePageLoaderCss' => false])
<link rel="stylesheet" href="{{ asset('css/filament/shared/filament-toast.css') }}?v={{ filemtime(public_path('css/filament/shared/filament-toast.css')) }}">
{{-- Page-scoped: PCD extract + form-modal + optional admin-dashboard (AdminStyleRegistry) --}}
@foreach ($stylesheets ?? [] as $stylesheet)
    @include('filament.physio.partials.stylesheet-link', ['href' => $stylesheet])
@endforeach
