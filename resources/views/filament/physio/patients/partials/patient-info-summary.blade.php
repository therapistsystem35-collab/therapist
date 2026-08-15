{{--
  Collapsible patient information summary (Identity / Contact [/ Details]).
  Expected locals: $patient, $ageYrs, $genderFull,
  $nextAppointment, $nextApptTime, $activeCasesCount, $totalCasesCount.
  Optional: $infoActionsMode = 'interactive' | 'profile-links' (default interactive).
  Optional: $patientProfileUrl for profile-links mode (Cases chip).
  Book now always opens the in-page booking modal via Alpine `openBookingModal()`.
  Optional: $recordFolders — compact folder links shown at the right of the peek row.
  Optional extended (subjective): $natDisplay, $bloodType, $address,
  $emergencyContactName, $emergencyContactRelation, $familyTel.
--}}
@php
    $infoActionsMode = $infoActionsMode ?? 'interactive';
    $patientProfileUrl = $patientProfileUrl ?? null;
    $casesSectionUrl = $patientProfileUrl ? $patientProfileUrl.'#section-cases' : null;
    $recordFolders = $recordFolders ?? [];
    $natDisplay = filled($natDisplay ?? null) ? (string) $natDisplay : null;
    $bloodType = filled($bloodType ?? null) ? (string) $bloodType : null;
    $address = filled($address ?? null) ? (string) $address : null;
    $emergencyContactName = filled($emergencyContactName ?? null) ? (string) $emergencyContactName : null;
    $emergencyContactRelation = filled($emergencyContactRelation ?? null) ? (string) $emergencyContactRelation : null;
    $familyTel = filled($familyTel ?? null) ? (string) $familyTel : null;
    $showExtendedDetails = ($showExtendedDetails ?? false) === true;
    $emergencySummary = collect([$emergencyContactName, $emergencyContactRelation])->filter()->implode(' · ');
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
        >
            <div class="pp-info-toggle__titles">
                <h2 id="pp-patient-info-heading" class="pp-section-label">Patient information</h2>
                <p class="pp-section-sub" x-text="infoOpen ? '{{ $showExtendedDetails ? 'Demographics, contact, and clinical details' : 'Demographics and contact' }}' : 'Tap to expand details'"></p>
            </div>
            <div class="pp-info-toggle__meta">
                @if ($patient->is_active)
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

        <div @class(['pp-info-peek-row' => $recordFolders !== []])>
            <div class="pp-info-peek">
                <span class="pp-info-chip">
                    <span class="pp-info-chip__k">File</span>
                    <span class="pp-info-chip__v">{{ $patient->file_no }}</span>
                </span>
                <span class="pp-info-chip">
                    <span class="pp-info-chip__k">Profile</span>
                    <span class="pp-info-chip__v">
                        {{ collect([$ageYrs, $genderFull])->filter()->implode(' · ') ?: '—' }}
                    </span>
                </span>
                @if ($showExtendedDetails && $natDisplay)
                    <span class="pp-info-chip">
                        <span class="pp-info-chip__k">Nationality</span>
                        <span class="pp-info-chip__v">{{ $natDisplay }}</span>
                    </span>
                @endif
                @if ($showExtendedDetails && $bloodType)
                    <span class="pp-info-chip">
                        <span class="pp-info-chip__k">Blood</span>
                        <span class="pp-info-chip__v">{{ $bloodType }}</span>
                    </span>
                @endif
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
                        <span class="pp-info-chip">
                            <span class="pp-info-chip__k">Next visit</span>
                            <span class="pp-info-chip__v">
                                {{ $nextAppointment->date->format('M d') }}{{ $nextApptTime ? ' · '.$nextApptTime : '' }}
                            </span>
                        </span>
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
                        <span class="pp-info-chip">
                            <span class="pp-info-chip__k">Next visit</span>
                            <span class="pp-info-chip__v">
                                {{ $nextAppointment->date->format('M d') }}{{ $nextApptTime ? ' · '.$nextApptTime : '' }}
                            </span>
                        </span>
                    @else
                        <button type="button" class="pp-info-chip pp-info-chip--action" x-on:click="openBookingModal()">
                            <span class="pp-info-chip__k">Next visit</span>
                            <span class="pp-info-chip__v">Book now</span>
                        </button>
                    @endif
                @endif
            </div>

            @if ($recordFolders !== [])
                <div class="pp-info-peek-folders" role="list" aria-label="Patient records">
                    @foreach ($recordFolders as $folder)
                        <a
                            href="{{ $folder['href'] }}"
                            class="pp-folder pp-folder--compact pp-folder--{{ $folder['variant'] }}"
                            role="listitem"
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
            @endif
        </div>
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
                    <p class="pp-info-group__title">Identity</p>
                    <dl class="pp-info-dl">
                        <div class="pp-info-dl__row">
                            <dt>File number</dt>
                            <dd>{{ $patient->file_no }}</dd>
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
                    <p class="pp-info-group__title">Contact</p>
                    <dl class="pp-info-dl">
                        <div class="pp-info-dl__row">
                            <dt>Phone</dt>
                            <dd class="{{ $patient->phone ? '' : 'is-empty' }}">@phoneDisplay($patient->phone, '—')</dd>
                        </div>
                        <div class="pp-info-dl__row">
                            <dt>Email</dt>
                            <dd class="{{ $patient->user?->email ? '' : 'is-empty' }}">{{ $patient->user?->email ?: '—' }}</dd>
                        </div>
                    </dl>
                </div>

                @if ($showExtendedDetails)
                    <div class="pp-info-group pp-info-group--details">
                        <p class="pp-info-group__title">Additional details</p>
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
                                <dd class="{{ $emergencySummary || $familyTel ? '' : 'is-empty' }}">
                                    @if ($emergencySummary || $familyTel)
                                        @if ($emergencySummary)
                                            {{ $emergencySummary }}
                                        @endif
                                        @if ($familyTel)
                                            @if ($emergencySummary)
                                                <span class="pp-field-meta">&nbsp;·</span>
                                            @endif
                                            @phoneDisplay($familyTel, '—')
                                        @endif
                                    @else
                                        —
                                    @endif
                                </dd>
                            </div>
                        </dl>
                    </div>
                @endif
            </div>
        </div>
    </div>
</section>
