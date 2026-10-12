@php
    /** @var array|null $revenue */
    $currency = $revenue['currency'] ?? 'USD';
    $symbol = ['USD' => '$', 'EUR' => '€', 'GBP' => '£'][$currency] ?? null;
    $money = static function (float|int|null $value, bool $signed = false) use ($currency, $symbol): string {
        if ($value === null) {
            return '—';
        }
        $abs = abs((float) $value);
        $text = number_format($abs, $abs >= 1000 || floor($abs) == $abs ? 0 : 2);
        $text = $symbol !== null ? $symbol.$text : $text.' '.$currency;
        $sign = $value < 0 ? '−' : ($signed && $value > 0 ? '+' : '');

        return $sign.$text;
    };
    $format = static function (array $card) use ($money): string {
        return match ($card['format']) {
            'money' => $money($card['value'], $card['signed']),
            'percent' => $card['value'] === null ? '—' : number_format((float) $card['value'], 1).'%',
            default => number_format((float) $card['value']),
        };
    };
    $previousText = static function (array $card) use ($money): ?string {
        if ($card['previous'] === null) {
            return null;
        }

        return 'vs '.match ($card['format']) {
            'money' => $money($card['previous'], $card['signed']),
            'percent' => number_format((float) $card['previous'], 1).'%',
            default => number_format((float) $card['previous']),
        };
    };
    $tone = static function (?array $change): string {
        if ($change === null) {
            return '';
        }

        return $change['tone'] ?? match ($change['direction']) {
            'up' => 'good',
            'down' => 'bad',
            default => $change['direction'],
        };
    };
@endphp

