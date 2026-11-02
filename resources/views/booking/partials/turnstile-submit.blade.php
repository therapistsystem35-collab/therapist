{{-- The submit button of a form with the bot check (booking.partials.turnstile). When Turnstile is on it
     waits ("Checking…") until the token arrives. When TURNSTILE_ENABLED=false it is a normal submit.
     Needs: $label. --}}
@if (config('services.turnstile.enabled'))
<button type="submit" class="tlb-btn tlb-btn--primary" aria-disabled="true" aria-describedby="turnstile-status{{ $errors->has('turnstile') ? ' turnstile-error' : '' }}" data-turnstile-submit data-turnstile-state="checking">
    <span data-label-ready>{{ $label }}</span>
    <span data-label-checking><span class="tlb-spinner" aria-hidden="true"></span>{{ __('turnstile.checking') }}</span>
</button>
{{-- Without JavaScript the button keeps its own label: @media (scripting: none) in booking-public.css. --}}
@else
<button type="submit" class="tlb-btn tlb-btn--primary">
    {{ $label }}
</button>
@endif
