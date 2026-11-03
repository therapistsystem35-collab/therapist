@php
    use App\Support\Localization\PublicTranslator;

    /** @var array{periods: list<int>, plans: list<array<string, mixed>>} $plansPreview */
    $periods = $plansPreview['periods'] ?? [1, 12];
    $plans = $plansPreview['plans'] ?? [];
    $defaultMonths = 1;
    $plansScriptPayload = [
        'periods' => $periods,
        'plans' => array_map(
            static fn (array $plan): array => [
                'id' => $plan['id'],
                'monthly_price' => $plan['monthly_price'],
                'monthly_price_label' => (float) $plan['monthly_price'] > 0
                    ? $plan['monthly_price_label']
                    : null,
                'periods' => (float) $plan['monthly_price'] > 0
                    ? $plan['periods']
                    : [],
            ],
            $plans,
        ),
    ];
@endphp

@if ($plans !== [])
    <section class="tl-section tl-section--plans" id="plans">
        <div class="tl-section__heading tl-reveal">
            <p class="tl-kicker">{{ __('marketing.features.plans_kicker') }}</p>
            <h2>{{ __('marketing.features.plans_heading') }}</h2>
        </div>

        <div class="tl-public-plans" id="tl-public-plans">
            <div class="tl-public-plans__billing-bar" aria-label="{{ __('marketing.features.billing_period_aria_label') }}" data-reveal>
                <span class="tl-public-plans__billing-label">{{ __('marketing.features.billing_period_label') }}</span>
                <div
                    class="tl-public-plans__billing-toggle"
                    data-billing-toggle
                    role="group"
                    aria-label="{{ __('marketing.features.billing_months_aria_label') }}"
                >
                    @foreach ($periods as $months)
                        <button
                            type="button"
                            class="tl-public-plans__billing-toggle-btn{{ $months === $defaultMonths ? ' tl-public-plans__billing-toggle-btn--active' : '' }}"
                            data-billing-months="{{ $months }}"
                            aria-pressed="{{ $months === $defaultMonths ? 'true' : 'false' }}"
                        >{{ $months === 1 ? PublicTranslator::trans('marketing.features.billing_one_month_short') : PublicTranslator::trans('marketing.features.billing_months_short', ['months' => $months]) }}</button>
                    @endforeach
                </div>
            </div>

            <div class="tl-public-plans__grid">
                @foreach ($plans as $plan)
                    @php
                        $planId = (int) $plan['id'];
                        $period = $plan['periods'][(string) $defaultMonths] ?? null;
                        $isZeroPrice = (float) ($plan['monthly_price'] ?? 0) <= 0;
                        $isRecommended = strcasecmp((string) $plan['name'], 'Basic') === 0;
                        $isStarter = strcasecmp((string) $plan['name'], 'Starter') === 0;
                        $isBasic = strcasecmp((string) $plan['name'], 'Basic') === 0;
                        $unavailablePeriod = $defaultMonths === 1
                            ? PublicTranslator::trans('marketing.features.billing_one_month')
                            : (app()->getLocale() === 'ar'
                                ? PublicTranslator::trans('marketing.features.billing_months', ['n' => $defaultMonths])
                                : $defaultMonths.' '.PublicTranslator::trans('marketing.features.billing_months'));
                    @endphp

                    <article
                        class="tl-public-plans__card{{ $isRecommended ? ' tl-public-plans__card--recommended' : '' }}{{ $period !== null && ! $period['available'] && ! $isZeroPrice ? ' tl-public-plans__card--unavailable' : '' }}"
                        data-plan-id="{{ $planId }}"
                        aria-label="{{ __('marketing.features.plan_card_aria_label', ['name' => $plan['name']]) }}"
                        data-reveal
                    >
                        <header class="tl-public-plans__card-header">
                            @if ($isRecommended)
                                <p class="tl-public-plans__recommendation">{{ __('marketing.features.plan_recommended') }}</p>
                            @endif
                            <h3 class="tl-public-plans__card-name">{{ $plan['name'] }}</h3>
                        </header>

                        <div class="tl-public-plans__pricing" data-pricing-root aria-label="{{ __('marketing.features.price_for_selected_period_aria_label') }}">
                            @if ($isZeroPrice)
                                <p class="tl-public-plans__contact-price"><strong>{{ __('marketing.features.contact_us') }}</strong></p>
                            @elseif ($period === null || ! $period['available'])
                                <div class="tl-public-plans__pricing-unavailable">
                                    <p class="tl-public-plans__pricing-unavailable-title">{{ __('marketing.features.not_offered') }}</p>
                                    <p class="tl-public-plans__pricing-unavailable-copy">
                                        {{ PublicTranslator::trans('marketing.features.plan_not_available', ['period' => $unavailablePeriod]) }}
                                    </p>
                                </div>
                            @else
                                <p class="tl-public-plans__price">
                                    @if ($period['has_discount'])
                                        <span class="tl-public-plans__price-original">{{ $period['base_display_label'] }}</span>
                                        <span class="tl-public-plans__price-amount">{{ $period['discounted_display_label'] }}</span>
                                    @else
                                        <span class="tl-public-plans__price-amount">{{ $period['base_display_label'] }}</span>
                                    @endif
                                    <span class="tl-public-plans__price-qualifier">{{ __('marketing.features.price_per_month') }}</span>
                                    @if (($period['supporting_price_label'] ?? '') !== '')
                                        <span class="tl-public-plans__price-supporting">{{ $period['supporting_price_label'] }}</span>
                                    @endif
                                </p>
                            @endif
                        </div>

                        <div data-discount-root>
                            @if ($period !== null && $period['available'] && $period['has_discount'] && $period['discount'] !== null)
                                <div class="tl-public-plans__discount-badge" aria-label="{{ __('marketing.features.active_discount_aria_label') }}">
                                    <svg class="tl-public-plans__discount-icon tl-icon" aria-hidden="true"><use href="#tl-icon-tag"></use></svg>
                                    <div class="tl-public-plans__discount-copy">
                                        <span class="tl-public-plans__discount-label">{{ $period['discount']['label'] }}</span>
                                        <span class="tl-public-plans__discount-expiry">{{ $period['discount']['expiry_label'] }}</span>
                                    </div>
                                </div>
                            @endif
                        </div>

                        <ul class="tl-public-plans__features" aria-label="{{ __('marketing.features.plan_features_aria_label', ['name' => $plan['name']]) }}">
                            <li class="tl-public-plans__limits">
                                <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                                <span>
                                    @if ($isZeroPrice)
                                        {{ __('marketing.features.plan_capacity_tailored') }}
                                    @else
                                        {!! PublicTranslator::trans('marketing.features.plan_limits', [
                                            'patients' => (int) $plan['max_patients'],
                                            'count' => (int) $plan['max_patients'],
                                            'storage' => $plan['max_storage_label'],
                                        ]) !!}
                                    @endif
                                </span>
                            </li>
                            <li>
                                <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                                <span>{{ __('marketing.features.plan_feature_appointments_records') }}</span>
                            </li>
                            <li>
                                <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                                <span>{{ __('marketing.features.plan_feature_cases_sessions') }}</span>
                            </li>
                            <li>
                                <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                                <span>{{ __('marketing.features.plan_feature_progress_reports') }}</span>
                            </li>
                            @if ($isStarter)
                                <li>
                                    <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                                    <span>{{ __('marketing.features.plan_feature_partial_analytics') }}</span>
                                </li>
                                <li class="tl-public-plans__feature--unavailable">
                                    <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-x"></use></svg>
                                    <span>{{ __('marketing.features.plan_feature_whatsapp_reminders') }}</span>
                                </li>
                            @elseif ($isBasic)
                                <li>
                                    <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                                    <span>{{ __('marketing.features.plan_feature_full_analytics') }}</span>
                                </li>
                                <li class="tl-public-plans__feature--highlight">
                                    <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                                    <span>{{ __('marketing.features.plan_feature_whatsapp_reminders') }}</span>
                                </li>
                            @endif
                        </ul>

                        <a
                            href="{{ route('contact.show', ['locale' => $locale ?? 'en']) }}"
                            class="tl-btn tl-btn--primary tl-public-plans__cta"
                            aria-label="{{ __('marketing.features.discuss_plan_aria_label', ['name' => $plan['name']]) }}"
                        >
                            <span>{{ __('marketing.features.discuss_plan') }}</span>
                            <span class="tl-btn__arrow" aria-hidden="true">&rarr;</span>
                        </a>
                    </article>
                @endforeach

                {{-- Static clinic card: custom-built TheraLink systems (not a priced plan) --}}
                <article
                    class="tl-public-plans__card tl-public-plans__card--custom"
                    aria-label="{{ __('marketing.features.custom_clinic_card_aria_label') }}"
                    data-reveal
                >
                    <header class="tl-public-plans__card-header">
                        <p class="tl-public-plans__clinic-label">{{ __('marketing.features.for_clinics') }}</p>
                        <h3 class="tl-public-plans__card-name">{{ __('marketing.features.custom_plan_name') }}</h3>
                    </header>

                    <div class="tl-public-plans__pricing" aria-label="{{ __('marketing.features.custom_pricing_aria_label') }}">
                        <p class="tl-public-plans__contact-price"><strong>{{ __('marketing.features.contact_us') }}</strong></p>
                    </div>

                    <p class="tl-public-plans__custom-lede">
                        {{ __('marketing.features.custom_lede') }}
                    </p>

                    <ul class="tl-public-plans__features" aria-label="{{ __('marketing.features.custom_features_aria_label') }}">
                        <li class="tl-public-plans__limits">
                            <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                            <span>{{ __('marketing.features.custom_feature_workflows') }}</span>
                        </li>
                        <li>
                            <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                            <span>{{ __('marketing.features.custom_feature_integrations') }}</span>
                        </li>
                        <li>
                            <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                            <span>{{ __('marketing.features.custom_feature_setup') }}</span>
                        </li>
                        <li>
                            <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                            <span>{{ __('marketing.features.custom_feature_support') }}</span>
                        </li>
                    </ul>

                    <a
                        href="{{ route('contact.show', ['locale' => $locale ?? 'en']) }}"
                        class="tl-btn tl-btn--secondary tl-public-plans__cta"
                        aria-label="{{ __('marketing.features.custom_contact_aria_label') }}"
                    >
                        <span>{{ __('marketing.features.custom_contact') }}</span>
                        <span class="tl-btn__arrow" aria-hidden="true">&rarr;</span>
                    </a>
                </article>
            </div>
        </div>

        <script type="application/json" id="tl-plans-payload" nonce="{{ $cspNonce }}">@json($plansScriptPayload)</script>
    </section>
@endif
