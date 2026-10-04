@extends('booking.layout')

@php($confirmed = ($result['status'] ?? '') === 'confirmed')

@section('title', $confirmed ? __('booking.done.confirmed_title') : __('booking.done.pending_title'))

@section('content')
    <div class="mx-auto max-w-xl">
        <div class="text-center">
            <span class="mx-auto flex size-20 items-center justify-center rounded-full @if ($confirmed) bg-tl-pale-green text-tl-green-dark @else bg-tl-tint text-tl-blue @endif" aria-hidden="true"><x-heroicon-o-check-circle class="size-12" /></span>
            <h1 class="mt-5 mb-2 text-2xl leading-tight font-bold sm:text-[1.75rem]">{{ $confirmed ? __('booking.done.confirmed_title') : __('booking.done.pending_title') }}</h1>
            <p class="mx-auto mt-0 mb-6 max-w-md text-tl-muted">{{ $confirmed ? __('booking.done.confirmed_lead') : __('booking.done.pending_lead') }}</p>
        </div>

        @include('booking.partials.summary')

        @if ($manageUrl)
            <div class="mt-6">
                <a class="tlb-btn tlb-btn--primary" href="{{ $manageUrl }}">{{ __('booking.done.manage_button') }}</a>
                <p class="mt-3 mb-0 text-sm text-tl-muted">{{ __('booking.done.manage_note') }}</p>
            </div>
        @endif

        <p class="mt-5 mb-0 flex items-center gap-2 text-sm text-tl-muted"><x-heroicon-o-chat-bubble-left-ellipsis class="size-4 flex-none" aria-hidden="true" />{{ __('booking.done.whatsapp') }}</p>

        @if (($result['clinic_phone'] ?? '') !== '')
            <p class="mt-2 mb-0 text-sm text-tl-muted">{{ __('booking.clinic_phone_line', ['phone' => '']) }}<a class="tlb-link font-semibold" dir="ltr" href="tel:{{ preg_replace('/[^+\d]/', '', $result['clinic_phone']) }}">{{ $result['clinic_phone'] }}</a></p>
        @endif

        <p class="mt-4 mb-0"><a class="tlb-link font-semibold" href="{{ route('booking.public.landing', ['slug' => $slug]) }}">{{ __('booking.done.another') }}</a></p>
    </div>
@endsection
