@php
    /** @var string $idPrefix e.g. sp-edit */
    /** @var string|null $wirePrefix e.g. createData — required when $useAlpine is false */
    /** @var bool $useAlpine bind via x-model on editPlanDraft */
    $useAlpine = $useAlpine ?? false;

    $featureToggles = [
        ['name' => 'automation_enabled', 'label' => 'Automation enabled'],
        ['name' => 'analytics_exports_enabled', 'label' => 'Analytics exports enabled'],
        ['name' => 'document_exports_enabled', 'label' => 'Document exports enabled'],
    ];

    // Livewire (create) mode computes warnings server-side; the Alpine edit
    // modal mirrors the same rules in planFeatureWarnings().
    $serverWarnings = $useAlpine
        ? []
        : \App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog::coherenceWarnings(
            data_get($this, "{$wirePrefix}.features"),
        );

    $metricOptions = \App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog::analyticsMetricOptions();
@endphp

<div class="tm-section">
    <p class="tm-section__title">Plan feature access</p>
    <p class="tm-hint mb-3">
        Control automation, exports, and analytics widgets available to subscribers on this plan.
        Document exports are the patient record, case report, income statement and appointment schedule PDFs.
    </p>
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

    <div class="tm-field tm-field--full mt-3">
        <span class="tm-label">Analytics metrics</span>
        <p class="tm-hint mb-2.5">Select which analytics widgets subscribers can access.</p>
        <div class="tm-grid">
            @foreach ($metricOptions as $option)
                <label
                    for="{{ $idPrefix }}-metric-{{ $option['key'] }}"
                    class="tm-label flex items-start gap-2 font-medium cursor-pointer"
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
                        class="mt-[0.2rem] size-4 shrink-0"
                    />
                    <span>{{ $option['label'] }}</span>
                </label>
            @endforeach
        </div>
    </div>

    {{-- Coherence warnings: combinations that save fine but look broken to
         the therapist. Never blocks the save. --}}
    @if ($useAlpine)
        <template x-if="planFeatureWarnings().length > 0">
            <div class="tm-field tm-field--full mt-3" role="status">
                <template x-for="warning in planFeatureWarnings()" :key="warning">
                    <p class="tm-hint tm-hint--warning" x-text="warning"></p>
                </template>
            </div>
        </template>
    @elseif ($serverWarnings !== [])
        <div class="tm-field tm-field--full mt-3" role="status">
            @foreach ($serverWarnings as $warning)
                <p class="tm-hint tm-hint--warning">{{ $warning }}</p>
            @endforeach
        </div>
    @endif
</div>
