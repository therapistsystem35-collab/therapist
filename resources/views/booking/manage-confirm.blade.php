@extends('booking.layout')

@section('title', __('booking.manage.confirm_title_'.$kind))

@section('content')
    <a class="bk-back" href="{{ route('booking.manage.show', ['token' => $token]) }}">{{ __('booking.back') }}</a>
    <h1 class="bk-title">{{ __('booking.manage.confirm_title_'.$kind) }}</h1>
    <p class="bk-lead">{{ __('booking.manage.confirm_lead_'.$kind) }}</p>

    @if ($dateCarbon)
        <p><strong>{{ $dateCarbon->translatedFormat('l j F Y') }}@if ($time), {{ \Carbon\CarbonImmutable::createFromFormat('H:i', $time)->translatedFormat('g:i A') }}@endif</strong></p>
    @endif

    <form method="post" action="{{ route('booking.manage.cancel', ['token' => $token, 'kind' => $kind]) }}" class="bk-form">
        @csrf
        <button type="submit" class="bk-button bk-button--primary">{{ __('booking.manage.confirm_yes') }}</button>
    </form>
    <p><a class="bk-button" href="{{ route('booking.manage.show', ['token' => $token]) }}">{{ __('booking.manage.confirm_no') }}</a></p>
@endsection
