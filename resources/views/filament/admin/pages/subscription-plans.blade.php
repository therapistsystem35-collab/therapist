<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/subscription-plans.css') }}" rel="stylesheet">

    <div class="admin-page-shell">
        <div class="admin-page-shell__card subscription-plans-page">
            <header class="subscription-plans-page__header">
                <div>
                    <h1 class="subscription-plans-page__title">Subscription Plans</h1>
                    <p class="subscription-plans-page__subtitle">
                        Configure plan offerings, limits, and availability for therapist subscribers.
                    </p>
                </div>
            </header>

            <section class="subscription-plans-page__toolbar" aria-label="Plans toolbar">
                <div class="subscription-plans-page__toolbar-left">
                    <button class="subscription-plans-page__primary-btn" type="button" onclick="return false;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M12 5v14"></path>
                            <path d="M5 12h14"></path>
                        </svg>
                        Add plan
                    </button>
                </div>

                <div class="subscription-plans-page__toolbar-right">
                    <label class="subscription-plans-page__label" for="plan-status-filter">
                        Plan status
                    </label>
                    <select id="plan-status-filter" class="subscription-plans-page__select">
                        <option>All statuses</option>
                        <option>Active</option>
                        <option>Inactive</option>
                    </select>
                </div>
            </section>

            @php
                $plans = [
                    [
                        'name' => 'Basic',
                        'price' => '$19',
                        'storage' => '10 GB',
                        'patients' => 'Up to 25 active patients',
                        'state' => 'active',
                        'state_badge' => 'success',
                        'state_label' => 'Active',
                        'features' => [
                            'Core patient management',
                            'Appointment scheduling',
                            'Standard file storage',
                            'Email notifications',
                        ],
                    ],
                    [
                        'name' => 'Professional',
                        'price' => '$49',
                        'storage' => '50 GB',
                        'patients' => 'Up to 100 active patients',
                        'state' => 'active',
                        'state_badge' => 'success',
                        'state_label' => 'Active',
                        'features' => [
                            'Advanced patient notes & templates',
                            'Extended storage and limits',
                            'Priority support queue',
                            'Billing visibility for admins',
                        ],
                    ],
                    [
                        'name' => 'Enterprise',
                        'price' => '$99',
                        'storage' => '200 GB',
                        'patients' => 'Unlimited (fair use policy)',
                        'state' => 'inactive',
                        'state_badge' => 'neutral',
                        'state_label' => 'Inactive',
                        'features' => [
                            'Custom templates and workflows',
                            'Dedicated reporting & exports',
                            'SLA-backed support',
                            'Higher concurrency defaults',
                        ],
                    ],
                ];
            @endphp

            <section class="subscription-plans-page__grid-section" aria-label="Subscription plan cards">
                <div class="subscription-plans-page__section-head">
                    <h2 class="subscription-plans-page__section-title">Plan offerings</h2>
                    <p class="subscription-plans-page__section-subtitle">
                        Active plans appear as selectable options for new subscribers.
                    </p>
                </div>

                <div class="subscription-plans-page__grid">
                    @foreach ($plans as $plan)
                        <article
                            class="subscription-plans-page__plan subscription-plans-page__plan--{{ $plan['state'] }}"
                            aria-label="{{ $plan['name'] }} plan card"
                        >
                            <div class="subscription-plans-page__plan-top">
                                <div>
                                    <h3 class="subscription-plans-page__plan-name">{{ $plan['name'] }}</h3>
                                    <div class="subscription-plans-page__plan-subtle">
                                        Internal tier definition
                                    </div>
                                </div>

                                <span class="admin-dashboard__badge admin-dashboard__badge--{{ $plan['state_badge'] }}">
                                    {{ $plan['state_label'] }}
                                </span>
                            </div>

                            <div class="subscription-plans-page__pricing" aria-label="Price">
                                <span class="subscription-plans-page__price-amount">{{ $plan['price'] }}</span>
                                <span class="subscription-plans-page__price-period">/ month</span>
                            </div>

                            <div class="subscription-plans-page__meta-grid" aria-label="Plan limits">
                                <div class="subscription-plans-page__meta">
                                    <div class="subscription-plans-page__meta-label">Storage limit</div>
                                    <div class="subscription-plans-page__meta-value">{{ $plan['storage'] }}</div>
                                </div>
                                <div class="subscription-plans-page__meta">
                                    <div class="subscription-plans-page__meta-label">Max patients</div>
                                    <div class="subscription-plans-page__meta-value">{{ $plan['patients'] }}</div>
                                </div>
                            </div>

                            <div class="subscription-plans-page__features" aria-label="Included features">
                                <div class="subscription-plans-page__features-head">
                                    Included features
                                </div>
                                <ul class="subscription-plans-page__feature-list">
                                    @foreach ($plan['features'] as $feature)
                                        <li class="subscription-plans-page__feature">
                                            <span class="subscription-plans-page__check" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M20 6L9 17l-5-5"></path>
                                                </svg>
                                            </span>
                                            <span class="subscription-plans-page__feature-text">{{ $feature }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>

                            <div class="subscription-plans-page__plan-actions" aria-label="Plan actions">
                                <button
                                    class="subscription-plans-page__edit-btn subscription-plans-page__edit-btn--{{ $plan['state'] }}"
                                    type="button"
                                    onclick="return false;"
                                >
                                    Edit
                                </button>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>

            <section class="subscription-plans-page__comparison" aria-label="Plan comparison">
                <div class="subscription-plans-page__section-head subscription-plans-page__section-head--tight">
                    <h2 class="subscription-plans-page__section-title">Comparison</h2>
                    <p class="subscription-plans-page__section-subtitle">
                        A quick admin view of tier limits and capabilities.
                    </p>
                </div>

                <div class="subscription-plans-page__table-wrap">
                    <table class="subscription-plans-page__table">
                        <thead>
                            <tr>
                                <th>Feature</th>
                                <th>
                                    <div class="subscription-plans-page__table-tier">
                                        Basic
                                        <span class="admin-dashboard__badge admin-dashboard__badge--success">Active</span>
                                    </div>
                                </th>
                                <th>
                                    <div class="subscription-plans-page__table-tier">
                                        Professional
                                        <span class="admin-dashboard__badge admin-dashboard__badge--success">Active</span>
                                    </div>
                                </th>
                                <th>
                                    <div class="subscription-plans-page__table-tier">
                                        Enterprise
                                        <span class="admin-dashboard__badge admin-dashboard__badge--neutral">Inactive</span>
                                    </div>
                                </th>
                            </tr>
                        </thead>

                        <tbody>
                            <tr>
                                <td>Price</td>
                                <td>$19 / month</td>
                                <td>$49 / month</td>
                                <td>$99 / month</td>
                            </tr>
                            <tr>
                                <td>Storage limit</td>
                                <td>10 GB</td>
                                <td>50 GB</td>
                                <td>200 GB</td>
                            </tr>
                            <tr>
                                <td>Max patients</td>
                                <td>Up to 25</td>
                                <td>Up to 100</td>
                                <td>Unlimited (fair use)</td>
                            </tr>
                            <tr>
                                <td>Patient templates</td>
                                <td>Standard</td>
                                <td>Advanced</td>
                                <td>Custom workflows</td>
                            </tr>
                            <tr>
                                <td>Support</td>
                                <td>Standard queue</td>
                                <td>Priority support</td>
                                <td>SLA-backed</td>
                            </tr>
                            <tr>
                                <td>Admin reporting</td>
                                <td>Basic views</td>
                                <td>Extended visibility</td>
                                <td>Dedicated exports</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</x-filament::page>
