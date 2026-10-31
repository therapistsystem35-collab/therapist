@extends('booking.layout')

@section('title', __('booking.code.title'))

{{-- Only with booking.otp_enabled, for new patients (spec 7.4). --}}
@section('content')
    {{-- One line under the title. Never says whether the number belongs to an existing patient (spec 15.4.1). --}}
    @include('booking.partials.progress', ['title' => __('booking.code.title'), 'lead' => __('booking.code.sent_generic')])

    @include('booking.partials.errors')

    <form method="post" action="{{ route('booking.public.code.verify', ['slug' => $slug]) }}" class="tlb-form" data-otp novalidate>
        @csrf
        <label class="tlb-label mt-0" for="code">{{ __('booking.code.label') }}</label>

        {{-- Without JavaScript the single field below is used. With it, the six boxes replace it. --}}
        <input class="tlb-input text-center text-[1.4rem] tracking-[0.4em]" id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" enterkeyhint="done" maxlength="6" dir="ltr" @error('code') aria-invalid="true" aria-describedby="code-error" @enderror data-otp-fallback required>
        <input type="hidden" name="code" value="" data-otp-value disabled>
        <div class="grid grid-cols-6 gap-1 min-[360px]:gap-2" dir="ltr" role="group" aria-label="{{ __('booking.code.label') }}" @error('code') aria-describedby="code-error" @enderror data-otp-boxes hidden>
            @for ($i = 1; $i <= 6; $i++)
                <input class="tlb-otp__box" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" autocomplete="{{ $i === 1 ? 'one-time-code' : 'off' }}" @error('code') aria-invalid="true" @enderror aria-label="{{ __('booking.code.digit', ['n' => $i]) }}" data-otp-box>
            @endfor
        </div>
        @include('booking.partials.field-error', ['name' => 'code'])

        <div class="tlb-actionbar">
            <button type="submit" class="tlb-btn tlb-btn--primary">{{ __('booking.code.verify') }}</button>
        </div>
    </form>

    <div class="mt-6 flex flex-col items-start gap-1">
        {{-- A new code needs the bot check again, so it goes back through the details step. A quiet link:
             the one button on this page is Verify. --}}
        <a class="tlb-link tlb-tap font-semibold" href="{{ route('booking.public.details', ['slug' => $slug]) }}" data-resend data-seconds="{{ $cooldown }}" data-label-wait="{{ __('booking.code.resend_in', ['time' => ':time']) }}" data-label-ready="{{ __('booking.code.resend') }}">{{ __('booking.code.resend') }}</a>
        @if ($clinicPhone !== '')
            <p class="m-0 text-sm text-tl-muted">{{ __('booking.code.not_received') }} <a class="tlb-link tlb-tap font-semibold whitespace-nowrap [overflow-wrap:normal]" dir="ltr" href="{{ \App\Domains\Booking\Support\BookingContactLinks::tel($clinicPhone) }}">{{ $clinicPhone }}</a></p>
        @endif
    </div>
@endsection
