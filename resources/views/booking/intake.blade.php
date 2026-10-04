@extends('booking.layout')

@section('title', __('booking.intake.title'))

@section('content')
    <a class="bk-back" href="{{ route('booking.public.identity', ['slug' => $slug]) }}">{{ __('booking.back') }}</a>
    <h1 class="bk-title">{{ __('booking.intake.title') }}</h1>
    <p class="bk-lead">{{ __('booking.intake.lead') }}</p>

    @include('booking.partials.errors')

    <form method="post" action="{{ route('booking.public.intake.save', ['slug' => $slug]) }}" class="bk-form" novalidate>
        @csrf

        <label class="bk-label" for="main_complaint">{{ __('booking.intake.main_complaint') }}</label>
        <textarea class="bk-input bk-input--area" id="main_complaint" name="main_complaint" rows="3" maxlength="{{ $maxText }}">{{ $values['main_complaint'] ?? '' }}</textarea>

        <fieldset class="bk-fieldset">
            <legend class="bk-label">{{ __('booking.intake.pain_area') }}</legend>
            <div class="bk-chips">
                @foreach ($areas as $area)
                    <label class="bk-chip">
                        <input type="checkbox" name="pain_areas[]" value="{{ $area }}" @checked(in_array($area, (array) ($values['pain_areas'] ?? []), true))>
                        <span>{{ __('booking.intake.areas.'.$area) }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <label class="bk-label" for="pain_level">{{ __('booking.intake.pain_level') }}</label>
        <select class="bk-input" id="pain_level" name="pain_level">
            <option value="">{{ __('booking.intake.not_sure') }}</option>
            @foreach (range(0, 10) as $n)
                <option value="{{ $n }}" @selected(isset($values['pain_level']) && (string) $values['pain_level'] === (string) $n)>{{ $n }}</option>
            @endforeach
        </select>
        <p class="bk-hint">{{ __('booking.intake.pain_hint') }}</p>

        @if ($returning)
            <fieldset class="bk-fieldset">
                <legend class="bk-label">{{ __('booking.intake.progression') }}</legend>
                @foreach (['better', 'same', 'worse'] as $option)
                    <label class="bk-radio">
                        <input type="radio" name="progression" value="{{ $option }}" @checked(($values['progression'] ?? null) === $option)>
                        <span>{{ __('booking.intake.progression_'.$option) }}</span>
                    </label>
                @endforeach
            </fieldset>
        @endif

        <label class="bk-label" for="medical_history">{{ __('booking.intake.medical_history') }}</label>
        <textarea class="bk-input bk-input--area" id="medical_history" name="medical_history" rows="3" maxlength="{{ $maxText }}">{{ $values['medical_history'] ?? '' }}</textarea>

        <label class="bk-label" for="allergies">{{ __('booking.intake.allergies') }}</label>
        <textarea class="bk-input bk-input--area" id="allergies" name="allergies" rows="2" maxlength="{{ $maxText }}">{{ $values['allergies'] ?? '' }}</textarea>

        <label class="bk-label" for="medications">{{ __('booking.intake.medications') }}</label>
        <textarea class="bk-input bk-input--area" id="medications" name="medications" rows="2" maxlength="{{ $maxText }}">{{ $values['medications'] ?? '' }}</textarea>

        <p class="bk-hint">{{ __('booking.intake.privacy') }}</p>

        <button type="submit" class="bk-button bk-button--primary">{{ __('booking.continue') }}</button>
        <button type="submit" name="skip" value="1" class="bk-button bk-button--skip">{{ __('booking.intake.skip') }}</button>
    </form>
@endsection
