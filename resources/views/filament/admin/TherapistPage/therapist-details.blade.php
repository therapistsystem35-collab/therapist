@php
    $subscriptionVariant = match ($subscriptionStatus) {
        'Active' => 'success',
        'Trial', 'None' => 'neutral',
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
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">
    <div
        x-data="{
            editModalOpen: false,
            editSubmitting: false,
            submitEditTherapist(formEl) {
                if (this.editSubmitting) return;
                if (!formEl || !formEl.reportValidity()) return;
                this.editSubmitting = true;
                $wire.updateTherapistData().finally(() => { this.editSubmitting = false; });
            },
            closeEditTherapistModal() {
                if (this.editSubmitting) return;
                this.editModalOpen = false;
                $wire.resetEditForm();
            },
            closeEditTherapistModalFromServer() {
                this.editModalOpen = false;
            },
        }"
        x-on:close-edit-therapist-modal.window="closeEditTherapistModalFromServer()"
        x-effect="document.body.style.overflow = editModalOpen ? 'hidden' : ''"
    >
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
                        <button
                            type="button"
                            class="therapist-details__btn therapist-details__btn--primary"
                            x-on:click="editModalOpen = true"
                        >
                            <span class="therapist-details__btn-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M12 20h9"/>
                                    <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>
                                </svg>
                            </span>
                            Edit therapist
                        </button>

                        <div class="therapist-details__account-toggle">
                            <span class="therapist-details__account-toggle-label">Account active</span>
                            <x-therapist-active-toggle
                                :is-active="$this->isActive"
                                wire:click="toggleTherapistActive"
                                wire-target="toggleTherapistActive"
                            />
                        </div>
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

    {{-- Edit Therapist Modal --}}
    @include('filament.admin.TherapistPage.EditTherapist')
    </div>
</x-filament::page>
