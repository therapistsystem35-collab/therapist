{{-- The submit button of a form with the bot check (booking.partials.turnstile). It is rendered waiting:
     "Checking…" and aria-disabled until the token arrives, so it never looks ready before it is. It is not
     disabled: a press in that time is held and sent by itself (components/turnstile-scripts), and without
     JavaScript the form still posts and the server still checks. Needs: $label. --}}
<button type="submit" class="tlb-btn tlb-btn--primary" aria-disabled="true" aria-describedby="turnstile-status{{ $errors->has('turnstile') ? ' turnstile-error' : '' }}" data-turnstile-submit data-turnstile-state="checking">
    <span data-label-ready>{{ $label }}</span>
    <span data-label-checking><span class="tlb-spinner" aria-hidden="true"></span>{{ __('turnstile.checking') }}</span>
</button>
{{-- Without JavaScript the button keeps its own label: @media (scripting: none) in booking-public.css. --}}
