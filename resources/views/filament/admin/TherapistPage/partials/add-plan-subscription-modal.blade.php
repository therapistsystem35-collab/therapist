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
                            <template x-for="opt in availableDurations" :key="opt.value">
                                <option :value="opt.value" x-text="opt.label"></option>
                            </template>
                        </select>
                        @error('planSubscriptionData.duration_months')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        <x-form-field-error field="duration_months" wire-key="planSubscriptionData.duration_months" />
                    </div>

                    <div class="tm-field tm-field--full" x-show="isCustomDuration(durationValue)" x-cloak>
                        <div class="at-custom-terms">
                            <div class="at-custom-terms__field">
                                <label for="td-ps-custom-months" class="tm-label">
                                    Custom duration <span class="tm-required">*</span>
                                </label>
                                <select
                                    id="td-ps-custom-months"
                                    class="tm-input"
                                    x-model="customMonths"
                                >
                                    <template x-for="month in customMonthOptions()" :key="month">
                                        <option :value="String(month)" x-text="month === 1 ? '1 month' : month + ' months'"></option>
                                    </template>
                                </select>
                                <p class="tm-hint">Any length from 1 to 12 months, regardless of the plan's billing periods.</p>
                            </div>

                            <div class="at-custom-terms__field">
                                <label for="td-ps-custom-percent" class="tm-label">Custom discount</label>
                                <div class="at-custom-terms__percent">
                                    <input
                                        id="td-ps-custom-percent"
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="1"
                                        class="tm-input"
                                        x-model="customPercent"
                                    />
                                    <span class="at-custom-terms__suffix">%</span>
                                </div>
                                <p class="tm-hint">Applies to this therapist only. Leave at 0 for no discount.</p>
                            </div>
                        </div>
                        <p class="at-estimate" x-show="estimatedTotal() !== null" x-cloak>
                            Estimated total: <strong x-text="'$' + formatMoney(estimatedTotal())"></strong>
                        </p>
                    </div>

                    <div class="tm-field tm-field--full" x-show="catalogDiscountAvailable()" x-cloak>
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

                    <div class="tm-field tm-field--full" x-show="selectedPlanId && durationValue && isDaysDuration(durationValue)" x-cloak>
                        <p class="at-estimate">
                            Estimated total: <strong x-text="'$' + formatMoney(estimatedTotal())"></strong>
                        </p>
                    </div>

                    <div class="tm-field tm-field--full" x-show="selectedPlanId && durationValue" x-cloak>
                        <p class="tm-hint">
                            Subscription access will last
                            <strong x-text="durationLabel(durationValue)"></strong>
                            <span x-text="durationHintSuffix()"></span>
                            from now.
                        </p>
                    </div>
                </div>
            </div>

            <div class="tm-section">
                <p class="tm-section__title">Extra days</p>
                <p class="tm-hint tm-hint--section">
                    Optionally extend access further after the plan duration is applied.
                </p>
                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="td-ps-extra-days" class="tm-label">
                            Extra days
                            <span class="tm-hint">Optional · 1–1000</span>
                        </label>
                        <input
                            id="td-ps-extra-days"
                            name="extra_days"
                            type="number"
                            min="1"
                            max="1000"
                            step="1"
                            x-model="extraDays"
                            x-on:input="onFieldInput('extra_days', $event)"
                            x-on:blur="onFieldBlur('extra_days', $event)"
                            placeholder="e.g. 30"
                            class="tm-input @error('planSubscriptionData.extra_days') is-invalid @enderror"
                            x-bind:class="{ 'is-invalid': fieldInvalid('extra_days') }"
                        />
                        @error('planSubscriptionData.extra_days')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        <x-form-field-error field="extra_days" wire-key="planSubscriptionData.extra_days" />
                        <p class="tm-hint">Adds days on top of the plan duration. Leave blank to skip.</p>
                    </div>

                    <div class="tm-field tm-field--full" x-data="{ notesCount: 0 }">
                        <label for="td-ps-extra-days-notes" class="tm-label">
                            Notes
                            <span class="tm-hint">Optional · up to 500 characters</span>
                        </label>
                        <textarea
                            id="td-ps-extra-days-notes"
                            name="extra_days_notes"
                            rows="3"
                            maxlength="500"
                            x-model="extraDaysNotes"
                            x-init="notesCount = $el.value.length"
                            x-on:input="notesCount = $event.target.value.length; onFieldInput('extra_days_notes', $event)"
                            x-on:blur="onFieldBlur('extra_days_notes', $event)"
                            placeholder="Optional reason or internal note"
                            class="tm-input @error('planSubscriptionData.extra_days_notes') is-invalid @enderror"
                            x-bind:class="{ 'is-invalid': fieldInvalid('extra_days_notes') }"
                        ></textarea>
                        @error('planSubscriptionData.extra_days_notes')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        <x-form-field-error field="extra_days_notes" wire-key="planSubscriptionData.extra_days_notes" />
                        <p class="tm-hint"><span x-text="notesCount">0</span> / 500 characters</p>
                    </div>
                </div>
            </div>
        </fieldset>

        <input type="hidden" name="include_discount" x-bind:value="(catalogDiscountAvailable() && includeDiscount) ? '1' : '0'">
        <input type="hidden" name="discount_id" x-bind:value="(catalogDiscountAvailable() && includeDiscount) ? planDiscount.id : ''">
        <input type="hidden" name="custom_discount_percent" x-bind:value="isCustomDuration(durationValue) ? String(customPercent ?? 0) : ''">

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
