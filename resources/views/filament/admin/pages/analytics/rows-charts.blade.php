@php
    $growth = $sections['growth'] ?? null;
    $engagement = $sections['engagement'] ?? null;
    $sessions = $sections['sessions'] ?? null;
    $distributions = $sections['distributions'] ?? null;
    $usage = $sections['usage'] ?? null;
    $top = $sections['top'] ?? null;
    $attention = $sections['attention'] ?? null;
@endphp

{{-- Row 3: growth (2/3) + subscription status (1/3) --}}
<div class="admin-analytics__row" wire:key="aa-row3-{{ $fingerprint }}">
    <x-admin.analytics-card class="admin-analytics__span-8" title="Platform growth" description="Cumulative therapists and patients (lines) and new patients per bucket (bars)."
        :ready="$growth !== null" :empty="$growth !== null && $growth['growth']['empty']" empty-title="No growth data" empty-text="Nothing was recorded in this period.">
        <div class="admin-analytics__chart-body" wire:ignore>
            <canvas data-aa-chart="growth" data-section="growth" role="img" aria-label="Platform growth: cumulative therapists, cumulative patients and new patients per bucket"></canvas>
        </div>
    </x-admin.analytics-card>

    <x-admin.analytics-card class="admin-analytics__span-4" title="Subscription status" description="Therapists by subscription state. Expiring takes precedence over trial, paying and complimentary."
        :ready="$growth !== null" :empty="$growth !== null && $growth['status']['empty']" empty-title="No subscriptions" empty-text="No therapist matches these filters." icon="chart-pie">
        @if ($growth)
            <div class="admin-analytics__donut-wrap">
                <div class="admin-analytics__chart-body is-donut" wire:ignore>
                    <canvas data-aa-chart="status" data-section="growth" role="img" aria-label="Subscription status donut"></canvas>
                </div>
                <ul class="admin-analytics__legend" aria-label="Subscription status legend">
                    @foreach ($growth['status']['slices'] as $slice)
                        <li>
                            <button type="button" class="admin-analytics__legend-item" data-aa-slice="{{ $slice['key'] }}" data-filters="{{ implode(',', $slice['filters']) }}">
                                <span class="admin-analytics__legend-label"><span class="admin-analytics__swatch is-{{ $slice['color'] }}" aria-hidden="true"></span><span>{{ $slice['label'] }}</span></span>
                                <span class="admin-analytics__legend-value">{{ number_format($slice['value']) }} &middot; {{ number_format($slice['percent'], 1) }}%</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </div>
            <p class="admin-analytics__note">{{ number_format($growth['status']['cancelled']) }} cancelled in this period</p>
        @endif
    </x-admin.analytics-card>
</div>

{{-- Row 4: funnel (1/2) + engagement (1/2) --}}
<div class="admin-analytics__row" wire:key="aa-row4-{{ $fingerprint }}">
    <x-admin.analytics-card class="admin-analytics__span-6" title="Therapist funnel" description="Leads and therapists created in this period, followed to first patient plus first appointment, then to a real payment."
        :ready="$engagement !== null" :empty="$engagement !== null && $engagement['funnel']['empty']" empty-title="No funnel data" empty-text="No leads or sign-ups were created in this period." icon="funnel">
        <div class="admin-analytics__chart-body" wire:ignore>
            <canvas data-aa-chart="funnel" data-section="engagement" role="img" aria-label="Funnel from leads to paying therapists"></canvas>
        </div>
        @if ($engagement && $engagement['funnel']['note'])
            <p class="admin-analytics__note">{{ $engagement['funnel']['note'] }}</p>
        @endif
    </x-admin.analytics-card>

    <x-admin.analytics-card class="admin-analytics__span-6" title="Engagement" description="Subscribed therapists by how recently they were seen, and distinct therapists active each week."
        :ready="$engagement !== null" :empty="$engagement !== null && $engagement['segments']['empty'] && $engagement['weekly']['empty']" empty-title="No engagement data" empty-text="No subscribed therapist matches these filters." icon="users">
        @if ($engagement)
            <div class="admin-analytics__stack">
                <div class="admin-analytics__donut-wrap">
                    <div class="admin-analytics__chart-body is-donut" wire:ignore>
                        <canvas data-aa-chart="segments" data-section="engagement" role="img" aria-label="Engagement segments donut"></canvas>
                    </div>
                    <ul class="admin-analytics__legend" aria-label="Engagement segments legend">
                        @foreach ($engagement['segments']['slices'] as $slice)
                            <li class="admin-analytics__legend-item is-static">
                                <span class="admin-analytics__legend-label"><span class="admin-analytics__swatch is-{{ $slice['color'] }}" aria-hidden="true"></span><span>{{ $slice['label'] }}</span></span>
                                <span class="admin-analytics__legend-value">{{ number_format($slice['value']) }} &middot; {{ number_format($slice['percent'], 1) }}%</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
                @if (! $engagement['weekly']['empty'])
                    <div class="admin-analytics__chart-body is-short" wire:ignore>
                        <canvas data-aa-chart="weekly" data-section="engagement" role="img" aria-label="Weekly active therapists"></canvas>
                    </div>
                @else
                    <p class="admin-analytics__note">Weekly activity will appear once therapists have been tracked.</p>
                @endif
                @if ($engagement['weekly']['tracking_started_on'])
                    <p class="admin-analytics__note">Tracking started on {{ \Carbon\CarbonImmutable::parse($engagement['weekly']['tracking_started_on'])->format('M j, Y') }}.</p>
                @endif
            </div>
        @endif
    </x-admin.analytics-card>
