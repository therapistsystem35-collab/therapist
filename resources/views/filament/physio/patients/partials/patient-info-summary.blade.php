{{--
  Collapsible patient information summary (Identity / Contact [/ Details]).
  Expected locals: $patient, $ageYrs, $genderFull,
  $nextAppointment, $nextApptTime, $activeCasesCount, $totalCasesCount.
  Optional: $infoActionsMode = 'interactive' | 'profile-links' (default interactive).
  Optional: $patientProfileUrl for profile-links mode (Cases chip).
  Optional: $appointmentsChainUrl — link for scheduled next-visit chip.
  Book now always opens the in-page booking modal via Alpine `openBookingModal()`.
  Optional: $recordFolders — compact folder links in the right-side actions grid with Cases / Next visit.
  Optional extended (subjective): $natDisplay, $bloodType, $address,
  $emergencyContactName, $emergencyContactRelation, $familyTel.
--}}
@php
    $infoActionsMode = $infoActionsMode ?? 'interactive';
    $patientProfileUrl = $patientProfileUrl ?? null;
    $appointmentsChainUrl = $appointmentsChainUrl ?? null;
    $casesSectionUrl = $patientProfileUrl ? $patientProfileUrl.'#section-cases' : null;
    $recordFolders = $recordFolders ?? [];
    $natDisplay = filled($natDisplay ?? null) ? (string) $natDisplay : null;
    $bloodType = filled($bloodType ?? null) ? (string) $bloodType : null;
    $address = filled($address ?? null) ? (string) $address : null;
    $emergencyContactName = filled($emergencyContactName ?? null) ? (string) $emergencyContactName : null;
    $emergencyContactRelation = filled($emergencyContactRelation ?? null) ? (string) $emergencyContactRelation : null;
    $familyTel = filled($familyTel ?? null) ? (string) $familyTel : null;
    $showExtendedDetails = ($showExtendedDetails ?? false) === true;
    $patientPhone = $patient->user?->phone;
    $phoneTel = filled($patientPhone) ? preg_replace('/\s+/', '', trim((string) $patientPhone)) : null;
    $familyTelUri = filled($familyTel) ? preg_replace('/\s+/', '', trim($familyTel)) : null;
    $patientEmail = filled($patient->user?->email) ? (string) $patient->user->email : null;
    $hasActiveCase = \App\Domains\Patients\Presenters\PatientPresenter::hasActiveCase($patient);
    $statusLabel = $hasActiveCase ? 'Active patient' : 'Inactive patient';
    $openSubtitle = $showExtendedDetails
        ? 'Demographics, contact, and clinical details'
        : 'Demographics and contact';
@endphp

<section
    class="pp-card pp-patient-info-card"
    aria-labelledby="pp-patient-info-heading"
