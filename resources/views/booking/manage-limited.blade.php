@extends('booking.layout')

@section('title', __('booking.notice.rate_limited_slots_title'))

@section('content')
    <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold">{{ __('booking.notice.rate_limited_slots_title') }}</h1>
    <p class="mb-4 text-tl-muted">{{ __('booking.notice.rate_limited_slots_lead') }}</p>
@endsection