</div>

{{-- Row 4b: when therapists use the app --}}
@php $hours = $sections['therapist_usage'] ?? null; @endphp
<div class="admin-analytics__row" wire:key="aa-row4b-{{ $fingerprint }}">
    <x-admin.analytics-card class="admin-analytics__span-8" :title="$hours['title'] ?? 'When therapists use TheraLink'" description="Distinct therapists active in each weekday and hour, summed over the period's dates, in each therapist's practice time."
        :ready="$hours !== null" :empty="$hours !== null && $hours['empty']" empty-title="No activity recorded yet" empty-text="Usage tracking starts when this release is deployed." icon="clock">
        @if ($hours)
            <x-admin.analytics-heatmap :rows="$hours['rows']" :hours="$hours['hours']" caption="Therapist activity by weekday and hour" :noun="$hours['single'] ? 'days active' : 'therapists active'" :singular="$hours['single'] ? 'day active' : 'therapist active'" />
        @endif
    </x-admin.analytics-card>

    <div class="admin-analytics__span-4 admin-analytics__stack-cards">
        <x-admin.analytics-card title="By hour" description="Therapist-hours per hour of the day."
            :ready="$hours !== null" :empty="$hours !== null && $hours['empty']" empty-title="No activity" empty-text="Nothing recorded in this period." icon="clock">
            <div class="admin-analytics__chart-body is-short" wire:ignore>
                <canvas data-aa-chart="usage-hours" data-section="therapist_usage" role="img" aria-label="Therapist activity by hour of day"></canvas>
            </div>
        </x-admin.analytics-card>
        <x-admin.analytics-card title="By weekday" description="Distinct therapists active, summed over each weekday's dates."
            :ready="$hours !== null" :empty="$hours !== null && $hours['empty']" empty-title="No activity" empty-text="Nothing recorded in this period." icon="calendar-days">
            <div class="admin-analytics__chart-body is-short" wire:ignore>
                <canvas data-aa-chart="usage-days" data-section="therapist_usage" role="img" aria-label="Therapist activity by weekday"></canvas>
            </div>
        </x-admin.analytics-card>
    </div>
</div>
@if ($hours && ! $hours['empty'])
    <p class="admin-analytics__note admin-analytics__usage-summary">
        {{ $hours['summary'] }}
        @if ($hours['tracking_started_on'])
            Tracking started on {{ $hours['tracking_started_on'] }}.
        @endif
    </p>
@endif

{{-- Row 5: sessions (1/2) + heatmap (1/2) --}}
<div class="admin-analytics__row" wire:key="aa-row5-{{ $fingerprint }}">
    <x-admin.analytics-card class="admin-analytics__span-6" title="Sessions" description="Appointments by date: therapist-confirmed, auto-completed at end time, missed and cancelled."
        :ready="$sessions !== null" :empty="$sessions !== null && $sessions['series']['empty']" empty-title="No sessions" empty-text="No appointments fall in this period." icon="calendar-days">
        <div class="admin-analytics__chart-body" wire:ignore>
            <canvas data-aa-chart="sessions" data-section="sessions" role="img" aria-label="Sessions per bucket, stacked by outcome"></canvas>
        </div>
    </x-admin.analytics-card>

    <x-admin.analytics-card class="admin-analytics__span-6" title="When sessions happen" description="Sessions by weekday and hour in practice local time, cancelled excluded."
        :ready="$sessions !== null" :empty="$sessions !== null && $sessions['heatmap']['empty']" empty-title="No sessions" empty-text="No appointments fall in this period." icon="clock">
        @if ($sessions)
            @php $heat = $sessions['heatmap']; @endphp
            <x-admin.analytics-heatmap :rows="$heat['rows']" :hours="$heat['hours']" caption="Sessions by weekday and hour" :has-other="true" />
            <p class="admin-analytics__note">{{ $heat['busiest'] }}</p>
        @endif
    </x-admin.analytics-card>
