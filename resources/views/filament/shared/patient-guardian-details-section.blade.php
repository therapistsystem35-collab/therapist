@php
    /** @var \Illuminate\Support\Collection<int, \App\Domains\Patients\Models\GuardianPatient> $guardianLinks */
    $wrapperClass = $wrapperClass ?? '';
    $allowRemove = (bool) ($allowRemove ?? false);
    $allowEdit = (bool) ($allowEdit ?? false);
    $patientHasPhone = trim((string) ($patientPhone ?? '')) !== '';
    $anyGuardianHasPhone = $guardianLinks->contains(
        fn ($link): bool => trim((string) ($link->guardianUser?->phone ?? '')) !== ''
    );
    $needsActivationPhone = ! $patientHasPhone && ! $anyGuardianHasPhone;
@endphp

@if ($guardianLinks->isNotEmpty())
    <section class="patient-guardian-details {{ $wrapperClass }}" aria-label="Linked guardian">
        <header class="patient-guardian-details__head">
            <div class="patient-guardian-details__head-text">
                <span class="patient-guardian-details__badge">
                    <svg class="patient-guardian-details__badge-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                        <circle cx="9" cy="7" r="4"/>
                        <path d="M22 21v-2a4 4 0 0 0-3-3.87"/>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                    Guardian managed
                </span>
                <h3 class="patient-guardian-details__title">Linked guardian</h3>
                <p class="patient-guardian-details__desc">
                    This patient is managed by a guardian. Portal activation WhatsApp goes to the guardian's phone when on file, until the patient has their own number.
                </p>
            </div>
        </header>

        @if ($needsActivationPhone)
            <div class="patient-guardian-details__callout" role="status">
                No phone on file for the patient or guardian — add a number to send portal activation WhatsApp.
            </div>
        @endif

        <div class="patient-guardian-details__list">
            @foreach ($guardianLinks as $guardianLink)
                @php
                    $guardianUser = $guardianLink->guardianUser;
                    $guardianName = trim(collect([$guardianUser?->first_name, $guardianUser?->last_name])->filter()->implode(' '));
                    $relationship = $guardianLink->relationship;
                    $relationshipLabel = $relationship !== '' ? ucfirst($relationship) : 'Guardian';
                    $initial = $guardianName !== ''
                        ? mb_strtoupper(mb_substr($guardianName, 0, 1))
                        : 'G';
                @endphp
                <article class="patient-guardian-details__card" wire:key="guardian-details-{{ $guardianLink->id }}">
                    <span class="patient-guardian-details__avatar" aria-hidden="true">{{ $initial }}</span>
                    <div class="patient-guardian-details__meta">
                        <div class="patient-guardian-details__name-row">
                            <p class="patient-guardian-details__name">{{ $guardianName !== '' ? $guardianName : 'Guardian' }}</p>
                            <span class="patient-guardian-details__relationship">{{ $relationshipLabel }}</span>
                        </div>
                        <p class="patient-guardian-details__sub">
                            @if ($guardianUser?->phone)
                                <span>@phoneDisplay($guardianUser->phone)</span>
                            @endif
                            @if ($guardianUser?->email)
                                @if ($guardianUser?->phone)
                                    <span class="patient-guardian-details__divider" aria-hidden="true">·</span>
                                @endif
                                <span>{{ $guardianUser->email }}</span>
                            @endif
                            @if (! $guardianUser?->phone && ! $guardianUser?->email)
                                <span>No contact on file</span>
                            @endif
                        </p>
                    </div>
                    @if ($allowEdit || $allowRemove)
                        <div class="patient-guardian-details__actions">
                    @endif
                    @if ($allowEdit)
                        <button
                            type="button"
                            class="patient-guardian-details__remove"
                            wire:click="openEditGuardianModal({{ $guardianLink->id }})"
                        >
                            Edit
                        </button>
                    @endif
                    @if ($allowRemove)
                        <button
                            type="button"
                            class="patient-guardian-details__remove"
                            x-on:click="removeGuardianModalOpen = true; $wire.openRemoveGuardianModal({{ $guardianLink->id }})"
                        >
                            Remove
                        </button>
                    @endif
                    @if ($allowEdit || $allowRemove)
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
    </section>
@endif
