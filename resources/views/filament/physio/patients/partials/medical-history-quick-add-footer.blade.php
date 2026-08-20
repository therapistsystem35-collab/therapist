@props([
    'wireClick',
    'label',
])

<div class="mh-quick-add-footer">
    @include('filament.physio.patients.partials.medical-history-quick-add-inline', [
        'wireClick' => $wireClick,
        'label' => $label,
    ])
</div>
