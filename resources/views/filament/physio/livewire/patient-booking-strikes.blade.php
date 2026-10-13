<div>
    @if ($available)
        <div class="pp-card mb-4" data-booking-strikes>
            <div class="flex items-center justify-between gap-3 flex-wrap">
                <div>
                    <p class="text-sm font-semibold">Online booking</p>
                    <p class="text-sm">
                        @if ($strikes > 0)
                            {{ $strikes }} missed online {{ \Illuminate\Support\Str::plural('booking', $strikes) }}.
                        @else
                            No missed online bookings.
                        @endif
                    </p>
                </div>
                <div class="flex gap-2">
                    @if ($strikes > 0)
                        <button type="button" class="tm-btn tm-btn--cancel" wire:click="resetStrikes">Reset no-shows</button>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
