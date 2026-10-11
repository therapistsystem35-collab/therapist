<div
    x-data="{ remindersConfirmOpen: false, remindersSubmitting: false, remindersTarget: false }"
    x-on:open-reminders-confirm.window="if (! remindersSubmitting) { remindersTarget = $event.detail.enabled; remindersConfirmOpen = true; }"
>
    <x-confirm-modal
        title="Appointment reminders"
        alpine-show="remindersConfirmOpen"
        lock-when="remindersSubmitting"
        dialog-id="appointment-reminders-confirm-modal"
    >
        <p class="tm-confirm-text" x-show="! remindersTarget">
            This patient will stop getting WhatsApp reminders. Any reminder already scheduled is cancelled.
        </p>
        <p class="tm-confirm-text" x-show="remindersTarget" x-cloak>
            Reminders will start again for upcoming appointments. If one is within 24 hours, a reminder may go out shortly.
        </p>

        <x-slot name="footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="remindersSubmitting"
                x-on:click="remindersConfirmOpen = false"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="remindersSubmitting"
                x-on:click="
                    remindersSubmitting = true;
                    $wire.setAppointmentReminders(remindersTarget).finally(() => {
                        remindersSubmitting = false;
                        remindersConfirmOpen = false;
                    })
                "
            >
                <x-loading.busy-button
                    alpine-busy="remindersSubmitting"
                    idle-label-alpine="remindersTarget ? 'Turn on' : 'Turn off'"
                    idle-label="Turn off"
                    busy-label="Saving…"
                />
            </button>
        </x-slot>
    </x-confirm-modal>
</div>
