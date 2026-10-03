@extends('booking.layout')

@section('title', __('booking.notice.rate_limited_slots_title'))

@section('content')
    <h1 class="bk-title">{{ __('booking.notice.rate_limited_slots_title') }}</h1>
    <p class="bk-lead">{{ __('booking.notice.rate_limited_slots_lead') }}</p>
@endsection
