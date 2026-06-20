@php
    $statusKey = strtolower((string) ($patient['status'] ?? ''));
    $statusVariant = match ($statusKey) {
        'active' => 'success',
        'disabled' => 'neutral',
        default => 'neutral',
    };
    $statusLabel = $patient['status'] ?? '—';

    // Cache-bust each CSS file on every save so the browser can't keep
    // an old version once we rewrite a stylesheet — that's what produced
    // the broken-layout flash on the Patients list page.
    $patientDetailCssVer = @filemtime(public_path('css/filament/Admin/Pages/patient-detail.css')) ?: time();
    $adminDashCssVer = @filemtime(public_path('css/filament/Admin/Pages/admin-dashboard.css')) ?: time();
    $formModalCssVer = @filemtime(public_path('css/filament/form-modal.css')) ?: time();
@endphp

<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}?v={{ $adminDashCssVer }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/patient-detail.css') }}?v={{ $patientDetailCssVer }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}?v={{ $formModalCssVer }}" rel="stylesheet">

    <div
        x-data="{
            disableModalOpen: @entangle('showDisableModal'),
            removeGuardianModalOpen: @entangle('showRemoveGuardianModal'),
            removeGuardianSubmitting: false,
            disableSubmitting: false,
            enableSubmitting: false,
            saveIdentitySubmitting: false,
            runWire(flag, callback) {
                return window.tlRunWire(this, flag, callback);
            },
            openDisableModal() { this.disableModalOpen = true; },
            closeDisableModal() {
                if (this.disableSubmitting) return;
                this.disableModalOpen = false;
            },
            confirmDisable() {
                if (this.disableSubmitting) return;
                this.disableSubmitting = true;
                $wire.disableAccount().finally(() => { this.disableSubmitting = false; });
            },
            triggerEnable() {
                if (this.enableSubmitting) return;
                this.enableSubmitting = true;
                $wire.enableAccount().finally(() => { this.enableSubmitting = false; });
            },
            closeRemoveGuardianModal() {
                if (this.removeGuardianSubmitting) return;
                this.removeGuardianModalOpen = false;
                $wire.cancelRemoveGuardianRelationship();
            },
            async confirmRemoveGuardian() {
                if (this.removeGuardianSubmitting) return;
                this.removeGuardianSubmitting = true;
                try {
                    await $wire.confirmRemoveGuardianRelationship();
                } finally {
                    this.removeGuardianSubmitting = false;
                }
            },
        }"
        x-on:close-disable-patient-modal.window="disableModalOpen = false; disableSubmitting = false;"
        x-effect="document.body.style.overflow = (disableModalOpen || removeGuardianModalOpen) ? 'hidden' : ''"
    >
        <div class="admin-page-shell">
            <div class="admin-page-shell__card patient-detail">

                {{-- ─── Back link ─────────────────────────────────────── --}}
                <a
                    href="{{ \App\Filament\Admin\Pages\Patients::getUrl(panel: 'admin') }}"
                    class="patient-detail__back"
                >
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="m15 18-6-6 6-6"/>
                    </svg>
                    Back to patients
                </a>

                <div class="patient-detail__layout detail-layout">
                    {{-- ─── LEFT COLUMN ─────────────────────────────────── --}}
                    <div class="patient-detail__left">

                        {{-- Header card --}}
                        <article class="patient-detail__card patient-detail__header-card">
                            <div class="patient-detail__header-row">
                                <span class="patient-detail__avatar" aria-hidden="true">
                                    {{ $patient['initials'] ?? '—' }}
                                </span>
                                <div class="patient-detail__header-meta">
                                    <div class="patient-detail__header-title-row">
                                        <h1 class="patient-detail__title">
                                            {{ $patient['name'] ?? '—' }}
                                        </h1>
                                        <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusVariant }}">
                                            {{ $statusLabel }}
                                        </span>
                                    </div>
                                    <p class="patient-detail__subtitle">
                                        {{ $patient['file_no'] ?? '—' }}
                                        @if (! empty($patient['discipline']))
                                            <span class="patient-detail__divider" aria-hidden="true">·</span>
                                            {{ $patient['discipline'] }}
                                        @endif
                                    </p>
                                </div>
                            </div>

                            <div class="patient-detail__header-actions">
                                @if (! empty($patient['is_active']))
                                    <button
                                        type="button"
                                        class="patient-detail__btn patient-detail__btn--danger"
                                        x-on:click="openDisableModal()"
                                        x-bind:disabled="disableSubmitting"
                                    >
                                        <span x-show="! disableSubmitting">Disable account</span>
                                        <span x-show="disableSubmitting" x-cloak>Disabling…</span>
                                    </button>
                                @else
                                    <button
                                        type="button"
                                        class="patient-detail__btn patient-detail__btn--secondary"
                                        x-on:click="triggerEnable()"
                                        x-bind:disabled="enableSubmitting"
                                    >
                                        <span x-show="! enableSubmitting">Enable account</span>
                                        <span x-show="enableSubmitting" x-cloak>Enabling…</span>
                                    </button>
                                @endif
                                @if ($contextPatient?->therapist !== null)
                                    <a
                                        href="{{ \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(['therapist_id' => encrypt((int) $contextPatient->therapist->id)]) }}"
                                        target="_blank"
                                        rel="noopener"
                                        class="patient-detail__btn patient-detail__btn--secondary"
                                    >
                                        View in therapist panel
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M14 3h7v7"/>
                                            <path d="M10 14 21 3"/>
                                            <path d="M21 14v7H3V3h7"/>
                                        </svg>
                                    </a>
                                @endif
                            </div>
                        </article>

                        <article class="patient-detail__card">
                            <header class="patient-detail__card-head patient-detail__card-head--split">
                                <div>
                                    <h2 class="patient-detail__card-title">Identity &amp; contact</h2>
                                    <p class="patient-detail__card-hint">Identity fields are editable. Clinical data belongs to the therapist record.</p>
                                </div>
                                @if (! $this->editingIdentity)
                                    <button type="button" class="patient-detail__edit-btn" wire:click="startEditIdentity">Edit</button>
                                @endif
                            </header>

                            @if ($this->editingIdentity)
                                <div class="patient-detail__edit-grid">
                                    <div class="patient-detail__edit-field">
                                        <label for="edit-first-name" class="patient-detail__kv-label">First name</label>
                                        <input id="edit-first-name" type="text" wire:model="editFirstName" class="patient-detail__input @error('editFirstName') is-invalid @enderror" />
                                        @error('editFirstName')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="patient-detail__edit-field">
                                        <label for="edit-last-name" class="patient-detail__kv-label">Last name</label>
                                        <input id="edit-last-name" type="text" wire:model="editLastName" class="patient-detail__input @error('editLastName') is-invalid @enderror" />
                                        @error('editLastName')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="patient-detail__edit-field patient-detail__edit-field--full">
                                        <label for="edit-middle-name" class="patient-detail__kv-label">Middle name</label>
                                        <input id="edit-middle-name" type="text" wire:model="editMiddleName" class="patient-detail__input @error('editMiddleName') is-invalid @enderror" />
                                        @error('editMiddleName')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="patient-detail__edit-field">
                                        <label for="edit-dob" class="patient-detail__kv-label">Date of birth</label>
                                        <input id="edit-dob" type="date" wire:model="editDob" class="patient-detail__input @error('editDob') is-invalid @enderror" />
                                        @error('editDob')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="patient-detail__edit-field">
                                        <label for="edit-gender" class="patient-detail__kv-label">Gender</label>
                                        <select id="edit-gender" wire:model="editGender" class="patient-detail__input @error('editGender') is-invalid @enderror">
                                            <option value="">— Select —</option>
                                            <option value="Male">Male</option>
                                            <option value="Female">Female</option>
                                        </select>
                                        @error('editGender')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="patient-detail__edit-field patient-detail__edit-field--full">
                                        <label for="edit-email" class="patient-detail__kv-label">Email</label>
                                        <input id="edit-email" type="email" wire:model="editEmail" class="patient-detail__input @error('editEmail') is-invalid @enderror" />
                                        @error('editEmail')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="patient-detail__edit-field patient-detail__edit-field--full">
                                        <label for="edit-phone" class="patient-detail__kv-label">Phone</label>
                                        <input id="edit-phone" type="tel" wire:model="editPhone" placeholder="+961..." class="patient-detail__input @error('editPhone') is-invalid @enderror" />
                                        @error('editPhone')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="patient-detail__edit-field patient-detail__edit-field--full">
                                        <label for="edit-nationality" class="patient-detail__kv-label">Nationality</label>
                                        <input id="edit-nationality" type="text" wire:model="editNationality" class="patient-detail__input @error('editNationality') is-invalid @enderror" />
                                        @error('editNationality')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                    </div>
                                </div>
                                <div class="patient-detail__edit-actions">
                                    <button type="button" class="patient-detail__btn patient-detail__btn--secondary" wire:click="cancelEditIdentity">Cancel</button>
                                    <button type="button"
                                            class="patient-detail__btn patient-detail__btn--primary"
                                            x-bind:disabled="saveIdentitySubmitting"
                                            x-on:click="runWire('saveIdentitySubmitting', () => $wire.saveIdentity())">
                                        <x-loading.busy-button alpine-busy="saveIdentitySubmitting" idle-label="Save" busy-label="Saving…" />
                                    </button>
                                </div>
                            @else
                                <dl class="patient-detail__kv-grid">
                                    <div class="patient-detail__kv">
                                        <dt class="patient-detail__kv-label">Full name</dt>
                                        <dd class="patient-detail__kv-value">
                                            @if ($user !== null)
                                                {{ trim(collect([$user->first_name, $user->middle_name, $user->last_name])->filter()->implode(' ')) ?: '—' }}
                                            @else
                                                —
                                            @endif
                                        </dd>
                                    </div>
                                    <div class="patient-detail__kv">
                                        <dt class="patient-detail__kv-label">Date of birth</dt>
                                        <dd class="patient-detail__kv-value">{{ $patient['date_of_birth'] ?? '—' }}</dd>
                                    </div>
                                    <div class="patient-detail__kv">
                                        <dt class="patient-detail__kv-label">Age</dt>
                                        <dd class="patient-detail__kv-value">
                                            @if ($patient['age'] !== null)
                                                {{ $patient['age'] }} years
                                            @else
                                                —
                                            @endif
                                        </dd>
                                    </div>
                                    <div class="patient-detail__kv">
                                        <dt class="patient-detail__kv-label">Gender</dt>
                                        <dd class="patient-detail__kv-value">{{ $patient['gender'] ?? '—' }}</dd>
                                    </div>
                                    <div class="patient-detail__kv">
                                        <dt class="patient-detail__kv-label">Phone</dt>
                                        <dd class="patient-detail__kv-value">{{ $patient['phone'] ?? '—' }}</dd>
                                    </div>
                                    <div class="patient-detail__kv">
                                        <dt class="patient-detail__kv-label">Email</dt>
                                        <dd class="patient-detail__kv-value">{{ $patient['email'] ?? '—' }}</dd>
                                    </div>
                                    <div class="patient-detail__kv">
                                        <dt class="patient-detail__kv-label">Nationality</dt>
                                        <dd class="patient-detail__kv-value">{{ $patient['nationality'] ?? '—' }}</dd>
                                    </div>
                                </dl>
                            @endif
                        </article>

                        <article class="patient-detail__card" id="assigned-therapists">
                            <header class="patient-detail__card-head">
                                <h2 class="patient-detail__card-title">Assigned therapists</h2>
                            </header>

                            @if ($user !== null && $user->patients->isNotEmpty())
                                @foreach ($user->patients as $patientRecord)
                                    @php
                                        $therapistProfile = $patientRecord->therapist;
                                        $therapistUser = $therapistProfile?->user;
                                        $therapistName = $therapistUser !== null
                                            ? trim(($therapistUser->first_name ?? '').' '.($therapistUser->last_name ?? ''))
                                            : '';
                                        $subscription = $therapistUser?->subscriptions?->first();
                                        $planName = $subscription?->plan?->name;
                                        $therapistInitial = $therapistName !== ''
                                            ? mb_strtoupper(mb_substr($therapistName, 0, 1))
                                            : '?';
                                    @endphp
                                    <div class="patient-detail__therapist">
                                        <span class="patient-detail__therapist-avatar" aria-hidden="true">{{ $therapistInitial }}</span>
                                        <div class="patient-detail__therapist-meta">
                                            <div class="patient-detail__therapist-row">
                                                <p class="patient-detail__therapist-name">
                                                    @if ($therapistName !== '')
                                                        Dr. {{ $therapistName }}
                                                    @else
                                                        —
                                                    @endif
                                                </p>
                                                @if ($therapistProfile !== null)
                                                    <a
                                                        href="{{ \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(['therapist_id' => encrypt((int) $therapistProfile->id)]) }}"
                                                        class="patient-detail__link"
                                                        target="_blank"
                                                        rel="noopener"
                                                    >
                                                        View therapist →
                                                    </a>
                                                @endif
                                            </div>
                                            <p class="patient-detail__therapist-sub">
                                                {{ $therapistProfile?->type?->value ?? '—' }}
                                                @if (! empty($planName))
                                                    <span class="patient-detail__divider" aria-hidden="true">·</span>
                                                    {{ $planName }}
                                                @endif
                                            </p>
                                            <p class="patient-detail__therapist-file">
                                                File no: {{ $patientRecord->file_no ?? '—' }}
                                            </p>
                                            <p class="patient-detail__therapist-file">
                                                First visit:
                                                {{ $patientRecord->first_visit_date !== null ? $patientRecord->first_visit_date->format('M d, Y') : '—' }}
                                            </p>
                                        </div>
                                    </div>
                                    @if (! $loop->last)
                                        <hr class="patient-detail__therapist-sep">
                                    @endif
                                @endforeach
                            @else
                                <div class="patient-detail__empty">
                                    <p class="patient-detail__empty-title">No therapist assigned yet.</p>
                                    <p class="patient-detail__empty-text">
                                        Once the patient is linked to a therapist, the assignment will appear here.
                                    </p>
                                </div>
                            @endif
                        </article>
                    </div>

                    {{-- ─── RIGHT COLUMN ────────────────────────────────── --}}
                    <div class="patient-detail__right">
                        <article class="patient-detail__card">
                            <header class="patient-detail__card-head">
                                <h2 class="patient-detail__card-title">Account</h2>
                            </header>

                            <dl class="patient-detail__kv-stack">
                                <div class="patient-detail__kv-row">
                                    <dt class="patient-detail__kv-label">Status</dt>
                                    <dd class="patient-detail__kv-value">
                                        @if (! empty($account['status']))
                                            <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusVariant }}">
                                                {{ $account['status'] }}
                                            </span>
                                        @else
                                            <span class="patient-detail__muted">—</span>
                                        @endif
                                    </dd>
                                </div>
                                <div class="patient-detail__kv-row">
                                    <dt class="patient-detail__kv-label">Account type</dt>
                                    <dd class="patient-detail__kv-value">{{ $account['account_type'] }}</dd>
                                </div>
                                <div class="patient-detail__kv-row">
                                    <dt class="patient-detail__kv-label">Portal access</dt>
                                    <dd class="patient-detail__kv-value">
                                        @if ($account['has_claimed_account'])
                                            <span class="admin-dashboard__badge admin-dashboard__badge--success">Active</span>
                                        @elseif ($account['portal_pending'] ?? false)
                                            <span class="admin-dashboard__badge admin-dashboard__badge--warning">Activation pending</span>
                                        @else
                                            <span class="admin-dashboard__badge admin-dashboard__badge--neutral">Not activated</span>
                                        @endif
                                    </dd>
                                </div>
                                <div class="patient-detail__kv-row">
                                    <dt class="patient-detail__kv-label">Created by</dt>
                                    <dd class="patient-detail__kv-value">{{ $account['created_by'] ?? '—' }}</dd>
                                </div>
                                <div class="patient-detail__kv-row">
                                    <dt class="patient-detail__kv-label">Created on</dt>
                                    <dd class="patient-detail__kv-value">{{ $account['created_on'] ?? '—' }}</dd>
                                </div>
                            </dl>

                            @include('filament.shared.patient-portal-activation-section', [
                                'wrapperClass' => 'patient-detail__portal-activation',
                            ])

                            <div class="patient-detail__account-actions">
                                @if (! empty($patient['is_active']))
                                    <button
                                        type="button"
                                        class="patient-detail__btn patient-detail__btn--danger patient-detail__btn--block"
                                        x-on:click="openDisableModal()"
                                        x-bind:disabled="disableSubmitting"
                                    >
                                        <span x-show="! disableSubmitting">Disable account</span>
                                        <span x-show="disableSubmitting" x-cloak>Disabling…</span>
                                    </button>
                                @else
                                    <button
                                        type="button"
                                        class="patient-detail__btn patient-detail__btn--secondary patient-detail__btn--block"
                                        x-on:click="triggerEnable()"
                                        x-bind:disabled="enableSubmitting"
                                    >
                                        <span x-show="! enableSubmitting">Enable account</span>
                                        <span x-show="enableSubmitting" x-cloak>Enabling…</span>
                                    </button>
                                @endif
                            </div>
                        </article>

                        @if (($guardianLinks ?? collect())->isNotEmpty())
                            <article class="patient-detail__card mt-5">
                                <header class="patient-detail__card-head">
                                    <h2 class="patient-detail__card-title">Guardians</h2>
                                </header>

                                <ul class="patient-detail__guardian-list">
                                    @foreach ($guardianLinks as $guardianLink)
                                        @php
                                            $guardianUser = $guardianLink->guardianUser;
                                            $guardianName = trim(collect([$guardianUser?->first_name, $guardianUser?->last_name])->filter()->implode(' '));
                                        @endphp
                                        <li class="patient-detail__guardian-item" wire:key="guardian-link-{{ $guardianLink->id }}">
                                            <div>
                                                <p class="patient-detail__guardian-name">{{ $guardianName !== '' ? $guardianName : 'Guardian' }}</p>
                                                <p class="patient-detail__guardian-meta">
                                                    {{ ucfirst($guardianLink->relationship) }}
                                                    @if ($guardianUser?->phone)
                                                        · {{ $guardianUser->phone }}
                                                    @endif
                                                </p>
                                            </div>
                                            <button
                                                type="button"
                                                class="patient-detail__btn patient-detail__btn--danger patient-detail__btn--sm"
                                                x-on:click="removeGuardianModalOpen = true; $wire.openRemoveGuardianModal({{ $guardianLink->id }})"
                                            >
                                                Remove
                                            </button>
                                        </li>
                                    @endforeach
                                </ul>
                            </article>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- ─── Disable account confirmation modal ──────────────────── --}}
        {{-- Always-in-DOM. Alpine drives `.is-open` and `.tm-overlay`
             CSS handles display:none / display:flex (no x-show needed —
             mirrors components/confirm-modal.blade.php). Teleport keeps
             it centered above Filament's chrome. wire:confirm is forbidden
             — see theralink-form-modal-pattern. --}}
        <template x-teleport="body">
            <div
                class="tm-overlay"
                role="dialog"
                aria-modal="true"
                aria-labelledby="disable-patient-modal-title"
                x-bind:class="{ 'is-open': disableModalOpen }"
                x-on:click.self="closeDisableModal()"
                x-on:keydown.escape.window="disableModalOpen && closeDisableModal()"
                x-cloak
            >
                <div class="tm-modal tm-modal--confirm" x-on:click.stop>
                    <div class="tm-modal__header">
                        <div>
                            <h2 id="disable-patient-modal-title" class="tm-modal__title">
                                Disable account
                            </h2>
                            <p class="tm-modal__subtitle">
                                This change can be reverted by an admin.
                            </p>
                        </div>
                        <button
                            type="button"
                            class="tm-modal__close"
                            x-on:click="closeDisableModal()"
                            x-bind:disabled="disableSubmitting"
                            aria-label="Close"
                        >
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M18 6 6 18M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>

                    <div class="tm-confirm-body">
                        <p class="tm-confirm-text">
                            Disabling this account will prevent
                            <strong class="tm-confirm-name">{{ $patient['name'] ?? 'this patient' }}</strong>
                            from accessing the patient portal (Phase 2).
                        </p>
                        <p class="tm-confirm-hint">
                            The therapist&rsquo;s records and sessions are not affected.
                        </p>
                    </div>

                    <div class="tm-footer tm-footer--confirm">
                        <button
                            type="button"
                            class="tm-btn tm-btn--cancel"
                            x-bind:disabled="disableSubmitting"
                            x-on:click="closeDisableModal()"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            class="tm-btn tm-btn--danger"
                            x-bind:disabled="disableSubmitting"
                            x-on:click="confirmDisable()"
                        >
                            <span x-show="! disableSubmitting">Disable account</span>
                            <span x-show="disableSubmitting" x-cloak>Disabling…</span>
                        </button>
                    </div>
                </div>
            </div>
        </template>

        <template x-teleport="body">
            <div
                class="tm-overlay"
                role="dialog"
                aria-modal="true"
                aria-labelledby="remove-guardian-modal-title"
                x-bind:class="{ 'is-open': removeGuardianModalOpen }"
                x-on:click.self="closeRemoveGuardianModal()"
                x-on:keydown.escape.window="removeGuardianModalOpen && closeRemoveGuardianModal()"
                x-cloak
            >
                <div class="tm-modal tm-modal--confirm" wire:click.stop x-on:click.stop>
                    <div class="tm-modal__header">
                        <div>
                            <h2 id="remove-guardian-modal-title" class="tm-modal__title">Remove guardian?</h2>
                            <p class="tm-modal__subtitle">This guardian will lose portal access to this patient. Clinical records are not affected.</p>
                        </div>
                        <button
                            type="button"
                            class="tm-modal__close"
                            x-bind:disabled="removeGuardianSubmitting"
                            x-on:click="closeRemoveGuardianModal()"
                            aria-label="Close"
                        >
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M18 6 6 18M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>

                    <div class="tm-footer tm-footer--confirm">
                        <button
                            type="button"
                            class="tm-btn tm-btn--cancel"
                            x-bind:disabled="removeGuardianSubmitting"
                            x-on:click="closeRemoveGuardianModal()"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            class="tm-btn tm-btn--danger"
                            x-bind:disabled="removeGuardianSubmitting"
                            x-on:click="confirmRemoveGuardian()"
                        >
                            <span x-show="! removeGuardianSubmitting">Remove guardian</span>
                            <span x-show="removeGuardianSubmitting" x-cloak>Removing…</span>
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </div>
</x-filament::page>
