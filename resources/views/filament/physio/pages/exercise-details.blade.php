@php
    /** @var array<string, mixed> $e */
    $e = $this->exercise;
    $dash = '—';
    $val = static function (mixed $v) use ($dash): string {
        if ($v === null) {
            return $dash;
        }
        $s = trim((string) $v);

        return $s !== '' ? $s : $dash;
    };
@endphp

<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/exercise-details.css') }}" rel="stylesheet">

    <div class="exercise-details-page">
        <header class="exercise-details-header">
            <p class="exercise-details-eyebrow">Exercise library</p>
            <h1 class="exercise-details-title">{{ $val($e['name'] ?? null) }}</h1>
        </header>

        <div class="exercise-details-grid">
            <section class="exercise-details-card">
                <h2 class="exercise-details-card-title">Summary</h2>
                <dl class="exercise-details-dl">
                    <div class="exercise-details-row">
                        <dt>Body area</dt>
                        <dd>{{ $val($e['body_area'] ?? null) }}</dd>
                    </div>
                    <div class="exercise-details-row">
                        <dt>Difficulty</dt>
                        <dd>{{ $val($e['difficulety_klevel'] ?? null) }}</dd>
                    </div>
                    <div class="exercise-details-row">
                        <dt>Target muscle</dt>
                        <dd>{{ $val($e['target_munscle'] ?? null) }}</dd>
                    </div>
                    <div class="exercise-details-row">
                        <dt>Equipment</dt>
                        <dd>{{ $val($e['equipment_needed'] ?? null) }}</dd>
                    </div>
                </dl>
            </section>

            <section class="exercise-details-card exercise-details-card--wide">
                <h2 class="exercise-details-card-title">Description</h2>
                <p class="exercise-details-body">{{ $val($e['desc'] ?? null) }}</p>
            </section>

            <section class="exercise-details-card exercise-details-card--full">
                <h2 class="exercise-details-card-title">Instructions</h2>
                <p class="exercise-details-body exercise-details-body--pre">{{ $val($e['instructions'] ?? null) }}</p>
            </section>
        </div>
    </div>
</x-filament::page>
