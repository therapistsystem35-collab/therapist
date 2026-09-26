{{-- Admin-only Pattern A broadcast modal. Open/close via Alpine.store(notifModals) for remorph safety. --}}
@php
    $audience = (string) ($broadcastData['audience'] ?? 'all_users');
    $isSpecific = $audience === 'specific_user';
    $isAllPatients = $audience === 'all_patients';
    $isTherapistsByPlan = $audience === 'therapists_by_plan';
    $previewCount = (int) $broadcastRecipientPreviewCount;
    $selectedPlanId = trim((string) ($broadcastData['plan_id'] ?? ''));
    $selectedPlanName = $isTherapistsByPlan && $selectedPlanId !== ''
        ? $this->broadcastSubscriptionPlans->firstWhere('id', (int) $selectedPlanId)?->name
        : null;
@endphp

<link rel="stylesheet" href="{{ asset('css/filament/form-modal.css') }}?v={{ @filemtime(public_path('css/filament/form-modal.css')) }}">

<x-form-modal
    title="Broadcast notification"
    subtitle="Send an in-app notification to the selected audience."
    alpine-show="$store.notifModals.broadcastModalOpen"
    wire-reset-method="resetBroadcastForm"
    alpine-close-method="($store.notifModals.broadcastConfirmOpen = false, $store.notifModals.broadcastModalOpen = false, $wire.resetBroadcastForm())"
    lock-when="$store.notifModals.broadcastSubmitting || $store.notifModals.broadcastConfirmOpen"
    dialog-id="admin-broadcast"
    overlay-class="notif-broadcast-overlay"
>
    <form
        id="admin-broadcast-form"
        wire:submit.prevent="prepareBroadcast"
        class="tm-form-body"
    >
        <fieldset class="tm-form-body" x-bind:disabled="$store.notifModals.broadcastSubmitting || $store.notifModals.broadcastConfirmOpen">
            <div class="tm-section">
                <p class="tm-section__title">Audience</p>

                <div class="notif-broadcast-audience" role="radiogroup" aria-label="Broadcast audience">
                    <label class="notif-broadcast-audience__option">
                        <input
                            type="radio"
                            wire:model.live="broadcastData.audience"
                            value="all_users"
                            name="broadcast_audience"
                        />
                        <span class="notif-broadcast-audience__text">All Users</span>
                    </label>
                    <label class="notif-broadcast-audience__option">
                        <input
                            type="radio"
                            wire:model.live="broadcastData.audience"
                            value="all_therapists"
                            name="broadcast_audience"
                        />
                        <span class="notif-broadcast-audience__text">All Therapists</span>
                    </label>
                    <label class="notif-broadcast-audience__option">
                        <input
                            type="radio"
                            wire:model.live="broadcastData.audience"
                            value="therapists_by_plan"
                            name="broadcast_audience"
                        />
                        <span class="notif-broadcast-audience__text">Therapists on plan</span>
                    </label>
                    <label class="notif-broadcast-audience__option">
                        <input
                            type="radio"
                            wire:model.live="broadcastData.audience"
                            value="all_patients"
                            name="broadcast_audience"
                        />
                        <span class="notif-broadcast-audience__text">All Patients</span>
                    </label>
                    <label class="notif-broadcast-audience__option">
                        <input
                            type="radio"
                            wire:model.live="broadcastData.audience"
                            value="specific_user"
                            name="broadcast_audience"
                        />
                        <span class="notif-broadcast-audience__text">Specific User</span>
                    </label>
                </div>
                @error('broadcastData.audience')
                    <span class="tm-error">{{ $message }}</span>
                @enderror

                @if ($isTherapistsByPlan)
                    <div class="notif-broadcast-plan-picker">
                        <label class="tm-label" for="broadcast-plan-id">Subscription plan</label>
                        <select
                            id="broadcast-plan-id"
                            class="tm-input notif-broadcast-plan-picker__select @error('broadcastData.plan_id') is-invalid @enderror"
                            wire:model.live="broadcastData.plan_id"
                        >
                            <option value="">Select a plan…</option>
                            @foreach ($this->broadcastSubscriptionPlans as $plan)
                                <option value="{{ (int) $plan->id }}">{{ $plan->name }}</option>
                            @endforeach
                        </select>
                        @error('broadcastData.plan_id')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        <p class="tm-hint notif-broadcast-plan-picker__hint">
                            Targets active therapists whose current subscription matches the selected plan.
                        </p>
                    </div>
                @endif

                @if ($isAllPatients)
                    <p class="tm-hint notif-broadcast-guardian-hint">
                        Guardians who also have a patient role may see this notification twice
                        (once as their own account, once via a linked ward). This is expected.
                    </p>
                @endif
            </div>

            @if ($isSpecific)
                <div class="tm-divider"></div>

                <div class="tm-section">
                    <p class="tm-section__title">Specific users</p>

                    @if (count($broadcastSelectedUsers) > 0)
                        <ul class="notif-broadcast-chips" aria-label="Selected users">
                            @foreach ($broadcastSelectedUsers as $selected)
                                <li
                                    class="notif-broadcast-chip"
                                    wire:key="broadcast-selected-{{ $selected['id'] }}"
                                >
                                    <span class="notif-broadcast-chip__label">
                                        {{ $selected['name'] }} · {{ $selected['role'] }}
                                    </span>
                                    <button
                                        type="button"
                                        class="notif-broadcast-chip__remove"
                                        wire:click="removeBroadcastUser({{ (int) $selected['id'] }})"
                                        aria-label="Remove {{ $selected['name'] }}"
                                    >
                                        <x-ui.icon name="x-mark" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <div class="tm-field tm-field--full">
                        <label for="admin-broadcast-user-search" class="tm-label">
                            Search by name or phone
                            @if (count($broadcastSelectedUsers) === 0)
                                <span class="tm-required">*</span>
                            @endif
                        </label>
                        <input
                            id="admin-broadcast-user-search"
                            type="text"
                            wire:model.live.debounce.300ms="broadcastData.user_search"
                            class="tm-input @error('broadcastSelectedUsers') is-invalid @enderror"
                            placeholder="Name, phone, or email"
                            autocomplete="off"
                        />
                        @error('broadcastSelectedUsers')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        @error('broadcastSelectedUsers.min')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    @if (count($broadcastUserSuggestions) > 0)
                        <ul class="notif-broadcast-suggestions" role="listbox">
                            @foreach ($broadcastUserSuggestions as $suggestion)
                                <li wire:key="broadcast-user-{{ $suggestion['id'] }}">
                                    <button
                                        type="button"
                                        class="notif-broadcast-suggestions__item"
                                        wire:click="selectBroadcastUser({{ (int) $suggestion['id'] }})"
                                        role="option"
                                    >
                                        <span class="notif-broadcast-suggestions__name">{{ $suggestion['name'] }}</span>
                                        <span class="notif-broadcast-suggestions__meta">
                                            {{ $suggestion['role'] }}
                                            @if (! empty($suggestion['phone']))
                                                · @phoneDisplay($suggestion['phone'] ?? null)
                                            @elseif (! empty($suggestion['email']))
                                                · {{ $suggestion['email'] }}
                                            @endif
                                        </span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @elseif (trim((string) ($broadcastData['user_search'] ?? '')) !== '')
                        <p class="tm-hint">No matching active users.</p>
                    @endif
                </div>
            @endif

            <div class="tm-divider"></div>

            <div class="tm-section">
                <p class="tm-section__title">Message</p>
                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="admin-broadcast-title" class="tm-label">
                            Title <span class="tm-required">*</span>
                        </label>
                        <input
                            id="admin-broadcast-title"
                            type="text"
                            wire:model="broadcastData.title"
                            maxlength="200"
                            class="tm-input @error('broadcastData.title') is-invalid @enderror"
                            placeholder="Notification title"
                        />
                        @error('broadcastData.title')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="admin-broadcast-message" class="tm-label">
                            Message <span class="tm-required">*</span>
                        </label>
                        <textarea
                            id="admin-broadcast-message"
                            wire:model="broadcastData.message"
                            rows="5"
                            maxlength="5000"
                            class="tm-input tm-textarea @error('broadcastData.message') is-invalid @enderror"
                            placeholder="Write the notification body…"
                        ></textarea>
                        @error('broadcastData.message')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </div>

            <div class="notif-broadcast-preview" aria-live="polite">
                <span class="notif-broadcast-preview__label">Recipients</span>
                <span class="notif-broadcast-preview__count">
                    @if ($isSpecific && count($broadcastSelectedUsers) === 0)
                        Select at least one user to preview
                    @elseif ($isTherapistsByPlan && $selectedPlanId === '')
                        Select a plan to preview
                    @elseif ($previewCount === 1)
                        1 recipient
                    @else
                        {{ $previewCount }} recipients
                    @endif
                </span>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-on:click="$store.notifModals.broadcastConfirmOpen = false; $store.notifModals.broadcastModalOpen = false; $wire.resetBroadcastForm();"
                x-bind:disabled="$store.notifModals.broadcastSubmitting || $store.notifModals.broadcastConfirmOpen"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="$store.notifModals.broadcastSubmitting || $store.notifModals.broadcastConfirmOpen"
            >
                @if ($isSpecific)
                    Send notification
                @else
                    Review &amp; send
                @endif
            </button>
        </div>
    </form>
