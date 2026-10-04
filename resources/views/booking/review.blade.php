@extends('booking.layout')

@section('title', __('booking.review.title'))

@section('content')
    @include('booking.partials.progress', ['title' => __('booking.review.title')])

    @include('booking.partials.errors')

    <div class="max-w-xl">
        @include('booking.partials.summary')

        <p class="mt-4 mb-0 flex items-start gap-2 text-sm text-tl-muted"><x-heroicon-o-information-circle class="mt-0.5 size-4 flex-none" aria-hidden="true" /><span>{{ $cutoffHours > 0 ? __('booking.review.policy', ['hours' => $cutoffHours]) : __('booking.review.policy_zero') }}</span></p>

        <form method="post" action="{{ route('booking.public.submit', ['slug' => $slug]) }}" class="mt-5 block" novalidate>
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
            <label class="tlb-choice items-center">
                <input type="checkbox" name="consent" value="1" required>
                <span>{{ __('booking.review.consent') }}</span>
            </label>
            @include('booking.partials.turnstile')
            <button type="submit" class="tlb-btn tlb-btn--primary">{{ $summary['type'] === 'returning' ? __('booking.review.submit_returning') : __('booking.review.submit_new') }}</button>
            <p class="mt-3 mb-0 text-sm text-tl-muted">{{ __('booking.review.whatsapp_note') }}</p>
        </form>
    </div>
@endsection
