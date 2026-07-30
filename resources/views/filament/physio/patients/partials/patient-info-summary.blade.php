{{--
  Collapsible patient information summary (Identity / Contact / Care).
  Expected locals: $patient, $ageYrs, $genderFull,
  $lastSession, $nextAppointment, $nextApptTime, $activeCasesCount, $totalCasesCount.
  Optional: $infoActionsMode = 'interactive' | 'profile-links' (default interactive).
  Optional: $patientProfileUrl for profile-links mode.
--}}
@php
    $infoActionsMode = $infoActionsMode ?? 'interactive';
    $patientProfileUrl = $patientProfileUrl ?? null;
    $casesSectionUrl = $patientProfileUrl ? $patientProfileUrl.'#section-cases' : null;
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
                <p class="pp-section-sub" x-text="infoOpen ? 'Demographics, contact, and care snapshot' : 'Tap to expand details'"></p>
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
                @elseif ($patientProfileUrl)
                    <a href="{{ $patientProfileUrl }}" class="pp-info-chip pp-info-chip--action">
                        <span class="pp-info-chip__k">Next visit</span>
                        <span class="pp-info-chip__v">Book now</span>
                    </a>
                @endif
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

                <div class="pp-info-group pp-info-group--care">
                    <p class="pp-info-group__title">Care snapshot</p>
                    <dl class="pp-info-dl">
                        <div class="pp-info-dl__row">
                            <dt>Last session</dt>
                            <dd>
                                @if ($lastSession)
                                    @if ($infoActionsMode === 'interactive')
                                        <button type="button" class="pp-field-action" x-on:click="scrollToCases()">
                                            {{ $lastSession->session_date->format('M d, Y') }}
                                        </button>
                                    @elseif ($casesSectionUrl)
                                        <a href="{{ $casesSectionUrl }}" class="pp-field-action">
                                            {{ $lastSession->session_date->format('M d, Y') }}
                                        </a>
                                    @else
                                        {{ $lastSession->session_date->format('M d, Y') }}
                                    @endif
                                @else
                                    <span class="is-empty">No sessions yet</span>
                                @endif
                            </dd>
                        </div>
                        <div class="pp-info-dl__row">
                            <dt>Next appointment</dt>
                            <dd>
                                @if ($nextAppointment)
                                    {{ $nextAppointment->date->format('M d, Y') }}
                                    @if ($nextApptTime)
                                        <span class="pp-field-meta">&nbsp;· {{ $nextApptTime }}</span>
                                    @endif
                                @else
                                    <span class="is-empty">Not scheduled</span>
                                    @if ($infoActionsMode === 'interactive')
                                        <button type="button" class="pp-field-cta" x-on:click="openBookingModal()">
                                            <x-physio.icon name="calendar-plus" class="pp-icon pp-icon--xs" aria-hidden="true" /> Book now
                                        </button>
                                    @elseif ($patientProfileUrl)
                                        <a href="{{ $patientProfileUrl }}" class="pp-field-cta">
                                            <x-physio.icon name="calendar-plus" class="pp-icon pp-icon--xs" aria-hidden="true" /> Book now
                                        </a>
                                    @endif
                                @endif
                            </dd>
                        </div>
                        <div class="pp-info-dl__row">
                            <dt>Active cases</dt>
                            <dd>
                                @if ($totalCasesCount > 0)
                                    @if ($infoActionsMode === 'interactive')
                                        <button type="button" class="pp-field-action" x-on:click="scrollToCases()">
                                            {{ $activeCasesCount }}
                                            @if ($totalCasesCount !== $activeCasesCount)
                                                <span class="pp-field-meta">&nbsp;/ {{ $totalCasesCount }} total</span>
                                            @endif
                                        </button>
                                    @elseif ($casesSectionUrl)
                                        <a href="{{ $casesSectionUrl }}" class="pp-field-action">
                                            {{ $activeCasesCount }}
                                            @if ($totalCasesCount !== $activeCasesCount)
                                                <span class="pp-field-meta">&nbsp;/ {{ $totalCasesCount }} total</span>
                                            @endif
                                        </a>
                                    @else
                                        {{ $activeCasesCount }}
                                        @if ($totalCasesCount !== $activeCasesCount)
                                            <span class="pp-field-meta">&nbsp;/ {{ $totalCasesCount }} total</span>
                                        @endif
                                    @endif
                                @else
                                    <span class="is-empty">No cases yet</span>
                                @endif
                            </dd>
                        </div>
                    </dl>
                </div>
            </div>
        </div>
    </div>
</section>
