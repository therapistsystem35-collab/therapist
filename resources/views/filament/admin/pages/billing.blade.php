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
                    <span class="billing-page__stat-icon">
                        <x-heroicon-o-banknotes class="size-4" />
                    </span>
                </div>
                <p class="billing-page__stat-value">{{ $this->billingStats['total_paid_formatted'] }}</p>
            </article>

            <article class="billing-page__stat-card">
                <div class="billing-page__stat-head">
                    <p class="billing-page__stat-label">Paid payments</p>
                    <span class="billing-page__stat-icon billing-page__stat-icon--success">
                        <x-heroicon-o-check-circle class="size-4" />
                    </span>
                </div>
                <p class="billing-page__stat-value">{{ number_format($this->billingStats['paid_count']) }}</p>
            </article>

            <article class="billing-page__stat-card">
                <div class="billing-page__stat-head">
                    <p class="billing-page__stat-label">Failed payments</p>
                    <span class="billing-page__stat-icon billing-page__stat-icon--danger">
                        <x-heroicon-o-x-circle class="size-4" />
                    </span>
                </div>
                <p class="billing-page__stat-value">{{ number_format($this->billingStats['failed_count']) }}</p>
            </article>

            <article class="billing-page__stat-card">
                <div class="billing-page__stat-head">
                    <p class="billing-page__stat-label">Outstanding</p>
                    <span class="billing-page__stat-icon billing-page__stat-icon--warning">
                        <x-heroicon-o-clock class="size-4" />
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
