<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/billing.css') }}" rel="stylesheet">

    <div class="physio-billing">
        <div class="physio-billing__stats">
            <article class="physio-billing__stat-card">
                <div class="physio-billing__stat-head">
                    <p class="physio-billing__stat-label">Total paid</p>
                    <span class="physio-billing__stat-icon">
                        <x-heroicon-o-banknotes class="size-4" />
                    </span>
                </div>
                <p class="physio-billing__stat-value">{{ $this->billingStats['total_paid_formatted'] }}</p>
                <p class="physio-billing__stat-caption">Successful payments</p>
            </article>

            <article class="physio-billing__stat-card">
                <div class="physio-billing__stat-head">
                    <p class="physio-billing__stat-label">Paid payments</p>
                    <span class="physio-billing__stat-icon physio-billing__stat-icon--success">
                        <x-heroicon-o-check-circle class="size-4" />
                    </span>
                </div>
                <p class="physio-billing__stat-value">{{ number_format($this->billingStats['paid_count']) }}</p>
                <p class="physio-billing__stat-caption">Completed transactions</p>
            </article>

            <article class="physio-billing__stat-card">
                <div class="physio-billing__stat-head">
                    <p class="physio-billing__stat-label">Failed payments</p>
                    <span class="physio-billing__stat-icon physio-billing__stat-icon--danger">
                        <x-heroicon-o-x-circle class="size-4" />
                    </span>
                </div>
                <p class="physio-billing__stat-value">{{ number_format($this->billingStats['failed_count']) }}</p>
                <p class="physio-billing__stat-caption">Unsuccessful attempts</p>
            </article>

            <article class="physio-billing__stat-card">
                <div class="physio-billing__stat-head">
                    <p class="physio-billing__stat-label">Outstanding</p>
                    <span class="physio-billing__stat-icon physio-billing__stat-icon--warning">
                        <x-heroicon-o-clock class="size-4" />
                    </span>
                </div>
                <p class="physio-billing__stat-value">{{ number_format($this->billingStats['outstanding_count']) }}</p>
                <p class="physio-billing__stat-caption">Pending or overdue</p>
            </article>
        </div>

        <section class="physio-billing__history">
            <div class="physio-billing__history-head">
                <h2 class="physio-billing__history-title">Payment history</h2>
                <p class="physio-billing__history-subtitle">All subscription charges for your account.</p>
            </div>

            @livewire(\App\Filament\Physio\Livewire\TherapistPaymentsTable::class)
        </section>
    </div>
</x-filament::page>
