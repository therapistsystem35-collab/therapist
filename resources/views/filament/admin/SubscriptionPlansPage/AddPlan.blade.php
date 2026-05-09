<link href="{{ asset('css/filament/Admin/Pages/plan-modal.css') }}" rel="stylesheet">

@php
    $C = \App\Filament\Admin\Pages\SubscriptionPlans::planFieldConstraints();

    /**
     * Numeric limit fields: shared layout for both Add and Edit modals.
     * Each entry: id, name, label, hint, min, max, lt (strict less-than) | null.
     */
    $apLimits = [
        [
            'id' => 'ap-max-patients', 'name' => 'max_patients', 'label' => 'Max patients',
            'hint' => '0 – '.($C['max_patients_lt'] - 1), 'min' => 0, 'max' => null, 'lt' => $C['max_patients_lt'],
        ],
        [
            'id' => 'ap-max-documents', 'name' => 'max_documents', 'label' => 'Max documents',
            'hint' => '0 – '.($C['max_documents_lt'] - 1), 'min' => 0, 'max' => null, 'lt' => $C['max_documents_lt'],
        ],
        [
            'id' => 'ap-max-templates', 'name' => 'max_templates', 'label' => 'Max templates',
            'hint' => '0 – '.$C['max_templates_max'], 'min' => 0, 'max' => $C['max_templates_max'], 'lt' => null,
        ],
        [
            'id' => 'ap-max-storage', 'name' => 'max_storage_mb', 'label' => 'Max storage (MB)',
            'hint' => '0 – '.number_format($C['max_storage_mb_max']), 'min' => 0, 'max' => $C['max_storage_mb_max'], 'lt' => null,
        ],
        [
            'id' => 'ap-max-sessions', 'name' => 'max_workout_sessions_per_month', 'label' => 'Max workout sessions / month',
            'hint' => '0 – '.number_format($C['max_workout_sessions_max']), 'min' => 0, 'max' => $C['max_workout_sessions_max'], 'lt' => null,
        ],
    ];
@endphp

<div
    id="ap-overlay"
    class="plan-modal__overlay"
    onclick="if(event.target===this)closeAddPlan()"
    role="dialog"
    aria-modal="true"
    aria-labelledby="ap-title"
