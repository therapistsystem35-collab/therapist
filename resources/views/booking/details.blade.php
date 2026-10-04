@extends('booking.layout')

@php($title = $returning ? __('booking.details.title_returning') : __('booking.details.title_new'))

@section('title', $title)

@section('content')
    @include('booking.partials.progress', ['title' => $title, 'lead' => $returning ? __('booking.details.lead_returning') : __('booking.details.lead_new')])

    @include('booking.partials.errors')

    @if ($returning && ($noMatch || $locked))
        {{-- One answer for every reason (spec 7.2 step 4 item 4): never which part was wrong. --}}
        <div class="tlb-alert tlb-alert--warn mt-0" role="alert" data-file-no-match>
            <p class="m-0 font-semibold">{{ __('booking.details.no_match') }}</p>
            @if ($locked)
                <p class="mt-1 mb-0">{{ __('booking.details.locked') }}</p>
            @endif
        </div>
        <form method="post" action="{{ route('booking.public.details.new', ['slug' => $slug]) }}" class="mb-6">
            @csrf
            <button type="submit" class="tlb-btn tlb-btn--secondary w-full sm:w-auto">{{ __('booking.details.continue_new') }}</button>
        </form>
    @endif

    @if (! ($returning && $locked))
        <form method="post" action="{{ route('booking.public.details.save', ['slug' => $slug]) }}" class="tlb-form" data-persist-form novalidate>
            @csrf

            @unless ($returning)
                <label class="tlb-label mt-0" for="full_name">{{ __('booking.details.name_label') }}</label>
                <input class="tlb-input" id="full_name" name="full_name" type="text" autocomplete="name" autocapitalize="words" enterkeyhint="next" maxlength="100" value="{{ old('full_name', $fullName) }}" required>
                <p class="mt-2 mb-0 text-sm text-tl-muted">{{ __('booking.details.name_hint') }}</p>
            @endunless

            <label class="tlb-label @if ($returning) mt-0 @endif" for="phone">{{ __('booking.details.phone_label') }}</label>
            <div class="flex gap-2" dir="ltr">
                <div class="relative flex flex-none items-center">
                    <img id="phone-flag" class="pointer-events-none absolute start-3 h-4 w-6 rounded-[2px] object-cover" src="https://flagcdn.com/w40/{{ strtolower($countries[0]['code']) }}.png" alt="" width="24" height="16">
                    <select class="tlb-input w-auto max-w-[8.5rem] ps-11 pe-2" name="country" id="country" aria-label="{{ __('booking.details.country') }}" data-country="#phone-flag">
                        @foreach ($countries as $country)
                            <option value="{{ $country['code'] }}" @selected(old('country', $countries[0]['code']) === $country['code'])>+{{ $country['dial'] }}</option>
                        @endforeach
                    </select>
                </div>
                <input class="tlb-input min-w-0 flex-1" id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel-national" enterkeyhint="{{ $returning ? 'next' : 'done' }}" placeholder="71 123 456" dir="ltr" value="{{ old('phone', $phoneNational) }}" required>
            </div>

            @if ($returning)
                <label class="tlb-label" for="file_number">{{ __('booking.details.file_label') }}</label>
                <input class="tlb-input" id="file_number" name="file_number" type="text" inputmode="text" autocomplete="off" autocapitalize="characters" autocorrect="off" spellcheck="false" enterkeyhint="done" maxlength="100" dir="ltr" placeholder="P-0042" required>
                <p class="mt-2 mb-0 text-sm text-tl-muted">{{ __('booking.details.file_hint') }}</p>
            @elseif ($otp)
                <p class="mt-2 mb-0 flex items-center gap-1.5 text-sm text-tl-muted"><x-heroicon-o-chat-bubble-left-ellipsis class="size-4 flex-none" aria-hidden="true" />{{ __('booking.details.code_note') }}</p>
            @endif

            <div class="mt-4">
                @include('booking.partials.turnstile')
            </div>
            <div class="tlb-actionbar">
                <button type="submit" class="tlb-btn tlb-btn--primary">{{ $otp ? __('booking.details.send_code') : __('booking.continue') }}</button>
            </div>
        </form>
    @endif

    @if ($returning && $clinicPhone !== '')
        <p class="mt-6 mb-0 text-sm text-tl-muted">{{ __('booking.details.no_file') }} <a class="tlb-link tlb-tap font-semibold" dir="ltr" href="{{ \App\Domains\Booking\Support\BookingContactLinks::tel($clinicPhone) }}">{{ $clinicPhone }}</a></p>
    @endif
@endsection
