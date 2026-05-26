@php
    /** @var string $wirePrefix e.g. createData or editData */
    /** @var string $idPrefix e.g. sp-create or sp-edit */
    $C = \App\Filament\Admin\Pages\SubscriptionPlans::planFieldConstraints();

    $limitFields = [
        [
            'id' => "{$idPrefix}-max-patients",
            'name' => 'max_patients',
            'label' => 'Max patients',
            'hint' => '0 – '.($C['max_patients_lt'] - 1),
            'min' => 0,
            'max' => $C['max_patients_lt'] - 1,
        ],
        [
            'id' => "{$idPrefix}-max-documents",
            'name' => 'max_documents',
            'label' => 'Max documents',
            'hint' => '0 – '.($C['max_documents_lt'] - 1),
            'min' => 0,
            'max' => $C['max_documents_lt'] - 1,
        ],
        [
            'id' => "{$idPrefix}-max-templates",
            'name' => 'max_templates',
            'label' => 'Max templates',
            'hint' => '0 – '.$C['max_templates_max'],
            'min' => 0,
            'max' => $C['max_templates_max'],
        ],
        [
            'id' => "{$idPrefix}-max-storage",
            'name' => 'max_storage_mb',
            'label' => 'Max storage (MB)',
            'hint' => '0 – '.number_format($C['max_storage_mb_max']),
            'min' => 0,
            'max' => $C['max_storage_mb_max'],
        ],
        [
            'id' => "{$idPrefix}-max-sessions",
            'name' => 'max_workout_sessions_per_month',
            'label' => 'Max workout sessions / month',
            'hint' => '0 – '.number_format($C['max_workout_sessions_max']),
            'min' => 0,
            'max' => $C['max_workout_sessions_max'],
        ],
    ];
@endphp

<div class="tm-section">
    <p class="tm-section__title">Plan identity & pricing</p>
    <div class="tm-grid">
        <div class="tm-field tm-field--full">
            <label for="{{ $idPrefix }}-name" class="tm-label">
                Plan name <span class="tm-required">*</span>
                <span class="tm-hint">{{ $C['name_min'] }}–{{ $C['name_max'] }} characters</span>
            </label>
            <input
                id="{{ $idPrefix }}-name"
                name="name"
                type="text"
                class="tm-input @error("{$wirePrefix}.name") is-invalid @enderror"
                wire:model.blur="{{ $wirePrefix }}.name"
                placeholder="e.g. Professional"
                required
                minlength="{{ $C['name_min'] }}"
                maxlength="{{ $C['name_max'] }}"
            />
            @error("{$wirePrefix}.name")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="{{ $idPrefix }}-price" class="tm-label">
                Price <span class="tm-required">*</span>
                <span class="tm-hint">0 – less than {{ number_format($C['price_lt']) }}</span>
            </label>
            <input
                id="{{ $idPrefix }}-price"
                name="price"
                type="number"
                step="0.01"
                class="tm-input @error("{$wirePrefix}.price") is-invalid @enderror"
                wire:model.blur="{{ $wirePrefix }}.price"
                placeholder="49.00"
                required
                min="0"
                max="{{ $C['price_lt'] - 0.01 }}"
            />
            @error("{$wirePrefix}.price")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="{{ $idPrefix }}-currency" class="tm-label">
                Currency <span class="tm-required">*</span>
                <span class="tm-hint">Locked to USD</span>
            </label>
            <input
                id="{{ $idPrefix }}-currency"
                name="currency"
                type="text"
                class="tm-input"
                wire:model.blur="{{ $wirePrefix }}.currency"
                value="USD"
                readonly
                aria-readonly="true"
                tabindex="-1"
                title="Currency is fixed to USD"
            />
        </div>

        <div class="tm-field">
            <label for="{{ $idPrefix }}-cycle" class="tm-label">
                Billing cycle <span class="tm-required">*</span>
                <span class="tm-hint">Monthly · Quarterly · Yearly</span>
            </label>
            <select
                id="{{ $idPrefix }}-cycle"
                name="billing_cycle"
                class="tm-input @error("{$wirePrefix}.billing_cycle") is-invalid @enderror"
                wire:model.blur="{{ $wirePrefix }}.billing_cycle"
                required
            >
                <option value="" disabled>Select cycle…</option>
                @foreach ($this->billingCycleOptions as $option)
                    <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                @endforeach
            </select>
            @error("{$wirePrefix}.billing_cycle")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="{{ $idPrefix }}-sort" class="tm-label">
                Sort order <span class="tm-required">*</span>
                <span class="tm-hint">0 – {{ $C['sort_order_max'] }}</span>
            </label>
            <input
                id="{{ $idPrefix }}-sort"
                name="sort_order"
                type="number"
                step="1"
                class="tm-input @error("{$wirePrefix}.sort_order") is-invalid @enderror"
                wire:model.blur="{{ $wirePrefix }}.sort_order"
                placeholder="0"
                required
                min="0"
                max="{{ $C['sort_order_max'] }}"
            />
            @error("{$wirePrefix}.sort_order")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>
    </div>