</x-form-modal>

<x-confirm-modal
    title="Send broadcast?"
    subtitle="This cannot be undone. Recipients will see this in their in-app inbox."
    alpine-show="$store.notifModals.broadcastConfirmOpen"
    lock-when="$store.notifModals.broadcastSubmitting"
    dialog-id="admin-broadcast-confirm"
>
    <p class="tm-confirm-text">
        Send
        <strong class="tm-confirm-name">{{ trim((string) ($broadcastData['title'] ?? '')) !== '' ? $broadcastData['title'] : 'this notification' }}</strong>
        to
        @if ($isTherapistsByPlan && $selectedPlanName !== null)
            <strong class="tm-confirm-name">{{ $previewCount }}</strong>
            {{ $previewCount === 1 ? 'therapist' : 'therapists' }}
            on the <strong class="tm-confirm-name">{{ $selectedPlanName }}</strong> plan
        @else
            <strong class="tm-confirm-name">{{ $previewCount }}</strong>
            {{ $previewCount === 1 ? 'recipient' : 'recipients' }}
        @endif
        ?
    </p>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="$store.notifModals.broadcastSubmitting"
            x-on:click="$store.notifModals.broadcastConfirmOpen = false"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-bind:disabled="$store.notifModals.broadcastSubmitting"
            x-on:click="
                if ($store.notifModals.broadcastSubmitting) return;
                $store.notifModals.broadcastSubmitting = true;
                $wire.confirmBroadcastSend().finally(() => {
                    $store.notifModals.broadcastSubmitting = false;
                });
            "
        >
            <x-loading.busy-button
                alpine-busy="$store.notifModals.broadcastSubmitting"
                idle-label="Send broadcast"
                busy-label="Sending…"
            />
        </button>
    </x-slot>
</x-confirm-modal>
