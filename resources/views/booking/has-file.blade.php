@extends('booking.layout')

@section('title', __('booking.has_file.title'))

{{-- A new patient request on a phone that already has a file with this therapist (spec 7.2). Nothing was
     created. No name, no file number: the page never says whose file it is. --}}
@section('content')
    <div class="mx-auto w-full py-4 text-center" data-has-file>
        <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-tl-tint text-tl-blue" aria-hidden="true"><x-heroicon-o-document-text class="size-8" /></span>
        <h1 class="mt-5 mb-2 text-[clamp(1.375rem,6vw,1.75rem)] text-balance leading-tight font-bold">{{ __('booking.has_file.title') }}</h1>
        <p class="mx-auto mb-6 max-w-md text-tl-muted">{{ __('booking.has_file.lead') }}</p>

        <form method="post" action="{{ route('booking.public.details.returning', ['slug' => $slug]) }}">
            @csrf
            <button type="submit" class="tlb-btn tlb-btn--primary">{{ __('booking.has_file.returning_button') }}</button>
        </form>

        @if (($clinicPhone ?? '') !== '')
            <p class="mt-8 mb-3 text-sm text-tl-muted">{{ __('booking.has_file.family') }}</p>
            @include('booking.partials.phone-button', ['clinicPhone' => $clinicPhone])
        @endif
    </div>
@endsection
