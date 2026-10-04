@extends('booking.layout')

@section('title', __('booking.inactive.title'))

@section('content')
    <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold">{{ __('booking.inactive.title') }}</h1>
    <p class="mb-4 text-tl-muted">{{ __('booking.inactive.lead') }}</p>
@endsection
