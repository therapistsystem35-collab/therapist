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
            'id' => "{$idPrefix}-max-storage",
            'name' => 'max_storage_mb',
            'label' => 'Max storage (MB)',
            'hint' => '0 – '.number_format($C['max_storage_mb_max']),
            'min' => 0,
            'max' => $C['max_storage_mb_max'],
        ],
    ];
@endphp

<div class="tm-section">
    <p class="tm-section__title">Plan identity & pricing</p>
    <div class="tm-grid">
        <div class="tm-field">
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

@include('filament.admin.pages.partials.subscription-plan-feature-gating-fields', [
    'idPrefix' => $idPrefix,
    'wirePrefix' => $wirePrefix,
    'useAlpine' => false,
])

<div class="tm-divider"></div>

@include('filament.admin.pages.partials.subscription-plan-billing-period-toggles', [
    'idPrefix' => $idPrefix,
    'wirePrefix' => $wirePrefix,
    'useAlpine' => false,
])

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

@include('filament.admin.pages.partials.subscription-plan-extra-days-fields', [
    'idPrefix' => $idPrefix,
    'wirePrefix' => $wirePrefix,
    'useAlpine' => false,
])
