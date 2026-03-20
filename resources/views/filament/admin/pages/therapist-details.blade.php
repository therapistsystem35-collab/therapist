@php
    $verificationVariant = match ($verificationStatus) {
        'Verified' => 'success',
        'Pending' => 'warning',
        default => 'danger',
    };

    $subscriptionVariant = match ($subscriptionStatus) {
        'Active' => 'success',
        'Trial' => 'neutral',
        default => 'danger',
    };

    $accountVariant = match ($accountStatus) {
        'Active' => 'success',
        default => 'danger',
    };

    $paymentVariant = match (true) {
        str_contains(strtolower($paymentStatus), 'paid') => 'success',
        str_contains(strtolower($paymentStatus), 'trial') => 'neutral',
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
                        <span
                            class="admin-dashboard__badge admin-dashboard__badge--{{ $verificationVariant }}"
                            title="Verification status"
                        >
                            {{ $verificationStatus }}
                        </span>
                        <span
                            class="admin-dashboard__badge admin-dashboard__badge--{{ $subscriptionVariant }}"
                            title="Subscription"
                        >
                            {{ $subscriptionPlan }} · {{ $subscriptionStatus }}
                        </span>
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

                        <a class="therapist-details__btn therapist-details__btn--neutral" href="#" onclick="return false;">
                            <span class="therapist-details__btn-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6Z"></path>
                                    <path d="M14 2v6h6"></path>
                                </svg>
                            </span>
                            View uploaded license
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
                    <p class="therapist-details__overview-label">Storage used</p>
                    <p class="therapist-details__overview-value">{{ $storageUsed }} <span class="therapist-details__muted">/ {{ $storageLimit }}</span></p>
                </article>

                <article class="therapist-details__overview-card">
                    <p class="therapist-details__overview-label">Current plan</p>
                    <p class="therapist-details__overview-value">{{ $subscriptionPlan }}</p>
                </article>

                <article class="therapist-details__overview-card">
                    <p class="therapist-details__overview-label">Payment status</p>
                    <p class="therapist-details__overview-value">
                        <span class="admin-dashboard__badge admin-dashboard__badge--{{ $paymentVariant }}">{{ $paymentStatus }}</span>
                    </p>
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
                            <p class="therapist-details__kv-value">{{ $registrationDate }}</p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Last activity</p>
                            <p class="therapist-details__kv-value">{{ $lastActivity }}</p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Specialty / category</p>
                            <p class="therapist-details__kv-value">{{ $specialty }}</p>
                        </div>
                    </div>
                </article>

                <article class="therapist-details__section-card">
                    <h2 class="therapist-details__section-title">Medical license</h2>
                    <div class="therapist-details__license-grid">
                        <div class="therapist-details__license-preview" aria-label="License preview placeholder">
                            <div class="therapist-details__license-preview-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6Z"></path>
                                    <path d="M14 2v6h6"></path>
                                </svg>
                            </div>
                            <p class="therapist-details__license-preview-title">License preview</p>
                            <p class="therapist-details__license-preview-sub">Uploaded document thumbnail will appear here.</p>
                            <a class="therapist-details__link-btn" href="#" onclick="return false;">Open document</a>
                        </div>

                        <div class="therapist-details__license-right">
                            <div class="therapist-details__license-row">
                                <p class="therapist-details__kv-label">Verification status</p>
                                <span class="admin-dashboard__badge admin-dashboard__badge--{{ $verificationVariant }}">{{ $verificationStatus }}</span>
                            </div>

                            <div class="therapist-details__notes-placeholder">
                                <p class="therapist-details__kv-label">Review notes</p>
                                <p class="therapist-details__notes-text">{{ $licenseReviewNotes }}</p>
                                <p class="therapist-details__notes-hint">Notes are shown for admin context and auditing purposes.</p>
                            </div>
                        </div>
                    </div>
                </article>

                <article class="therapist-details__section-card">
                    <h2 class="therapist-details__section-title">Subscription</h2>
                    <div class="therapist-details__sub-grid">
                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Current plan</p>
                            <p class="therapist-details__kv-value">{{ $subscriptionPlan }}</p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Renewal date</p>
                            <p class="therapist-details__kv-value">{{ $renewalDate }}</p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Billing status</p>
                            <p class="therapist-details__kv-value">
                                <span class="admin-dashboard__badge admin-dashboard__badge--{{ $paymentVariant }}">{{ $paymentStatus }}</span>
                            </p>
                        </div>
                    </div>
                </article>

                <article class="therapist-details__section-card">
                    <h2 class="therapist-details__section-title">Storage</h2>

                    <div class="therapist-details__storage-top">
                        <div>
                            <p class="therapist-details__kv-label">Used storage</p>
                            <p class="therapist-details__storage-value">
                                {{ $storageUsed }} <span class="therapist-details__muted">/ {{ $storageLimit }}</span>
                            </p>
                        </div>

                        <div class="therapist-details__storage-meta">
                            <p class="therapist-details__kv-label">Utilization</p>
                            <p class="therapist-details__storage-percent">{{ $storagePercent }}%</p>
                        </div>
                    </div>

                    <div class="therapist-details__progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $storagePercent }}">
                        <div class="therapist-details__progress-bar" style="--therapist-details-progress: {{ $storagePercent }}%;"></div>
                    </div>

                    <p class="therapist-details__storage-hint">
                        Storage progress is calculated from uploaded assets and cached media.
                    </p>
                </article>

                <article class="therapist-details__section-card therapist-details__activity">
                    <h2 class="therapist-details__section-title">Recent activity</h2>
                    <ul class="therapist-details__activity-list" aria-label="Recent activity list">
                        <li class="therapist-details__activity-item">
                            <span class="therapist-details__activity-dot" aria-hidden="true"></span>
                            <div class="therapist-details__activity-main">
                                <p class="therapist-details__activity-text">Subscription payment succeeded</p>
                                <p class="therapist-details__activity-meta">Billing · {{ $paymentStatus }}</p>
                            </div>
                            <div class="therapist-details__activity-aside">
                                <p class="therapist-details__activity-time">Today</p>
                            </div>
                        </li>

                        <li class="therapist-details__activity-item">
                            <span class="therapist-details__activity-dot" aria-hidden="true"></span>
                            <div class="therapist-details__activity-main">
                                <p class="therapist-details__activity-text">New license document uploaded</p>
                                <p class="therapist-details__activity-meta">Verification · Credentialing</p>
                            </div>
                            <div class="therapist-details__activity-aside">
                                <p class="therapist-details__activity-time">Yesterday</p>
                            </div>
                        </li>

                        <li class="therapist-details__activity-item">
                            <span class="therapist-details__activity-dot" aria-hidden="true"></span>
                            <div class="therapist-details__activity-main">
                                <p class="therapist-details__activity-text">Patient workspace updated</p>
                                <p class="therapist-details__activity-meta">Records · Case notes</p>
                            </div>
                            <div class="therapist-details__activity-aside">
                                <p class="therapist-details__activity-time">2 days ago</p>
                            </div>
                        </li>

                        <li class="therapist-details__activity-item">
                            <span class="therapist-details__activity-dot" aria-hidden="true"></span>
                            <div class="therapist-details__activity-main">
                                <p class="therapist-details__activity-text">Storage usage reached threshold</p>
                                <p class="therapist-details__activity-meta">Quota · Monitoring</p>
                            </div>
                            <div class="therapist-details__activity-aside">
                                <p class="therapist-details__activity-time">Last week</p>
                            </div>
                        </li>
                    </ul>
                </article>
            </section>
        </div>
    </div>
</x-filament::page>

