@php
    /** @var string $idPrefix e.g. sp-edit */
    /** @var string|null $wirePrefix e.g. createData — required when $useAlpine is false */
    /** @var bool $useAlpine bind via x-model on editPlanDraft */
    $useAlpine = $useAlpine ?? false;

    $featureToggles = [
        ['name' => 'automation_enabled', 'label' => 'Automation enabled'],
        ['name' => 'analytics_exports_enabled', 'label' => 'Analytics exports enabled'],
    ];

    $metricOptions = \App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog::analyticsMetricOptions();
@endphp

<div class="tm-section">
    <p class="tm-section__title">Plan feature access</p>
    <p class="tm-hint" style="margin: 0 0 0.75rem;">Control automation, exports, and analytics widgets available to subscribers on this plan.</p>
    <div class="tm-grid">
        @foreach ($featureToggles as $field)
            <div class="tm-field">
                <span class="tm-label">{{ $field['label'] }}</span>
                <label class="tm-toggle" for="{{ $idPrefix }}-{{ $field['name'] }}">
                    <input
                        id="{{ $idPrefix }}-{{ $field['name'] }}"
                        name="features[{{ $field['name'] }}]"
                        type="checkbox"
                        @if ($useAlpine)
                            x-model="editPlanDraft.features.{{ $field['name'] }}"
                        @else
                            wire:model.live="{{ $wirePrefix }}.features.{{ $field['name'] }}"
                        @endif
                    />
                    <span class="tm-toggle__track" aria-hidden="true"></span>
                    @if ($useAlpine)
                        <span
                            class="tm-toggle__text"
                            x-text="editPlanDraft.features.{{ $field['name'] }} ? 'On' : 'Off'"
                        ></span>
                    @else
                        <span class="tm-toggle__text">
                            {{ data_get($this, "{$wirePrefix}.features.{$field['name']}") ? 'On' : 'Off' }}
                        </span>
                    @endif
                </label>
            </div>
        @endforeach
    </div>

    <div class="tm-field tm-field--full" style="margin-top: 0.75rem;">
        <span class="tm-label">Analytics metrics</span>
        <p class="tm-hint" style="margin: 0 0 0.65rem;">Select which analytics widgets subscribers can access.</p>
        <div class="tm-grid">
            @foreach ($metricOptions as $option)
                <label
                    for="{{ $idPrefix }}-metric-{{ $option['key'] }}"
                    class="tm-label"
                    style="display: flex; align-items: flex-start; gap: 0.55rem; font-weight: 500; cursor: pointer;"
                >
                    <input
                        id="{{ $idPrefix }}-metric-{{ $option['key'] }}"
                        name="features[analytics_metrics][]"
                        type="checkbox"
                        value="{{ $option['key'] }}"
                        @if ($useAlpine)
                            :checked="isAnalyticsMetricSelected('{{ $option['key'] }}')"
                            x-on:change="toggleAnalyticsMetric('{{ $option['key'] }}')"
                        @else
                            wire:model.live="{{ $wirePrefix }}.features.analytics_metrics"
                        @endif
                        style="margin-top: 0.2rem; width: 1rem; height: 1rem; flex-shrink: 0;"
                    />
                    <span>{{ $option['label'] }}</span>
                </label>
            @endforeach
        </div>
    </div>
</div>
