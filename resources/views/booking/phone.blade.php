@extends('booking.layout')

@section('title', __('booking.phone.title'))

@section('content')
    <a class="bk-back" href="{{ route('booking.public.time', ['slug' => $slug]) }}">{{ __('booking.back') }}</a>
    <h1 class="bk-title">{{ __('booking.phone.title') }}</h1>
    <p class="bk-lead">{{ __('booking.phone.lead') }}</p>

    @include('booking.partials.errors')

    @if (! $codeSent)
        <form method="post" action="{{ route('booking.public.phone.send', ['slug' => $slug]) }}" class="bk-form" novalidate>
            @csrf
            <label class="bk-label" for="phone">{{ __('booking.phone.label') }}</label>
            <input class="bk-input" id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" value="{{ old('phone') }}" required>
            <p class="bk-hint">{{ __('booking.phone.hint') }}</p>
            @include('booking.partials.turnstile')
            <button type="submit" class="bk-button bk-button--primary">{{ __('booking.phone.send') }}</button>
        </form>
    @else
        {{-- Never says whether the number belongs to an existing patient (spec 15.4.1). --}}
        <p class="bk-alert bk-alert--ok" role="status">{{ __('booking.phone.sent_generic') }}</p>

        <form method="post" action="{{ route('booking.public.phone.verify', ['slug' => $slug]) }}" class="bk-form" novalidate>
            @csrf
            <label class="bk-label" for="code">{{ __('booking.phone.code_label') }}</label>
            <input class="bk-input bk-input--code" id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" required>
            <button type="submit" class="bk-button bk-button--primary">{{ __('booking.phone.verify') }}</button>
        </form>

        <form method="post" action="{{ route('booking.public.phone.change', ['slug' => $slug]) }}" class="bk-inline">
            @csrf
            <button type="submit" class="bk-link bk-link--button">{{ __('booking.phone.change') }}</button>
        </form>
        <p class="bk-muted">{{ __('booking.phone.resend', ['seconds' => $cooldown]) }}</p>
        @if ($clinicPhone !== '')
            <p class="bk-muted">{{ __('booking.phone.not_received', ['phone' => $clinicPhone]) }}</p>
        @endif
    @endif
@endsection
