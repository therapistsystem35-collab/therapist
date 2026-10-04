<x-filament::page>
    @push('styles')
        <style nonce="{{ $cspNonce }}">
            .admin-analytics { --aa-bg:#fff;--aa-text:#111827;--aa-muted:#64748b;--aa-border:#e2e8f0;--aa-soft:#f8fafc;--aa-blue:#3e6ab3;--aa-green:#15803d;--aa-green-bg:#dcfce7;--aa-red:#b91c1c;--aa-red-bg:#fee2e2;--aa-grey-bg:#f1f5f9; container-type:inline-size;display:grid;gap:1.5rem;color:var(--aa-text) }
            .dark .admin-analytics { --aa-bg:#0f172a;--aa-text:#f8fafc;--aa-muted:#94a3b8;--aa-border:#293548;--aa-soft:#111c2f;--aa-green:#86efac;--aa-green-bg:#14532d66;--aa-red:#fca5a5;--aa-red-bg:#7f1d1d66;--aa-grey-bg:#334155 }
            .admin-analytics__header h1 { margin:0;font-size:1.65rem;font-weight:750;letter-spacing:-.025em }
            .admin-analytics__header p { margin:.25rem 0 0;color:var(--aa-muted);font-size:.875rem }
            .admin-analytics__panel { border:1px solid var(--aa-border);border-radius:1rem;background:var(--aa-bg);box-shadow:0 1px 2px rgb(15 23 42/.04) }
            .admin-analytics__filters { display:grid;gap:1rem;padding:1rem }
            .admin-analytics__presets { display:flex;flex-wrap:wrap;gap:.45rem }
            .admin-analytics__preset { border:1px solid var(--aa-border);border-radius:999px;background:var(--aa-bg);padding:.42rem .8rem;color:var(--aa-muted);font-size:.78rem;font-weight:650;cursor:pointer }
            .admin-analytics__preset.is-active { border-color:var(--aa-blue);background:color-mix(in srgb,var(--aa-blue) 12%,transparent);color:var(--aa-blue) }
            .admin-analytics__controls { display:grid;grid-template-columns:1fr;gap:.75rem }
            .admin-analytics__field { display:grid;gap:.35rem }
            .admin-analytics__field label,.admin-analytics__filter-title { color:var(--aa-muted);font-size:.7rem;font-weight:700;letter-spacing:.055em;text-transform:uppercase }
            .admin-analytics__field input,.admin-analytics__field select { min-height:2.4rem;border:1px solid var(--aa-border);border-radius:.55rem;background:var(--aa-bg);color:var(--aa-text);padding:.4rem .65rem;font-size:.82rem }
            .admin-analytics__compare { display:flex;align-items:center;gap:.5rem;color:var(--aa-text);font-size:.82rem }
            .admin-analytics__actions { display:flex;flex-wrap:wrap;align-items:end;gap:.55rem }
            .admin-analytics__button { min-height:2.4rem;border:1px solid var(--aa-blue);border-radius:.55rem;background:var(--aa-blue);color:#fff;padding:.45rem .9rem;font-size:.8rem;font-weight:700;cursor:pointer }
            .admin-analytics__button--secondary { background:var(--aa-bg);color:var(--aa-blue) }
            .admin-analytics__error { margin:.25rem 0 0;color:var(--aa-red);font-size:.76rem }
            .admin-analytics__section-head { display:flex;align-items:baseline;justify-content:space-between;gap:1rem;margin-bottom:.7rem }
            .admin-analytics__section-head h2 { margin:0;font-size:.8rem;font-weight:750;letter-spacing:.06em;text-transform:uppercase;color:var(--aa-muted) }
            .admin-analytics__section-head span { color:var(--aa-muted);font-size:.72rem }
            .admin-analytics__grid { display:grid;grid-template-columns:1fr;gap:.85rem }
            .admin-analytics__card { min-width:0;padding:1rem 1.05rem }
            .admin-analytics__card-head { display:flex;align-items:center;justify-content:space-between;gap:.5rem }
            .admin-analytics__label { color:var(--aa-muted);font-size:.74rem;font-weight:650 }
            .admin-analytics__badge { border-radius:999px;background:var(--aa-grey-bg);padding:.18rem .48rem;color:var(--aa-muted);font-size:.66rem;font-weight:700 }
            .admin-analytics__value { display:block;margin-top:.4rem;font-size:1.8rem;font-weight:750;letter-spacing:-.025em;font-variant-numeric:tabular-nums }
            .admin-analytics__change { display:inline-flex;align-items:center;margin-top:.5rem;border-radius:999px;background:var(--aa-grey-bg);padding:.2rem .5rem;color:var(--aa-muted);font-size:.7rem;font-weight:700 }
            .admin-analytics__change.is-up { background:var(--aa-green-bg);color:var(--aa-green) }
            .admin-analytics__change.is-down { background:var(--aa-red-bg);color:var(--aa-red) }
            .admin-analytics__detail { margin:.45rem 0 0;color:var(--aa-muted);font-size:.72rem }
            .admin-analytics__no-data { padding:1.5rem;text-align:center;color:var(--aa-muted);font-size:.84rem }
            .admin-analytics__skeleton { min-height:8.2rem;overflow:hidden;position:relative;background:var(--aa-soft) }
            .admin-analytics__skeleton::after { content:"";position:absolute;inset:0;transform:translateX(-100%);background:linear-gradient(90deg,transparent,rgb(148 163 184/.16),transparent);animation:admin-analytics-shimmer 1.25s infinite }
            @keyframes admin-analytics-shimmer { to { transform:translateX(100%) } }
            @media (prefers-reduced-motion:reduce) { .admin-analytics__skeleton::after { animation:none } }
            @container (min-width:42rem) { .admin-analytics__controls { grid-template-columns:repeat(2,minmax(0,1fr)) }.admin-analytics__grid { grid-template-columns:repeat(2,minmax(0,1fr)) } }
            @container (min-width:70rem) { .admin-analytics__controls { grid-template-columns:repeat(4,minmax(0,1fr)) }.admin-analytics__grid { grid-template-columns:repeat(4,minmax(0,1fr)) } }
        </style>
    @endpush

    <div class="admin-analytics">
        <header class="admin-analytics__header">
            <h1>Analytics</h1>
            <p>Business and platform performance in plain language.</p>
        </header>

        <section class="admin-analytics__panel admin-analytics__filters" aria-label="Analytics filters">
            <div>
                <span class="admin-analytics__filter-title">Date range</span>
                <div class="admin-analytics__presets" role="group" aria-label="Date range presets">
                    @foreach (['7_days' => '7 days', '30_days' => '30 days', '90_days' => '90 days', '12_months' => '12 months', 'custom' => 'Custom'] as $key => $label)
                        <button type="button" class="admin-analytics__preset {{ $period === $key ? 'is-active' : '' }}" wire:click="setPeriod('{{ $key }}')">{{ $label }}</button>
                    @endforeach
                </div>
            </div>

            <div class="admin-analytics__controls">
                @if ($period === 'custom')
                    <div class="admin-analytics__field">
                        <label for="admin-analytics-from">From</label>
                        <input id="admin-analytics-from" type="date" wire:model="dateFrom">
                        @error('dateFrom') <p class="admin-analytics__error">{{ $message }}</p> @enderror
                    </div>
                    <div class="admin-analytics__field">
                        <label for="admin-analytics-to">To</label>
                        <input id="admin-analytics-to" type="date" wire:model="dateTo">
                        @error('dateTo') <p class="admin-analytics__error">{{ $message }}</p> @enderror
                    </div>
                @endif
                <div class="admin-analytics__field">
                    <label for="admin-analytics-plan">Current plan</label>
                    <select id="admin-analytics-plan" wire:model="planId">
                        <option value="">All plans</option>
                        @foreach ($planOptions as $plan)
                            <option value="{{ $plan['id'] }}">{{ $plan['name'] }}</option>
                        @endforeach
                    </select>
                    @error('planId') <p class="admin-analytics__error">{{ $message }}</p> @enderror
                </div>
                <div class="admin-analytics__field">
                    <label for="admin-analytics-therapist">Therapist</label>
                    <select id="admin-analytics-therapist" wire:model="therapistId">
                        <option value="">All therapists</option>
                        @foreach ($therapistOptions as $therapist)
                            <option value="{{ $therapist['id'] }}">{{ $therapist['name'] }}</option>
                        @endforeach
                    </select>
                    @error('therapistId') <p class="admin-analytics__error">{{ $message }}</p> @enderror
                </div>
            </div>

            <label class="admin-analytics__compare">
                <input type="checkbox" wire:model="compare">
                Compare with the previous period
            </label>

            <div class="admin-analytics__actions">
                <button type="button" class="admin-analytics__button" wire:click="applyFilters">Apply filters</button>
                @if ($period === 'custom')
                    <button type="button" class="admin-analytics__button admin-analytics__button--secondary" wire:click="clearDateRange">Clear dates</button>
                @endif
                <x-physio.export-form
                    route="filament.admin.exports.analytics"
                    :fields="array_filter([
                        'period' => $period,
                        'date_from' => $dateFrom ?: null,
                        'date_to' => $dateTo ?: null,
                        'compare' => $compare ? '1' : '0',
                        'plan_id' => $planId ?: null,
                        'therapist_id' => $therapistId ?: null,
                    ], fn ($value) => $value !== null)"
                    button-class="admin-analytics__button admin-analytics__button--secondary"
                    label="Export CSV"
                />
            </div>
        </section>

        <section aria-labelledby="admin-analytics-overview-heading">
            <div class="admin-analytics__section-head">
                <h2 id="admin-analytics-overview-heading">Overview</h2>
                <span>{{ $this->cacheMeta['label'] }}</span>
            </div>

            @if (! $overviewReady)
                <div class="admin-analytics__grid" aria-label="Loading analytics overview" aria-busy="true">
                    @for ($i = 0; $i < 9; $i++)
                        <div class="admin-analytics__panel admin-analytics__skeleton"></div>
                    @endfor
                </div>
            @else
                <div class="admin-analytics__grid">
                    @foreach (($overview['current_state'] ?? []) as $card)
                        <article class="admin-analytics__panel admin-analytics__card">
                            <div class="admin-analytics__card-head">
                                <span class="admin-analytics__label">{{ $card['label'] }}</span>
                                @if ($card['current_badge']) <span class="admin-analytics__badge">Current</span> @endif
                            </div>
                            <strong class="admin-analytics__value">{{ number_format($card['value']) }}</strong>
                            @if (! $card['current_badge']) <span class="admin-analytics__change">Current total</span> @endif
                        </article>
                    @endforeach

                    @foreach (($overview['events'] ?? []) as $card)
                        <article class="admin-analytics__panel admin-analytics__card" @if($card['tooltip']) title="{{ $card['tooltip'] }}" @endif>
                            <span class="admin-analytics__label">{{ $card['label'] }}</span>
                            <strong class="admin-analytics__value">{{ $card['value'] === null ? '—' : number_format((float) $card['value'], $card['suffix'] === '%' ? 1 : 0).$card['suffix'] }}</strong>
                            @if ($card['change'])
                                <span class="admin-analytics__change is-{{ $card['change']['direction'] }}">
                                    @if ($card['change']['direction'] === 'up') ↑ @elseif ($card['change']['direction'] === 'down') ↓ @endif
                                    {{ $card['change']['label'] }}
                                </span>
                            @endif
                        </article>
                    @endforeach

                    @forelse (($overview['revenue'] ?? []) as $revenue)
                        <article class="admin-analytics__panel admin-analytics__card">
                            <span class="admin-analytics__label">Gross paid revenue · {{ $revenue['currency'] }}</span>
                            <strong class="admin-analytics__value">{{ number_format($revenue['amount'], 2) }} {{ $revenue['currency'] }}</strong>
                            @if ($revenue['change'])
                                <span class="admin-analytics__change is-{{ $revenue['change']['direction'] }}">
                                    @if ($revenue['change']['direction'] === 'up') ↑ @elseif ($revenue['change']['direction'] === 'down') ↓ @endif
                                    {{ $revenue['change']['label'] }}
                                </span>
                            @endif
                            <p class="admin-analytics__detail">Average per paying therapist: {{ number_format($revenue['average_per_paying_therapist'], 2) }} {{ $revenue['currency'] }}</p>
                        </article>
                    @empty
                        <article class="admin-analytics__panel admin-analytics__no-data">No paid revenue was recorded in this period.</article>
                    @endforelse

                    @foreach (($overview['refunds'] ?? []) as $refund)
                        <article class="admin-analytics__panel admin-analytics__card">
                            <span class="admin-analytics__label">Refunded · {{ $refund['currency'] }}</span>
                            <strong class="admin-analytics__value">{{ number_format($refund['amount'], 2) }} {{ $refund['currency'] }}</strong>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</x-filament::page>
