@props([
    'wireClick' => null,
    'section' => null,
    'label',
])

<div class="mh-quick-add-footer">
    @include('filament.physio.patients.partials.medical-history-quick-add-inline', [
        'wireClick' => $wireClick,
        'section' => $section,
        'label' => $label,
    ])
</div>
