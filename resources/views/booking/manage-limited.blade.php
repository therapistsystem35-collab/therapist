@extends('booking.layout')

@section('title', __('booking.notice.rate_limited_slots_title'))

@section('content')
    @include('booking.partials.status-page', [
        'icon' => 'clock',
        'title' => __('booking.notice.rate_limited_slots_title'),
        'lead' => __('booking.notice.rate_limited_slots_lead'),
    ])
@endsection
