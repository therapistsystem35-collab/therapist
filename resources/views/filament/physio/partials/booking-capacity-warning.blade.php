{{-- The capacity warning (spec 10.13), one text for the booking modal and for a drag or resize on the
     calendar. Needs: $warning from BookingCapacityProbeService::probe(). --}}
<p class="tm-alert__title"><strong>{{ __('booking.capacity.full_title') }}</strong></p>
<p>
    {{ trans_choice('booking.capacity.full_capacity', $warning['capacity'], ['count' => $warning['capacity']]) }}
    @if ($warning['holds'] > 0)
        {{ __('booking.capacity.full_now_with_holds', [
            'appointments' => trans_choice('booking.capacity.appointments', $warning['appointments'], ['count' => $warning['appointments']]),
            'holds' => trans_choice('booking.capacity.holds', $warning['holds'], ['count' => $warning['holds']]),
        ]) }}
    @else
        {{ __('booking.capacity.full_now', ['appointments' => trans_choice('booking.capacity.appointments', $warning['appointments'], ['count' => $warning['appointments']])]) }}
    @endif
    {{ __('booking.capacity.full_lead') }}
</p>
