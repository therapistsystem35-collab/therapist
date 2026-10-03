<div>
    @if ($available)
        <div class="pp-card mb-4" data-booking-strikes>
            <div class="flex items-center justify-between gap-3 flex-wrap">
                <div>
                    <p class="text-sm font-semibold">Online booking</p>
                    <p class="text-sm">
                        @if ($blocked)
                            This number is blocked from online booking.
                        @elseif ($strikes > 0)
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
                    @if (! $blocked)
                        <button type="button" class="tm-btn tm-btn--cancel" wire:click="startBlock">Block from online booking</button>
                    @endif
                </div>
            </div>

            @if ($blocking)
                <div class="mt-3">
                    <label class="text-sm font-semibold" for="pbs-note">Note for yourself (optional)</label>
                    <input id="pbs-note" type="text" class="tm-input" wire:model="blockNote" maxlength="200">
                    @error('note') <p class="tm-error">{{ $message }}</p> @enderror
                    <p class="text-sm">They see "Online booking is not available for this number" and are never told why. You can still book them yourself.</p>
                    <div class="flex gap-2 mt-2">
                        <button type="button" class="tm-btn tm-btn--cancel" wire:click="cancelBlock">Cancel</button>
                        <button type="button" class="tm-btn tm-btn--danger" wire:click="confirmBlock">Block number</button>
                    </div>
                </div>
            @endif
        </div>
    @endif
</div>
