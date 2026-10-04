@extends('booking.layout')

@section('title', __('booking.manage.confirm_title_'.$kind))

@section('content')
    <a class="my-1 inline-flex min-h-8 items-center text-tl-blue no-underline before:me-1 before:content-['‹'] rtl:before:content-['›']" href="{{ route('booking.manage.show', ['token' => $token]) }}">{{ __('booking.back') }}</a>
    <h1 class="mt-2 mb-2 text-2xl leading-tight font-bold">{{ __('booking.manage.confirm_title_'.$kind) }}</h1>
    <p class="mb-4 text-tl-muted">{{ __('booking.manage.confirm_lead_'.$kind) }}</p>

    @if ($dateCarbon)
        <p><strong>{{ $dateCarbon->translatedFormat('l j F Y') }}@if ($time), {{ \Carbon\CarbonImmutable::createFromFormat('H:i', $time)->translatedFormat('g:i A') }}@endif</strong></p>
    @endif

    <form method="post" action="{{ route('booking.manage.cancel', ['token' => $token, 'kind' => $kind]) }}" class="block">
        @csrf
        <button type="submit" class="mt-3 mb-1 w-full inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border-2 px-5 py-2.5 font-bold no-underline border-tl-blue bg-tl-blue text-white shadow-[0_8px_20px_rgba(32,127,191,0.28)] transition-colors hover:border-tl-blue-dark hover:bg-tl-blue-dark disabled:cursor-not-allowed disabled:opacity-50">{{ __('booking.manage.confirm_yes') }}</button>
    </form>
    <p><a class="inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border-2 px-5 py-2.5 font-bold no-underline border-tl-blue bg-white text-tl-blue transition-colors hover:bg-tl-blue/10 disabled:cursor-not-allowed disabled:opacity-50" href="{{ route('booking.manage.show', ['token' => $token]) }}">{{ __('booking.manage.confirm_no') }}</a></p>
@endsection
