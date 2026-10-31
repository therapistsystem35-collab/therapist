@extends('booking.layout')

@section('title', __('booking.inactive.title'))

@section('content')
    @include('booking.partials.status-page', [
        'icon' => 'link',
        'title' => __('booking.inactive.title'),
        'lead' => __('booking.inactive.lead'),
    ])
@endsection
