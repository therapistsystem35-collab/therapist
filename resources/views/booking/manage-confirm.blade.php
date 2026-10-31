@extends('booking.layout')

@section('title', __('booking.manage.confirm_title_'.$kind))

@section('content')
    <div class="contents">
        <a class="tlb-link tlb-tap -ms-2 gap-1 ps-2 pe-3 font-semibold no-underline" href="{{ route('booking.manage.show', ['token' => $token]) }}"><x-heroicon-o-chevron-left class="size-4 rtl:rotate-180" aria-hidden="true" />{{ __('booking.back') }}</a>
        <h1 class="mt-4 mb-2 text-[clamp(1.375rem,6vw,1.75rem)] text-balance leading-tight font-bold">{{ __('booking.manage.confirm_title_'.$kind) }}</h1>
        <p class="mt-0 mb-5 text-tl-muted">{{ __('booking.manage.confirm_lead_'.$kind) }}</p>

        @include('booking.partials.summary')

        <form method="post" action="{{ route('booking.manage.cancel', ['token' => $token, 'kind' => $kind]) }}" class="tlb-form">
            @csrf
            <div class="tlb-actionbar">
                <button type="submit" class="tlb-btn tlb-btn--primary tlb-btn--danger">{{ __('booking.manage.confirm_yes') }}</button>
            </div>
        </form>
        <p class="mt-3 mb-0"><a class="tlb-btn tlb-btn--secondary w-full sm:w-auto" href="{{ route('booking.manage.show', ['token' => $token]) }}">{{ __('booking.manage.confirm_no') }}</a></p>
    </div>
@endsection
