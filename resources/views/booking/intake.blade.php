@extends('booking.layout')

@section('title', __('booking.intake.title'))

@section('content')
    <a class="my-1 inline-flex min-h-8 items-center text-tl-blue no-underline before:me-1 before:content-['‹'] rtl:before:content-['›']" href="{{ route('booking.public.identity', ['slug' => $slug]) }}">{{ __('booking.back') }}</a>
    <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold">{{ __('booking.intake.title') }}</h1>
    <p class="mb-4 text-tl-muted">{{ __('booking.intake.lead') }}</p>

    @include('booking.partials.errors')

    <form method="post" action="{{ route('booking.public.intake.save', ['slug' => $slug]) }}" class="block" novalidate>
        @csrf

        <label class="mt-3 mb-1.5 block font-semibold" for="main_complaint">{{ __('booking.intake.main_complaint') }}</label>
        <textarea class="block min-h-12 w-full rounded-xl border border-tl-line bg-white px-3 py-2.5 text-inherit focus-visible:border-tl-blue focus-visible:outline-3 focus-visible:outline-tl-blue/35 min-h-24 resize-y" id="main_complaint" name="main_complaint" rows="3" maxlength="{{ $maxText }}">{{ $values['main_complaint'] ?? '' }}</textarea>

        <fieldset class="m-0 mb-3 grid gap-2 border-0 p-0">
            <legend class="mt-3 mb-1.5 block font-semibold">{{ __('booking.intake.pain_area') }}</legend>
            <div class="my-1.5 flex flex-wrap gap-2">
                @foreach ($areas as $area)
                    <label class="inline-flex min-h-10 cursor-pointer items-center gap-1.5 rounded-full border border-tl-line bg-white px-3 py-1.5 [&_input]:size-[18px]">
                        <input type="checkbox" name="pain_areas[]" value="{{ $area }}" @checked(in_array($area, (array) ($values['pain_areas'] ?? []), true))>
                        <span>{{ __('booking.intake.areas.'.$area) }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <label class="mt-3 mb-1.5 block font-semibold" for="pain_level">{{ __('booking.intake.pain_level') }}</label>
        <select class="block min-h-12 w-full rounded-xl border border-tl-line bg-white px-3 py-2.5 text-inherit focus-visible:border-tl-blue focus-visible:outline-3 focus-visible:outline-tl-blue/35" id="pain_level" name="pain_level">
            <option value="">{{ __('booking.intake.not_sure') }}</option>
            @foreach (range(0, 10) as $n)
                <option value="{{ $n }}" @selected(isset($values['pain_level']) && (string) $values['pain_level'] === (string) $n)>{{ $n }}</option>
            @endforeach
        </select>
        <p class="mt-1 mb-3 text-sm text-tl-muted">{{ __('booking.intake.pain_hint') }}</p>

        @if ($returning)
            <fieldset class="m-0 mb-3 grid gap-2 border-0 p-0">
                <legend class="mt-3 mb-1.5 block font-semibold">{{ __('booking.intake.progression') }}</legend>
                @foreach (['better', 'same', 'worse'] as $option)
                    <label class="my-1.5 flex min-h-12 items-center gap-2.5 rounded-xl border border-tl-line bg-white px-3 py-2 [&_input]:size-5 [&_input]:flex-none">
                        <input type="radio" name="progression" value="{{ $option }}" @checked(($values['progression'] ?? null) === $option)>
                        <span>{{ __('booking.intake.progression_'.$option) }}</span>
                    </label>
                @endforeach
            </fieldset>
        @endif

        <label class="mt-3 mb-1.5 block font-semibold" for="medical_history">{{ __('booking.intake.medical_history') }}</label>
        <textarea class="block min-h-12 w-full rounded-xl border border-tl-line bg-white px-3 py-2.5 text-inherit focus-visible:border-tl-blue focus-visible:outline-3 focus-visible:outline-tl-blue/35 min-h-24 resize-y" id="medical_history" name="medical_history" rows="3" maxlength="{{ $maxText }}">{{ $values['medical_history'] ?? '' }}</textarea>

        <label class="mt-3 mb-1.5 block font-semibold" for="allergies">{{ __('booking.intake.allergies') }}</label>
        <textarea class="block min-h-12 w-full rounded-xl border border-tl-line bg-white px-3 py-2.5 text-inherit focus-visible:border-tl-blue focus-visible:outline-3 focus-visible:outline-tl-blue/35 min-h-24 resize-y" id="allergies" name="allergies" rows="2" maxlength="{{ $maxText }}">{{ $values['allergies'] ?? '' }}</textarea>

        <label class="mt-3 mb-1.5 block font-semibold" for="medications">{{ __('booking.intake.medications') }}</label>
        <textarea class="block min-h-12 w-full rounded-xl border border-tl-line bg-white px-3 py-2.5 text-inherit focus-visible:border-tl-blue focus-visible:outline-3 focus-visible:outline-tl-blue/35 min-h-24 resize-y" id="medications" name="medications" rows="2" maxlength="{{ $maxText }}">{{ $values['medications'] ?? '' }}</textarea>

        <p class="mt-1 mb-3 text-sm text-tl-muted">{{ __('booking.intake.privacy') }}</p>

        <button type="submit" class="mt-3 mb-1 w-full inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border-2 px-5 py-2.5 font-bold no-underline border-tl-blue bg-tl-blue text-white shadow-[0_8px_20px_rgba(32,127,191,0.28)] transition-colors hover:border-tl-blue-dark hover:bg-tl-blue-dark disabled:cursor-not-allowed disabled:opacity-50">{{ __('booking.continue') }}</button>
        <button type="submit" name="skip" value="1" class="mt-2 w-full inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border-2 px-5 py-2.5 font-bold no-underline border-tl-line bg-white text-tl-muted">{{ __('booking.intake.skip') }}</button>
    </form>
@endsection
