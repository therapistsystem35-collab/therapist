{{-- The booking summary card, shared by review, done and the manage page.
     Needs: $summary = [
        'therapist' => string, 'date' => ?CarbonImmutable, 'time' => ?string (H:i), 'duration' => int, 'zone' => ?string,
        'location' => ?object (name, address), 'directions' => ?string, 'patient' => ?string, 'type' => ?string ]. --}}
<dl class="my-0 grid w-full gap-px overflow-hidden rounded-brand-card border border-tl-border bg-tl-border [&>div]:grid [&>div]:grid-cols-[minmax(4.5rem,6.5rem)_minmax(0,1fr)] [&>div]:items-baseline [&>div]:gap-3 [&>div]:bg-white [&>div]:px-4 [&>div]:py-3 [&_dt]:text-sm [&_dt]:text-tl-muted [&_dd]:m-0 [&_dd]:font-semibold">
    @if (! empty($summary['therapist']))
        <div><dt>{{ __('booking.review.with') }}</dt><dd>{{ $summary['therapist'] }}</dd></div>
    @endif
    @if ($summary['date'] ?? null)
        <div><dt>{{ __('booking.review.date') }}</dt><dd>{{ $summary['date']->translatedFormat('l j F Y') }}</dd></div>
    @endif
    @if (! empty($summary['time']))
        <div><dt>{{ __('booking.review.time') }}</dt><dd>{{ \Carbon\CarbonImmutable::createFromFormat('H:i', $summary['time'])->translatedFormat('g:i A') }}@if (! empty($summary['zone'])) <span class="font-normal text-tl-muted">({{ $summary['zone'] }})</span>@endif</dd></div>
    @endif
    @if (($summary['duration'] ?? 0) > 0)
        <div><dt>{{ __('booking.review.duration') }}</dt><dd>{{ __('booking.minutes', ['count' => $summary['duration']]) }}</dd></div>
    @endif
    @if ($summary['location'] ?? null)
        <div><dt>{{ __('booking.review.where') }}</dt>
            <dd>
                {{ $summary['location']->name }}
                @if (trim((string) $summary['location']->address) !== '')<br><span class="font-normal text-tl-muted">{{ $summary['location']->address }}</span>@endif
                @if (! empty($summary['directions']))<br><a class="tlb-link tlb-tap font-semibold" href="{{ $summary['directions'] }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a>@endif
            </dd></div>
    @endif
    @if (! empty($summary['patient']))
        <div><dt>{{ __('booking.review.who') }}</dt><dd>{{ $summary['patient'] }}</dd></div>
    @endif
    @if (! empty($summary['type']))
        <div><dt>{{ __('booking.review.type') }}</dt><dd>{{ $summary['type'] === 'returning' ? __('booking.review.type_returning') : __('booking.review.type_new') }}</dd></div>
    @endif
</dl>
