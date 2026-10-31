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
            {{-- And what to do next: try again, or go on as new; once locked, only the second. --}}
            <p class="mt-1 mb-0">{{ $locked ? __('booking.details.locked') : __('booking.details.no_match_next') }}</p>
        </div>
        {{-- The two ways on (spec 7.2 step 4 item 4, decision 23). Try again is a link to the field, so it
             works without the script; with it, the field is also cleared. --}}
        <form method="post" action="{{ route('booking.public.details.new', ['slug' => $slug]) }}" class="mb-6 flex flex-wrap gap-3">
            @csrf
            @unless ($locked)
                <a class="tlb-btn tlb-btn--secondary w-full sm:w-auto" href="#file_number" data-try-again="file_number">{{ __('booking.details.try_again') }}</a>
            @endunless
            <button type="submit" class="tlb-btn tlb-btn--secondary w-full sm:w-auto">{{ __('booking.details.continue_new') }}</button>
        </form>
    @endif

    @if (! ($returning && $locked))
        <form method="post" action="{{ route('booking.public.details.save', ['slug' => $slug]) }}" class="tlb-form" data-persist-form novalidate>
            @csrf

            {{-- Each field names its hint and its error with aria-describedby, and is marked invalid. --}}
            @php($describe = fn (string $name, ?string $hint = null): string => trim(($hint ?? '').' '.($errors->has($name) ? $name.'-error' : '')))
            @php($country = collect($countries)->firstWhere('code', old('country', $countries[0]['code'])) ?? $countries[0])

            @unless ($returning)
                <label class="tlb-label mt-0" for="full_name">{{ __('booking.details.name_label') }}</label>
                <input class="tlb-input" id="full_name" name="full_name" type="text" autocomplete="name" autocapitalize="words" enterkeyhint="next" maxlength="100" value="{{ old('full_name', $fullName) }}" aria-describedby="{{ $describe('full_name', 'full_name-hint') }}" @error('full_name') aria-invalid="true" @enderror required>
                <p class="mt-2 mb-0 text-sm text-tl-muted" id="full_name-hint">{{ __('booking.details.name_hint') }}</p>
                @include('booking.partials.field-error', ['name' => 'full_name'])
            @endunless

            <label class="tlb-label @if ($returning) mt-0 @endif" for="phone">{{ __('booking.details.phone_label') }}</label>
            <div class="flex gap-2" dir="ltr">
                {{-- Every country, the same list and flags as the clinic's own phone fields. A native select
                     (keyboard, type to find, the phone's own list picker) under a face that shows the flag
                     and the code once booking-public.js runs; without it the select reads "Lebanon +961". --}}
                <div class="tlb-country relative flex flex-none" data-country-picker>
                    <span class="tlb-country__face tlb-input" aria-hidden="true">
                        <img class="h-[18px] w-6 flex-none rounded-[2px] object-cover" src="{{ $country['flag'] }}" alt="" width="24" height="18" data-country-flag>
                        <span class="tabular-nums" data-country-dial>+{{ $country['dial'] }}</span>
                        <x-heroicon-m-chevron-down class="size-4 flex-none text-tl-muted" />
                    </span>
                    <select class="tlb-input tlb-country__select" name="country" id="country" aria-label="{{ __('booking.details.country') }}" data-country data-phone-field="#phone">
                        @foreach ($countries as $option)
                            <option value="{{ $option['code'] }}" data-flag="{{ $option['flag'] }}" data-dial="{{ $option['dial'] }}" data-example="{{ $option['example'] }}" @selected($country['code'] === $option['code'])>{{ $option['name'] }} +{{ $option['dial'] }}</option>
                        @endforeach
                    </select>
                </div>
                <input class="tlb-input min-w-0 flex-1" id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel-national" enterkeyhint="{{ $returning ? 'next' : 'done' }}" placeholder="{{ $country['example'] }}" dir="ltr" value="{{ old('phone', $phoneNational) }}" aria-describedby="{{ $describe('phone', ! $returning && $otp ? 'phone-hint' : null) }}" @error('phone') aria-invalid="true" @enderror required>
            </div>
            @include('booking.partials.field-error', ['name' => 'phone'])

            @if ($returning)
                <label class="tlb-label" for="file_number">{{ __('booking.details.file_label') }}</label>
                <input class="tlb-input" id="file_number" name="file_number" type="text" inputmode="text" autocomplete="off" autocapitalize="characters" autocorrect="off" spellcheck="false" enterkeyhint="done" maxlength="100" dir="ltr" placeholder="P-0042" aria-describedby="{{ $describe('file_number', 'file_number-hint') }}" @error('file_number') aria-invalid="true" @enderror required>
                <p class="mt-2 mb-0 text-sm text-tl-muted" id="file_number-hint">{{ __('booking.details.file_hint') }}</p>
                @include('booking.partials.field-error', ['name' => 'file_number'])
            @elseif ($otp)
                <p class="mt-2 mb-0 flex items-center gap-1.5 text-sm text-tl-muted" id="phone-hint"><x-heroicon-o-chat-bubble-left-ellipsis class="size-4 flex-none" aria-hidden="true" />{{ __('booking.details.code_note') }}</p>
            @endif

            <div class="mt-4">
                @include('booking.partials.turnstile')
            </div>
            <div class="tlb-actionbar">
                @include('booking.partials.turnstile-submit', ['label' => $otp ? __('booking.details.send_code') : __('booking.continue')])
            </div>
        </form>
    @endif

    @if ($returning && $clinicPhone !== '')
        <p class="mt-6 mb-0 text-sm text-tl-muted">{{ __('booking.details.no_file') }} <a class="tlb-link tlb-tap font-semibold whitespace-nowrap [overflow-wrap:normal]" dir="ltr" href="{{ \App\Domains\Booking\Support\BookingContactLinks::tel($clinicPhone) }}">{{ $clinicPhone }}</a></p>
    @endif
@endsection
