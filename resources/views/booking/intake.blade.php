@extends('booking.layout')

@section('title', __('booking.intake.title'))

@section('content')
    @include('booking.partials.progress', ['title' => __('booking.intake.title'), 'lead' => __('booking.intake.lead')])

    @include('booking.partials.errors')

    <form method="post" action="{{ route('booking.public.intake.save', ['slug' => $slug]) }}" class="block max-w-xl" novalidate>
        @csrf

        <label class="tlb-label" for="main_complaint">{{ __('booking.intake.main_complaint') }}</label>
        <textarea class="tlb-input min-h-24 resize-y" id="main_complaint" name="main_complaint" rows="3" maxlength="{{ $maxText }}">{{ $values['main_complaint'] ?? '' }}</textarea>

        <fieldset class="m-0 mb-3 grid gap-2 border-0 p-0">
            <legend class="tlb-label">{{ __('booking.intake.pain_area') }}</legend>
            <div class="my-1.5 flex flex-wrap gap-2">
                @foreach ($areas as $area)
                    <label class="tlb-choice items-center rounded-full px-3 py-1.5">
                        <input type="checkbox" name="pain_areas[]" value="{{ $area }}" @checked(in_array($area, (array) ($values['pain_areas'] ?? []), true))>
                        <span>{{ __('booking.intake.areas.'.$area) }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <label class="tlb-label" for="pain_level">{{ __('booking.intake.pain_level') }}</label>
        <select class="tlb-input" id="pain_level" name="pain_level">
            <option value="">{{ __('booking.intake.not_sure') }}</option>
            @foreach (range(0, 10) as $n)
                <option value="{{ $n }}" @selected(isset($values['pain_level']) && (string) $values['pain_level'] === (string) $n)>{{ $n }}</option>
            @endforeach
        </select>
        <p class="mt-1 mb-3 text-sm text-tl-muted">{{ __('booking.intake.pain_hint') }}</p>

        @if ($returning)
            <fieldset class="m-0 mb-3 grid gap-2 border-0 p-0">
                <legend class="tlb-label">{{ __('booking.intake.progression') }}</legend>
                @foreach (['better', 'same', 'worse'] as $option)
                    <label class="tlb-choice items-center">
                        <input type="radio" name="progression" value="{{ $option }}" @checked(($values['progression'] ?? null) === $option)>
                        <span>{{ __('booking.intake.progression_'.$option) }}</span>
                    </label>
                @endforeach
            </fieldset>
        @endif

        <label class="tlb-label" for="medical_history">{{ __('booking.intake.medical_history') }}</label>
        <textarea class="tlb-input min-h-24 resize-y" id="medical_history" name="medical_history" rows="3" maxlength="{{ $maxText }}">{{ $values['medical_history'] ?? '' }}</textarea>

        <label class="tlb-label" for="allergies">{{ __('booking.intake.allergies') }}</label>
        <textarea class="tlb-input min-h-24 resize-y" id="allergies" name="allergies" rows="2" maxlength="{{ $maxText }}">{{ $values['allergies'] ?? '' }}</textarea>

        <label class="tlb-label" for="medications">{{ __('booking.intake.medications') }}</label>
        <textarea class="tlb-input min-h-24 resize-y" id="medications" name="medications" rows="2" maxlength="{{ $maxText }}">{{ $values['medications'] ?? '' }}</textarea>

        <p class="mt-1 mb-3 text-sm text-tl-muted">{{ __('booking.intake.privacy') }}</p>

        <div class="mt-8 flex flex-col gap-3">
            <button type="submit" class="tlb-btn tlb-btn--primary">{{ __('booking.continue') }}</button>
            <button type="submit" name="skip" value="1" class="tlb-link w-fit cursor-pointer border-0 bg-transparent p-0 py-1 font-semibold no-underline">{{ __('booking.intake.skip') }}</button>
        </div>
    </form>
@endsection
