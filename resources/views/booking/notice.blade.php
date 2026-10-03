@extends('booking.layout')

@section('title', __('booking.notice.'.$kind.'_title'))

@section('content')
    <h1 class="bk-title">{{ __('booking.notice.'.$kind.'_title') }}</h1>
    <p class="bk-lead">{{ __('booking.notice.'.$kind.'_lead', $replace ?? []) }}</p>

    @if (($clinicPhone ?? '') !== '')
        <p><a class="bk-button bk-button--primary" href="tel:{{ preg_replace('/[^+\d]/', '', $clinicPhone) }}">{{ __('booking.call_clinic', ['phone' => $clinicPhone]) }}</a></p>
    @endif
    <p><a class="bk-link" href="{{ route('booking.public.landing', ['slug' => $slug]) }}">{{ __('booking.notice.back_to_start') }}</a></p>
@endsection
