@extends('booking.layout')

@section('title', __('booking.manage.gone_title'))

@section('content')
    @include('booking.partials.status-page', [
        'icon' => 'link',
        'title' => __('booking.manage.gone_title'),
        'lead' => __('booking.manage.gone_lead'),
    ])
@endsection
