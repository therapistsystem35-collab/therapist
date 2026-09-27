@php
    $patientUserM = $patient->user;
    $namePartsM = [$patientUserM?->first_name];
    if ($patientUserM?->middle_name !== null && trim((string) $patientUserM?->middle_name) !== '') {
        $namePartsM[] = $patientUserM->middle_name;
    }
    $namePartsM[] = $patientUserM?->last_name;
    $listNameM = trim(implode(' ', array_filter($namePartsM)));
    $fnM = trim((string) $patientUserM?->first_name);
    $lnM = trim((string) $patientUserM?->last_name);
    $fiM = $fnM !== '' ? mb_strtoupper(mb_substr($fnM, 0, 1)) : '';
    $liM = $lnM !== '' ? mb_strtoupper(mb_substr($lnM, 0, 1)) : '';
    $initialsM = $fiM.$liM === '' ? '?' : $fiM.$liM;
    $encryptedIdM = \App\Core\Support\EncryptedId::encode((int) $patient->id);
    $profileUrlM = \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(['patient_id' => $encryptedIdM], panel: 'physio');
    $hasOpenCaseM = (bool) ($patient->has_open_case ?? false);
    $portalStatusM = $portalStatusBadges[(int) $patient->id]
        ?? \App\Domains\PatientPortal\Enums\TherapistPortalStatus::NotActivated;
    $isPinnedM = (bool) $patient->is_pinned;
    $canPinMoreM = $pinnedCount < \App\Domains\Patients\Support\PatientPinOrder::MAX_PINNED;
    $pinDisabledM = ! $isPinnedM && ! $canPinMoreM;
@endphp
<div
    wire:key="patient-card-{{ $patient->id }}"
    class="patient-mobile-card flex flex-col {{ $isPinnedM ? 'patient-mobile-card--pinned' : '' }}{{ $isPinnedM && $pinSortActive ? ' patient-mobile-card--draggable' : '' }}"
    @if ($isPinnedM && $pinSortActive)
        data-pin-id="{{ $encryptedIdM }}"
        draggable="true"
    @endif
>
    <div class="flex items-start gap-3">
        <span class="flex-shrink-0 w-10 h-10 rounded-full bg-primary-50 text-primary-700 dark:bg-primary-500/10 dark:text-primary-400 flex items-center justify-center text-sm font-semibold" aria-hidden="true">{{ $initialsM }}</span>
        <div class="flex-1 min-w-0">
            <a href="{{ $profileUrlM }}" wire:navigate class="patient-mobile-card__name" draggable="false">{{ $listNameM }}</a>
            <p class="patient-mobile-card__phone">@phoneDisplay($patientUserM?->phone)</p>
        </div>
        <div class="physio-patients-status-badges flex-shrink-0">
            <div class="physio-patients-status-item">
                <span class="physio-patients-status-micro-label">Portal</span>
                <span class="physio-patients-status-badge physio-patients-status-badge--account-{{ $portalStatusM->badgeVariant() }}" title="Portal status">
                    {{ $portalStatusM->label() }}
                </span>
            </div>
            <div class="physio-patients-status-item">
                <span class="physio-patients-status-micro-label">Case</span>
                <span class="physio-patients-status-badge physio-patients-status-badge--case-{{ $hasOpenCaseM ? 'open' : 'closed' }}" title="Case status">
                    {{ $hasOpenCaseM ? 'Open' : 'Closed' }}
                </span>
            </div>
        </div>
        <button
            type="button"
            class="physio-patients-pin-btn row-action flex-shrink-0 {{ $isPinnedM ? 'physio-patients-pin-btn--active' : '' }}"
            wire:click.prevent="togglePin(@js($encryptedIdM))"
            wire:loading.attr="disabled"
            @click.stop
            @disabled($pinDisabledM)
            title="{{ $pinDisabledM ? 'Maximum 10 pinned patients' : ($isPinnedM ? 'Unpin patient' : 'Pin patient') }}"
            aria-label="{{ $isPinnedM ? 'Unpin patient' : 'Pin patient' }}"
            aria-pressed="{{ $isPinnedM ? 'true' : 'false' }}"
        >
            @if ($isPinnedM)
                <x-physio.push-pin class="physio-patients-pin-btn__icon" />
            @else
                <x-physio.push-pin class="physio-patients-pin-btn__icon physio-patients-pin-btn__icon--outline" />
            @endif
        </button>
    </div>
    <p class="patient-mobile-next-visit">
        @if ($patient->next_appointment_at)
            Next visit: {{ \Illuminate\Support\Carbon::parse($patient->next_appointment_at)->format('M j, g:i A') }}
        @else
            No upcoming appointment
        @endif
    </p>
    <a href="{{ $profileUrlM }}" wire:navigate class="patient-mobile-card__cta" draggable="false">
        Open patient record
    </a>
</div>
