@php
    /** @var string $idPrefix e.g. sp-create or sp-edit */
    /** @var string|null $wirePrefix e.g. createData — required when $useAlpine is false */
    /** @var bool $useAlpine bind via x-model on editPlanDraft */
    $useAlpine = $useAlpine ?? false;

    $billingPeriodFields = [
        ['name' => 'has_1_month', 'label' => '1 month'],
        ['name' => 'has_3_month', 'label' => '3 months'],
        ['name' => 'has_6_month', 'label' => '6 months'],
        ['name' => 'has_12_month', 'label' => '12 months'],
    ];
@endphp

<div class="tm-section">
    <p class="tm-section__title">Billing periods</p>
    <p class="tm-hint" style="margin: 0 0 0.75rem;">Select month billing periods, or set Duration in days below (or both).</p>
    <div class="tm-grid">
        @foreach ($billingPeriodFields as $field)
            <div class="tm-field">
                <span class="tm-label">{{ $field['label'] }}</span>
                <label class="tm-toggle" for="{{ $idPrefix }}-{{ $field['name'] }}">
                    <input
                        id="{{ $idPrefix }}-{{ $field['name'] }}"
                        name="{{ $field['name'] }}"
                        type="checkbox"
                        @if ($useAlpine)
                            x-model="editPlanDraft.{{ $field['name'] }}"
                        @else
                            wire:model.live="{{ $wirePrefix }}.{{ $field['name'] }}"
                        @endif
                    />
                    <span class="tm-toggle__track" aria-hidden="true"></span>
                    @if ($useAlpine)
                        <span
                            class="tm-toggle__text"
                            x-text="editPlanDraft.{{ $field['name'] }} ? 'On' : 'Off'"
                        ></span>
                    @else
                        <span class="tm-toggle__text">
                            {{ data_get($this, "{$wirePrefix}.{$field['name']}") ? 'On' : 'Off' }}
                        </span>
                    @endif
                </label>
                @unless ($useAlpine)
                    @error("{$wirePrefix}.{$field['name']}")
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                @endunless
            </div>
        @endforeach
    </div>
</div>
