{{--
    Clinical insights slot: pain relief within a session vs change across a
    case (AnalyticsService::getClinicalPainChange()). Synchronous, like the
    card it replaced, so it needs no reserved height.

    Below each figure's minimum sample the card shows the count and no number,
    exactly as the no-show panel does. The copy stays inside what a 0–10
    self-reported pain score supports: it describes how pain moved, not
    function, recovery, or what caused the change.

    @param array<string, mixed>|null $pain
    @param string|null               $planName  for the locked state
--}}
<div class="analytics-card analytics-chart-card analytics-pain-card">
    <span class="analytics-eyebrow">Clinical insights</span>
    <div class="analytics-pain-card__heading">
        <h2 class="analytics-chart-title">Pain relief vs lasting change</h2>
        @component('filament.physio.pages.partials.analytics-info-tip', [
            'tipId' => 'analytics-pain-change-tip',
            'label' => 'About pain relief vs lasting change',
            'class' => 'analytics-pain-card__info-tip',
            'bubbleClass' => 'analytics-info-tip__bubble--end',
        ])
            Pain scores recorded before and after sessions.
        @endcomponent
    </div>

    @if ($pain === null)
        @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $planName, 'height' => 180])
    @elseif (! ($pain['has_data'] ?? false))
        @include('filament.physio.pages.partials.analytics-chart-empty', [
            'height' => 180,
            'icon' => 'trending-down',
            'title' => 'No scored sessions in this period',
            'description' => 'Record pain before and after a session to see it here.',
        ])
    @else
        @php
            // Precomputed: a Blade directive glued to a word ("sessions@if")
            // is not compiled, it renders as literal text.
            $reliefNeeds = $pain['relief'] === null ? ' (a figure needs '.$pain['min_sessions'].')' : '';
            $lastingNeeds = $pain['lasting'] === null ? ' (a figure needs '.$pain['min_cases'].')' : '';
            $painMax = max(1, (float) ($pain['relief'] ?? 0), (float) ($pain['lasting'] ?? 0));
            $reliefShare = $pain['relief'] !== null ? min(100, max(0, ((float) $pain['relief'] / $painMax) * 100)) : 0;
            $lastingShare = $pain['lasting'] !== null ? min(100, max(0, ((float) $pain['lasting'] / $painMax) * 100)) : 0;
        @endphp
        <div class="analytics-pain-card__pair">
            <div class="analytics-pain-card__metric">
                <p class="analytics-pain-card__label">Session change</p>
                @if ($pain['relief'] !== null)
                    <p class="analytics-pain-card__value">
                        {{ number_format((float) $pain['relief'], 1) }} <span class="analytics-pain-card__unit">points</span>
                    </p>
                @else
                    <p class="analytics-pain-card__value analytics-pain-card__value--pending">Not enough sessions yet</p>
                @endif
                <p class="analytics-pain-card__meta">
                    {{ $pain['relief_sessions'] }} {{ \Illuminate\Support\Str::plural('session', $pain['relief_sessions']) }}{{ $reliefNeeds }}
                </p>
            </div>
            <div class="analytics-pain-card__metric">
                <p class="analytics-pain-card__label">Case change</p>
                @if ($pain['lasting'] !== null)
                    <p class="analytics-pain-card__value">
                        {{ number_format((float) $pain['lasting'], 1) }} <span class="analytics-pain-card__unit">points</span>
                    </p>
                @else
                    <p class="analytics-pain-card__value analytics-pain-card__value--pending">Not enough cases yet</p>
                @endif
                <p class="analytics-pain-card__meta">
                    {{ $pain['lasting_cases'] }} {{ \Illuminate\Support\Str::plural('case', $pain['lasting_cases']) }}{{ $lastingNeeds }}
                </p>
            </div>
        </div>

        @if ($pain['relief'] !== null || $pain['lasting'] !== null)
            <div class="analytics-pain-card__comparison" aria-label="Pain change comparison">
                <div class="analytics-pain-card__comparison-row">
                    <span>Session</span>
                    <span class="analytics-pain-card__comparison-track" aria-hidden="true">
                        <span class="analytics-pain-card__comparison-fill" style="width: {{ $reliefShare }}%"></span>
                    </span>
                    <strong>{{ $pain['relief'] !== null ? number_format((float) $pain['relief'], 1) : '—' }}</strong>
                </div>
                <div class="analytics-pain-card__comparison-row">
                    <span>Case</span>
                    <span class="analytics-pain-card__comparison-track" aria-hidden="true">
                        <span class="analytics-pain-card__comparison-fill analytics-pain-card__comparison-fill--case" style="width: {{ $lastingShare }}%"></span>
                    </span>
                    <strong>{{ $pain['lasting'] !== null ? number_format((float) $pain['lasting'], 1) : '—' }}</strong>
                </div>
            </div>
        @endif

    @endif
</div>
