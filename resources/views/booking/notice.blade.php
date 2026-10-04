@extends('booking.layout')

@section('title', __('booking.notice.'.$kind.'_title'))

@section('content')
    @include('booking.partials.status-page', [
        'icon' => in_array($kind, ['rate_limited', 'rate_limited_slots'], true) ? 'clock' : ($kind === 'closed' ? 'lock' : 'alert'),
        'title' => __('booking.notice.'.$kind.'_title'),
        'lead' => __('booking.notice.'.$kind.'_lead', $replace ?? []),
        'clinicPhone' => $clinicPhone ?? '',
        'backUrl' => route('booking.public.landing', ['slug' => $slug]),
        'backLabel' => __('booking.notice.back_to_start'),
    ])
@endsection
