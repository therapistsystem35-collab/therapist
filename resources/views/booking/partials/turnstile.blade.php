{{-- Honeypot and bot check. The server verifies both: this is only the visible half. --}}
<div class="absolute -start-[10000px] size-px overflow-hidden" aria-hidden="true">
    <label>Leave this field empty <input type="text" name="website" value="" tabindex="-1" autocomplete="off"></label>
</div>
<div class="my-3 min-h-[70px] [&_.turnstile-status-text]:block [&_.turnstile-status-text]:text-[0.85rem] [&_.turnstile-status-text]:text-tl-muted">
    <x-turnstile-widget />
</div>
@push('head')
    <x-turnstile-scripts />
@endpush
