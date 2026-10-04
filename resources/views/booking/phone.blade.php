@extends('booking.layout')

@section('title', __('booking.phone.title'))

@section('content')
    <a class="my-1 inline-flex min-h-8 items-center text-tl-blue no-underline before:me-1 before:content-['‹'] rtl:before:content-['›']" href="{{ route('booking.public.time', ['slug' => $slug]) }}">{{ __('booking.back') }}</a>
    <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold">{{ __('booking.phone.title') }}</h1>
    <p class="mb-4 text-tl-muted">{{ __('booking.phone.lead') }}</p>

    @include('booking.partials.errors')

    @if (! $codeSent)
        <form method="post" action="{{ route('booking.public.phone.send', ['slug' => $slug]) }}" class="block" novalidate>
            @csrf
            <label class="mt-3 mb-1.5 block font-semibold" for="phone">{{ __('booking.phone.label') }}</label>
            <input class="block min-h-12 w-full rounded-xl border border-tl-line bg-white px-3 py-2.5 text-inherit focus-visible:border-tl-blue focus-visible:outline-3 focus-visible:outline-tl-blue/35" id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" value="{{ old('phone') }}" required>
            <p class="mt-1 mb-3 text-sm text-tl-muted">{{ __('booking.phone.hint') }}</p>
            @include('booking.partials.turnstile')
            <button type="submit" class="mt-3 mb-1 w-full inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border-2 px-5 py-2.5 font-bold no-underline border-tl-blue bg-tl-blue text-white shadow-[0_8px_20px_rgba(32,127,191,0.28)] transition-colors hover:border-tl-blue-dark hover:bg-tl-blue-dark disabled:cursor-not-allowed disabled:opacity-50">{{ __('booking.phone.send') }}</button>
        </form>
    @else
        {{-- Never says whether the number belongs to an existing patient (spec 15.4.1). --}}
        <p class="my-3 rounded-xl border px-3.5 py-2.5 [&_ul]:m-0 [&_ul]:list-disc [&_ul]:ps-[18px] border-emerald-300 bg-emerald-50" role="status">{{ __('booking.phone.sent_generic') }}</p>

        <form method="post" action="{{ route('booking.public.phone.verify', ['slug' => $slug]) }}" class="block" novalidate>
            @csrf
            <label class="mt-3 mb-1.5 block font-semibold" for="code">{{ __('booking.phone.code_label') }}</label>
            <input class="block min-h-12 w-full rounded-xl border border-tl-line bg-white px-3 py-2.5 text-inherit focus-visible:border-tl-blue focus-visible:outline-3 focus-visible:outline-tl-blue/35 text-center text-[1.4rem] tracking-[0.4em]" id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" required>
            <button type="submit" class="mt-3 mb-1 w-full inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border-2 px-5 py-2.5 font-bold no-underline border-tl-blue bg-tl-blue text-white shadow-[0_8px_20px_rgba(32,127,191,0.28)] transition-colors hover:border-tl-blue-dark hover:bg-tl-blue-dark disabled:cursor-not-allowed disabled:opacity-50">{{ __('booking.phone.verify') }}</button>
        </form>

        <form method="post" action="{{ route('booking.public.phone.change', ['slug' => $slug]) }}" class="inline">
            @csrf
            <button type="submit" class="cursor-pointer border-0 bg-transparent py-2 text-tl-blue underline">{{ __('booking.phone.change') }}</button>
        </form>
        <p class="my-1 text-tl-muted">{{ __('booking.phone.resend', ['seconds' => $cooldown]) }}</p>
        @if ($clinicPhone !== '')
            <p class="my-1 text-tl-muted">{{ __('booking.phone.not_received', ['phone' => $clinicPhone]) }}</p>
        @endif
    @endif
@endsection
