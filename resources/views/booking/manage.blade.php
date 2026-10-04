@extends('booking.layout')

@section('title', __('booking.manage.title'))

@php($state = $view->state)
@php($showDetails = in_array($state, ['pending', 'confirmed', 'rejected', 'expired', 'cancelled_by_patient', 'appointment_cancelled'], true))

@section('content')
    <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold">{{ __('booking.manage.title') }}</h1>

    @if ($notice === 'request')
        <div class="my-3 rounded-xl border px-3.5 py-2.5 [&_ul]:m-0 [&_ul]:list-disc [&_ul]:ps-[18px] border-emerald-300 bg-emerald-50" role="status">{{ __('booking.manage.notice_request_cancelled') }}</div>
    @elseif ($notice === 'appointment')
        <div class="my-3 rounded-xl border px-3.5 py-2.5 [&_ul]:m-0 [&_ul]:list-disc [&_ul]:ps-[18px] border-emerald-300 bg-emerald-50" role="status">{{ __('booking.manage.notice_appointment_cancelled') }}</div>
    @elseif ($notice === 'not_allowed')
        <div class="my-3 rounded-xl border px-3.5 py-2.5 [&_ul]:m-0 [&_ul]:list-disc [&_ul]:ps-[18px] border-amber-300 bg-amber-50" role="alert">{{ __('booking.manage.notice_not_allowed') }}</div>
    @endif

    <div class="my-3 rounded-2xl border border-tl-line bg-white p-4 [&_p]:my-1">
        <p><strong>{{ __('booking.manage.status_'.$state) }}</strong></p>
        <p class="my-1 text-tl-muted">{{ __('booking.manage.lead_'.$state) }}</p>
        @if ($state === 'rejected' && $view->rejectReason)
            <p class="my-1 text-tl-muted">{{ __('booking.manage.reason', ['reason' => $view->rejectReason]) }}</p>
        @endif
    </div>

    @if ($showDetails && $dateCarbon)
        <dl class="my-4 grid gap-px overflow-hidden rounded-2xl border border-tl-line bg-tl-line [&>div]:grid [&>div]:grid-cols-[90px_1fr] [&>div]:gap-3 [&>div]:bg-white [&>div]:px-3.5 [&>div]:py-3 [&_dt]:text-[0.9rem] [&_dt]:text-tl-muted [&_dd]:m-0 [&_dd]:font-semibold">
            <div><dt>{{ __('booking.review.with') }}</dt><dd>{{ $therapist->fullName() }}</dd></div>
            <div><dt>{{ __('booking.done.when') }}</dt>
                <dd>
                    {{ $dateCarbon->translatedFormat('l j F Y') }}<br>
                    @if ($time){{ \Carbon\CarbonImmutable::createFromFormat('H:i', $time)->translatedFormat('g:i A') }} ({{ $zoneLabel }})@endif
                    @if ($duration > 0) · {{ __('booking.minutes', ['count' => $duration]) }}@endif
                </dd></div>
            @if ($view->location)
                <div><dt>{{ __('booking.done.where') }}</dt>
                    <dd>
                        {{ $view->location->name }}
                        @if (trim((string) $view->location->address) !== '')<br>{{ $view->location->address }}@endif
                        @if ($directionsUrl)<br><a class="text-tl-blue underline" href="{{ $directionsUrl }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a>@endif
                    </dd></div>
            @endif
        </dl>
    @endif

    @if ($view->canCancelRequest)
        <p><a class="inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border-2 px-5 py-2.5 font-bold no-underline border-tl-blue bg-white text-tl-blue transition-colors hover:bg-tl-blue/10 disabled:cursor-not-allowed disabled:opacity-50" href="{{ route('booking.manage.confirm', ['token' => $token, 'kind' => 'request']) }}">{{ __('booking.manage.cancel_request') }}</a></p>
    @endif

    @if ($view->canCancelAppointment)
        <p><a class="inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border-2 px-5 py-2.5 font-bold no-underline border-tl-blue bg-white text-tl-blue transition-colors hover:bg-tl-blue/10 disabled:cursor-not-allowed disabled:opacity-50" href="{{ route('booking.manage.confirm', ['token' => $token, 'kind' => 'appointment']) }}">{{ __('booking.manage.cancel_appointment') }}</a></p>
    @elseif ($view->insideCutoff)
        <div class="my-3 rounded-xl border px-3.5 py-2.5 [&_ul]:m-0 [&_ul]:list-disc [&_ul]:ps-[18px] border-amber-300 bg-amber-50">{{ __('booking.manage.inside_cutoff', ['hours' => $view->cutoffHours]) }}</div>
    @endif

    @if ($clinicPhone !== '')
        <p><a class="text-tl-blue underline" href="tel:{{ preg_replace('/[^+\d]/', '', $clinicPhone) }}">{{ __('booking.call_clinic', ['phone' => $clinicPhone]) }}</a></p>
    @endif
@endsection
