@extends('booking.layout')

@section('title', __('booking.manage.title'))

@php($state = $view->state)
@php($showDetails = in_array($state, ['pending', 'confirmed', 'rejected', 'expired', 'voided', 'cancelled_by_patient', 'appointment_cancelled'], true))
@php($bookAgain = in_array($state, ['rejected', 'expired', 'cancelled_by_patient', 'appointment_cancelled', 'passed'], true))

@section('content')
    <div class="w-full">
        <h1 class="mt-0 mb-4 text-[clamp(1.375rem,6vw,1.75rem)] text-balance leading-tight font-bold">{{ __('booking.manage.title') }}</h1>

        @if ($notice === 'request')
            <div class="tlb-alert tlb-alert--ok mt-0" role="status">{{ __('booking.manage.notice_request_cancelled') }}</div>
        @elseif ($notice === 'appointment')
            <div class="tlb-alert tlb-alert--ok mt-0" role="status">{{ __('booking.manage.notice_appointment_cancelled') }}</div>
        @elseif ($notice === 'not_allowed')
            <div class="tlb-alert tlb-alert--warn mt-0" role="alert">{{ __('booking.manage.notice_not_allowed') }}</div>
        @endif

        {{-- The status in plain words (spec 13.4). This page is how the patient hears the answer. --}}
        <div class="mb-5 rounded-brand-card border border-tl-border bg-tl-tint p-4 [&_p]:my-1">
            <p class="font-bold">{{ __('booking.manage.status_'.$state) }}</p>
            <p class="text-tl-muted">{{ __('booking.manage.lead_'.$state) }}</p>
        </div>

        @if ($showDetails && $dateCarbon)
            @include('booking.partials.summary')
        @endif

        @if ($calendarUrls)
            <div class="mt-5 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                <a class="tlb-btn tlb-btn--secondary w-full sm:w-auto" href="{{ $calendarUrls['google'] }}" target="_blank" rel="noopener noreferrer"><x-heroicon-o-calendar-days class="size-5" aria-hidden="true" /><span>{{ __('booking.calendar.google') }}</span></a>
                <a class="tlb-btn tlb-btn--secondary w-full sm:w-auto" href="{{ $calendarUrls['ics'] }}"><x-heroicon-o-arrow-down-tray class="size-5" aria-hidden="true" /><span>{{ __('booking.calendar.ics') }}</span></a>
            </div>
        @endif

        <div class="mt-6 flex flex-col gap-3">
            @if ($view->canCancelRequest)
                <a class="tlb-btn tlb-btn--secondary w-full" href="{{ route('booking.manage.confirm', ['token' => $token, 'kind' => 'request']) }}">{{ __('booking.manage.cancel_request') }}</a>
            @endif

            @if ($view->canCancelAppointment)
                <a class="tlb-btn tlb-btn--secondary w-full" href="{{ route('booking.manage.confirm', ['token' => $token, 'kind' => 'appointment']) }}">{{ __('booking.manage.cancel_appointment') }}</a>
            @elseif ($view->insideCutoff)
                <div class="tlb-alert tlb-alert--warn m-0">{{ __('booking.manage.inside_cutoff', ['hours' => $view->cutoffHours]) }}</div>
            @endif

            @include('booking.partials.phone-button', ['clinicPhone' => $clinicPhone])

            {{-- The page's own address: copy it or share it, so the patient can find the booking again. --}}
            <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                @include('booking.partials.link-tools', ['url' => route('booking.manage.show', ['token' => $token])])
            </div>

            @if ($bookAgain && $bookUrl)
                <p class="m-0 text-center"><a class="tlb-link tlb-tap font-semibold" href="{{ $bookUrl }}">{{ __('booking.manage.book_again') }}</a></p>
            @endif
        </div>
    </div>
@endsection
