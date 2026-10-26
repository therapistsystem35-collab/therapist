@extends('booking.layout')

@section('title', __('booking.review.title'))

@section('content')
    @include('booking.partials.progress', ['title' => __('booking.review.title')])

    @include('booking.partials.errors')

    <div class="contents">
        @include('booking.partials.summary', ['showType' => false])

        <p class="mt-4 mb-0 flex items-start gap-2 text-sm text-tl-muted"><x-heroicon-o-information-circle class="mt-0.5 size-4 flex-none" aria-hidden="true" /><span>{{ $cutoffHours > 0 ? __('booking.review.policy', ['hours' => $cutoffHours]) : __('booking.review.policy_zero') }}</span></p>

        <form method="post" action="{{ route('booking.public.submit', ['slug' => $slug]) }}" class="tlb-form" novalidate>
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
            <label class="tlb-choice mt-5 items-center @error('consent') border-tl-danger @enderror" data-consent-row>
                <input type="checkbox" id="consent" name="consent" value="1" data-required-message="{{ __('booking.errors.consent') }}" @error('consent') aria-invalid="true" aria-describedby="consent-error" @enderror required>
                <span>{{ __('booking.review.consent') }}</span>
            </label>
            @include('booking.partials.field-error', ['name' => 'consent'])
            @include('booking.partials.turnstile')
            <div class="tlb-actionbar">
                <button type="submit" class="tlb-btn tlb-btn--primary">{{ $summary['type'] === 'returning' ? __('booking.review.submit_returning') : __('booking.review.submit_new') }}</button>
            </div>
        </form>
    </div>
@endsection
