<link href="{{ asset('css/filament/Admin/Pages/plan-modal.css') }}" rel="stylesheet">

<div
    id="ep-overlay"
    class="plan-modal__overlay"
    onclick="if(event.target===this)closeEditPlan()"
    role="dialog"
    aria-modal="true"
    aria-labelledby="ep-title"
>
    <div class="plan-modal__dialog">

        {{-- HEADER --}}
        <div class="plan-modal__header">
            <div>
                <h2 id="ep-title" class="plan-modal__title">
                    Edit subscription plan
                </h2>
                <p class="plan-modal__subtitle">
                    Update pricing, limits, and availability for
                    <strong id="ep-subtitle-name" class="plan-modal__subtitle-strong">{{ $editData['name'] !== '' ? $editData['name'] : '—' }}</strong>.
                </p>
            </div>
            <button
                onclick="closeEditPlan()"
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
        <form id="ep-form" wire:submit="updatePlan" novalidate>

            {{-- ── SECTION 1: Identity & pricing ── --}}
            <div class="plan-modal__section">
                <p class="plan-modal__section-title">Plan identity & pricing</p>
                <div class="plan-modal__grid">

                    {{-- Name --}}
                    <div class="plan-modal__field plan-modal__field--full">
                        <label for="ep-name" class="plan-modal__label">
                            Plan name <span class="plan-modal__required">*</span>
                        </label>
                        <input
                            id="ep-name" name="name" type="text"
                            class="plan-modal__input"
                            wire:model.defer="editData.name"
                            placeholder="e.g. Professional" required maxlength="255"
                        />
                        @error('editData.name')
                            <span class="plan-modal__error">{{ $message }}</span>
                        @enderror
                    </div>

                    {{-- Price --}}
                    <div class="plan-modal__field">
                        <label for="ep-price" class="plan-modal__label">
                            Price <span class="plan-modal__required">*</span>
                        </label>
                        <input
                            id="ep-price" name="price" type="number" step="0.01" min="0"
                            class="plan-modal__input"
                            wire:model.defer="editData.price"
                            placeholder="49.00" required
                        />
                        @error('editData.price')
                            <span class="plan-modal__error">{{ $message }}</span>
                        @enderror
                    </div>

                    {{-- Currency --}}
                    <div class="plan-modal__field">
                        <label for="ep-currency" class="plan-modal__label">
                            Currency <span class="plan-modal__required">*</span>
                        </label>
                        <input
                            id="ep-currency" name="currency" type="text"
                            class="plan-modal__input plan-modal__input--currency"
                            wire:model.defer="editData.currency"
                            placeholder="USD" required maxlength="3" minlength="3"
                        />
                        @error('editData.currency')
                            <span class="plan-modal__error">{{ $message }}</span>
                        @enderror
                    </div>

                    {{-- Billing cycle --}}
                    <div class="plan-modal__field">
                        <label for="ep-cycle" class="plan-modal__label">
                            Billing cycle <span class="plan-modal__required">*</span>
                        </label>
                        <select
                            id="ep-cycle" name="billing_cycle" required
                            class="plan-modal__select"
                            wire:model.defer="editData.billing_cycle"
                        >
                            <option value="" disabled>Select cycle…</option>
                            @foreach ($this->billingCycleOptions as $option)
                                <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                            @endforeach
                        </select>
                        @error('editData.billing_cycle')
                            <span class="plan-modal__error">{{ $message }}</span>
                        @enderror
                    </div>

                    {{-- Sort order --}}
                    <div class="plan-modal__field">
                        <label for="ep-sort" class="plan-modal__label">
                            Sort order
                        </label>
                        <input
                            id="ep-sort" name="sort_order" type="number" min="0"
                            class="plan-modal__input"
                            wire:model.defer="editData.sort_order"
                            placeholder="0"
                        />
                        @error('editData.sort_order')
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

                    @php
                        $epLimits = [
                            ['id' => 'ep-max-patients', 'name' => 'max_patients', 'label' => 'Max patients'],
                            ['id' => 'ep-max-documents', 'name' => 'max_documents', 'label' => 'Max documents'],
                            ['id' => 'ep-max-templates', 'name' => 'max_templates', 'label' => 'Max templates'],
                            ['id' => 'ep-max-storage', 'name' => 'max_storage_mb', 'label' => 'Max storage (MB)'],
                            ['id' => 'ep-max-sessions', 'name' => 'max_workout_sessions_per_month', 'label' => 'Max workout sessions / month'],
                        ];
                    @endphp

                    @foreach ($epLimits as $field)
                        <div class="plan-modal__field">
                            <label for="{{ $field['id'] }}" class="plan-modal__label">
                                {{ $field['label'] }} <span class="plan-modal__required">*</span>
                            </label>
                            <input
                                id="{{ $field['id'] }}" name="{{ $field['name'] }}" type="number" min="0"
                                class="plan-modal__input"
                                wire:model.defer="editData.{{ $field['name'] }}"
                                required
                            />
                            @error('editData.'.$field['name'])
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
                <div class="plan-modal__field" style="margin-bottom:0.85rem;">
                    <label for="ep-desc" class="plan-modal__label">Description</label>
                    <textarea
                        id="ep-desc" name="desc" rows="3"
                        class="plan-modal__textarea"
                        wire:model.defer="editData.desc"
                        placeholder="Short description shown to subscribers (optional)"
                    ></textarea>
                    @error('editData.desc')
                        <span class="plan-modal__error">{{ $message }}</span>
                    @enderror
                </div>

                {{-- Active toggle --}}
                <label for="ep-active" class="plan-modal__toggle">
                    <input
                        id="ep-active" name="is_active" type="checkbox"
                        class="plan-modal__checkbox"
                        wire:model.defer="editData.is_active"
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
                    onclick="closeEditPlan()"
                >
                    Cancel
                </button>
                <button
                    id="ep-submit"
                    type="submit"
                    class="plan-modal__btn plan-modal__btn--primary"
                    wire:loading.attr="disabled"
                    wire:target="updatePlan"
                >
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <path d="M5 12l5 5L20 7"/>
                    </svg>
                    <span wire:loading.remove wire:target="updatePlan">Save changes</span>
                    <span wire:loading wire:target="updatePlan">Saving…</span>
                </button>
            </div>

        </form>
    </div>
</div>
