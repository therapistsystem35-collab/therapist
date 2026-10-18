@php
    $patients = $this->usageStats['patients'];
    $storage = $this->usageStats['storage'];
    $patientCapacity = $this->patientCapacity;
    $newPatients = (int) array_sum($this->usageTrends['patients']['values'] ?? []);
    $patientMeterWidth = ($patients['used'] ?? 0) > 0 && ($patients['percent'] ?? null) !== null
        ? max(2, (float) $patients['percent'])
        : (float) ($patients['percent'] ?? 0);
    $storageMeterWidth = ($storage['used_bytes'] ?? 0) > 0 && ($storage['percent'] ?? null) !== null
        ? max(2, (float) $storage['percent'])
        : (float) ($storage['percent'] ?? 0);
@endphp

<div class="physio-subscription-overview" aria-label="Subscription overview">
    @include('filament.physio.pages.partials.current-subscription-banner', [
        'accountContext' => $accountContext,
        'plansPurchaseEnabled' => $plansPurchaseEnabled ?? true,
    ])

    <section class="physio-subscription-usage" aria-labelledby="physio-subscription-usage-heading">
        <div class="physio-subscription-section-heading">
            <div>
                <h2 id="physio-subscription-usage-heading" class="physio-subscription-section-heading__title">Usage</h2>
                <p class="physio-subscription-section-heading__copy">Your current plan capacity at a glance.</p>
            </div>
        </div>

        <div class="physio-subscription-usage__grid">
            <article class="physio-subscription-usage__card">
                <div class="physio-subscription-usage__card-head">
                    <div>
                        <p class="physio-subscription-usage__label">Patients</p>
                        <p class="physio-subscription-usage__value">{{ $patients['summary_label'] }}</p>
                    </div>
                    <span class="physio-subscription-usage__icon" aria-hidden="true"><x-heroicon-o-users /></span>
                </div>

                @if ($patients['is_unlimited'])
                    <p class="physio-subscription-usage__caption">No patient limit on your account.</p>
                @elseif ($patients['percent'] !== null)
                    <div class="physio-subscription-usage__meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $patients['percent'] }}" aria-label="Patient capacity used">
                        <span class="physio-subscription-usage__meter-fill" style="width: {{ $patientMeterWidth }}%"></span>
                    </div>
                    <p class="physio-subscription-usage__caption">
                        @if (($patientCapacity['extra'] ?? 0) > 0 && $patientCapacity['base'] !== null)
                            {{ number_format((int) $patientCapacity['base']) }} plan + {{ number_format((int) $patientCapacity['extra']) }} extra
                        @else
                            {{ $patients['percent'] }}% of your patient limit
                        @endif
                    </p>
                @else
                    <p class="physio-subscription-usage__caption">{{ $patients['used_label'] }} patients on your account.</p>
                @endif

                <p class="physio-subscription-usage__stat"><strong>{{ number_format($newPatients) }}</strong> new {{ $newPatients === 1 ? 'patient' : 'patients' }} in the last 30 days</p>
            </article>

            <article class="physio-subscription-usage__card">
                <div class="physio-subscription-usage__card-head">
                    <div>
                        <p class="physio-subscription-usage__label">Storage</p>
                        <p class="physio-subscription-usage__value">{{ $storage['summary_label'] }}</p>
                    </div>
                    <span class="physio-subscription-usage__icon" aria-hidden="true"><x-heroicon-o-circle-stack /></span>
                </div>

                @if ($storage['is_unlimited'])
                    <p class="physio-subscription-usage__caption">No storage limit on your account.</p>
                @elseif ($storage['percent'] !== null)
                    <div class="physio-subscription-usage__meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $storage['percent'] }}" aria-label="Storage capacity used">
                        <span class="physio-subscription-usage__meter-fill" style="width: {{ $storageMeterWidth }}%"></span>
                    </div>
                    <p class="physio-subscription-usage__caption">{{ $storage['percent'] }}% of your storage limit</p>
                @else
                    <p class="physio-subscription-usage__caption">{{ $storage['used_label'] }} used.</p>
                @endif
            </article>
        </div>
    </section>
</div>
