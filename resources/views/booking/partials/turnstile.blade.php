{{-- Honeypot and bot check. The server verifies both: this is only the visible half. --}}
@php($turnstileNonce = \Illuminate\Support\Facades\Vite::cspNonce() ?? \Illuminate\Support\Facades\Vite::useCspNonce())
<div class="sr-only" aria-hidden="true">
    <label>Leave this field empty <input type="text" name="website" value="" tabindex="-1" autocomplete="off"></label>
</div>
{{-- Invisible unless Cloudflare needs a click, so no grey "Success!" box in the form; no space is kept for it. --}}
<div class="tlb-turnstile my-2 [&_.turnstile-status-text]:block [&_.turnstile-status-text]:text-[0.85rem] [&_.turnstile-status-text]:text-tl-muted" data-turnstile-box>
    <x-turnstile-widget appearance="interaction-only" />
    {{-- Shown by booking-public.js when the form is sent before the check is done. --}}
    <p class="mt-2 mb-0 flex items-start gap-1.5 text-sm font-semibold text-tl-danger" id="turnstile-wait" role="alert" hidden data-turnstile-wait>
        <x-heroicon-o-exclamation-circle class="mt-0.5 size-4 flex-none" aria-hidden="true" /><span>{{ __('booking.errors.turnstile_wait') }}</span>
    </p>
</div>
{{-- The normal widget is 300px wide and a 320px screen leaves 288px. Under 360px it is rendered compact
     (150px). This runs while the page is parsed, before the Turnstile script renders the widget. --}}
<script nonce="{{ $turnstileNonce }}">
    (function () {
        var widget = document.querySelector('[data-turnstile-box] .cf-turnstile');
        if (widget && window.innerWidth < 360) {
            widget.setAttribute('data-size', 'compact');
        }
    })();
</script>
@push('head')
    {{-- The buttons stay enabled; a submit too early is answered next to the check (WIG forms). --}}
    <x-turnstile-scripts :gate="false" />
@endpush
