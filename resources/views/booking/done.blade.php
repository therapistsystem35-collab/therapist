@extends('booking.layout')

@php($confirmed = ($result['status'] ?? '') === 'confirmed')

@section('title', $confirmed ? __('booking.done.confirmed_title') : __('booking.done.pending_title'))

@section('content')
    <div>
        <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold @if ($confirmed) text-emerald-700 @endif">{{ $confirmed ? __('booking.done.confirmed_title') : __('booking.done.pending_title') }}</h1>
        <p class="mb-4 text-tl-muted">{{ $confirmed ? __('booking.done.confirmed_lead') : __('booking.done.pending_lead') }}</p>
    </div>

    <dl class="my-4 grid gap-px overflow-hidden rounded-2xl border border-tl-line bg-tl-line [&>div]:grid [&>div]:grid-cols-[90px_1fr] [&>div]:gap-3 [&>div]:bg-white [&>div]:px-3.5 [&>div]:py-3 [&_dt]:text-[0.9rem] [&_dt]:text-tl-muted [&_dd]:m-0 [&_dd]:font-semibold">
        <div><dt>{{ __('booking.done.when') }}</dt>
            <dd>
                {{ $dateCarbon->translatedFormat('l j F Y') }}<br>
                {{ \Carbon\CarbonImmutable::createFromFormat('H:i', $result['time'])->translatedFormat('g:i A') }} ({{ $result['zone_label'] }})@if (($result['duration'] ?? 0) > 0) · {{ __('booking.minutes', ['count' => $result['duration']]) }}@endif
            </dd></div>
        @if (($result['location_name'] ?? '') !== '')
            <div><dt>{{ __('booking.done.where') }}</dt>
                <dd>
                    {{ $result['location_name'] }}
                    @if (($result['location_address'] ?? '') !== '')<br>{{ $result['location_address'] }}@endif
                    @if (! empty($result['directions_url']))<br><a class="text-tl-blue underline" href="{{ $result['directions_url'] }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a>@endif
                </dd></div>
        @endif
    </dl>

    @if ($manageUrl)
        <div class="my-3 rounded-2xl border border-tl-line bg-white p-4 [&_p]:my-1">
            <p><strong>{{ __('booking.done.manage') }}</strong></p>
            <p class="rounded-lg bg-tl-page p-2.5 font-mono text-[0.85rem] break-all text-start" dir="ltr">{{ $manageUrl }}</p>
            <p class="my-1 text-tl-muted">{{ __('booking.done.manage_note') }}</p>
        </div>
    @endif

    @if (($result['clinic_phone'] ?? '') !== '')
        <p class="my-1 text-tl-muted">{{ __('booking.clinic_phone_line', ['phone' => $result['clinic_phone']]) }}</p>
    @endif

    <p><a class="text-tl-blue underline" href="{{ route('booking.public.landing', ['slug' => $slug]) }}">{{ __('booking.done.another') }}</a></p>
@endsection
