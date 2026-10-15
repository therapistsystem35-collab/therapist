{{-- Asks before downloading a program where some exercises have no dose. Prop: $missingDoseCount --}}
<div
    x-data="{ programConfirmOpen: false, programSubmitting: false }"
    x-on:open-exercise-program-confirm.window="if (! programSubmitting) { programConfirmOpen = true; }"
>
    <x-confirm-modal
        title="Download exercise program"
        alpine-show="programConfirmOpen"
        lock-when="programSubmitting"
        dialog-id="exercise-program-confirm-modal"
    >
        <p class="tm-confirm-text">
            {{ $missingDoseCount }} {{ $missingDoseCount === 1 ? 'exercise has' : 'exercises have' }} no dose.
            A dose is sets, reps, weight, hold time, how often or side.
            Your patient will only see the name and instructions for those. Download anyway?
        </p>

        <x-slot name="footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="programSubmitting"
                x-on:click="programConfirmOpen = false"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="programSubmitting"
                x-on:click="
                    programSubmitting = true;
                    $wire.downloadExerciseProgram().finally(() => {
                        programSubmitting = false;
                        programConfirmOpen = false;
                    })
                "
            >
                <x-loading.busy-button
                    alpine-busy="programSubmitting"
                    idle-label="Download anyway"
                    busy-label="Preparing…"
                />
            </button>
        </x-slot>
    </x-confirm-modal>
</div>
