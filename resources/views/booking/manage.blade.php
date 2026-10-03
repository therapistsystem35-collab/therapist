@extends('booking.layout')

@section('title', __('booking.manage.title'))

@php($state = $view->state)
@php($showDetails = in_array($state, ['pending', 'confirmed', 'rejected', 'expired', 'cancelled_by_patient', 'appointment_cancelled'], true))

@section('content')
    <h1 class="bk-title">{{ __('booking.manage.title') }}</h1>

    @if ($notice === 'request')
        <div class="bk-alert bk-alert--ok" role="status">{{ __('booking.manage.notice_request_cancelled') }}</div>
    @elseif ($notice === 'appointment')
        <div class="bk-alert bk-alert--ok" role="status">{{ __('booking.manage.notice_appointment_cancelled') }}</div>
    @elseif ($notice === 'not_allowed')
        <div class="bk-alert bk-alert--warn" role="alert">{{ __('booking.manage.notice_not_allowed') }}</div>
    @endif

    <div class="bk-card">
        <p><strong>{{ __('booking.manage.status_'.$state) }}</strong></p>
        <p class="bk-muted">{{ __('booking.manage.lead_'.$state) }}</p>
        @if ($state === 'rejected' && $view->rejectReason)
            <p class="bk-muted">{{ __('booking.manage.reason', ['reason' => $view->rejectReason]) }}</p>
        @endif
    </div>

    @if ($showDetails && $dateCarbon)
        <dl class="bk-summary">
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
                        @if ($directionsUrl)<br><a class="bk-link" href="{{ $directionsUrl }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a>@endif
                    </dd></div>
            @endif
        </dl>
    @endif

    @if ($view->canCancelRequest)
        <p><a class="bk-button" href="{{ route('booking.manage.confirm', ['token' => $token, 'kind' => 'request']) }}">{{ __('booking.manage.cancel_request') }}</a></p>
    @endif

    @if ($view->canCancelAppointment)
        <p><a class="bk-button" href="{{ route('booking.manage.confirm', ['token' => $token, 'kind' => 'appointment']) }}">{{ __('booking.manage.cancel_appointment') }}</a></p>
    @elseif ($view->insideCutoff)
        <div class="bk-alert bk-alert--warn">{{ __('booking.manage.inside_cutoff', ['hours' => $view->cutoffHours]) }}</div>
    @endif

    @if ($clinicPhone !== '')
        <p><a class="bk-link" href="tel:{{ preg_replace('/[^+\d]/', '', $clinicPhone) }}">{{ __('booking.call_clinic', ['phone' => $clinicPhone]) }}</a></p>
    @endif
@endsection