</div>

<div class="tm-divider"></div>

<div class="tm-section">
    <p class="tm-section__title">Feature limits</p>
    <div class="tm-grid">
        @foreach ($limitFields as $field)
            <div class="tm-field">
                <label for="{{ $field['id'] }}" class="tm-label">
                    {{ $field['label'] }} <span class="tm-required">*</span>
                    <span class="tm-hint">{{ $field['hint'] }}</span>
                </label>
                <input
                    id="{{ $field['id'] }}"
                    name="{{ $field['name'] }}"
                    type="number"
                    step="1"
                    class="tm-input @error("{$wirePrefix}.{$field['name']}") is-invalid @enderror"
                    wire:model.blur="{{ $wirePrefix }}.{{ $field['name'] }}"
                    required
                    min="{{ $field['min'] }}"
                    max="{{ $field['max'] }}"
                />
                @error("{$wirePrefix}.{$field['name']}")
                    <span class="tm-error">{{ $message }}</span>
                @enderror
            </div>
        @endforeach
    </div>
</div>

<div class="tm-divider"></div>

<div class="tm-section">
    <p class="tm-section__title">Description & status</p>
    <div class="tm-field tm-field--full">
        <label for="{{ $idPrefix }}-desc" class="tm-label">
            Description
            <span class="tm-hint">Optional · up to {{ number_format($C['desc_max']) }} characters</span>
        </label>
        <textarea
            id="{{ $idPrefix }}-desc"
            name="desc"
            rows="3"
            class="tm-input @error("{$wirePrefix}.desc") is-invalid @enderror"
            style="height: auto; min-height: 5.5rem; padding-top: 0.65rem; padding-bottom: 0.65rem; resize: vertical;"
            wire:model.blur="{{ $wirePrefix }}.desc"
            placeholder="Short description shown to subscribers (optional)"
            maxlength="{{ $C['desc_max'] }}"
        ></textarea>
        @error("{$wirePrefix}.desc")
            <span class="tm-error">{{ $message }}</span>
        @enderror
    </div>

    <div class="tm-field tm-field--full" style="margin-top: 0.5rem;">
        <label for="{{ $idPrefix }}-active" class="tm-label" style="display: flex; align-items: flex-start; gap: 0.55rem; font-weight: 500; cursor: pointer;">
            <input
                id="{{ $idPrefix }}-active"
                name="is_active"
                type="checkbox"
                wire:model.blur="{{ $wirePrefix }}.is_active"
                style="margin-top: 0.2rem; width: 1rem; height: 1rem; flex-shrink: 0;"
            />
            <span>Plan is active and visible to subscribers</span>
        </label>
        @error("{$wirePrefix}.is_active")
            <span class="tm-error">{{ $message }}</span>
        @enderror
    </div>
</div>
