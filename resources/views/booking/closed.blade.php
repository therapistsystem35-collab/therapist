@extends('booking.layout')

@section('title', __('booking.closed.title'))

@section('content')
    @include('booking.partials.status-page', [
        'icon' => 'lock',
        'title' => __('booking.closed.title'),
        'lead' => __('booking.closed.lead'),
        'clinicPhone' => $clinicPhone ?? '',
    ])
@endsection
