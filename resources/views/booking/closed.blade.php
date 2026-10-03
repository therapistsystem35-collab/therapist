@extends('booking.layout')

@section('title', __('booking.closed.title'))

@section('content')
    <h1 class="bk-title">{{ __('booking.closed.title') }}</h1>
    <p class="bk-lead">{{ __('booking.closed.lead') }}</p>
    @if (($clinicPhone ?? '') !== '')
        <p><a class="bk-button bk-button--primary" href="tel:{{ preg_replace('/[^+\d]/', '', $clinicPhone) }}">{{ __('booking.call_clinic', ['phone' => $clinicPhone]) }}</a></p>
    @endif
@endsection
