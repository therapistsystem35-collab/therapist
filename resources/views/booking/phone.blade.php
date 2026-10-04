@extends('booking.layout')

@section('title', __('booking.phone.title'))

@section('content')
    @if (! $codeSent)
        @include('booking.partials.progress', ['title' => __('booking.phone.title'), 'lead' => __('booking.phone.lead')])
    @else
        @include('booking.partials.progress', ['title' => __('booking.phone.code_title'), 'lead' => __('booking.phone.code_lead')])
    @endif

    @include('booking.partials.errors')

    @if (! $codeSent)
        <form method="post" action="{{ route('booking.public.phone.send', ['slug' => $slug]) }}" class="block max-w-md" novalidate>
            @csrf
            <label class="tlb-label mt-0" for="phone">{{ __('booking.phone.label') }}</label>
            <div class="flex gap-2" dir="ltr">
                <div class="relative flex flex-none items-center">
                    <img id="phone-flag" class="pointer-events-none absolute start-3 h-4 w-6 rounded-[2px] object-cover" src="https://flagcdn.com/w40/{{ strtolower($countries[0]['code']) }}.png" alt="" width="24" height="16">
                    <select class="tlb-input w-auto ps-11" name="country" id="country" aria-label="{{ __('booking.phone.country') }}" data-country="#phone-flag">
                        @foreach ($countries as $country)
                            <option value="{{ $country['code'] }}" @selected(old('country', $countries[0]['code']) === $country['code'])>+{{ $country['dial'] }}</option>
                        @endforeach
                    </select>
                </div>
                <input class="tlb-input min-w-0 flex-1" id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="71 123 456" dir="ltr" value="{{ old('phone', $phoneNational) }}" required>
            </div>
            <p class="mt-2 mb-0 flex items-center gap-1.5 text-sm text-tl-muted"><x-heroicon-o-chat-bubble-left-ellipsis class="size-4 flex-none" aria-hidden="true" />{{ __('booking.phone.whatsapp_note') }}</p>

            <div class="mt-4">
                @include('booking.partials.turnstile')
            </div>
            <button type="submit" class="tlb-btn tlb-btn--primary">{{ __('booking.phone.send') }}</button>
        </form>
    @else
        {{-- Never says whether the number belongs to an existing patient (spec 15.4.1). --}}
        <p class="tlb-alert tlb-alert--ok mt-0" role="status">{{ __('booking.phone.sent_generic') }}</p>

        <form method="post" action="{{ route('booking.public.phone.verify', ['slug' => $slug]) }}" class="block max-w-md" data-otp novalidate>
            @csrf
            <label class="tlb-label mt-0" for="code">{{ __('booking.phone.code_label') }}</label>

            {{-- Without JavaScript the single field below is used. With it, the six boxes replace it. --}}
            <input class="tlb-input text-center text-[1.4rem] tracking-[0.4em]" id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" data-otp-fallback required>
            <input type="hidden" name="code" value="" data-otp-value disabled>
            <div class="grid grid-cols-6 gap-2" dir="ltr" role="group" aria-label="{{ __('booking.phone.code_label') }}" data-otp-boxes hidden>
                @for ($i = 1; $i <= 6; $i++)
                    <input class="tlb-otp__box" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" autocomplete="{{ $i === 1 ? 'one-time-code' : 'off' }}" aria-label="{{ __('booking.phone.digit', ['n' => $i]) }}" data-otp-box>
                @endfor
            </div>

            <div class="mt-6">
                <button type="submit" class="tlb-btn tlb-btn--primary">{{ __('booking.phone.verify') }}</button>
            </div>
        </form>

        <div class="mt-6 flex max-w-md flex-col gap-2">
            <form method="post" action="{{ route('booking.public.phone.change', ['slug' => $slug]) }}">
                @csrf
                <button type="submit" class="tlb-btn tlb-btn--secondary w-full sm:w-auto" data-resend data-seconds="{{ $cooldown }}" data-label-wait="{{ __('booking.phone.resend_in', ['time' => ':time']) }}" data-label-ready="{{ __('booking.phone.resend_button') }}">{{ __('booking.phone.resend_button') }}</button>
            </form>
            <form method="post" action="{{ route('booking.public.phone.change', ['slug' => $slug]) }}">
                @csrf
                <button type="submit" class="tlb-link cursor-pointer border-0 bg-transparent p-0 py-1">{{ __('booking.phone.change') }}</button>
            </form>
            @if ($clinicPhone !== '')
                <p class="m-0 text-sm text-tl-muted">{{ __('booking.phone.not_received') }} <a class="tlb-link font-semibold" dir="ltr" href="tel:{{ preg_replace('/[^+\d]/', '', $clinicPhone) }}">{{ $clinicPhone }}</a></p>
            @endif
        </div>
    @endif
@endsection
