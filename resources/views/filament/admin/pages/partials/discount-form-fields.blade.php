@php
    /** @var string $wirePrefix e.g. createDiscountData */
    /** @var string $idPrefix e.g. disc-create */
    $C = \App\Filament\Admin\Pages\PlanDetails::discountFieldConstraints();
    $typeOptions = \App\Filament\Admin\Pages\PlanDetails::discountTypeOptions();
    $minExpiry = \Illuminate\Support\Carbon::tomorrow()->format('Y-m-d');

    $isPercentage = data_get($this, "{$wirePrefix}.discount_type") === 'percentage';
    $planPrice = (float) $this->planPrice;
    $fixedMax = min((float) $C['fixed_max'], $planPrice);
    $planPriceLabel = $planPrice === floor($planPrice) ? number_format($planPrice, 0) : number_format($planPrice, 2);
@endphp

<div class="tm-section">
    <p class="tm-section__title">Discount details</p>
    <div class="tm-grid">
        <div class="tm-field">
            <label for="{{ $idPrefix }}-type" class="tm-label">
                Discount type <span class="tm-required">*</span>
            </label>
            <select
                id="{{ $idPrefix }}-type"
                name="discount_type"
                class="tm-input @error("{$wirePrefix}.discount_type") is-invalid @enderror"
                wire:model.live="{{ $wirePrefix }}.discount_type"
                required
            >
                @foreach ($typeOptions as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            @error("{$wirePrefix}.discount_type")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="{{ $idPrefix }}-value" class="tm-label">
                Discount value <span class="tm-required">*</span>
                <span class="tm-hint">
                    {{ $isPercentage
                        ? 'Percentage · '.$C['value_min'].' – '.$C['percentage_max']
                        : 'Fixed amount · '.$C['value_min'].' – $'.$planPriceLabel.' (plan price)' }}
                </span>
            </label>
            <input
                id="{{ $idPrefix }}-value"
                name="discount_value"
                type="number"
                step="0.01"
                class="tm-input @error("{$wirePrefix}.discount_value") is-invalid @enderror"
                wire:model.blur="{{ $wirePrefix }}.discount_value"
                placeholder="{{ $isPercentage ? '10' : '49.00' }}"
                required
                min="{{ $C['value_min'] }}"
                max="{{ $isPercentage ? $C['percentage_max'] : $fixedMax }}"
            />
            @error("{$wirePrefix}.discount_value")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field tm-field--full">
            <label for="{{ $idPrefix }}-expiry" class="tm-label">
                Expiry date
                <span class="tm-hint">Optional · leave empty for no expiry</span>
            </label>
            <input
                id="{{ $idPrefix }}-expiry"
                name="expiry_date"
                type="date"
                class="tm-input @error("{$wirePrefix}.expiry_date") is-invalid @enderror"
                wire:model.blur="{{ $wirePrefix }}.expiry_date"
                min="{{ $minExpiry }}"
            />
            @error("{$wirePrefix}.expiry_date")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>
    </div>
</div>

<div class="tm-divider"></div>

@include('filament.admin.pages.partials.subscription-plan-billing-period-toggles', [
    'idPrefix' => $idPrefix,
    'wirePrefix' => $wirePrefix,
    'useAlpine' => false,
])
@error("{$wirePrefix}.billing_periods")
    <span class="tm-error">{{ $message }}</span>
@enderror

<div class="tm-divider"></div>

<div class="tm-section">
    <p class="tm-section__title">Status</p>
    <div class="tm-field tm-field--full">
        <label for="{{ $idPrefix }}-active" class="tm-label" style="display: flex; align-items: flex-start; gap: 0.55rem; font-weight: 500; cursor: pointer;">
            <input
                id="{{ $idPrefix }}-active"
                name="is_active"
                type="checkbox"
                wire:model.blur="{{ $wirePrefix }}.is_active"
                style="margin-top: 0.2rem; width: 1rem; height: 1rem; flex-shrink: 0;"
            />
            <span>Discount is active and available</span>
        </label>
        @error("{$wirePrefix}.is_active")
            <span class="tm-error">{{ $message }}</span>
        @enderror
    </div>
</div>
