{{-- Locked identity value: the red locked-field box (si-locked-input) around plain read-only text, not an input. Expects $id, $value, optional $multiline. --}}
@php
    $lockedValue = trim((string) ($value ?? ''));
    $lockedMultiline = (bool) ($multiline ?? false);
@endphp
<div @class(['si-locked-input', 'si-locked-input--textarea' => $lockedMultiline])>
    <p id="{{ $id }}" @class([
        'pp-inp',
        'pp-inp--readonly',
        'si-identity-locked',
        'si-identity-locked--multiline' => $lockedMultiline,
        'si-identity-locked--empty' => $lockedValue === '',
    ])>{{ $lockedValue !== '' ? $lockedValue : '—' }}</p>
    <span class="si-locked-input__icon" title="Locked">
        <x-physio.icon name="lock" class="pp-icon pp-icon--lock" aria-hidden="true" />
        <span class="si-identity-locked__sr">Locked</span>
    </span>
</div>
