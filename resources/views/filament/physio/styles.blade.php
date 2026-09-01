<link rel="stylesheet" href="{{ asset('css/filament/shared/breadcrumb.css') }}?v={{ filemtime(public_path('css/filament/shared/breadcrumb.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/panel-page-search.css') }}?v={{ filemtime(public_path('css/filament/shared/panel-page-search.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/nationality-select.css') }}?v={{ filemtime(public_path('css/filament/shared/nationality-select.css')) }}">
@include('filament.shared.tabler-icons-webfont', ['push' => false])
@include('filament.shared.dashboard-brand-logo-styles')
@include('filament.shared.laralcn-sidebar-account-styles')
<link rel="stylesheet" href="{{ asset('css/filament/Physio/theme-tokens.css') }}?v={{ filemtime(public_path('css/filament/Physio/theme-tokens.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/physio-panel.css') }}?v={{ filemtime(public_path('css/filament/Physio/physio-panel.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Pages/dashboard.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/dashboard.css')) }}">
{{-- pcd-btn component system — used on Exercises, Templates, Analytics, Income Statement, and more --}}
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/form-modal.css') }}?v={{ filemtime(public_path('css/filament/form-modal.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/shared/pagination-footer.css') }}?v={{ filemtime(public_path('css/filament/shared/pagination-footer.css')) }}">
{{-- LaralCN sidebar tokens + purged panel Tailwind (not marketing/Flux app.css) --}}
@vite(['resources/css/filament-panel.css'])
<link rel="stylesheet" href="{{ asset('css/filament/Physio/laralcn-sidebar.css') }}?v={{ filemtime(public_path('css/filament/Physio/laralcn-sidebar.css')) }}">
@include('filament.shared.scrollbar-styles')
@include('filament.shared.loading-styles')
