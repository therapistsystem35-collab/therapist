<x-form-modal
    title="Assign subscription plan"
    subtitle="Choose a plan, duration, and optional discount for this therapist."
    alpine-show="planSubscriptionModalOpen"
    wire-reset-method="resetPlanSubscriptionForm"
    alpine-close-method="closePlanSubscriptionModal"
    lock-when="planSubscriptionSubmitting"
    dialog-id="td-ps"
>
    <form
        id="td-ps-form"
        x-data="therapistPlanSubscriptionFormValidator(@js($plansPayload), @js($this->getId()))"
        x-on:close-plan-subscription-modal.window="clearErrors(); resetSubscription()"
        x-on:reset-plan-subscription-client-errors.window="clearErrors(); resetSubscription()"
    >
        <fieldset class="tm-form-body" x-bind:disabled="submitting">
            <div class="tm-section">
                <p class="tm-section__title">Plan &amp; billing</p>
                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="td-ps-plan" class="tm-label">
                            Plan <span class="tm-required">*</span>
                        </label>
                        <select
                            id="td-ps-plan"
                            name="plan_id"
                            required
                            x-model="selectedPlanId"
                            x-on:change="onFieldInput('plan_id', $event); onFieldBlur('plan_id', $event); onPlanChange($event.target.value)"
                            class="tm-input @error('planSubscriptionData.plan_id') is-invalid @enderror"
                            x-bind:class="{ 'is-invalid': fieldInvalid('plan_id') }"
                        >
                            <option value="" disabled>Select plan…</option>
                            @foreach ($this->selectableSubscriptionPlans as $plan)
                                <option value="{{ $plan->id }}">
                                    {{ ucfirst($plan->name) }} — ${{ number_format((float) $plan->price, 0) }} / mo
                                </option>
                            @endforeach
                        </select>
                        @error('planSubscriptionData.plan_id')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        <x-form-field-error field="plan_id" wire-key="planSubscriptionData.plan_id" />
                    </div>

                    <div class="tm-field">
                        <label for="td-ps-duration" class="tm-label">
                            Duration <span class="tm-required">*</span>
                        </label>
                        <select
                            id="td-ps-duration"
                            name="duration_months"
                            required
                            x-model="durationValue"
                            x-bind:disabled="!selectedPlanId"
                            x-on:change="onFieldInput('duration_months', $event); onFieldBlur('duration_months', $event)"
                            class="tm-input @error('planSubscriptionData.duration_months') is-invalid @enderror"
                            x-bind:class="{ 'is-invalid': fieldInvalid('duration_months') }"
                        >
                            <option value="" disabled x-text="selectedPlanId ? 'Select duration…' : 'Choose a plan first…'"></option>
                            <template x-for="m in availableDurations" :key="m">
                                <option :value="m" x-text="durationLabel(m)"></option>
                            </template>
                        </select>
                        @error('planSubscriptionData.duration_months')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        <x-form-field-error field="duration_months" wire-key="planSubscriptionData.duration_months" />
                    </div>

                    <div class="tm-field tm-field--full" x-show="selectedPlanId && planDiscount" x-cloak>
                        <label class="tm-label">Discount</label>
                        <div class="at-discount">
                            <div class="at-discount__info">
                                <div class="at-discount__desc-row">
                                    <span class="at-discount__desc" x-text="planDiscount?.desc"></span>
                                    <span
                                        class="at-discount__durations"
                                        x-show="planDiscount?.durations_label"
                                        x-cloak
                                    >
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                            <rect x="3" y="4.5" width="18" height="16" rx="2.5"/>
                                            <path d="M3 9.5h18M8 2.5v4M16 2.5v4"/>
                                        </svg>
                                        <span x-text="'Applies to ' + planDiscount?.durations_label"></span>
                                    </span>
                                </div>
                                <span class="at-discount__hint">Toggle to include this discount in the subscription price.</span>
                            </div>
                            <label class="at-switch">
                                <input type="checkbox" class="at-switch__input" x-model="includeDiscount" x-bind:disabled="!selectedPlanId">
                                <span class="at-switch__track" aria-hidden="true"><span class="at-switch__thumb"></span></span>
                                <span class="at-switch__label" x-text="includeDiscount ? 'Included' : 'Not included'"></span>
                            </label>
                        </div>
                        <p class="at-estimate" x-show="estimatedTotal() !== null" x-cloak>
                            Estimated total: <strong x-text="'$' + formatMoney(estimatedTotal())"></strong>
                        </p>
                    </div>

                    <div class="tm-field tm-field--full" x-show="selectedPlanId && durationValue" x-cloak>
                        <p class="tm-hint">
                            Subscription access will extend by
                            <strong x-text="durationLabel(parseInt(durationValue, 10) || 0)"></strong>
                            (30 days per month) from the current end date.
                        </p>
                    </div>
                </div>
            </div>
        </fieldset>

        <input type="hidden" name="include_discount" x-bind:value="(selectedPlanId && planDiscount && includeDiscount) ? '1' : '0'">
        <input type="hidden" name="discount_id" x-bind:value="(selectedPlanId && planDiscount && includeDiscount) ? planDiscount.id : ''">

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="submitting"
                x-on:click="if (!submitting) { clearErrors(); resetSubscription(); $dispatch('close-plan-subscription-modal') }"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                x-on:click="submitCreate()"
                x-bind:disabled="submitDisabled()"
            >
                <x-loading.busy-button
                    alpine-busy="submitting"
                    idle-label="Assign subscription"
                    busy-label="Assigning…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
