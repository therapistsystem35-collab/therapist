<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/admin-exercise-details.css') }}" rel="stylesheet">

    <div class="admin-page-shell">
        <div class="admin-page-shell__card admin-exercise-details">
            <header class="admin-exercise-details__header">
                <p class="admin-exercise-details__eyebrow">Exercise</p>
                <h2 class="admin-exercise-details__title">{{ $this->exerciseName }}</h2>
            </header>

            {{-- Content placeholder — expand here later --}}
        </div>
    </div>
</x-filament::page>