</div>

{{-- Row 6: distributions --}}
<div class="admin-analytics__row" wire:key="aa-row6-{{ $fingerprint }}">
    <x-admin.analytics-card class="admin-analytics__span-6" title="Patients per therapist" description="Subscribed therapists grouped by how many patients they currently have."
        :ready="$distributions !== null" :empty="$distributions !== null && $distributions['patients']['total'] === 0" empty-title="No subscribed therapists" empty-text="No subscribed therapist matches these filters." icon="users">
        <div class="admin-analytics__chart-body" wire:ignore>
            <canvas data-aa-chart="hist-patients" data-section="distributions" role="img" aria-label="Histogram of patients per therapist"></canvas>
        </div>
    </x-admin.analytics-card>
    <x-admin.analytics-card class="admin-analytics__span-6" title="Sessions per therapist" description="Subscribed therapists grouped by completed sessions in this period."
        :ready="$distributions !== null" :empty="$distributions !== null && $distributions['sessions']['total'] === 0" empty-title="No subscribed therapists" empty-text="No subscribed therapist matches these filters." icon="calendar-days">
        <div class="admin-analytics__chart-body" wire:ignore>
            <canvas data-aa-chart="hist-sessions" data-section="distributions" role="img" aria-label="Histogram of sessions per therapist"></canvas>
        </div>
    </x-admin.analytics-card>
</div>

{{-- Row 7: WhatsApp + AI --}}
<div class="admin-analytics__row" wire:key="aa-row7-{{ $fingerprint }}">
    <x-admin.analytics-card class="admin-analytics__span-6" title="WhatsApp messages" description="Messages handed to WhatsApp, delivered and failed, by template."
        :ready="$usage !== null" :empty="$usage !== null && $usage['whatsapp']['empty']" empty-title="No messages" empty-text="No WhatsApp message was sent in this period." icon="chat-bubble-left-right">
        <x-slot:controls>
            @include('filament.admin.pages.analytics.switcher', [
                'name' => 'whatsapp',
                'label' => 'Template group',
                'options' => ['all' => 'All', 'reminder_clinic' => 'Clinic reminder', 'reminder_private' => 'Private reminder', 'activation' => 'Activation', 'subscription_expiry' => 'Subscription expiry'],
            ])
        </x-slot:controls>
        @if ($usage)
            <div class="admin-analytics__chart-body" wire:ignore>
                <canvas data-aa-chart="whatsapp" data-section="usage" role="img" aria-label="WhatsApp messages sent, delivered and failed over time"></canvas>
            </div>
            @if ($usage['whatsapp']['delivery_started_on'])
                <p class="admin-analytics__note">Delivery tracking started on {{ \Carbon\CarbonImmutable::parse($usage['whatsapp']['delivery_started_on'])->format('M j, Y') }}.</p>
            @elseif (! $usage['whatsapp']['delivery_tracked'])
                <p class="admin-analytics__note">Delivery receipts are not tracked yet. Only sent and failed are shown.</p>
            @endif
            <dl class="admin-analytics__stats">
                <div><dt>Success rate</dt><dd>{{ $usage['whatsapp']['stats']['success_rate'] === null ? '—' : number_format($usage['whatsapp']['stats']['success_rate'], 1).'%' }}</dd></div>
                <div><dt>Failed</dt><dd class="{{ $usage['whatsapp']['stats']['failed'] > 0 ? 'is-negative' : '' }}">{{ number_format($usage['whatsapp']['stats']['failed']) }}</dd></div>
            </dl>
        @endif
    </x-admin.analytics-card>

    <x-admin.analytics-card class="admin-analytics__span-6" title="AI usage" description="Case-brief requests per bucket (bars, failed in red) and total tokens (line)."
        :ready="$usage !== null" :empty="$usage !== null && $usage['ai']['empty']" empty-title="No AI requests" empty-text="No AI request was made in this period." icon="cpu-chip">
        <div class="admin-analytics__chart-body" wire:ignore>
            <canvas data-aa-chart="ai" data-section="usage" role="img" aria-label="AI requests and tokens over time"></canvas>
        </div>
    </x-admin.analytics-card>
