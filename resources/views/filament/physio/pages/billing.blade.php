<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/billing.css') }}" rel="stylesheet">

    <div class="billing-page">
        <div class="billing-header">
            <p>Manage your subscription and payment history.</p>
        </div>

        <div class="billing-grid">
            <div class="subscription-card card-surface">
                <div class="card-heading">
                    <span class="eyebrow">Subscription</span>
                    <h2>Current Plan</h2>
                </div>
                <div class="plan-info">
                    <div class="plan-headline">
                        <p class="plan-name">Professional Plan</p>
                        <span class="status-badge active">Active</span>
                    </div>
                    <p class="plan-price">$30<span>/month</span></p>
                    <p class="plan-caption">Best for solo therapists managing sessions, billing, and follow-ups.</p>
                </div>
                <div class="plan-details">
                    <div class="detail-item">
                        <span class="detail-label">Billing cycle</span>
                        <span class="detail-value">Monthly</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Next charge date</span>
                        <span class="detail-value">April 1, 2026</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Auto-renew</span>
                        <span class="detail-value enabled">Enabled</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Account type</span>
                        <span class="detail-value">Therapist Account</span>
                    </div>
                </div>
                <div class="plan-footer">
                    <button type="button" class="pay-btn">Manage Subscription</button>
                    <p class="security-note">Secure payments protected with encrypted billing and card tokenization.</p>
                </div>
            </div>

            <div class="payment-method card-surface">
                <div class="card-heading">
                    <span class="eyebrow">Billing setup</span>
                    <h2>Payment Method</h2>
                </div>
                <div class="card-box">
                    <div class="visa-icon">VISA</div>
                    <div class="card-details">
                        <span class="payment-label">Default payment method</span>
                        <p class="card-number">Visa ending in 4587</p>
                        <p class="card-meta">**** **** **** 4587</p>
                        <p class="card-expiry">Expires 09/28</p>
                    </div>
                    <button type="button" class="update-card">Update Plan</button>
                </div>
                <div class="trust-indicator">
                    <span class="trust-dot"></span>
                    <p>Secure payments. Your card details are stored safely and used only for subscription renewals.</p>
                </div>
            </div>
        </div>

        <div class="billing-history card-surface">
            <div class="card-heading">
                <span class="eyebrow">Transactions</span>
                <h2>Payment History</h2>
            </div>
            <div class="table-wrap">
                <table class="billing-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Invoice</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>March 1, 2026</td>
                            <td>$30</td>
                            <td><span class="status-badge paid">Paid</span></td>
                            <td>
                                <button type="button" class="download-btn">
                                    <svg viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M12 3v10m0 0 4-4m-4 4-4-4M5 15v3a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                    <span>Invoice</span>
                                </button>
                            </td>
                        </tr>
                        <tr>
                            <td>February 1, 2026</td>
                            <td>$30</td>
                            <td><span class="status-badge paid">Paid</span></td>
                            <td>
                                <button type="button" class="download-btn">
                                    <svg viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M12 3v10m0 0 4-4m-4 4-4-4M5 15v3a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                    <span>Invoice</span>
                                </button>
                            </td>
                        </tr>
                        <tr>
                            <td>January 1, 2026</td>
                            <td>$30</td>
                            <td><span class="status-badge paid">Paid</span></td>
                            <td>
                                <button type="button" class="download-btn">
                                    <svg viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M12 3v10m0 0 4-4m-4 4-4-4M5 15v3a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                    <span>Invoice</span>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament::page>
