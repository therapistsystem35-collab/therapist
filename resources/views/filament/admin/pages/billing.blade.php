<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/billing.css') }}" rel="stylesheet">

    <div class="admin-page-shell">
        <div class="admin-page-shell__card billing-page">
            <header class="billing-page__header">
                <div>
                    <h1 class="billing-page__title">Billing</h1>
                    <p class="billing-page__subtitle">
                        Track therapist payments, subscription charges, and renewal timelines from one place.
                    </p>
                </div>

                <div class="billing-page__header-meta" aria-label="Billing context">
                    <span class="billing-page__hint-pill">Finance view</span>
                    <span class="billing-page__hint-dot" aria-hidden="true">•</span>
                    <span class="billing-page__hint-text">Last 30 days (UI)</span>
                </div>
            </header>

            <section class="billing-page__summary" aria-label="Billing summary cards">
                <article class="billing-page__summary-card billing-page__summary-card--revenue">
                    <div class="billing-page__summary-top">
                        <div class="billing-page__summary-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 1v22"></path>
                                <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7H14a3.5 3.5 0 0 1 0 7H6"></path>
                            </svg>
                        </div>
                        <span class="admin-dashboard__badge admin-dashboard__badge--neutral">Monthly</span>
                    </div>
                    <p class="billing-page__summary-label">Total monthly revenue</p>
                    <p class="billing-page__summary-value">$8,420.00</p>
                    <p class="billing-page__summary-meta">Based on active subscriptions</p>
                </article>

                <article class="billing-page__summary-card billing-page__summary-card--paid">
                    <div class="billing-page__summary-top">
                        <div class="billing-page__summary-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M20 6 9 17l-5-5"></path>
                            </svg>
                        </div>
                        <span class="admin-dashboard__badge admin-dashboard__badge--success">Paid</span>
                    </div>
                    <p class="billing-page__summary-label">Paid subscriptions</p>
                    <p class="billing-page__summary-value">56</p>
                    <p class="billing-page__summary-meta">Payments completed</p>
                </article>

                <article class="billing-page__summary-card billing-page__summary-card--unpaid">
                    <div class="billing-page__summary-top">
                        <div class="billing-page__summary-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 1v22"></path>
                                <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7H14a3.5 3.5 0 0 1 0 7H6"></path>
                                <path d="M3 7h18"></path>
                            </svg>
                        </div>
                        <span class="admin-dashboard__badge admin-dashboard__badge--warning">Unpaid</span>
                    </div>
                    <p class="billing-page__summary-label">Unpaid subscriptions</p>
                    <p class="billing-page__summary-value">9</p>
                    <p class="billing-page__summary-meta">Pending collection</p>
                </article>

                <article class="billing-page__summary-card billing-page__summary-card--failed">
                    <div class="billing-page__summary-top">
                        <div class="billing-page__summary-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 9v4"></path>
                                <path d="M12 17h.01"></path>
                                <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"></path>
                            </svg>
                        </div>
                        <span class="admin-dashboard__badge admin-dashboard__badge--danger">Failed</span>
                    </div>
                    <p class="billing-page__summary-label">Failed payments</p>
                    <p class="billing-page__summary-value">3</p>
                    <p class="billing-page__summary-meta">Needs follow-up</p>
                </article>
            </section>

            <section class="billing-page__filters" aria-label="Billing filters">
                <div class="billing-page__filter billing-page__filter--search">
                    <label class="billing-page__label" for="billing-search">Search</label>
                    <input
                        id="billing-search"
                        name="search"
                        type="search"
                        class="billing-page__input"
                        placeholder="Search therapist name or email..."
                    />
                </div>

                <div class="billing-page__filter">
                    <label class="billing-page__label" for="billing-status">Payment status</label>
                    <select id="billing-status" class="billing-page__select">
                        <option>All statuses</option>
                        <option>Paid</option>
                        <option>Pending</option>
                        <option>Failed</option>
                        <option>Overdue</option>
                    </select>
                </div>

                <div class="billing-page__filter">
                    <label class="billing-page__label" for="billing-plan">Plan</label>
                    <select id="billing-plan" class="billing-page__select">
                        <option>All plans</option>
                        <option>Basic</option>
                        <option>Professional</option>
                        <option>Enterprise</option>
                    </select>
                </div>
            </section>

            @php
                $rows = [
                    [
                        'therapist' => 'Dr. Maya Chen',
                        'email' => 'maya.chen@example.com',
                        'initials' => 'MC',
                        'plan' => 'Professional',
                        'amount' => '$49.00',
                        'status' => 'Paid',
                        'billing_date' => '2026-03-01',
                        'renewal_date' => '2026-04-01',
                    ],
                    [
                        'therapist' => 'Dr. Ethan Brooks',
                        'email' => 'ethan.brooks@example.com',
                        'initials' => 'EB',
                        'plan' => 'Basic',
                        'amount' => '$19.00',
                        'status' => 'Pending',
                        'billing_date' => '2026-03-02',
                        'renewal_date' => '2026-04-02',
                    ],
                    [
                        'therapist' => 'Dr. Sofia Alvarez',
                        'email' => 'sofia.alvarez@example.com',
                        'initials' => 'SA',
                        'plan' => 'Enterprise',
                        'amount' => '$99.00',
                        'status' => 'Overdue',
                        'billing_date' => '2026-02-20',
                        'renewal_date' => '2026-03-20',
                    ],
                    [
                        'therapist' => 'Dr. Noah Patel',
                        'email' => 'noah.patel@example.com',
                        'initials' => 'NP',
                        'plan' => 'Professional',
                        'amount' => '$49.00',
                        'status' => 'Failed',
                        'billing_date' => '2026-03-05',
                        'renewal_date' => '2026-04-05',
                    ],
                    [
                        'therapist' => 'Dr. Grace Kim',
                        'email' => 'grace.kim@example.com',
                        'initials' => 'GK',
                        'plan' => 'Basic',
                        'amount' => '$19.00',
                        'status' => 'Paid',
                        'billing_date' => '2026-03-03',
                        'renewal_date' => '2026-04-03',
                    ],
                ];

                $statusToBadge = function (string $status): string {
                    return match ($status) {
                        'Paid' => 'success',
                        'Pending' => 'neutral',
                        'Overdue' => 'warning',
                        default => 'danger', // Failed
                    };
                };
            @endphp

            <section class="billing-page__table-section" aria-label="Billing table">
                <div class="billing-page__table-wrap">
                    <table class="billing-page__table">
                        <thead>
                            <tr>
                                <th>Therapist</th>
                                <th>Plan</th>
                                <th>Amount</th>
                                <th>Payment Status</th>
                                <th>Billing Date</th>
                                <th>Renewal Date</th>
                                <th class="billing-page__actions-col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $r)
                                <tr>
                                    <td>
                                        <div class="billing-page__therapist">
                                            <span class="billing-page__avatar" aria-hidden="true">{{ $r['initials'] }}</span>
                                            <div class="billing-page__therapist-meta">
                                                <p class="billing-page__therapist-name">{{ $r['therapist'] }}</p>
                                                <p class="billing-page__therapist-email">{{ $r['email'] }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="billing-page__plan-chip billing-page__plan-chip--{{ $r['plan'] }}">
                                            {{ $r['plan'] }}
                                        </span>
                                    </td>
                                    <td><strong class="billing-page__amount">{{ $r['amount'] }}</strong></td>
                                    <td>
                                        <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusToBadge($r['status']) }}">
                                            {{ $r['status'] }}
                                        </span>
                                    </td>
                                    <td>{{ $r['billing_date'] }}</td>
                                    <td>{{ $r['renewal_date'] }}</td>
                                    <td class="billing-page__actions-col">
                                        <details class="billing-page__actions">
                                            <summary class="billing-page__actions-trigger" aria-label="Actions">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M5 12h.01"></path>
                                                    <path d="M12 12h.01"></path>
                                                    <path d="M19 12h.01"></path>
                                                </svg>
                                            </summary>
                                            <div class="billing-page__actions-panel" role="menu" aria-label="Billing actions">
                                                <a class="billing-page__action-item" href="#" onclick="return false;">View invoice</a>
                                                <a class="billing-page__action-item" href="#" onclick="return false;">View therapist</a>
                                                <a class="billing-page__action-item billing-page__action-item--notice" href="#" onclick="return false;">Resend notice</a>
                                            </div>
                                        </details>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</x-filament::page>
