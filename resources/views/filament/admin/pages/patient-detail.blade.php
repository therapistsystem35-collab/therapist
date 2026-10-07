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
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/patient-detail.css') }}?v={{ $patientDetailCssVer }}" rel="stylesheet">
    @endpush

    <div
        class="patient-detail"
        x-data="{
            removeGuardianModalOpen: @entangle('showRemoveGuardianModal'),
            editGuardianModalOpen: @entangle('showEditGuardianModal'),
            removeGuardianSubmitting: false,
            saveIdentitySubmitting: false,
            runWire(flag, callback) {
                return window.tlRunWire(this, flag, callback);
            },
            closeRemoveGuardianModal() {
                if (this.removeGuardianSubmitting) return;
                this.removeGuardianModalOpen = false;
                $wire.cancelRemoveGuardianRelationship();
            },
            closeEditGuardianModal() {
                this.editGuardianModalOpen = false;
                $wire.cancelEditGuardianContact();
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
        x-effect="document.body.style.overflow = (removeGuardianModalOpen || editGuardianModalOpen) ? 'hidden' : ''"
    >
        <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

        @php
            $patientHeaderSubtitle = (string) ($patient['file_no'] ?? '—');
            if (! empty($patient['discipline'])) {
                $patientHeaderSubtitle .= ' · ' . $patient['discipline'];
            }
        @endphp
        <x-ui.admin-page-header
            :title="$patient['name'] ?? '—'"
            :subtitle="$patientHeaderSubtitle"
        >
            <x-slot:leading>
                <span class="patient-detail__avatar" aria-hidden="true">
                    {{ $patient['initials'] ?? '—' }}
                </span>
            </x-slot:leading>

            <x-slot:meta>
                <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusVariant }}">
                    {{ $statusLabel }}
                </span>
            </x-slot:meta>

            <x-slot:actions>
                <div class="patient-detail__header-actions">
                    <div class="patient-detail__account-toggle">
                        <span class="patient-detail__account-toggle-label">Account active</span>
                        <x-therapist-active-toggle
                            :is-active="$this->isAccountActive"
                            wire:click="togglePatientActive"
                            wire-target="togglePatientActive"
                            activate-label="Activate patient account"
                            deactivate-label="Deactivate patient account"
                        />
                    </div>
                    @if ($contextPatient?->therapist?->therapistProfile !== null)
                        <a
                            href="{{ \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(['therapist_id' => encrypt((int) $contextPatient->therapist->therapistProfile->id)]) }}"
                            target="_blank"
                            rel="noopener"
                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit"
                        >
                            <span class="pcd-btn__label">View in therapist panel</span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="pcd-icon pcd-icon--sm" aria-hidden="true">
                                <path d="M14 3h7v7"/>
                                <path d="M10 14 21 3"/>
                                <path d="M21 14v7H3V3h7"/>
                            </svg>
                        </a>
                    @endif
                </div>
            </x-slot:actions>
        </x-ui.admin-page-header>

                <div class="patient-detail__layout detail-layout">
                    {{-- ─── LEFT COLUMN ─────────────────────────────────── --}}
                    <div class="patient-detail__left">

                        <article class="patient-detail__card">
                            <header class="patient-detail__card-head patient-detail__card-head--split">
                                <div>
                                    <h2 class="patient-detail__card-title">Identity &amp; contact</h2>
                                    <p class="patient-detail__card-hint">Admins can update all portal identity fields. Clinical data belongs to the therapist record.</p>
                                </div>
                                @if (! $this->editingIdentity)
                                    <button type="button" class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact" wire:click="startEditIdentity">
                                        <span class="pcd-btn__label">Edit</span>
                                    </button>
                                @endif
                            </header>

                            @if ($this->editingIdentity)
                                <div class="patient-detail__edit-grid">
                                    <div class="patient-detail__edit-field">
                                        <label for="edit-first-name" class="patient-detail__kv-label">First name</label>
                                        <input id="edit-first-name" type="text" wire:model="editFirstName" class="patient-detail__input @error('editFirstName') is-invalid @enderror" x-name-capitalize />
                                        @error('editFirstName')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="patient-detail__edit-field">
                                        <label for="edit-last-name" class="patient-detail__kv-label">Last name</label>
                                        <input id="edit-last-name" type="text" wire:model="editLastName" class="patient-detail__input @error('editLastName') is-invalid @enderror" x-name-capitalize />
                                        @error('editLastName')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="patient-detail__edit-field patient-detail__edit-field--full">
                                        <label for="edit-middle-name" class="patient-detail__kv-label">Middle name</label>
                                        <input id="edit-middle-name" type="text" wire:model="editMiddleName" class="patient-detail__input @error('editMiddleName') is-invalid @enderror" x-name-capitalize />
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
                                            <option value="male">Male</option>
                                            <option value="female">Female</option>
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
                                        <x-phone-country-input id="edit-phone" model="editPhone" :value="$editPhone" class="patient-detail__input @error('editPhone') is-invalid @enderror" />
                                        @error('editPhone')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="patient-detail__edit-field patient-detail__edit-field--full">
                                        <label for="edit-nationality" class="patient-detail__kv-label">Nationality</label>
                                        <x-nationality-select
                                            id="edit-nationality"
                                            model="editNationality"
                                            :value="$editNationality"
                                            button-class="patient-detail__input"
                                        />
                                        @error('editNationality')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="patient-detail__edit-field">
                                        <label for="edit-blood-type" class="patient-detail__kv-label">Blood type</label>
                                        <select id="edit-blood-type" wire:model="editBloodType" class="patient-detail__input @error('editBloodType') is-invalid @enderror">
                                            <option value="">— Select —</option>
                                            @foreach (\App\Domains\Patients\Enums\BloodType::cases() as $bloodTypeOption)
                                                <option value="{{ $bloodTypeOption->value }}">{{ $bloodTypeOption->value }}</option>
                                            @endforeach
                                        </select>
                                        @error('editBloodType')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="patient-detail__edit-field patient-detail__edit-field--full">
                                        <label for="edit-address" class="patient-detail__kv-label">Address</label>
                                        <textarea
                                            id="edit-address"
                                            wire:model="editAddress"
                                            rows="3"
                                            placeholder="Town · District · Street · Building · Floor"
                                            class="patient-detail__input @error('editAddress') is-invalid @enderror"
                                        ></textarea>
                                        @error('editAddress')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                    </div>

                                    <div class="patient-detail__edit-field patient-detail__edit-field--full patient-detail__password-section">
                                        <div class="patient-detail__password-section-head">
                                            <p class="patient-detail__kv-label">Password</p>
                                            @if (filled($user?->password))
                                                <span class="patient-detail__password-status patient-detail__password-status--set">Set · hidden</span>
                                            @else
                                                <span class="patient-detail__password-status patient-detail__password-status--none">Not set</span>
                                            @endif
                                        </div>

                                        <div class="patient-detail__password-fields">
                                            <div class="patient-detail__edit-field">
                                                <label for="edit-password" class="patient-detail__kv-label">New password</label>
                                                <input
                                                    id="edit-password"
                                                    type="password"
                                                    wire:model="editPassword"
                                                    autocomplete="new-password"
                                                    placeholder="{{ filled($user?->password) ? 'Leave blank to keep current' : 'Set a password' }}"
                                                    class="patient-detail__input @error('editPassword') is-invalid @enderror"
                                                />
                                                @error('editPassword')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                            </div>
                                            <div class="patient-detail__edit-field">
                                                <label for="edit-password-confirmation" class="patient-detail__kv-label">Confirm password</label>
                                                <input
                                                    id="edit-password-confirmation"
                                                    type="password"
                                                    wire:model="editPasswordConfirmation"
                                                    autocomplete="new-password"
                                                    placeholder="Repeat new password"
                                                    class="patient-detail__input @error('editPasswordConfirmation') is-invalid @enderror"
                                                />
                                                @error('editPasswordConfirmation')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                                            </div>
                                        </div>

                                        <p class="patient-detail__field-note patient-detail__password-note">
                                            Leave blank to keep the current password. The new password is not sent automatically — share it with the patient directly.
                                        </p>
                                    </div>
                                </div>
                                <div class="patient-detail__edit-actions">
                                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--section-edit" wire:click="cancelEditIdentity">
                                        <span class="pcd-btn__label">Cancel</span>
                                    </button>
                                    <button type="button"
                                            class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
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
                                        <dt class="patient-detail__kv-label">Middle name</dt>
                                        <dd class="patient-detail__kv-value">{{ $user?->middle_name ?? '—' }}</dd>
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
                                        <dd class="patient-detail__kv-value">@phoneDisplay($patient['phone'] ?? null, '—')</dd>
                                    </div>
                                    <div class="patient-detail__kv">
                                        <dt class="patient-detail__kv-label">Email</dt>
                                        <dd class="patient-detail__kv-value">{{ $patient['email'] ?? '—' }}</dd>
                                    </div>
                                    <div class="patient-detail__kv">
                                        <dt class="patient-detail__kv-label">Nationality</dt>
                                        <dd class="patient-detail__kv-value">{{ \App\Domains\Patients\Enums\NationalityPreset::displayFor($user?->nationality) ?? '—' }}</dd>
                                    </div>
                                    <div class="patient-detail__kv">
                                        <dt class="patient-detail__kv-label">Blood type</dt>
                                        <dd class="patient-detail__kv-value">{{ $user?->blood_type ?? '—' }}</dd>
                                    </div>
                                    <div class="patient-detail__kv">
                                        <dt class="patient-detail__kv-label">Password</dt>
                                        <dd class="patient-detail__kv-value">
                                            <x-admin-masked-password-field :has-password="(bool) (filled($user?->password))" />
                                        </dd>
                                    </div>
                                    <div class="patient-detail__kv patient-detail__kv--full">
                                        <dt class="patient-detail__kv-label">Address</dt>
                                        <dd class="patient-detail__kv-value">{{ $user?->address ?? '—' }}</dd>
                                    </div>
                                </dl>
                            @endif
                        </article>

                        @if (($guardianLinks ?? collect())->isNotEmpty())
                            <article class="patient-detail__card patient-detail__card--guardian">
                                @include('filament.shared.patient-guardian-details-section', [
                                    'guardianLinks' => $guardianLinks,
                                    'wrapperClass' => 'patient-detail__guardian-details',
                                    'allowRemove' => true,
                                    'allowEdit' => true,
                                    'patientPhone' => trim((string) ($patient['phone'] ?? '')),
                                ])
                            </article>
                        @endif

                        <article class="patient-detail__card" id="assigned-therapists">
                            <header class="patient-detail__card-head">
                                <h2 class="patient-detail__card-title">Assigned therapists</h2>
                            </header>

                            @if ($user !== null && $user->patients->isNotEmpty())
                                @foreach ($user->patients as $patientRecord)
                                    @php
                                        $therapistUser = $patientRecord->therapist;
                                        $therapistProfile = $therapistUser?->therapistProfile;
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
                                <x-ui.empty-state
                                    title="No therapist assigned yet."
                                    description="Once the patient is linked to a therapist, the assignment will appear here."
                                    icon="user"
                                    size="compact"
                                />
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
                                        @elseif ($account['awaiting_first_login'] ?? false)
                                            <span class="admin-dashboard__badge admin-dashboard__badge--warning">Awaiting first login</span>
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
                                <div class="patient-detail__kv-row">
                                    <dt class="patient-detail__kv-label">Last login</dt>
                                    <dd class="patient-detail__kv-value">{{ $account['last_login_at'] ?? '—' }}</dd>
                                </div>
                            </dl>

                            @include('filament.shared.patient-portal-activation-section', [
                                'wrapperClass' => 'patient-detail__portal-activation',
                            ])
                        </article>
                    </div>
                </div>

        <x-confirm-modal
            title="Remove guardian?"
            subtitle="This guardian will lose portal access to this patient. Clinical records are not affected."
            alpine-show="removeGuardianModalOpen"
            alpine-close-method="closeRemoveGuardianModal()"
            lock-when="removeGuardianSubmitting"
            dialog-id="remove-guardian-modal"
            variant="alert"
        >
            <x-slot name="footer">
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
                    <x-loading.busy-button
                        alpine-busy="removeGuardianSubmitting"
                        idle-label="Remove guardian"
                        busy-label="Removing…"
                    />
                </button>
            </x-slot>
        </x-confirm-modal>
        <x-confirm-modal
            title="Edit guardian contact"
            subtitle="Update the guardian contact used for portal access and WhatsApp messages."
            alpine-show="editGuardianModalOpen"
            alpine-close-method="closeEditGuardianModal()"
            dialog-id="edit-guardian-modal"
        >
            <div class="patient-detail__edit-grid">
                <div class="patient-detail__edit-field">
                    <label for="edit-guardian-first-name" class="patient-detail__kv-label">First name</label>
                    <input id="edit-guardian-first-name" type="text" wire:model="editGuardianFirstName" class="patient-detail__input @error('editGuardianFirstName') is-invalid @enderror" x-name-capitalize />
                    @error('editGuardianFirstName')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                </div>
                <div class="patient-detail__edit-field">
                    <label for="edit-guardian-last-name" class="patient-detail__kv-label">Last name</label>
                    <input id="edit-guardian-last-name" type="text" wire:model="editGuardianLastName" class="patient-detail__input @error('editGuardianLastName') is-invalid @enderror" x-name-capitalize />
                    @error('editGuardianLastName')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                </div>
                <div class="patient-detail__edit-field patient-detail__edit-field--full">
                    <label for="edit-guardian-phone" class="patient-detail__kv-label">Phone</label>
                    <div wire:key="edit-guardian-phone-{{ $editingGuardianPatientId ?? 'none' }}-{{ md5($editGuardianPhone) }}">
                        <x-phone-country-input id="edit-guardian-phone" model="editGuardianPhone" :value="$editGuardianPhone" class="patient-detail__input @error('editGuardianPhone') is-invalid @enderror" />
                    </div>
                    @error('editGuardianPhone')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                </div>
                <div class="patient-detail__edit-field patient-detail__edit-field--full">
                    <label for="edit-guardian-relationship" class="patient-detail__kv-label">Relationship</label>
                    <input id="edit-guardian-relationship" type="text" wire:model="editGuardianRelationship" class="patient-detail__input @error('editGuardianRelationship') is-invalid @enderror" />
                    @error('editGuardianRelationship')<span class="patient-detail__field-error">{{ $message }}</span>@enderror
                </div>
            </div>
            @if ($this->editingGuardianActivePatientCount > 1)
                <p class="patient-detail__field-note">This guardian is linked to {{ $this->editingGuardianActivePatientCount }} active patients. Contact changes apply to all of them.</p>
            @endif
            @if ($this->editingGuardianHasClaimedAccount)
                <p class="patient-detail__field-note">This guardian has activated their account. Changing this phone also changes their login phone.</p>
            @endif
            <x-slot name="footer">
                <button type="button" class="tm-btn tm-btn--cancel" x-on:click="closeEditGuardianModal()">Cancel</button>
                <button type="button" class="tm-btn tm-btn--primary" wire:click="saveGuardianContact" wire:loading.attr="disabled" wire:target="saveGuardianContact">
                    <x-loading.busy-button wire-target="saveGuardianContact" idle-label="Save" busy-label="Saving…" />
                </button>
            </x-slot>
        </x-confirm-modal>
    </div>

</x-filament::page>
