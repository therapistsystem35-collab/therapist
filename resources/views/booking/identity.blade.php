@extends('booking.layout')

@section('title', __('booking.identity.title_new'))

@php($returning = $type?->value === 'returning')
@php($hasCandidates = $returning && count($candidates) > 0)

@section('content')
    @if ($hasCandidates)
        @include('booking.partials.progress', ['title' => __('booking.identity.title_returning'), 'lead' => __('booking.identity.pick_lead')])
    @elseif ($returning)
        @include('booking.partials.progress', ['title' => __('booking.identity.title_returning'), 'lead' => __('booking.identity.no_candidates')])
    @else
        @include('booking.partials.progress', ['title' => __('booking.identity.title_new')])
    @endif

    @include('booking.partials.errors')

    <form method="post" action="{{ route('booking.public.identity.save', ['slug' => $slug]) }}" class="block max-w-xl" novalidate>
        @csrf

        @if ($hasCandidates)
            <fieldset class="group/pick m-0 grid gap-3 border-0 p-0">
                <legend class="sr-only">{{ __('booking.identity.title_returning') }}</legend>
                @foreach ($candidates as $candidate)
                    <label class="tlb-choice items-center">
                        <input type="radio" name="choice" value="patient:{{ $candidate->patientId }}" @checked($selectedPatientId === $candidate->patientId) required>
                        <span class="font-semibold">{{ $candidate->maskedName }}</span>
                    </label>
                @endforeach
                <label class="tlb-choice items-center">
                    <input type="radio" id="choice-new" name="choice" value="new" @checked($selectedPatientId === null && old('full_name'))>
                    <span class="font-semibold">{{ __('booking.identity.someone_new') }}</span>
                </label>

                <div class="hidden group-has-[#choice-new:checked]/pick:block">
                    <label class="tlb-label mt-1" for="full_name">{{ __('booking.identity.name_label') }}</label>
                    <input class="tlb-input" id="full_name" name="full_name" type="text" autocomplete="name" maxlength="100" value="{{ $fullName }}">
                    <p class="mt-1 mb-0 text-sm text-tl-muted">{{ __('booking.identity.name_hint') }}</p>
                </div>
            </fieldset>
        @else
            <input type="hidden" name="choice" value="new">
            <label class="tlb-label mt-0" for="full_name">{{ __('booking.identity.name_label') }}</label>
            <input class="tlb-input" id="full_name" name="full_name" type="text" autocomplete="name" maxlength="100" value="{{ $fullName }}" required>
            <p class="mt-1 mb-0 text-sm text-tl-muted">{{ __('booking.identity.name_hint') }}</p>
        @endif

        <div class="mt-8">
            <button type="submit" class="tlb-btn tlb-btn--primary">{{ $returning && ! $hasCandidates ? __('booking.identity.continue_new') : __('booking.continue') }}</button>
        </div>
    </form>
@endsection
