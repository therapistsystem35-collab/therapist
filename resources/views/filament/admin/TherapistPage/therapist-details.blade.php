@php
    $subscriptionVariant = match ($subscriptionStatus) {
        'Active' => 'success',
        'Trial' => 'neutral',
        default => 'danger',
    };

    $accountVariant = match ($accountStatus) {
        'Active' => 'success',
        default => 'danger',
    };
@endphp

<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/therapist-details.css') }}" rel="stylesheet">

    <div class="admin-page-shell">
        <div class="admin-page-shell__card therapist-details">
            <header class="therapist-details__header">
                <div class="therapist-details__identity">
                    <div class="therapist-details__avatar" aria-hidden="true">
                        {{ $therapistAvatarInitials }}
                    </div>
                    <div class="therapist-details__identity-copy">
                        <h1 class="therapist-details__title">{{ $therapistName }}</h1>
                        <p class="therapist-details__email">{{ $therapistEmail }}</p>
                    </div>
                </div>

                <div class="therapist-details__header-right">
                    <div class="therapist-details__badges" aria-label="Therapist badges">
                        <span
                            class="admin-dashboard__badge admin-dashboard__badge--{{ $accountVariant }}"
                            title="Account status"
                        >
                            {{ $accountStatus }}
                        </span>
                        @if ($subscriptionPlan !== '' && $subscriptionStatus !== '')
                            <span
                                class="admin-dashboard__badge admin-dashboard__badge--{{ $subscriptionVariant }}"
                                title="Subscription"
                            >
                                {{ $subscriptionPlan }} · {{ $subscriptionStatus }}
                            </span>
                        @endif
                    </div>

                    <div class="therapist-details__quick-actions" aria-label="Quick actions">
                        <a class="therapist-details__btn therapist-details__btn--primary" href="#" onclick="return false;">
                            <span class="therapist-details__btn-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M12 11c0-2 2-3 2-5s-1-4-4-4-4 2-4 4c0 2 2 3 2 5"></path>
                                    <path d="M12 20v-5"></path>
                                    <path d="M8 20h8"></path>
                                </svg>
                            </span>
                            Change password
                        </a>

                        <a class="therapist-details__btn therapist-details__btn--danger" href="#" onclick="return false;">
                            <span class="therapist-details__btn-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M18.5 14.5V6.5a2 2 0 0 0-2-2h-9a2 2 0 0 0-2 2v8"></path>
                                    <path d="M6 14h12l-2 8H8l-2-8Z"></path>
                                </svg>
                            </span>
                            Suspend account
                        </a>
                    </div>
                </div>
            </header>

            <section class="therapist-details__overview" aria-label="Overview cards">
                <article class="therapist-details__overview-card">
                    <p class="therapist-details__overview-label">Total patients</p>
                    <p class="therapist-details__overview-value">{{ $totalPatients }}</p>
                </article>

                <article class="therapist-details__overview-card">
                    <p class="therapist-details__overview-label">Current plan</p>
                    <p class="therapist-details__overview-value">{{ $subscriptionPlan !== '' ? $subscriptionPlan : '—' }}</p>
                </article>
            </section>

            <section class="therapist-details__grid" aria-label="Therapist details content">
                <article class="therapist-details__section-card">
                    <h2 class="therapist-details__section-title">Information</h2>
                    <div class="therapist-details__kv-grid">
                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Contact info</p>
                            <p class="therapist-details__kv-value">{{ $therapistEmail }}</p>
                            <p class="therapist-details__kv-sub">Official email for account and verification communication.</p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Registration date</p>
                            <p class="therapist-details__kv-value">{{ $registrationDate !== '' ? $registrationDate : '—' }}</p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Specialty / category</p>
                            <p class="therapist-details__kv-value">{{ $specialty !== '' ? $specialty : '—' }}</p>
                        </div>
                    </div>
                </article>

                <article class="therapist-details__section-card">
                    <h2 class="therapist-details__section-title">Subscription</h2>
                    <div class="therapist-details__sub-grid">
                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Current plan</p>
                            <p class="therapist-details__kv-value">{{ $subscriptionPlan !== '' ? $subscriptionPlan : '—' }}</p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Renewal date</p>
                            <p class="therapist-details__kv-value">{{ $renewalDate !== '' ? $renewalDate : '—' }}</p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Status</p>
                            <p class="therapist-details__kv-value">
                                @if ($subscriptionStatus !== '')
                                    <span class="admin-dashboard__badge admin-dashboard__badge--{{ $subscriptionVariant }}">{{ $subscriptionStatus }}</span>
                                @else
                                    —
                                @endif
                            </p>
                        </div>
                    </div>
                </article>
            </section>
        </div>
    </div>
</x-filament::page>
