<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/notifications.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/notifications.css')) }}" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.26.0/dist/tabler-icons.min.css">

    @include('filament.shared.notification-inbox')
</x-filament::page>
