@extends('booking.layout')

@php($confirmed = ($result['status'] ?? '') === 'confirmed')

@section('title', $confirmed ? __('booking.done.confirmed_title') : __('booking.done.pending_title'))

@section('content')
    <div class="bk-done @if ($confirmed) bk-done--ok @endif">
        <h1 class="bk-title">{{ $confirmed ? __('booking.done.confirmed_title') : __('booking.done.pending_title') }}</h1>
        <p class="bk-lead">{{ $confirmed ? __('booking.done.confirmed_lead') : __('booking.done.pending_lead') }}</p>
    </div>

    <dl class="bk-summary">
        <div><dt>{{ __('booking.done.when') }}</dt>
            <dd>
                {{ $dateCarbon->translatedFormat('l j F Y') }}<br>
                {{ \Carbon\CarbonImmutable::createFromFormat('H:i', $result['time'])->translatedFormat('g:i A') }} ({{ $result['zone_label'] }})@if (($result['duration'] ?? 0) > 0) · {{ __('booking.minutes', ['count' => $result['duration']]) }}@endif
            </dd></div>
        @if (($result['location_name'] ?? '') !== '')
            <div><dt>{{ __('booking.done.where') }}</dt>
                <dd>
                    {{ $result['location_name'] }}
                    @if (($result['location_address'] ?? '') !== '')<br>{{ $result['location_address'] }}@endif
                    @if (! empty($result['directions_url']))<br><a class="bk-link" href="{{ $result['directions_url'] }}" rel="noopener noreferrer" target="_blank">{{ __('booking.get_directions') }}</a>@endif
                </dd></div>
        @endif
    </dl>

    @if ($manageUrl)
        <div class="bk-card">
            <p><strong>{{ __('booking.done.manage') }}</strong></p>
            <p class="bk-link-box" dir="ltr">{{ $manageUrl }}</p>
            <p class="bk-muted">{{ __('booking.done.manage_note') }}</p>
        </div>
    @endif

    @if (($result['clinic_phone'] ?? '') !== '')
        <p class="bk-muted">{{ __('booking.clinic_phone_line', ['phone' => $result['clinic_phone']]) }}</p>
    @endif

    <p><a class="bk-link" href="{{ route('booking.public.landing', ['slug' => $slug]) }}">{{ __('booking.done.another') }}</a></p>
@endsection
