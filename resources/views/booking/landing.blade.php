@extends('booking.layout')

@section('title', __('booking.landing.title', ['name' => $therapistName]))

@section('content')
    @include('booking.partials.errors')

    @if ($locationCount === 0)
        @include('booking.partials.status-page', [
            'icon' => 'clock',
            'title' => __('booking.landing.no_locations'),
            'lead' => __('booking.landing.no_locations_next'),
            'clinicPhone' => $clinicPhone,
        ])
    @else
        <div class="w-full">
            <h1 class="mt-0 mb-1 text-center text-[clamp(1.375rem,6vw,1.75rem)] text-balance leading-tight font-bold">{{ __('booking.landing.who') }}</h1>
            <p class="mt-0 mb-6 text-center text-tl-muted">{{ __('booking.landing.lead') }}</p>

            @if ($nextAvailable)
                <p class="mx-auto mt-0 mb-6 flex w-fit items-center gap-2 rounded-2xl bg-tl-pale-green px-4 py-1.5 text-sm font-semibold text-tl-green-dark" data-next-available>
                    <x-heroicon-o-calendar-days class="size-4 flex-none" aria-hidden="true" />
                    <span>{{ $nextAvailable }}</span>
                </p>
            @endif

            {{-- Each choice says its own next free time, at its own session length. While the link is paused
                 the new patient choice says so and cannot be picked; returning patients go on as usual. --}}
            <form method="post" action="{{ route('booking.public.type', ['slug' => $slug]) }}" class="grid gap-3 min-[600px]:grid-cols-2 min-[600px]:gap-4">
                @csrf
                <button type="submit" name="patient_type" value="new" data-chosen="{{ $chosen?->value === 'new' ? 'true' : 'false' }}" class="tlb-choice min-h-28 items-center gap-4 p-4 text-start min-[600px]:min-h-44 min-[600px]:flex-col min-[600px]:justify-center min-[600px]:gap-2 min-[600px]:p-6 min-[600px]:text-center @if ($newPaused) cursor-not-allowed opacity-60 @endif" @disabled($newPaused) aria-describedby="landing-new-next" @if ($newPaused) data-new-paused @endif>
                    <span class="flex size-14 flex-none items-center justify-center rounded-full bg-tl-tint text-tl-blue" aria-hidden="true"><x-heroicon-o-user-plus class="size-7" /></span>
                    <span class="flex min-w-0 flex-col gap-1"><span class="text-lg font-bold">{{ __('booking.landing.new') }}</span>
                    <span class="text-[0.95rem] text-tl-muted">{{ __('booking.landing.new_hint') }}</span>
                    @if ($newPaused)
                        <span id="landing-new-next" class="text-sm font-semibold text-tl-muted">{{ __('booking.notice.link_paused_title') }}</span>
                    @else
                        <span id="landing-new-next" class="text-sm @if ($typeNext['new'] !== null) font-semibold text-tl-green-dark @else text-tl-muted @endif" data-next-for="new">{{ $typeNext['new'] !== null ? __('booking.landing.card_next', ['when' => $typeNext['new']]) : __('booking.location.none') }}</span>
                    @endif
                    </span>
                </button>
                <button type="submit" name="patient_type" value="returning" data-chosen="{{ $chosen?->value === 'returning' ? 'true' : 'false' }}" class="tlb-choice min-h-28 items-center gap-4 p-4 text-start min-[600px]:min-h-44 min-[600px]:flex-col min-[600px]:justify-center min-[600px]:gap-2 min-[600px]:p-6 min-[600px]:text-center" aria-describedby="landing-returning-next">
                    <span class="flex size-14 flex-none items-center justify-center rounded-full bg-tl-tint text-tl-blue" aria-hidden="true"><x-heroicon-o-user-circle class="size-7" /></span>
                    <span class="flex min-w-0 flex-col gap-1"><span class="text-lg font-bold">{{ __('booking.landing.returning') }}</span>
                    <span class="text-[0.95rem] text-tl-muted">{{ __('booking.landing.returning_hint') }}</span>
                    <span id="landing-returning-next" class="text-sm @if ($typeNext['returning'] !== null) font-semibold text-tl-green-dark @else text-tl-muted @endif" data-next-for="returning">{{ $typeNext['returning'] !== null ? __('booking.landing.card_next', ['when' => $typeNext['returning']]) : __('booking.location.none') }}</span>
                    </span>
                </button>
            </form>

            @if ($newPaused)
                <div class="mt-6 text-center" role="status" data-link-paused>
                    <p class="mx-auto mt-0 mb-4 max-w-md text-tl-muted">{{ __('booking.notice.link_paused_lead') }}</p>
                    @include('booking.partials.phone-button', ['clinicPhone' => $clinicPhone, 'quiet' => true])
                </div>
            @endif
        </div>
    @endif
@endsection
