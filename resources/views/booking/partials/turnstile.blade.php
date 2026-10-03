{{-- Honeypot and bot check. The server verifies both: this is only the visible half. --}}
<div class="bk-hp" aria-hidden="true">
    <label>Leave this field empty <input type="text" name="website" value="" tabindex="-1" autocomplete="off"></label>
</div>
<x-turnstile-widget />
@push('head')
    <x-turnstile-scripts />
@endpush
