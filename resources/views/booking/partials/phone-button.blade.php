{{-- The clinic phone as a tel: button. $clinicPhone is already in international format. --}}
@if (($clinicPhone ?? '') !== '')
    <a class="tlb-btn tlb-btn--primary" href="tel:{{ preg_replace('/[^+\d]/', '', $clinicPhone) }}" dir="ltr">
        <x-heroicon-o-phone class="size-5" aria-hidden="true" /><span>{{ __('booking.call_clinic', ['phone' => $clinicPhone]) }}</span>
    </a>
@endif
