@extends('booking.layout')

@section('title', __('booking.manage.title'))

@php($state = $view->state)
@php($showDetails = in_array($state, ['pending', 'confirmed', 'rejected', 'expired', 'cancelled_by_patient', 'appointment_cancelled'], true))

@section('content')
    <div class="mx-auto max-w-xl">
        <h1 class="mt-0 mb-4 text-2xl leading-tight font-bold sm:text-[1.75rem]">{{ __('booking.manage.title') }}</h1>

        @if ($notice === 'request')
            <div class="tlb-alert tlb-alert--ok mt-0" role="status">{{ __('booking.manage.notice_request_cancelled') }}</div>
        @elseif ($notice === 'appointment')
            <div class="tlb-alert tlb-alert--ok mt-0" role="status">{{ __('booking.manage.notice_appointment_cancelled') }}</div>
        @elseif ($notice === 'not_allowed')
            <div class="tlb-alert tlb-alert--warn mt-0" role="alert">{{ __('booking.manage.notice_not_allowed') }}</div>
        @endif

        <div class="mb-5 rounded-brand-card border border-tl-border bg-tl-tint p-4 [&_p]:my-1">
            <p class="font-bold">{{ __('booking.manage.status_'.$state) }}</p>
            <p class="text-tl-muted">{{ __('booking.manage.lead_'.$state) }}</p>
            @if ($state === 'rejected' && $view->rejectReason)
                <p class="text-tl-muted">{{ __('booking.manage.reason', ['reason' => $view->rejectReason]) }}</p>
            @endif
        </div>

        @if ($showDetails && $dateCarbon)
            @include('booking.partials.summary')
        @endif

        <div class="mt-6 flex flex-col gap-3">
            @if ($view->canCancelRequest)
                <a class="tlb-btn tlb-btn--secondary" href="{{ route('booking.manage.confirm', ['token' => $token, 'kind' => 'request']) }}">{{ __('booking.manage.cancel_request') }}</a>
            @endif

            @if ($view->canCancelAppointment)
                <a class="tlb-btn tlb-btn--secondary" href="{{ route('booking.manage.confirm', ['token' => $token, 'kind' => 'appointment']) }}">{{ __('booking.manage.cancel_appointment') }}</a>
            @elseif ($view->insideCutoff)
                <div class="tlb-alert tlb-alert--warn m-0">{{ __('booking.manage.inside_cutoff', ['hours' => $view->cutoffHours]) }}</div>
            @endif

            @include('booking.partials.phone-button', ['clinicPhone' => $clinicPhone])
        </div>
    </div>
@endsection
