{{--
    Analysis page — attendance section: no-show rate heatmap (weekday × hour)
    and booking lead time distribution. Expects the parent view's
    $noShowBySlot, $bookingLeadTime, $canNoShowBySlot, $canBookingLeadTime,
    $chartsReady and $chartsRevision.

    Before the deferred chart pack lands, each card renders its summary line
    as an invisible placeholder so the card is already its final height — the
    page used to jump when the line appeared.
--}}
<div class="analytics-two-col analytics-two-col--equal">
    <div class="analytics-card analytics-chart-card analytics-noshow-card">
        <span class="analytics-eyebrow">Attendance</span>
        <h2 class="analytics-chart-title">
            No-show rate by weekday and hour
            @component('filament.physio.pages.partials.analytics-info-tip', [
                'tipId' => 'analytics-noshow-slot-tip',
                'label' => 'About no-show rate by weekday and hour',
            ])
                Missed appointments by weekday and start hour.
                Hatched cells have fewer than {{ $noShowBySlot['min_sample'] ?? \App\Domains\Analytics\Physio\Services\AnalyticsService::NO_SHOW_MIN_SAMPLE }} appointments.
            @endcomponent
        </h2>
        @if ($canNoShowBySlot)
            @unless ($chartsReady)
                <p class="analytics-noshow-summary analytics-summary-placeholder" aria-hidden="true">&nbsp;</p>
            @endunless
            @if ($chartsReady && ($noShowBySlot['has_data'] ?? false))
                <p class="analytics-noshow-summary">
                    @if ($noShowBySlot['overall_rate'] !== null)
                        <strong>{{ $noShowBySlot['overall_rate'] }}%</strong> overall
                        · {{ $noShowBySlot['missed'] }} missed of {{ $noShowBySlot['rated'] }}
                    @else
                        <strong>Not enough completed or missed appointments to calculate</strong>
                        · {{ $noShowBySlot['missed'] }} missed of {{ $noShowBySlot['rated'] }}
                        (a rate needs {{ $noShowBySlot['min_sample'] }})
                    @endif
                </p>
                <div class="analytics-heatmap-scroll" wire:key="noshow-heatmap-{{ $chartsRevision }}">
                    <table class="analytics-heatmap">
                        <caption class="analytics-sr-only">No-show rate by weekday and start hour</caption>
                        <thead>
                            <tr>
                                <th scope="col"><span class="analytics-sr-only">Day</span></th>
                                @foreach ($noShowBySlot['hours'] as $hour)
                                    <th scope="col">{{ $hour['label'] }}</th>
                                @endforeach
                                <th scope="col">Day</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($noShowBySlot['rows'] as $row)
                                <tr>
                                    <th scope="row">{{ $row['day'] }}</th>
                                    @foreach ($row['cells'] as $cellIndex => $cell)
                                        @php
                                            $cellHour = $noShowBySlot['hours'][$cellIndex]['label'] ?? '';
                                            $cellName = $cell['rated'] > 0
                                                ? $row['day'].' '.$cellHour.': '.$cell['missed'].' missed of '.$cell['rated']
                                                    .($cell['rate'] !== null ? ', '.$cell['rate'].'% no-show' : ', too few for a rate')
                                                : $row['day'].' '.$cellHour.': no appointments';
                                        @endphp
                                        <td
                                            @class([
                                                'analytics-heat',
                                                'analytics-heat--'.$cell['level'],
                                                'analytics-heat--sparse' => $cell['sparse'],
                                            ])
                                            aria-label="{{ $cellName }}"
                                            @if ($cell['rated'] > 0)
                                                title="{{ $cell['missed'] }} missed of {{ $cell['rated'] }}{{ $cell['sparse'] ? ' — too few for a rate' : '' }}"
                                            @endif
                                        >
                                            @if ($cell['rate'] !== null)
                                                {{ $cell['rate'] }}%
                                            @endif
                                        </td>
                                    @endforeach
                                    <td
                                        @class(['analytics-heat-total', 'analytics-heat--sparse' => $row['sparse']])
                                        aria-label="{{ $row['day'] }} total: {{ $row['rated'] > 0 ? $row['rated'].' completed or missed'.($row['rate'] !== null ? ', '.$row['rate'].'% no-show' : ', too few for a rate') : 'no appointments' }}"
                                        @if ($row['rated'] > 0)
                                            title="{{ $row['rated'] }} completed or missed this day"
                                        @endif
                                    >
                                        @if ($row['rate'] !== null)
                                            {{ $row['rate'] }}%
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{-- Always visible: touch and keyboard users cannot reach the
                     per-cell tooltips, so the reading key lives here. --}}
                <div class="analytics-heatmap-legend" aria-label="No-show rate color scale">
                    <span class="analytics-heatmap-legend__label">No-show rate</span>
                    <span class="analytics-heatmap-legend__scale" aria-hidden="true">
                        @foreach ([0, 1, 2, 3, 4] as $level)
                            <span class="analytics-heatmap-legend__swatch analytics-heat analytics-heat--{{ $level }}"></span>
                        @endforeach
                    </span>
                    <span class="analytics-heatmap-legend__endpoint">Low</span>
                    <span class="analytics-heatmap-legend__endpoint">High</span>
                </div>
            @else
                @include('filament.physio.pages.partials.analytics-chart-empty', [
                    'height' => 250,
                    'icon' => 'calendar-off',
                    'title' => $chartsReady ? 'No attended or missed appointments in this period' : 'Loading…',
                    'description' => $chartsReady ? 'Completed or missed appointments build the rate.' : '',
                ])
            @endif
        @else
            @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $this->upgradePlanFor('no_show_by_slot'), 'height' => 250])
        @endif
    </div>

    <div class="analytics-card analytics-chart-card">
        <span class="analytics-eyebrow">Booking habits</span>
        <h2 class="analytics-chart-title">
            Booking lead time
            @component('filament.physio.pages.partials.analytics-info-tip', [
                'tipId' => 'analytics-booking-lead-time-tip',
                'label' => 'About booking lead time',
            ])
                Days between booking and appointment date.
            @endcomponent
        </h2>
        @if ($canBookingLeadTime)
            @unless ($chartsReady)
                <p class="analytics-noshow-summary analytics-summary-placeholder" aria-hidden="true">&nbsp;</p>
            @endunless
            @if ($chartsReady && ($bookingLeadTime['has_data'] ?? false))
                <p class="analytics-noshow-summary">
                    Median <strong>{{ $bookingLeadTime['median_days'] }} {{ \Illuminate\Support\Str::plural('day', (int) $bookingLeadTime['median_days']) }}</strong>
                    · {{ $bookingLeadTime['same_day_share'] }}% same day
                    · {{ $bookingLeadTime['total'] }} bookings
                    @if (($bookingLeadTime['backdated'] ?? 0) > 0)
                        · {{ $bookingLeadTime['backdated'] }} logged after the fact, excluded
                    @endif
                </p>
                <div
                    class="analytics-chart-wrap analytics-chart-wrap--lead-time"
                    wire:key="chart-lead-time-{{ $chartsRevision }}"
                >
                    <canvas id="chart-booking-lead-time" wire:ignore></canvas>
                </div>
            @else
                @include('filament.physio.pages.partials.analytics-chart-empty', ['height' => 200, 'icon' => 'calendar-off'])
            @endif
        @else
            @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $this->upgradePlanFor('booking_lead_time'), 'height' => 200])
        @endif
    </div>
</div>
