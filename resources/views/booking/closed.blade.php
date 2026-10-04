@extends('booking.layout')

@section('title', __('booking.closed.title'))

@section('content')
    <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold">{{ __('booking.closed.title') }}</h1>
    <p class="mb-4 text-tl-muted">{{ __('booking.closed.lead') }}</p>
    @if (($clinicPhone ?? '') !== '')
        <p><a class="mt-3 mb-1 w-full inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border-2 px-5 py-2.5 font-bold no-underline border-tl-blue bg-tl-blue text-white shadow-[0_8px_20px_rgba(32,127,191,0.28)] transition-colors hover:border-tl-blue-dark hover:bg-tl-blue-dark disabled:cursor-not-allowed disabled:opacity-50" href="tel:{{ preg_replace('/[^+\d]/', '', $clinicPhone) }}">{{ __('booking.call_clinic', ['phone' => $clinicPhone]) }}</a></p>
    @endif
@endsection