>
    <div class="plan-modal__dialog">

        {{-- HEADER --}}
        <div class="plan-modal__header">
            <div>
                <h2 id="ap-title" class="plan-modal__title">
                    Add subscription plan
                </h2>
                <p class="plan-modal__subtitle">
                    Configure pricing, limits, and availability for a new tier.
                </p>
            </div>
            <button
                onclick="closeAddPlan()"
                type="button"
                class="plan-modal__close"
                aria-label="Close"
            >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M18 6 6 18M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- FORM --}}
        <form
            id="ap-form"
            onsubmit="return subscriptionPlansSubmitForm(event, this, 'createPlan')"
            novalidate
        >

            {{-- ── SECTION 1: Identity & pricing ── --}}
            <div class="plan-modal__section">
                <p class="plan-modal__section-title">Plan identity & pricing</p>
                <div class="plan-modal__grid">

                    {{-- Name --}}
                    <div class="plan-modal__field plan-modal__field--full">
                        <label for="ap-name" class="plan-modal__label">
                            <span>Plan name <span class="plan-modal__required">*</span></span>
                            <span class="plan-modal__hint">{{ $C['name_min'] }}–{{ $C['name_max'] }} characters</span>
                        </label>
                        <input
                            id="ap-name" name="name" type="text"
                            class="plan-modal__input"
                            wire:model.defer="createData.name"
                            placeholder="e.g. Professional"
                            required
                            minlength="{{ $C['name_min'] }}"
                            maxlength="{{ $C['name_max'] }}"
                            data-validate="true"
                            data-label="Plan name"
                        />
                        <span class="plan-modal__error" data-client-error-for="ap-name" style="display:none"></span>
                        @error('createData.name')
                            <span class="plan-modal__error">{{ $message }}</span>
                        @enderror
                    </div>

                    {{-- Price --}}
                    <div class="plan-modal__field">
                        <label for="ap-price" class="plan-modal__label">
                            <span>Price <span class="plan-modal__required">*</span></span>
                            <span class="plan-modal__hint">0 – less than {{ number_format($C['price_lt']) }}</span>
                        </label>
                        <input
                            id="ap-price" name="price" type="number" step="0.01"
                            class="plan-modal__input"
                            wire:model.defer="createData.price"
                            placeholder="49.00"
                            required
                            min="0"
                            max="{{ $C['price_lt'] - 0.01 }}"
                            data-lt="{{ $C['price_lt'] }}"
                            data-validate="true"
                            data-label="Price"
                        />
                        <span class="plan-modal__error" data-client-error-for="ap-price" style="display:none"></span>
                        @error('createData.price')
                            <span class="plan-modal__error">{{ $message }}</span>
                        @enderror
                    </div>

                    {{-- Currency (locked to USD) --}}
                    <div class="plan-modal__field">
                        <label for="ap-currency" class="plan-modal__label">
                            <span>Currency <span class="plan-modal__required">*</span></span>
                            <span class="plan-modal__hint">Locked to USD</span>
                        </label>
                        <input
                            id="ap-currency" name="currency" type="text"
                            class="plan-modal__input plan-modal__input--locked plan-modal__input--currency"
                            wire:model.defer="createData.currency"
                            value="USD"
                            readonly
                            aria-readonly="true"
                            tabindex="-1"
                            title="Currency is fixed to USD"
                        />
                    </div>

                    {{-- Billing cycle --}}
                    <div class="plan-modal__field">
                        <label for="ap-cycle" class="plan-modal__label">
                            <span>Billing cycle <span class="plan-modal__required">*</span></span>
                            <span class="plan-modal__hint">Monthly · Quarterly · Yearly</span>
                        </label>
                        <select
                            id="ap-cycle" name="billing_cycle"
                            class="plan-modal__select"
                            wire:model.defer="createData.billing_cycle"
                            required
                            data-validate="true"
                            data-label="Billing cycle"
                        >
                            <option value="" disabled selected>Select cycle…</option>
                            @foreach ($this->billingCycleOptions as $option)
                                <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                            @endforeach
                        </select>
                        <span class="plan-modal__error" data-client-error-for="ap-cycle" style="display:none"></span>
                        @error('createData.billing_cycle')
                            <span class="plan-modal__error">{{ $message }}</span>
                        @enderror
                    </div>

                    {{-- Sort order --}}
                    <div class="plan-modal__field">
                        <label for="ap-sort" class="plan-modal__label">
                            <span>Sort order <span class="plan-modal__required">*</span></span>
                            <span class="plan-modal__hint">0 – {{ $C['sort_order_max'] }}</span>
                        </label>
                        <input
                            id="ap-sort" name="sort_order" type="number" step="1"
                            class="plan-modal__input"
                            wire:model.defer="createData.sort_order"
                            placeholder="0"
                            required
                            min="0"
                            max="{{ $C['sort_order_max'] }}"
                            data-integer="true"
                            data-validate="true"
                            data-label="Sort order"
                        />
                        <span class="plan-modal__error" data-client-error-for="ap-sort" style="display:none"></span>
                        @error('createData.sort_order')
                            <span class="plan-modal__error">{{ $message }}</span>
                        @enderror
                    </div>

                </div>
            </div>

            <div class="plan-modal__divider"></div>

            {{-- ── SECTION 2: Feature limits ── --}}
            <div class="plan-modal__section">
                <p class="plan-modal__section-title">Feature limits</p>
                <div class="plan-modal__grid">

                    @foreach ($apLimits as $field)
                        <div class="plan-modal__field">
                            <label for="{{ $field['id'] }}" class="plan-modal__label">
                                <span>{{ $field['label'] }} <span class="plan-modal__required">*</span></span>
                                <span class="plan-modal__hint">{{ $field['hint'] }}</span>
                            </label>
                            <input
                                id="{{ $field['id'] }}" name="{{ $field['name'] }}" type="number" step="1"
                                class="plan-modal__input"
                                wire:model.defer="createData.{{ $field['name'] }}"
                                required
                                min="{{ $field['min'] }}"
                                @if ($field['max'] !== null) max="{{ $field['max'] }}" @endif
                                @if ($field['lt'] !== null) data-lt="{{ $field['lt'] }}" max="{{ $field['lt'] - 1 }}" @endif
                                data-integer="true"
                                data-validate="true"
                                data-label="{{ $field['label'] }}"
                            />
                            <span class="plan-modal__error" data-client-error-for="{{ $field['id'] }}" style="display:none"></span>
                            @error('createData.'.$field['name'])
                                <span class="plan-modal__error">{{ $message }}</span>
                            @enderror
                        </div>
                    @endforeach

                </div>
            </div>

            <div class="plan-modal__divider"></div>

            {{-- ── SECTION 3: Description & status ── --}}
            <div class="plan-modal__section">
                <p class="plan-modal__section-title">Description & status</p>

                {{-- Description --}}
                <div class="plan-modal__field plan-modal__field--full plan-modal__field--desc">
                    <label for="ap-desc" class="plan-modal__label">
                        <span>Description</span>
                        <span class="plan-modal__hint">Optional · up to {{ number_format($C['desc_max']) }} characters</span>
                    </label>
                    <textarea
                        id="ap-desc" name="desc" rows="3"
                        class="plan-modal__textarea"
                        wire:model.defer="createData.desc"
                        placeholder="Short description shown to subscribers (optional)"
                        maxlength="{{ $C['desc_max'] }}"
                        data-validate="true"
                        data-label="Description"
                    ></textarea>
                    <span class="plan-modal__error" data-client-error-for="ap-desc" style="display:none"></span>
                    @error('createData.desc')
                        <span class="plan-modal__error">{{ $message }}</span>
                    @enderror
                </div>

                {{-- Active toggle --}}
                <label for="ap-active" class="plan-modal__toggle">
                    <input
                        id="ap-active" name="is_active" type="checkbox"
                        class="plan-modal__checkbox"
                        wire:model.defer="createData.is_active"
                    />
                    <span class="plan-modal__toggle-label">
                        Plan is active and visible to subscribers
                    </span>
                </label>
            </div>

            {{-- FOOTER --}}
            <div class="plan-modal__footer">
                <button
                    type="button"
                    class="plan-modal__btn plan-modal__btn--ghost"
                    onclick="closeAddPlan()"
                >
                    Cancel
                </button>
                <button
                    id="ap-submit"
                    type="submit"
                    class="plan-modal__btn plan-modal__btn--primary"
                    wire:loading.attr="disabled"
                    wire:target="createPlan"
                >
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <path d="M12 5v14M5 12h14"/>
                    </svg>
                    <span wire:loading.remove wire:target="createPlan">Create plan</span>
                    <span wire:loading wire:target="createPlan">Creating…</span>
                </button>
            </div>

        </form>
    </div>
</div>
