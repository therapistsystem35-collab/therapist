<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/notifications.css') }}" rel="stylesheet">

    <div class="admin-page-shell">
        <div class="admin-page-shell__card">
            @include('filament.shared.notification-inbox')
        </div>
    </div>
</x-filament::page>
