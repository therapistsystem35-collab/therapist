@php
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
            <p class="tl-kicker">Plans</p>
            <h2>A plan for the size of your practice.</h2>
        </div>

        <div class="tl-public-plans" id="tl-public-plans">
            <div class="tl-public-plans__billing-bar" aria-label="Billing period" data-reveal>
                <span class="tl-public-plans__billing-label">Billing period</span>
                <div
                    class="tl-public-plans__billing-toggle"
                    data-billing-toggle
                    role="group"
                    aria-label="Select billing months"
                >
                    @foreach ($periods as $months)
                        <button
                            type="button"
                            class="tl-public-plans__billing-toggle-btn{{ $months === $defaultMonths ? ' tl-public-plans__billing-toggle-btn--active' : '' }}"
                            data-billing-months="{{ $months }}"
                            aria-pressed="{{ $months === $defaultMonths ? 'true' : 'false' }}"
                        >{{ $months === 1 ? '1 mo' : $months.' mo' }}</button>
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
                    @endphp

                    <article
                        class="tl-public-plans__card{{ $isRecommended ? ' tl-public-plans__card--recommended' : '' }}{{ $period !== null && ! $period['available'] && ! $isZeroPrice ? ' tl-public-plans__card--unavailable' : '' }}"
                        data-plan-id="{{ $planId }}"
                        aria-label="{{ $plan['name'] }} plan card"
                        data-reveal
                    >
                        <header class="tl-public-plans__card-header">
                            @if ($isRecommended)
                                <p class="tl-public-plans__recommendation">Recommended</p>
                            @endif
                            <h3 class="tl-public-plans__card-name">{{ $plan['name'] }}</h3>
                        </header>

                        <div class="tl-public-plans__pricing" data-pricing-root aria-label="Price for selected period">
                            @if ($isZeroPrice)
                                <p class="tl-public-plans__contact-price"><strong>Contact us</strong></p>
                            @elseif ($period === null || ! $period['available'])
                                <div class="tl-public-plans__pricing-unavailable">
                                    <p class="tl-public-plans__pricing-unavailable-title">Not offered</p>
                                    <p class="tl-public-plans__pricing-unavailable-copy">
                                        This plan is not available for {{ $defaultMonths === 1 ? '1 month' : $defaultMonths.' months' }}.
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
                                    <span class="tl-public-plans__price-qualifier">/ month</span>
                                    @if (($period['supporting_price_label'] ?? '') !== '')
                                        <span class="tl-public-plans__price-supporting">{{ $period['supporting_price_label'] }}</span>
                                    @endif
                                </p>
                            @endif
                        </div>

                        <div data-discount-root>
                            @if ($period !== null && $period['available'] && $period['has_discount'] && $period['discount'] !== null)
                                <div class="tl-public-plans__discount-badge" aria-label="Active discount">
                                    <svg class="tl-public-plans__discount-icon tl-icon" aria-hidden="true"><use href="#tl-icon-tag"></use></svg>
                                    <div class="tl-public-plans__discount-copy">
                                        <span class="tl-public-plans__discount-label">{{ $period['discount']['label'] }}</span>
                                        <span class="tl-public-plans__discount-expiry">{{ $period['discount']['expiry_label'] }}</span>
                                    </div>
                                </div>
                            @endif
                        </div>

                        @if (trim((string) ($plan['desc'] ?? '')) !== '')
                            <details class="tl-public-plans__details">
                                <summary class="tl-public-plans__details-summary">
                                    <span class="tl-public-plans__details-label">View more</span>
                                    <span class="tl-public-plans__details-icon" aria-hidden="true">&darr;</span>
                                </summary>
                                <p class="tl-public-plans__details-copy">{{ $plan['desc'] }}</p>
                            </details>
                        @endif

                        <ul class="tl-public-plans__features" aria-label="{{ $plan['name'] }} plan features">
                            <li class="tl-public-plans__limits">
                                <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                                <span>
                                    @if ($isZeroPrice)
                                        Capacity and storage tailored to your clinic.
                                    @else
                                        Up to {{ number_format((int) $plan['max_patients']) }} patients &middot; {{ $plan['max_storage_label'] }} storage
                                    @endif
                                </span>
                            </li>
                            <li>
                                <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                                <span>Appointments and patient records</span>
                            </li>
                            <li>
                                <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                                <span>Cases and session notes</span>
                            </li>
                            <li>
                                <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                                <span>Progress tracking and reports</span>
                            </li>
                        </ul>

                        <a
                            href="{{ url('/contact') }}"
                            class="tl-btn tl-btn--primary tl-public-plans__cta"
                            aria-label="Discuss the {{ $plan['name'] }} plan with TheraLink"
                        >
                            <span>Discuss this plan</span>
                            <span class="tl-btn__arrow" aria-hidden="true">&rarr;</span>
                        </a>
                    </article>
                @endforeach

                {{-- Static clinic card: custom-built TheraLink systems (not a priced plan) --}}
                <article
                    class="tl-public-plans__card tl-public-plans__card--custom"
                    aria-label="Custom clinic system card"
                    data-reveal
                >
                    <header class="tl-public-plans__card-header">
                        <p class="tl-public-plans__clinic-label">For clinics</p>
                        <h3 class="tl-public-plans__card-name">Custom</h3>
                    </header>

                    <div class="tl-public-plans__pricing" aria-label="Custom pricing">
                        <p class="tl-public-plans__contact-price"><strong>Contact us</strong></p>
                    </div>

                    <p class="tl-public-plans__custom-lede">
                        We design and build a TheraLink system around how your clinic works.
                    </p>

                    <ul class="tl-public-plans__features" aria-label="Custom clinic features">
                        <li class="tl-public-plans__limits">
                            <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                            <span>Workflows tailored to your clinic</span>
                        </li>
                        <li>
                            <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                            <span>Custom features and integrations</span>
                        </li>
                        <li>
                            <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                            <span>Dedicated setup with your team</span>
                        </li>
                        <li>
                            <svg class="tl-public-plans__feature-icon tl-icon" aria-hidden="true"><use href="#tl-icon-check"></use></svg>
                            <span>Support as your practice grows</span>
                        </li>
                    </ul>

                    <a
                        href="{{ url('/contact') }}"
                        class="tl-btn tl-btn--secondary tl-public-plans__cta"
                        aria-label="Contact TheraLink about a custom clinic system"
                    >
                        <span>Contact us</span>
                        <span class="tl-btn__arrow" aria-hidden="true">&rarr;</span>
                    </a>
                </article>
            </div>
        </div>

        <script type="application/json" id="tl-plans-payload" nonce="{{ $cspNonce }}">@json($plansScriptPayload)</script>
    </section>
@endif