>
    <div class="pp-info-header">
        <button
            type="button"
            class="pp-info-toggle"
            x-on:click="infoOpen = !infoOpen"
            :aria-expanded="infoOpen.toString()"
            aria-controls="pp-patient-info-body"
            aria-label="Patient information, {{ $statusLabel }}"
        >
            <div class="pp-info-toggle__titles">
                <h2 id="pp-patient-info-heading" class="pp-section-label">Patient information</h2>
                <p
                    class="pp-section-sub"
                    x-text="infoOpen ? @js($openSubtitle) : 'Show details'"
                ></p>
            </div>
            <div class="pp-info-toggle__meta">
                @if ($hasActiveCase)
                    <span class="pp-badge-active">
                        <span class="pp-badge-active__dot" aria-hidden="true"></span>
                        Active
                    </span>
                @else
                    <span class="pp-badge-inactive">
                        <span class="pp-badge-inactive__dot" aria-hidden="true"></span>
                        Inactive
                    </span>
                @endif
                <span class="pp-info-chevron pp-info-chevron--open" :class="{ 'pp-info-chevron--open': infoOpen }" aria-hidden="true">
                    <x-physio.icon name="chevron-down" class="pp-icon pp-icon--sm" />
                </span>
            </div>
        </button>
    </div>

    <div
        id="pp-patient-info-body"
        class="pp-info-collapse pp-info-collapse--open"
        :class="{ 'pp-info-collapse--open': infoOpen }"
        x-bind:inert="!infoOpen"
    >
        <div class="pp-info-collapse__inner">
            <div class="pp-info-groups">
                <div class="pp-info-group">
                    <h3 class="pp-info-group__title">Identity</h3>
                    <dl class="pp-info-dl">
                        <div class="pp-info-dl__row">
                            <dt>File number</dt>
                            <dd class="{{ $patient->file_no ? '' : 'is-empty' }}">{{ $patient->file_no ?: '—' }}</dd>
                        </div>
                        <div class="pp-info-dl__row">
                            <dt>Age</dt>
                            <dd class="{{ $ageYrs ? '' : 'is-empty' }}">{{ $ageYrs ?? '—' }}</dd>
                        </div>
                        <div class="pp-info-dl__row">
                            <dt>Gender</dt>
                            <dd class="{{ $genderFull ? '' : 'is-empty' }}">{{ $genderFull ?? '—' }}</dd>
                        </div>
                        <div class="pp-info-dl__row">
                            <dt>Date of birth</dt>
                            <dd class="{{ $patient->user?->date_of_birth ? '' : 'is-empty' }}">
                                {{ $patient->user?->date_of_birth?->format('M d, Y') ?? '—' }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <div class="pp-info-group">
                    <h3 class="pp-info-group__title">Contact</h3>
                    <dl class="pp-info-dl">
                        <div class="pp-info-dl__row">
                            <dt>Phone</dt>
                            <dd class="{{ $patientPhone ? '' : 'is-empty' }}">
                                @if ($phoneTel)
                                    <a href="tel:{{ $phoneTel }}" class="pp-info-link">@phoneDisplay($patientPhone)</a>
                                @else
                                    —
                                @endif
                            </dd>
                        </div>
                        <div class="pp-info-dl__row">
                            <dt>Email</dt>
                            <dd class="{{ $patientEmail ? '' : 'is-empty' }}">
                                @if ($patientEmail)
                                    <a href="mailto:{{ $patientEmail }}" class="pp-info-link pp-info-link--truncate" title="{{ $patientEmail }}">{{ $patientEmail }}</a>
                                @else
                                    —
                                @endif
                            </dd>
                        </div>
                    </dl>
                </div>

                @if ($showExtendedDetails)
                    <div class="pp-info-group pp-info-group--details">
                        <h3 class="pp-info-group__title">Additional details</h3>
                        <dl class="pp-info-dl">
                            <div class="pp-info-dl__row">
                                <dt>Nationality</dt>
                                <dd class="{{ $natDisplay ? '' : 'is-empty' }}">{{ $natDisplay ?? '—' }}</dd>
                            </div>
                            <div class="pp-info-dl__row">
                                <dt>Blood type</dt>
                                <dd class="{{ $bloodType ? '' : 'is-empty' }}">{{ $bloodType ?? '—' }}</dd>
                            </div>
                            <div class="pp-info-dl__row">
                                <dt>Address</dt>
                                <dd class="{{ $address ? '' : 'is-empty' }}">{{ $address ?? '—' }}</dd>
                            </div>
                            <div class="pp-info-dl__row">
                                <dt>Emergency</dt>
                                <dd class="{{ $emergencyContactName || $emergencyContactRelation || $familyTel ? '' : 'is-empty' }}">
                                    @if ($emergencyContactName || $emergencyContactRelation || $familyTel)
                                        @if ($emergencyContactName)
                                            {{ $emergencyContactName }}
                                        @endif
                                        @if ($emergencyContactRelation)
                                            @if ($emergencyContactName)
                                                <span class="pp-field-meta">&nbsp;·</span>
                                            @endif
                                            {{ $emergencyContactRelation }}
                                        @endif
                                        @if ($familyTelUri)
                                            @if ($emergencyContactName || $emergencyContactRelation)
                                                <span class="pp-field-meta">&nbsp;·</span>
                                            @endif
                                            <a href="tel:{{ $familyTelUri }}" class="pp-info-link">@phoneDisplay($familyTel)</a>
                                        @endif
                                    @else
                                        —
                                    @endif
                                </dd>
                            </div>
                        </dl>
                    </div>
                @endif

                <div class="pp-info-actions" aria-label="Patient shortcuts">
                    @if ($infoActionsMode === 'interactive')
                        <button
                            type="button"
                            class="pp-info-chip pp-info-chip--action"
                            x-on:click="scrollToCases()"
                        >
                            <span class="pp-info-chip__k">Cases</span>
                            <span class="pp-info-chip__v">
                                @if ($totalCasesCount > 0)
                                    {{ $activeCasesCount }} active
                                    @if ($totalCasesCount !== $activeCasesCount)
                                        <span class="pp-info-chip__muted">/ {{ $totalCasesCount }}</span>
                                    @endif
                                @else
                                    None yet
                                @endif
                            </span>
                        </button>
                        @if ($nextAppointment)
                            @if ($appointmentsChainUrl)
                                <a href="{{ $appointmentsChainUrl }}" class="pp-info-chip pp-info-chip--action">
                                    <span class="pp-info-chip__k">Next visit</span>
                                    <span class="pp-info-chip__v">
                                        {{ $nextAppointment->date->format('M d') }}{{ $nextApptTime ? ' · '.$nextApptTime : '' }}
                                    </span>
                                </a>
                            @else
                                <span class="pp-info-chip">
                                    <span class="pp-info-chip__k">Next visit</span>
                                    <span class="pp-info-chip__v">
                                        {{ $nextAppointment->date->format('M d') }}{{ $nextApptTime ? ' · '.$nextApptTime : '' }}
                                    </span>
                                </span>
                            @endif
                        @else
                            <button type="button" class="pp-info-chip pp-info-chip--action" x-on:click="openBookingModal()">
                                <span class="pp-info-chip__k">Next visit</span>
                                <span class="pp-info-chip__v">Book now</span>
                            </button>
                        @endif
                    @else
                        <a href="{{ $casesSectionUrl }}" class="pp-info-chip pp-info-chip--action">
                            <span class="pp-info-chip__k">Cases</span>
                            <span class="pp-info-chip__v">
                                @if ($totalCasesCount > 0)
                                    {{ $activeCasesCount }} active
                                    @if ($totalCasesCount !== $activeCasesCount)
                                        <span class="pp-info-chip__muted">/ {{ $totalCasesCount }}</span>
                                    @endif
                                @else
                                    None yet
                                @endif
                            </span>
                        </a>
                        @if ($nextAppointment)
                            @if ($appointmentsChainUrl)
                                <a href="{{ $appointmentsChainUrl }}" class="pp-info-chip pp-info-chip--action">
                                    <span class="pp-info-chip__k">Next visit</span>
                                    <span class="pp-info-chip__v">
                                        {{ $nextAppointment->date->format('M d') }}{{ $nextApptTime ? ' · '.$nextApptTime : '' }}
                                    </span>
                                </a>
                            @else
                                <span class="pp-info-chip">
                                    <span class="pp-info-chip__k">Next visit</span>
                                    <span class="pp-info-chip__v">
                                        {{ $nextAppointment->date->format('M d') }}{{ $nextApptTime ? ' · '.$nextApptTime : '' }}
                                    </span>
                                </span>
                            @endif
                        @else
                            <button type="button" class="pp-info-chip pp-info-chip--action" x-on:click="openBookingModal()">
                                <span class="pp-info-chip__k">Next visit</span>
                                <span class="pp-info-chip__v">Book now</span>
                            </button>
                        @endif
                    @endif

                    @foreach ($recordFolders as $folder)
                        <a
                            href="{{ $folder['href'] }}"
                            class="pp-folder pp-folder--compact pp-folder--{{ $folder['variant'] }}"
                            wire:key="patient-record-folder-{{ $folder['variant'] }}"
                            title="{{ $folder['desc'] }}"
                        >
                            <span class="pp-folder-visual" aria-hidden="true">
                                <span class="pp-folder-visual__tab"></span>
                                <span class="pp-folder-visual__body">
                                    <x-physio.icon
                                        :name="$folder['icon']"
                                        class="pp-folder-visual__glyph"
                                    />
                                </span>
                            </span>
                            <span class="pp-folder-meta">
                                <span class="pp-folder-title">{{ $folder['title'] }}</span>
                                <span @class([
                                    'pp-folder-count',
                                    'pp-folder-count--filled' => $folder['filled'],
                                    'pp-folder-count--empty' => ! $folder['filled'],
                                ])>{{ $folder['count'] }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</section>
