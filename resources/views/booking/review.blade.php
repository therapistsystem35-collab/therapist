@extends('booking.layout')

@section('title', __('booking.review.title'))

@section('content')
    <a class="my-1 inline-flex min-h-8 items-center text-tl-blue no-underline before:me-1 before:content-['‹'] rtl:before:content-['›']" href="{{ route('booking.public.identity', ['slug' => $slug]) }}">{{ __('booking.back') }}</a>
    <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold">{{ __('booking.review.title') }}</h1>

    @include('booking.partials.errors')

    <dl class="my-4 grid gap-px overflow-hidden rounded-2xl border border-tl-line bg-tl-line [&>div]:grid [&>div]:grid-cols-[90px_1fr] [&>div]:gap-3 [&>div]:bg-white [&>div]:px-3.5 [&>div]:py-3 [&_dt]:text-[0.9rem] [&_dt]:text-tl-muted [&_dd]:m-0 [&_dd]:font-semibold">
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
                    @if ($directionsUrl)<br><a class="text-tl-blue underline" href="{{ $directionsUrl }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a>@endif
                </dd></div>
        @endif
        <div><dt>{{ __('booking.review.who') }}</dt><dd>{{ $patientName }}</dd></div>
        <div><dt>{{ __('booking.review.type') }}</dt><dd>{{ $type->value === 'returning' ? __('booking.review.type_returning') : __('booking.review.type_new') }}</dd></div>
    </dl>

    <p class="my-1 text-tl-muted">{{ $cutoffHours > 0 ? __('booking.review.policy', ['hours' => $cutoffHours]) : __('booking.review.policy_zero') }}</p>

    <form method="post" action="{{ route('booking.public.submit', ['slug' => $slug]) }}" class="block" novalidate>
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
        <label class="my-1.5 flex min-h-12 items-center gap-2.5 rounded-xl border border-tl-line bg-white px-3 py-2 [&_input]:size-5 [&_input]:flex-none">
            <input type="checkbox" name="consent" value="1" required>
            <span>{{ __('booking.review.consent') }}</span>
        </label>
        @include('booking.partials.turnstile')
        <button type="submit" class="mt-3 mb-1 w-full inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border-2 px-5 py-2.5 font-bold no-underline border-tl-blue bg-tl-blue text-white shadow-[0_8px_20px_rgba(32,127,191,0.28)] transition-colors hover:border-tl-blue-dark hover:bg-tl-blue-dark disabled:cursor-not-allowed disabled:opacity-50">{{ $type->value === 'returning' ? __('booking.review.submit_returning') : __('booking.review.submit_new') }}</button>
        <p class="my-1 text-tl-muted">{{ __('booking.review.whatsapp_note') }}</p>
    </form>
@endsection
