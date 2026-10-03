@extends('booking.layout')

@section('title', __('booking.review.title'))

@section('content')
    <a class="bk-back" href="{{ route('booking.public.identity', ['slug' => $slug]) }}">{{ __('booking.back') }}</a>
    <h1 class="bk-title">{{ __('booking.review.title') }}</h1>

    @include('booking.partials.errors')

    <dl class="bk-summary">
        <div><dt>{{ __('booking.review.with') }}</dt><dd>{{ $therapist->fullName() }}</dd></div>
        <div><dt>{{ __('booking.review.when') }}</dt>
            <dd>
                {{ $dateCarbon->translatedFormat('l j F Y') }}<br>
                {{ \Carbon\CarbonImmutable::createFromFormat('H:i', $time)->translatedFormat('g:i A') }} ({{ $zoneLabel }}) · {{ __('booking.minutes', ['count' => $duration]) }}
            </dd></div>
        @if ($location)
            <div><dt>{{ __('booking.review.where') }}</dt>
                <dd>
                    {{ $location->name }}
                    @if (trim((string) $location->address) !== '')<br>{{ $location->address }}@endif
                    @if ($directionsUrl)<br><a class="bk-link" href="{{ $directionsUrl }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a>@endif
                </dd></div>
        @endif
        <div><dt>{{ __('booking.review.who') }}</dt><dd>{{ $patientName }}</dd></div>
        <div><dt>{{ __('booking.review.type') }}</dt><dd>{{ $type->value === 'returning' ? __('booking.review.type_returning') : __('booking.review.type_new') }}</dd></div>
    </dl>

    <p class="bk-muted">{{ $cutoffHours > 0 ? __('booking.review.policy', ['hours' => $cutoffHours]) : __('booking.review.policy_zero') }}</p>

    <form method="post" action="{{ route('booking.public.submit', ['slug' => $slug]) }}" class="bk-form" novalidate>
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
        <label class="bk-radio">
            <input type="checkbox" name="consent" value="1" required>
            <span>{{ __('booking.review.consent') }}</span>
        </label>
        @include('booking.partials.turnstile')
        <button type="submit" class="bk-button bk-button--primary">{{ $type->value === 'returning' ? __('booking.review.submit_returning') : __('booking.review.submit_new') }}</button>
        <p class="bk-muted">{{ __('booking.review.whatsapp_note') }}</p>
    </form>
@endsection
