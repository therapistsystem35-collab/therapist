<div class="therapist-details__tab-panel" wire:key="admin-therapist-activity-tab-{{ $therapistId }}">
    @include('filament.admin.TherapistPage.partials.therapist-whatsapp-usage-section', [
        'reminderMode' => $reminderMode,
        'reminderModeLabel' => $reminderModeLabel,
        'reminderTimeLabel' => $reminderTimeLabel,
    ])
</div>
