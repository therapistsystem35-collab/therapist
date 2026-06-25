<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/notifications.css') }}?v={{ @filemtime(public_path('css/filament/Admin/Pages/notifications.css')) }}" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.26.0/dist/tabler-icons.min.css">

    <div class="admin-page-shell">
        <div class="admin-page-shell__card">
            @include('filament.shared.notification-inbox')
        </div>
    </div>
</x-filament::page>
