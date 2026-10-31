@extends('booking.layout')

@section('title', __('booking.manage.title'))

@php($state = $view->state)
{{-- What each state offers is worked out in ManageLinkScreen ($screen); this page only draws it. --}}

@section('content')
    <div class="w-full">
        <h1 class="mt-0 mb-4 text-[clamp(1.375rem,6vw,1.75rem)] text-balance leading-tight font-bold">{{ __('booking.manage.title') }}</h1>

        @if ($notice === 'request')
            <div class="tlb-alert tlb-alert--ok mt-0" role="status">{{ __('booking.manage.notice_request_cancelled') }}</div>
        @elseif ($notice === 'appointment')
            <div class="tlb-alert tlb-alert--ok mt-0" role="status">{{ __('booking.manage.notice_appointment_cancelled') }}</div>
        @elseif ($notice === 'appointment_already')
            <div class="tlb-alert tlb-alert--ok mt-0" role="status">{{ __('booking.manage.notice_appointment_already_cancelled') }}</div>
        @elseif ($notice === 'clinic_cancelled')
            <div class="tlb-alert tlb-alert--warn mt-0" role="status">{{ __('booking.manage.notice_clinic_cancelled') }}</div>
        @elseif ($notice === 'not_allowed')
            <div class="tlb-alert tlb-alert--warn mt-0" role="alert">{{ __('booking.manage.notice_not_allowed') }}</div>
        @endif

        {{-- The status in plain words (spec 13.4), with an icon and a colour per kind of answer, so it reads
             at a glance and not only by its colour. This page is how the patient hears the answer. --}}
        @php($tone = $screen->tone)
        <div @class([
            'mb-5 flex items-start gap-3 rounded-brand-card border p-4',
            'border-tl-warn/30 bg-tl-pale-warn' => $tone === 'wait',
            'border-tl-green/30 bg-tl-pale-green' => $tone === 'ok',
            'border-tl-danger/25 bg-tl-pale-danger' => $tone === 'no',
            'border-tl-border bg-tl-page-soft' => $tone === 'off',
        ]) data-status="{{ $tone }}" data-state="{{ $state }}">
            <span @class([
                'mt-0.5 flex size-9 flex-none items-center justify-center rounded-full bg-white',
                'text-tl-warn' => $tone === 'wait',
                'text-tl-green-dark' => $tone === 'ok',
                'text-tl-danger' => $tone === 'no',
                'text-tl-muted' => $tone === 'off',
            ]) aria-hidden="true">
                @switch($tone)
                    @case('wait')<x-heroicon-o-clock class="size-5" />@break
                    @case('ok')<x-heroicon-o-check-circle class="size-5" />@break
                    @case('no')<x-heroicon-o-x-circle class="size-5" />@break
                    @default<x-heroicon-o-minus-circle class="size-5" />
                @endswitch
            </span>
            <div class="min-w-0">
                <p class="m-0 font-bold">{{ __('booking.manage.status_'.$state) }}</p>
                <p class="mt-1 mb-0 text-tl-muted">{{ __('booking.manage.lead_'.$state) }}</p>
            </div>
        </div>

        @if ($showDetails)
            @include('booking.partials.summary')
        @endif

        @if ($calendarUrls)
            <div class="mt-5 flex flex-col gap-3 sm:flex-row [&>a]:sm:flex-1" data-action="add-to-calendar">
                <a class="tlb-btn tlb-btn--secondary w-full sm:w-auto" href="{{ $calendarUrls['google'] }}" target="_blank" rel="noopener noreferrer"><x-heroicon-o-calendar-days class="size-5" aria-hidden="true" /><span>{{ __('booking.calendar.google') }}</span></a>
                <a class="tlb-btn tlb-btn--secondary w-full sm:w-auto" href="{{ $calendarUrls['ics'] }}" data-no-busy><x-heroicon-o-arrow-down-tray class="size-5" aria-hidden="true" /><span>{{ __('booking.calendar.ics') }}</span></a>
            </div>
        @endif

        {{-- Contact first, then keeping the link, then cancelling: the one step that cannot be undone comes
             last and looks like what it is. --}}
        <div class="mt-6 flex flex-col gap-3">
            @include('booking.partials.phone-button', ['clinicPhone' => $clinicPhone, 'quiet' => true])

            {{-- The page's own address: copy it or share it, so the patient can find the booking again. Only
                 while there is something to come back to (pending, confirmed). --}}
            @if ($screen->keepLink)
                <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap [&>button]:sm:flex-1" data-keep-link>
                    @include('booking.partials.link-tools', ['url' => route('booking.manage.show', ['token' => $token])])
                </div>
            @endif

            @if ($screen->cancelRequest || $screen->cancelAppointment || $screen->insideCutoff)
                <div class="mt-3 border-t border-tl-border pt-5">
                    @if ($screen->cancelRequest)
                        <a class="tlb-btn tlb-btn--danger-quiet w-full" href="{{ route('booking.manage.confirm', ['token' => $token, 'kind' => 'request']) }}" data-action="cancel-request"><x-heroicon-o-x-mark class="size-5" aria-hidden="true" /><span>{{ __('booking.manage.cancel_request') }}</span></a>
                    @endif

                    @if ($screen->cancelAppointment)
                        <a class="tlb-btn tlb-btn--danger-quiet w-full" href="{{ route('booking.manage.confirm', ['token' => $token, 'kind' => 'appointment']) }}" data-action="cancel-appointment"><x-heroicon-o-x-mark class="size-5" aria-hidden="true" /><span>{{ __('booking.manage.cancel_appointment') }}</span></a>
                    @elseif ($screen->insideCutoff)
                        <div class="tlb-alert tlb-alert--warn m-0" data-action="inside-cutoff">{{ __('booking.manage.inside_cutoff', ['hours' => $view->cutoffHours]) }}</div>
                    @endif
                </div>
            @endif

            @if ($screen->bookAgain && $bookUrl)
                <p class="m-0 text-center"><a class="tlb-link tlb-tap font-semibold" href="{{ $bookUrl }}" data-action="book-again">{{ __('booking.manage.book_again') }}</a></p>
            @endif
        </div>
    </div>
@endsection
