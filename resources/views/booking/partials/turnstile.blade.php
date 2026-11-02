{{-- Honeypot and bot check. The server verifies both: this is only the visible half. The form's submit
     button is booking.partials.turnstile-submit, which waits for the check (components/turnstile-scripts). --}}
@php($turnstileNonce = \Illuminate\Support\Facades\Vite::cspNonce() ?? \Illuminate\Support\Facades\Vite::useCspNonce())
<div class="sr-only" aria-hidden="true">
    <label>Leave this field empty <input type="text" name="website" value="" tabindex="-1" autocomplete="off"></label>
</div>
@if (config('services.turnstile.enabled'))
{{-- Invisible unless Cloudflare needs a click, so no grey "Success!" box in the form; no space is kept for it.
     The status line under it says what the check is doing (a polite live region). --}}
<div class="tlb-turnstile my-2 [&_.turnstile-status-text]:block [&_.turnstile-status-text]:text-[0.85rem] [&_.turnstile-status-text]:text-tl-muted" data-turnstile-box>
    <x-turnstile-widget appearance="interaction-only" />
    {{-- The server's answer when the check did not pass; the submit button names it with aria-describedby. --}}
    @include('booking.partials.field-error', ['name' => 'turnstile'])
    {{-- Only on a real failure: Cloudflare's error or timeout, or no token within booking.turnstile_timeout_seconds. --}}
    <div class="tlb-alert tlb-alert--error mt-2 mb-0" id="turnstile-failed" role="alert" hidden data-turnstile-failed>
        <p class="m-0 flex items-start gap-1.5 font-semibold"><x-heroicon-o-exclamation-circle class="mt-0.5 size-5 flex-none text-tl-danger" aria-hidden="true" /><span>{{ __('turnstile.failed') }}</span></p>
        <button type="button" class="tlb-btn tlb-btn--secondary mt-3 w-full sm:w-auto" data-turnstile-retry>
            <x-heroicon-o-arrow-path class="size-5 flex-none" aria-hidden="true" /><span>{{ __('turnstile.try_again') }}</span>
        </button>
    </div>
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
    <x-turnstile-scripts :gate="false" :timeout="config('booking.turnstile_timeout_seconds')" />
@endpush
@endif