</div>

{{-- Row 8: top therapists --}}
@if ($therapistId === '' && ! ($top['hidden'] ?? false))
    <div class="admin-analytics__row" wire:key="aa-row8-{{ $fingerprint }}">
        <x-admin.analytics-card class="admin-analytics__span-12" title="Top therapists" description="The ten therapists with the highest value for the chosen measure. Click a bar to open the therapist."
            :ready="$top !== null" :empty="$top !== null && collect($top['metrics'])->every(fn ($m) => $m['rows'] === [])" empty-title="No activity" empty-text="No therapist has activity in this period." icon="trophy">
            <x-slot:controls>
                @include('filament.admin.pages.analytics.switcher', [
                    'name' => 'top',
                    'label' => 'Measure',
                    'options' => ['sessions' => 'Sessions', 'new_patients' => 'New patients', 'cases_opened' => 'Cases opened', 'whatsapp_sent' => 'WhatsApp sent', 'ai_requests' => 'AI requests', 'active_days' => 'Active days', 'active_hours' => 'Active hours'],
                ])
            </x-slot:controls>
            <div class="admin-analytics__chart-body is-auto" wire:ignore data-aa-top-body>
                <canvas data-aa-chart="top" data-section="top" role="img" aria-label="Top therapists"></canvas>
            </div>
        </x-admin.analytics-card>
    </div>
@endif

{{-- Row 9: needs attention --}}
<div class="admin-analytics__row" wire:key="aa-row9-{{ $fingerprint }}">
    <x-admin.analytics-card class="admin-analytics__span-12" title="Needs attention" description="Therapists who need a follow-up, with the highest-priority reason first."
        :ready="$attention !== null" :empty="$attention !== null && $attention['rows'] === []" empty-title="Nothing needs attention" empty-text="No therapist matches an attention rule right now." icon="check-circle">
        @if ($attention)
            <div class="admin-analytics__table-wrap" role="region" aria-label="Therapists needing attention" tabindex="0" data-aa-attention>
                <table class="admin-analytics__table">
                    <thead>
                        <tr>
                            <th scope="col">Therapist</th>
                            <th scope="col">Plan</th>
                            <th scope="col">Reason</th>
                            <th scope="col">Last seen</th>
                            <th scope="col">Subscription ends</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($attention['rows'] as $row)
                            <tr class="{{ $loop->index >= 8 ? 'is-extra' : '' }}" data-reasons="{{ implode(',', $row['reasons']) }}" @if ($loop->index >= 8) hidden @endif>
                                <td>
                                    @if (isset($therapistUrls[$row['profile_id']]))
                                        <a class="admin-analytics__link" href="{{ $therapistUrls[$row['profile_id']] }}" wire:navigate>{{ $row['name'] }}</a>
                                    @else
                                        {{ $row['name'] }}
                                    @endif
                                </td>
                                <td>{{ $row['plan'] }}</td>
                                <td>
                                    <span class="admin-analytics__badge is-{{ $row['reason'] }}">{{ $row['reason_label'] }}</span>
                                    @if ($row['extra'])
                                        <span class="admin-analytics__more" title="{{ implode(', ', $row['extra']) }}">+{{ count($row['extra']) }}</span>
                                    @endif
                                </td>
                                <td>{{ $row['last_seen'] ?? 'Never' }}</td>
                                <td>{{ $row['ends_at'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <footer class="admin-analytics__table-foot">
                <span data-aa-attention-count data-total="{{ $attention['total'] }}">Showing {{ min(8, count($attention['rows'])) }} of {{ number_format($attention['total']) }}</span>
                @if (count($attention['rows']) > 8)
                    <button type="button" class="admin-analytics__button admin-analytics__button--secondary" data-aa-attention-toggle>View all</button>
                @endif
                <button type="button" class="admin-analytics__button admin-analytics__button--secondary" data-aa-attention-clear hidden>Clear filter</button>
            </footer>
        @endif
    </x-admin.analytics-card>
</div>
