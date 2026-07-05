<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/billing.css') }}" rel="stylesheet">

    <div class="billing-page" x-data @click.window="if (! $event.target.closest('.billing-page__actions')) { $el.querySelectorAll('details.billing-page__actions[open]').forEach((menu) => menu.removeAttribute('open')); }">
        <x-ui.admin-page-header
            title="Billing"
            subtitle="Track therapist payments and subscription charges across the platform."
        />

        <section class="billing-page__stats" aria-label="Billing summary cards">
            <article class="billing-page__stat-card">
                <div class="billing-page__stat-head">
                    <p class="billing-page__stat-label">Total paid</p>
                    <span class="billing-page__stat-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125H18.75v-3.379c0-.621-.504-1.125-1.125-1.125h-1.5a1.125 1.125 0 0 0-1.125 1.125v3.379H6.75v-3.379c0-.621-.504-1.125-1.125-1.125h-1.5a1.125 1.125 0 0 0-1.125 1.125v3.379H2.25V6Z" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                </div>
                <p class="billing-page__stat-value">{{ $this->billingStats['total_paid_formatted'] }}</p>
            </article>

            <article class="billing-page__stat-card">
                <div class="billing-page__stat-head">
                    <p class="billing-page__stat-label">Paid payments</p>
                    <span class="billing-page__stat-icon billing-page__stat-icon--success" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                </div>
                <p class="billing-page__stat-value">{{ number_format($this->billingStats['paid_count']) }}</p>
            </article>

            <article class="billing-page__stat-card">
                <div class="billing-page__stat-head">
                    <p class="billing-page__stat-label">Failed payments</p>
                    <span class="billing-page__stat-icon billing-page__stat-icon--danger" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path d="m9.75 9.75 4.5 4.5m0-4.5-4.5 4.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                </div>
                <p class="billing-page__stat-value">{{ number_format($this->billingStats['failed_count']) }}</p>
            </article>

            <article class="billing-page__stat-card">
                <div class="billing-page__stat-head">
                    <p class="billing-page__stat-label">Outstanding</p>
                    <span class="billing-page__stat-icon billing-page__stat-icon--warning" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                </div>
                <p class="billing-page__stat-value">{{ number_format($this->billingStats['outstanding_count']) }}</p>
            </article>
        </section>

        <section class="billing-page__table-section" aria-label="Billing payments table">
            @livewire(\App\Filament\Admin\Livewire\AdminPaymentsTable::class)
        </section>
    </div>
</x-filament::page>
