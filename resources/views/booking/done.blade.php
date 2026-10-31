@extends('booking.layout')

@php($confirmed = ($result['status'] ?? '') === 'confirmed')

@section('title', $confirmed ? __('booking.done.confirmed_title') : __('booking.done.pending_title'))

@section('content')
    <div class="w-full">
        <div class="text-center">
            <span class="mx-auto flex size-20 items-center justify-center rounded-full @if ($confirmed) bg-tl-pale-green text-tl-green-dark @else bg-tl-tint text-tl-blue @endif" aria-hidden="true">
                {{-- Waiting reads as waiting, not only as another colour. --}}
                @if ($confirmed)<x-heroicon-o-check-circle class="size-12" data-icon-confirmed />@else<x-heroicon-o-clock class="size-12" data-icon-pending />@endif
            </span>
            <h1 class="mt-5 mb-2 text-[clamp(1.375rem,6vw,1.75rem)] text-balance leading-tight font-bold">{{ $confirmed ? __('booking.done.confirmed_title') : __('booking.done.pending_title') }}</h1>
            <p class="mx-auto mt-0 mb-6 max-w-md text-tl-muted">{{ $confirmed ? __('booking.done.confirmed_lead') : __('booking.done.pending_lead') }}</p>
        </div>

        @include('booking.partials.summary')

        @if ($calendarUrls)
            <div class="mt-5 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                <a class="tlb-btn tlb-btn--secondary w-full sm:w-auto" href="{{ $calendarUrls['google'] }}" target="_blank" rel="noopener noreferrer"><x-heroicon-o-calendar-days class="size-5" aria-hidden="true" /><span>{{ __('booking.calendar.google') }}</span></a>
                <a class="tlb-btn tlb-btn--secondary w-full sm:w-auto" href="{{ $calendarUrls['ics'] }}" data-no-busy><x-heroicon-o-arrow-down-tray class="size-5" aria-hidden="true" /><span>{{ __('booking.calendar.ics') }}</span></a>
            </div>
        @endif

        @if ($manageUrl)
            {{-- The only place the patient gets the link: nothing is sent by message (spec 13.1). --}}
            <div class="mt-6 rounded-brand-card border border-tl-border bg-tl-tint p-4" data-manage-box>
                <p class="mt-0 mb-3 font-semibold">{{ __('booking.done.save_link') }}</p>
                <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                    <a class="tlb-btn tlb-btn--primary" href="{{ $manageUrl }}">{{ __('booking.done.manage_button') }}</a>
                    @include('booking.partials.link-tools', ['url' => $manageUrl])
                </div>
                <p class="mt-3 mb-0 text-sm text-tl-muted">{{ __('booking.done.manage_note') }}</p>
            </div>
        @endif

        @if ($clinicPhone !== '')
            <div class="mt-6">
                @include('booking.partials.phone-button', ['clinicPhone' => $clinicPhone, 'quiet' => true])
            </div>
        @endif

        <p class="mt-5 mb-0"><a class="tlb-link tlb-tap font-semibold" href="{{ route('booking.public.landing', ['slug' => $slug]) }}">{{ __('booking.done.another') }}</a></p>
    </div>
@endsection