<section class="admin-analytics__section" id="aa-revenue" aria-labelledby="aa-revenue-title" wire:key="aa-revenue-{{ $fingerprint }}">
    <header class="admin-analytics__section-head">
        <div>
            <h2 id="aa-revenue-title">Revenue &amp; retention</h2>
            <p>Recurring revenue from paying therapists. Demo payments are excluded, so trials and complimentary accounts are not revenue.</p>
        </div>
        @if ($revenue && $revenue['other_currencies'] !== [])
            <span class="admin-analytics__pill">Shown in {{ $currency }} &middot; also billed in {{ implode(', ', $revenue['other_currencies']) }}</span>
        @endif
    </header>

    @if (! $revenue)
        <div class="admin-analytics__revenue-grid">
            @for ($i = 0; $i < 8; $i++)
                <div class="admin-analytics__panel admin-analytics__skeleton admin-analytics__kpi-skeleton {{ $i < 4 ? 'is-hero' : '' }}" aria-busy="true"></div>
            @endfor
        </div>
    @elseif ($revenue['empty'])
        <div class="admin-analytics__panel admin-analytics__revenue-empty">
            <x-ui.empty-state title="No recurring revenue yet" description="No therapist has a real paid subscription for these filters. Demo payments do not count, so a test setup that only uses the demo provider shows nothing here." icon="banknotes" size="compact" />
        </div>
    @else
        <div class="admin-analytics__revenue-grid">
            @foreach ($revenue['cards'] as $card)
                @php $cardTone = $tone($card['change']); @endphp
                <article @class(['admin-analytics__panel', 'admin-analytics__kpi', 'is-hero' => $loop->index < 4]) data-card="{{ $card['key'] }}">
                    <span class="admin-analytics__label">
                        {{ $card['label'] }}
                        @if ($card['hint'])
                            <span class="admin-analytics__hint" tabindex="0" role="note" aria-label="{{ $card['hint'] }}" data-tip="{{ $card['hint'] }}">i</span>
                        @endif
                    </span>
                    <strong class="admin-analytics__value">{{ $format($card) }}</strong>
                    <div class="admin-analytics__kpi-meta">
                        @if ($card['change'])
                            <span class="admin-analytics__change is-{{ $card['change']['direction'] }} is-{{ $cardTone }}">
                                @if ($card['change']['direction'] === 'up') <span aria-hidden="true">&uarr;</span> @elseif ($card['change']['direction'] === 'down') <span aria-hidden="true">&darr;</span> @endif
                                {{ $card['format'] === 'money' && $card['signed'] ? $money($card['change']['absolute'], true) : $card['change']['label'] }}
                            </span>
                        @endif
                        @if ($previousText($card))
                            <span class="admin-analytics__vs">{{ $previousText($card) }}</span>
                        @elseif ($card['value'] === null)
                            <span class="admin-analytics__vs">Not enough data</span>
                        @endif
                    </div>
                    @if ($loop->index < 4)
                        @if ($card['spark'])
                            <div class="admin-analytics__spark" wire:ignore>
                                <canvas data-aa-spark data-section="revenue" data-card="{{ $card['key'] }}" role="img" aria-label="{{ $card['label'] }} trend"></canvas>
                            </div>
                        @else
                            <div class="admin-analytics__spark" aria-hidden="true"></div>
                        @endif
                    @endif
                </article>
            @endforeach
        </div>

        @php
            $m = $revenue['movements'];
            $r = $revenue['retention'];
            $closing = $revenue['cards'][0]['value'];
        @endphp
        <div class="admin-analytics__row">
            <x-admin.analytics-card class="admin-analytics__span-8" title="MRR movements" description="What changed recurring revenue in each bucket. Gains above the line, losses below, MRR at the end of each bucket as the line."
                :ready="true" :empty="$m['empty']" empty-title="No MRR movement" empty-text="No paid subscription started, changed or ended in this period." icon="arrows-up-down">
                <div class="admin-analytics__chart-body is-tall" wire:ignore>
                    <canvas data-aa-chart="mrr" data-section="revenue" role="img" aria-label="MRR movements and MRR over time"></canvas>
                </div>
            </x-admin.analytics-card>

            <x-admin.analytics-card class="admin-analytics__span-4" title="MRR bridge" description="From MRR at the start of the period to MRR now."
                :ready="true" :empty="false">
                <dl class="admin-analytics__bridge">
                    <div class="is-total"><dt>Starting MRR</dt><dd>{{ $money($r['opening_mrr']) }}</dd></div>
                    <div @class(['is-gain', 'is-zero' => $m['totals']['new'] == 0])><dt>New <small>{{ trans_choice(':count therapist|:count therapists', $m['counts']['new']) }}</small></dt><dd>{{ $money($m['totals']['new'], true) }}</dd></div>
                    <div @class(['is-gain', 'is-zero' => $m['totals']['expansion'] == 0])><dt>Expansion <small>upgrades</small></dt><dd>{{ $money($m['totals']['expansion'], true) }}</dd></div>
                    <div @class(['is-gain', 'is-zero' => $m['totals']['reactivation'] == 0])><dt>Reactivation <small>{{ trans_choice(':count therapist|:count therapists', $m['counts']['reactivation']) }}</small></dt><dd>{{ $money($m['totals']['reactivation'], true) }}</dd></div>
                    <div @class(['is-loss', 'is-zero' => $m['totals']['contraction'] == 0])><dt>Contraction <small>downgrades</small></dt><dd>{{ $money(-$m['totals']['contraction']) }}</dd></div>
                    <div @class(['is-loss', 'is-zero' => $m['totals']['churn'] == 0])><dt>Churn <small>{{ trans_choice(':count therapist|:count therapists', $m['counts']['churn']) }}</small></dt><dd>{{ $money(-$m['totals']['churn']) }}</dd></div>
                    <div class="is-total is-closing"><dt>MRR now</dt><dd>{{ $money($closing) }}</dd></div>
                </dl>
                <dl class="admin-analytics__mini-stats">
                    <div>
                        <dt>Cash collected</dt>
                        <dd>{{ $money($revenue['cash']['amount']) }}</dd>
                        @if ($revenue['cash']['change'])
                            <span class="admin-analytics__vs">{{ $revenue['cash']['change']['label'] }} vs {{ $money($revenue['cash']['previous']) }}</span>
                        @endif
                    </div>
                    <div>
                        <dt>Refunded</dt>
                        <dd @class(['is-negative' => $revenue['cash']['refunded'] > 0])>{{ $money($revenue['cash']['refunded']) }}</dd>
                    </div>
                </dl>
            </x-admin.analytics-card>
        </div>

        <div class="admin-analytics__row">
            <x-admin.analytics-card class="admin-analytics__span-6" title="Plan mix" description="Paying therapists and MRR by plan and billing period, as of now."
                :ready="true" :empty="$revenue['plan_mix']['rows'] === []" empty-title="No paying therapists" empty-text="Nobody is on a paid plan right now." icon="rectangle-stack">
                <div class="admin-analytics__table-wrap">
                    <table class="admin-analytics__table admin-analytics__table--bars">
                        <thead>
                            <tr><th scope="col">Plan</th><th scope="col">Billing</th><th scope="col" class="is-num">Therapists</th><th scope="col" class="is-num">MRR</th><th scope="col" class="is-share">Share of MRR</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($revenue['plan_mix']['rows'] as $row)
                                <tr>
                                    <td>{{ $row['plan'] }}</td>
                                    <td>{{ $row['billing'] }}</td>
                                    <td class="is-num">{{ number_format($row['therapists']) }}</td>
                                    <td class="is-num">{{ $money($row['mrr']) }}</td>
                                    <td class="is-share">
                                        <div class="admin-analytics__share-cell"><span class="admin-analytics__share"><span style="width: {{ max(2, $row['share']) }}%"></span></span><span class="admin-analytics__share-label">{{ number_format($row['share'], 1) }}%</span></div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-admin.analytics-card>

            <x-admin.analytics-card class="admin-analytics__span-6" title="Retention and conversion" description="How the therapists paying at the start of the period did, and how this period's trials converted."
                :ready="true" :empty="false">
                <div class="admin-analytics__stat-grid">
                    <div>
                        <span class="admin-analytics__label">Net revenue retention</span>
                        <strong>{{ $r['nrr'] === null ? '—' : number_format($r['nrr'], 1).'%' }}</strong>
                        <small>Includes upgrades and downgrades</small>
                    </div>
                    <div>
                        <span class="admin-analytics__label">Gross revenue retention</span>
                        <strong>{{ $r['grr'] === null ? '—' : number_format($r['grr'], 1).'%' }}</strong>
                        <small>Upgrades left out; 100% means nothing lost</small>
                    </div>
                    <div>
                        <span class="admin-analytics__label">Therapist churn</span>
                        <strong>{{ $r['logo_churn'] === null ? '—' : number_format($r['logo_churn'], 1).'%' }}</strong>
                        <small>{{ $r['paying_open'] > 0 ? $r['churned'].' of '.$r['paying_open'].' who were paying at the start' : 'Nobody was paying at the start' }}</small>
                    </div>
                    <div>
                        <span class="admin-analytics__label">Trial to paid</span>
                        <strong>{{ $revenue['trial']['rate'] === null ? '—' : number_format($revenue['trial']['rate'], 1).'%' }}</strong>
                        <small>
                            @if ($revenue['trial']['started'] > 0)
                                {{ $revenue['trial']['converted'] }} of {{ $revenue['trial']['started'] }} trials started in this period
                                @if ($revenue['trial']['median_days'] !== null)
                                    &middot; median {{ trans_choice(':count day|:count days', $revenue['trial']['median_days']) }} to pay
                                @endif
                            @else
                                No trial started in this period
                            @endif
                        </small>
                    </div>
                </div>
            </x-admin.analytics-card>
        </div>

        @php $cohorts = $revenue['cohorts']; @endphp
        <div class="admin-analytics__row">
            <x-admin.analytics-card class="admin-analytics__span-12" title="Paid cohorts" description="Therapists grouped by the month of their first payment, and the share still paying at the end of each later month. Last 12 months; the date range does not apply."
                :ready="true" :empty="$cohorts['rows'] === []" empty-title="No paid cohorts" empty-text="No therapist made a first payment in the last 12 months." icon="table-cells">
                <div class="admin-analytics__table-wrap" role="region" aria-label="Paid cohort retention" tabindex="0">
                    <table class="admin-analytics__table admin-analytics__cohort">
                        <thead>
                            <tr>
                                <th scope="col">First paid</th>
                                <th scope="col" class="is-num">Therapists</th>
                                @for ($i = 0; $i < $cohorts['columns']; $i++)
                                    <th scope="col" class="is-num">Month {{ $i }}</th>
                                @endfor
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($cohorts['rows'] as $row)
                                <tr>
                                    <th scope="row">{{ $row['label'] }}</th>
                                    <td class="is-num">{{ number_format($row['size']) }}</td>
                                    @for ($i = 0; $i < $cohorts['columns']; $i++)
                                        @php $cell = $row['cells'][$i] ?? null; @endphp
                                        @if ($cell === null)
                                            <td class="is-blank" aria-label="Not reached yet"></td>
                                        @else
                                            <td class="admin-analytics__cohort-cell is-l{{ (int) min(5, ceil($cell['percent'] / 20)) }}" title="{{ $cell['count'] }} of {{ $row['size'] }} still paying">{{ number_format($cell['percent'], 0) }}%</td>
                                        @endif
                                    @endfor
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-admin.analytics-card>
        </div>
    @endif
</section>
