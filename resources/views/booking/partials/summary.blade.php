{{-- The booking summary card, shared by review, done and the manage page.
     Needs: $summary = [
        'therapist' => string, 'date' => ?CarbonImmutable, 'time' => ?string (H:i), 'duration' => int, 'zone' => ?string,
        'location' => ?object (name, address), 'directions' => ?string, 'patient' => ?string, 'type' => ?string ].
     Optional: $changeLinks = ['when' => url, 'where' => ?url, 'patient' => url] puts a "Change" link at the
     end of those rows (review page); $showType = false leaves out the Visit row. --}}
@php($changeLinks ??= [])
@php($change = fn (string $key, string $item): string => ! empty($changeLinks[$key])
    ? '<a class="tlb-link tlb-tap -my-2.5 shrink-0 font-semibold" href="'.e($changeLinks[$key]).'" aria-label="'.e(__('booking.review.change_label', ['item' => $item])).'" data-change="'.e($key).'">'.e(__('booking.review.change')).'</a>'
    : '')
{{-- A boxed list on a phone. From 40rem the page's own card frames it, so it drops its box and keeps
     only the rules between rows: never a card inside a card. --}}
<dl class="my-0 grid w-full gap-px overflow-hidden rounded-brand-card border border-tl-border bg-tl-border min-[40rem]:gap-0 min-[40rem]:rounded-none min-[40rem]:border-0 min-[40rem]:bg-transparent min-[40rem]:[&>div]:border-b min-[40rem]:[&>div]:border-tl-border min-[40rem]:[&>div]:px-0 min-[40rem]:[&>div:last-child]:border-b-0 [&>div]:grid [&>div]:grid-cols-[minmax(4.5rem,6.5rem)_minmax(0,1fr)] [&>div]:items-baseline [&>div]:gap-3 [&>div]:bg-white [&>div]:px-4 [&>div]:py-3 [&_dt]:text-sm [&_dt]:text-tl-muted [&_dd]:m-0 [&_dd]:font-semibold">
    @if (! empty($summary['therapist']))
        <div><dt>{{ __('booking.review.with') }}</dt><dd>{{ $summary['therapist'] }}</dd></div>
    @endif
    {{-- Day and time in one row: they are changed together, and read together. --}}
    @if (($summary['date'] ?? null) || ! empty($summary['time']))
        <div><dt>{{ __('booking.review.when') }}</dt><dd class="flex items-baseline justify-between gap-3"><span>
            @if ($summary['date'] ?? null)<span class="block">{{ \App\Domains\Booking\Support\BookingPatientDate::dayWithYear($summary['date']) }}</span>@endif
            @if (! empty($summary['time']))<span class="block">{{ \App\Domains\Booking\Support\BookingPatientDate::time($summary['time']) }}@if (! empty($summary['zone'])) <span class="font-normal text-tl-muted">({{ $summary['zone'] }})</span>@endif</span>@endif
        </span>{!! $change('when', __('booking.review.when')) !!}</dd></div>
    @endif
    @if (($summary['duration'] ?? 0) > 0)
        <div><dt>{{ __('booking.review.duration') }}</dt><dd>{{ __('booking.minutes', ['count' => $summary['duration']]) }}</dd></div>
    @endif
    @if ($summary['location'] ?? null)
        <div><dt>{{ __('booking.review.where') }}</dt>
            <dd class="flex items-baseline justify-between gap-3"><span>
                {{ $summary['location']->name }}
                @if (trim((string) $summary['location']->address) !== '')<br><span class="font-normal text-tl-muted">{{ $summary['location']->address }}</span>@endif
                @if (! empty($summary['directions']))<br><a class="tlb-link tlb-tap font-semibold" href="{{ $summary['directions'] }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a>@endif
            </span>{!! $change('where', __('booking.review.where')) !!}</dd></div>
    @endif
    @if (! empty($summary['patient']))
        <div><dt>{{ __('booking.review.who') }}</dt><dd class="flex items-baseline justify-between gap-3"><span>{{ $summary['patient'] }}</span>{!! $change('patient', __('booking.review.who')) !!}</dd></div>
    @endif
    @if (! empty($summary['type']) && ($showType ?? true))
        <div><dt>{{ __('booking.review.type') }}</dt><dd>{{ $summary['type'] === 'returning' ? __('booking.review.type_returning') : __('booking.review.type_new') }}</dd></div>
    @endif
</dl>
