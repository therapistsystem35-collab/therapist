@php
    $patientUser = $patient->user;
    $nameParts = [$patientUser?->first_name];
    if ($patientUser?->middle_name !== null && trim((string) $patientUser?->middle_name) !== '') {
        $nameParts[] = $patientUser->middle_name;
    }
    $nameParts[] = $patientUser?->last_name;
    $listName = trim(implode(' ', array_filter($nameParts)));
    $fn = trim((string) $patientUser?->first_name);
    $ln = trim((string) $patientUser?->last_name);
    $fi = $fn !== '' ? mb_strtoupper(mb_substr($fn, 0, 1)) : '';
    $li = $ln !== '' ? mb_strtoupper(mb_substr($ln, 0, 1)) : '';
    $initials = $fi.$li;
    if ($initials === '') {
        $initials = '?';
    }
    $patientEmail = $patientUser?->email;
    $hasEmail = $patientEmail !== null && trim((string) $patientEmail) !== '';
    $encryptedId = \App\Core\Support\EncryptedId::encode((int) $patient->id);
    $profileUrl = \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(['patient_id' => $encryptedId], panel: 'physio');
    $hasOpenCase = (bool) ($patient->has_open_case ?? false);
    $portalStatus = $portalStatusBadges[(int) $patient->id]
        ?? \App\Domains\PatientPortal\Enums\TherapistPortalStatus::NotActivated;
    $isPinned = (bool) $patient->is_pinned;
    $canPinMore = $pinnedCount < \App\Domains\Patients\Support\PatientPinOrder::MAX_PINNED;
    $pinDisabled = ! $isPinned && ! $canPinMore;
@endphp
<tr
    class="physio-patients-row patient-row {{ $isPinned ? 'physio-patients-row--pinned' : '' }}{{ $isPinned && $pinSortActive ? ' physio-patients-row--draggable' : '' }}"
    wire:key="patient-row-{{ $patient->id }}"
    role="link"
    tabindex="0"
    data-profile-url="{{ $profileUrl }}"
    @if ($isPinned && $pinSortActive)
        data-pin-id="{{ $encryptedId }}"
        draggable="true"
    @endif
    aria-label="View details for {{ $listName }}"
>
    <td class="physio-patients-col physio-patients-col--nb">
        <span class="physio-patients-nb">{{ $rowNumber }}</span>
    </td>
    <td class="physio-patients-col physio-patients-col--name">
        <div class="physio-patients-name-cell">
            <span class="physio-patients-avatar" aria-hidden="true">{{ $initials }}</span>
            <span class="physio-patients-name-text">{{ $listName }}</span>
        </div>
    </td>
    <td class="physio-patients-col physio-patients-col--phone">
        <span class="physio-patients-phone-cell">@phoneDisplay($patientUser?->phone)</span>
    </td>
    <td class="physio-patients-col physio-patients-col--email hidden xl:table-cell">
        @if ($hasEmail)
            <span class="physio-patients-email-text">{{ $patientEmail }}</span>
        @else
            <span class="physio-patients-email-empty">—</span>
        @endif
    </td>
    <td class="physio-patients-col physio-patients-col--portal">
        <span class="physio-patients-status-badge physio-patients-status-badge--account-{{ $portalStatus->badgeVariant() }}" title="Portal status">
            {{ $portalStatus->label() }}
        </span>
    </td>
    <td class="physio-patients-col physio-patients-col--case">
        <span class="physio-patients-status-badge physio-patients-status-badge--case-{{ $hasOpenCase ? 'open' : 'closed' }}" title="Case status">
            {{ $hasOpenCase ? 'Open' : 'Closed' }}
        </span>
    </td>
    <td class="physio-patients-col physio-patients-col--pin row-action">
        <button
            type="button"
            class="physio-patients-pin-btn {{ $isPinned ? 'physio-patients-pin-btn--active' : '' }}"
            wire:click.prevent="togglePin(@js($encryptedId))"
            wire:loading.attr="disabled"
            @click.stop
            @disabled($pinDisabled)
            title="{{ $pinDisabled ? 'Maximum 10 pinned patients' : ($isPinned ? 'Unpin patient' : 'Pin patient') }}"
            aria-label="{{ $isPinned ? 'Unpin patient' : 'Pin patient' }}"
            aria-pressed="{{ $isPinned ? 'true' : 'false' }}"
        >
            @if ($isPinned)
                <x-physio.push-pin class="physio-patients-pin-btn__icon" />
            @else
                <x-physio.push-pin class="physio-patients-pin-btn__icon physio-patients-pin-btn__icon--outline" />
            @endif
        </button>
    </td>
</tr>
