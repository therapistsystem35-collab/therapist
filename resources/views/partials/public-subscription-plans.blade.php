@php
    /** @var array{periods: list<int>, plans: list<array<string, mixed>>} $plansPreview */
    $periods = $plansPreview['periods'] ?? [1, 3, 6, 12];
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
        <div class="tl-section__heading">
            <p class="tl-kicker">Plans</p>
            <h2>Plans designed around the way your practice works.</h2>
            <p>Only plans currently available from TheraLink are shown.</p>
        </div>

        <div class="tl-public-plans" id="tl-public-plans">
            <div class="tl-public-plans__billing-bar" aria-label="Billing period">
                <span class="tl-public-plans__billing-label">Billing period</span>
                <div
                    class="tl-public-plans__billing-toggle"
                    data-billing-toggle
                    role="tablist"
                    aria-label="Select billing months"
                >
                    @foreach ($periods as $months)
                        <button
                            type="button"
                            class="tl-public-plans__billing-toggle-btn{{ $months === $defaultMonths ? ' tl-public-plans__billing-toggle-btn--active' : '' }}"
                            data-billing-months="{{ $months }}"
                            role="tab"
                            aria-selected="{{ $months === $defaultMonths ? 'true' : 'false' }}"
                        >{{ $months === 1 ? '1 mo' : $months.' mo' }}</button>
                    @endforeach
                </div>
            </div>

            <div class="tl-public-plans__grid">
                @foreach ($plans as $plan)
                    @php
                        $planId = (int) $plan['id'];
                        $period = $plan['periods'][(string) $defaultMonths] ?? null;
                        $activeDiscount = $plan['active_discount'] ?? null;
                        $isZeroPrice = (float) ($plan['monthly_price'] ?? 0) <= 0;
                        $planDescription = ($plan['desc'] ?? '') !== ''
                            ? $plan['desc']
                            : ($isZeroPrice
                                ? 'Custom-built for clinics — contact us to discuss your needs.'
                                : 'Subscription tier');
                    @endphp

                    <article
                        class="tl-public-plans__card{{ $period !== null && ! $period['available'] && ! $isZeroPrice ? ' tl-public-plans__card--unavailable' : '' }}"
                        data-plan-id="{{ $planId }}"
                        aria-label="{{ $plan['name'] }} plan card"
                    >
                        <div class="tl-public-plans__card-top">
                            <div>
                                <h3 class="tl-public-plans__card-name">{{ $plan['name'] }}</h3>
                                <p class="tl-public-plans__card-desc">
                                    {{ $planDescription }}
                                </p>
                            </div>
                            <span class="tl-public-plans__badge tl-public-plans__badge--success">Active</span>
                        </div>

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
                                <div class="tl-public-plans__pricing-inner">
                                    @if ($period['has_discount'])
                                        <div class="tl-public-plans__price-stack">
                                            <span class="tl-public-plans__price-original">{{ $period['base_total_label'] }}</span>
                                            <span class="tl-public-plans__price-amount">{{ $period['discounted_total_label'] }}</span>
                                        </div>
                                    @else
                                        <span class="tl-public-plans__price-amount">{{ $period['base_total_label'] }}</span>
                                    @endif
                                    <p class="tl-public-plans__price-period">
                                        for {{ $defaultMonths === 1 ? '1 month' : $defaultMonths.' months' }}
                                    </p>
                                    <p class="tl-public-plans__price-monthly">
                                        {{ $plan['monthly_price_label'] }} / month
                                    </p>
                                </div>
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

                        <div class="tl-public-plans__meta" aria-label="{{ $isZeroPrice ? 'Custom plan scope' : 'Plan limits' }}">
                            @if ($isZeroPrice)
                                <div class="tl-public-plans__meta-item">
                                    <span class="tl-public-plans__meta-label">Patient capacity</span>
                                    <span class="tl-public-plans__meta-value">Custom</span>
                                </div>
                                <div class="tl-public-plans__meta-item">
                                    <span class="tl-public-plans__meta-label">Storage</span>
                                    <span class="tl-public-plans__meta-value">Custom</span>
                                </div>
                            @else
                                <div class="tl-public-plans__meta-item">
                                    <span class="tl-public-plans__meta-label">Max patients</span>
                                    <span class="tl-public-plans__meta-value">Up to {{ number_format((int) $plan['max_patients']) }}</span>
                                </div>
                                <div class="tl-public-plans__meta-item">
                                    <span class="tl-public-plans__meta-label">Storage</span>
                                    <span class="tl-public-plans__meta-value">{{ $plan['max_storage_label'] }}</span>
                                </div>
                            @endif
                        </div>

                        <ul class="tl-public-plans__features" aria-label="Included features">
                            @if ($isZeroPrice)
                                <li class="tl-public-plans__feature">
                                    <span class="tl-public-plans__check" aria-hidden="true">
                                        <svg class="tl-public-plans__check-icon tl-icon"><use href="#tl-icon-check"></use></svg>
                                    </span>
                                    <span>Patient capacity tailored to your clinic</span>
                                </li>
                                <li class="tl-public-plans__feature">
                                    <span class="tl-public-plans__check" aria-hidden="true">
                                        <svg class="tl-public-plans__check-icon tl-icon"><use href="#tl-icon-check"></use></svg>
                                    </span>
                                    <span>Storage scaled to your needs</span>
                                </li>
                                <li class="tl-public-plans__feature">
                                    <span class="tl-public-plans__check" aria-hidden="true">
                                        <svg class="tl-public-plans__check-icon tl-icon"><use href="#tl-icon-check"></use></svg>
                                    </span>
                                    <span>Workflow setup aligned with how your team works</span>
                                </li>
                            @else
                                <li class="tl-public-plans__feature">
                                    <span class="tl-public-plans__check" aria-hidden="true">
                                        <svg class="tl-public-plans__check-icon tl-icon"><use href="#tl-icon-check"></use></svg>
                                    </span>
                                    <span>Up to {{ number_format((int) $plan['max_patients']) }} patients</span>
                                </li>
                                <li class="tl-public-plans__feature">
                                    <span class="tl-public-plans__check" aria-hidden="true">
                                        <svg class="tl-public-plans__check-icon tl-icon"><use href="#tl-icon-check"></use></svg>
                                    </span>
                                    <span>{{ $plan['max_storage_label'] }} total storage</span>
                                </li>
                            @endif
                        </ul>

                        <a
                            href="{{ url('/contact') }}"
                            class="tl-btn tl-btn--primary tl-public-plans__cta"
                            aria-label="Discuss the {{ $plan['name'] }} plan with TheraLink"
                        >Discuss this plan</a>
                    </article>
                @endforeach
            </div>
        </div>

        <script type="application/json" id="tl-plans-payload" nonce="{{ $cspNonce }}">@json($plansScriptPayload)</script>
    </section>
@endif
