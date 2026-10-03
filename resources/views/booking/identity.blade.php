@extends('booking.layout')

@section('title', __('booking.identity.title_new'))

@section('content')
    <a class="bk-back" href="{{ route('booking.public.time', ['slug' => $slug]) }}">{{ __('booking.back') }}</a>

    @include('booking.partials.errors')

    <form method="post" action="{{ route('booking.public.identity.save', ['slug' => $slug]) }}" class="bk-form" novalidate>
        @csrf

        @if ($type?->value === 'returning' && count($candidates) > 0)
            <h1 class="bk-title">{{ __('booking.identity.title_returning') }}</h1>
            <p class="bk-lead">{{ __('booking.identity.pick_lead') }}</p>

            <fieldset class="bk-fieldset">
                @foreach ($candidates as $candidate)
                    <label class="bk-radio">
                        <input type="radio" name="choice" value="patient:{{ $candidate->patientId }}" @checked($selectedPatientId === $candidate->patientId) required>
                        <span>{{ $candidate->maskedName }}</span>
                    </label>
                @endforeach
                <label class="bk-radio">
                    <input type="radio" name="choice" value="new" @checked($selectedPatientId === null && old('full_name'))>
                    <span>{{ __('booking.identity.someone_new') }}</span>
                </label>
            </fieldset>

            <label class="bk-label" for="full_name">{{ __('booking.identity.name_label') }}</label>
            <input class="bk-input" id="full_name" name="full_name" type="text" autocomplete="name" maxlength="100" value="{{ $fullName }}">
            <p class="bk-hint">{{ __('booking.identity.name_hint') }}</p>
            <button type="submit" class="bk-button bk-button--primary">{{ __('booking.continue') }}</button>
        @else
            @if ($type?->value === 'returning')
                <h1 class="bk-title">{{ __('booking.identity.title_returning') }}</h1>
                <p class="bk-lead">{{ __('booking.identity.no_candidates') }}</p>
            @else
                <h1 class="bk-title">{{ __('booking.identity.title_new') }}</h1>
            @endif

            <input type="hidden" name="choice" value="new">
            <label class="bk-label" for="full_name">{{ __('booking.identity.name_label') }}</label>
            <input class="bk-input" id="full_name" name="full_name" type="text" autocomplete="name" maxlength="100" value="{{ $fullName }}" required>
            <p class="bk-hint">{{ __('booking.identity.name_hint') }}</p>
            <button type="submit" class="bk-button bk-button--primary">
                {{ $type?->value === 'returning' ? __('booking.identity.continue_new') : __('booking.continue') }}
            </button>
        @endif
    </form>
@endsection
