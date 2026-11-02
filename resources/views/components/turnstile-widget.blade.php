@props([
    // Cloudflare's data-appearance: 'always' (default), 'execute' or 'interaction-only'. The booking pages
    // use 'interaction-only': the box shows only when Cloudflare needs the visitor to click.
    'appearance' => null,
])

@if (config('services.turnstile.enabled'))
@php
    $turnstileSiteKey = (string) config('services.turnstile.site_key');
    $turnstileUsesDummyKey = (bool) preg_match('/^[123]x00000000000000000000/', $turnstileSiteKey);
@endphp

<div @class(['turnstile-field', 'turnstile-field--dummy-key' => $turnstileUsesDummyKey])>
    <div wire:ignore>
        <div
            class="cf-turnstile"
            data-sitekey="{{ config('services.turnstile.site_key') }}"
            @if ($appearance) data-appearance="{{ $appearance }}" @endif
            data-callback="theralink_turnstileOnSuccess"
            data-before-interactive-callback="theralink_turnstileBeforeInteractive"
            data-after-interactive-callback="theralink_turnstileAfterInteractive"
            data-expired-callback="theralink_turnstileOnExpired"
            data-error-callback="theralink_turnstileOnError"
            data-timeout-callback="theralink_turnstileOnTimeout"
        ></div>
    </div>
    <span
        id="turnstile-status"
        class="turnstile-status-text"
        aria-live="polite"
        role="status"
    ></span>
</div>
@endif
