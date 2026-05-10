<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/errors.css') }}" rel="stylesheet">

    <div class="admin-page-shell">
        <div class="admin-page-shell__card errors-page">
            <header class="errors-page__header">
                <div>
                    <h1 class="errors-page__title">Errors</h1>
                    <p class="errors-page__subtitle">
                        System error records will appear here.
                    </p>
                </div>
            </header>
        </div>
    </div>
</x-filament::page>
