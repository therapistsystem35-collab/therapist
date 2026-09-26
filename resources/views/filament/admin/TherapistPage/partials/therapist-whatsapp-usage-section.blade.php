<article
    class="therapist-details__section-card therapist-details__section-card--whatsapp"
    aria-label="Patient-facing WhatsApp usage"
>
    <div class="therapist-details__whatsapp-head">
        <div>
            <h2 class="therapist-details__section-title">WhatsApp usage</h2>
            <p class="therapist-details__whatsapp-subtitle">Patient-facing activation links and appointment reminders sent on behalf of this therapist.</p>
        </div>
        <p class="therapist-details__whatsapp-period" aria-live="polite">{{ $whatsappUsage['periodLabel'] ?? 'This month' }}</p>
    </div>

    <div
        class="therapist-details__whatsapp-preference"
        aria-label="Appointment reminder preference"
    >
        <p class="therapist-details__whatsapp-preference-label">Reminder timing</p>
        <div class="therapist-details__whatsapp-preference-body">
            <p class="therapist-details__whatsapp-preference-mode">{{ $reminderModeLabel }}</p>
            @if ($reminderMode === 'fixed_time')
                <p class="therapist-details__whatsapp-preference-time">
                    <span class="therapist-details__whatsapp-preference-time-label">Daily send time</span>
                    <span class="therapist-details__whatsapp-preference-time-value">{{ $reminderTimeLabel !== '' ? $reminderTimeLabel : '—' }}</span>
                </p>
            @endif
        </div>
    </div>

    <div class="therapist-details__whatsapp-toolbar" aria-label="WhatsApp usage period filters">
        <div class="therapist-details__whatsapp-toolbar-main">
            <div class="therapist-details__whatsapp-filter-group">
                <span class="therapist-details__whatsapp-filter-label" id="therapist-whatsapp-period-label">Period</span>
                <div class="therapist-details__whatsapp-period-pills" role="group" aria-labelledby="therapist-whatsapp-period-label">
                    @foreach (['daily' => 'Day', 'weekly' => 'Week', 'monthly' => 'Month', 'yearly' => 'Year'] as $value => $label)
                        <button
                            type="button"
                            @class([
                                'therapist-details__whatsapp-pill',
                                'therapist-details__whatsapp-pill--active' => $whatsappPeriod === $value && blank($whatsappDateFrom) && blank($whatsappDateTo),
                            ])
                            wire:click="setWhatsAppPeriod(@js($value))"
                            wire:loading.attr="disabled"
                            wire:target="setWhatsAppPeriod, applyWhatsAppDateRange, clearWhatsAppDateRange"
                        >{{ $label }}</button>
                    @endforeach
                </div>
            </div>

            <div class="therapist-details__whatsapp-filter-group">
                <label class="therapist-details__whatsapp-filter-label" for="therapist-whatsapp-date-from">Custom date range</label>
                <div class="therapist-details__whatsapp-date-range">
                    <input
                        type="date"
                        id="therapist-whatsapp-date-from"
                        wire:model.live="whatsappDateFrom"
                        aria-label="From date"
                    >
                    <span class="therapist-details__whatsapp-date-separator" aria-hidden="true">to</span>
                    <input
                        type="date"
                        id="therapist-whatsapp-date-to"
                        wire:model.live="whatsappDateTo"
                        aria-label="To date"
                    >
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                        wire:click="applyWhatsAppDateRange"
                        @disabled(! $this->canApplyWhatsAppCustomDateRange())
                        wire:loading.attr="disabled"
                        wire:target="applyWhatsAppDateRange"
                    >
                        <span class="pcd-btn__label">Apply</span>
                    </button>
                    @if (! blank($whatsappDateFrom) && ! blank($whatsappDateTo))
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--ghost pcd-btn--section-edit"
                            wire:click="clearWhatsAppDateRange"
                            aria-label="Clear date range"
                        >
                            <span class="pcd-btn__label">Clear</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div
        class="therapist-details__whatsapp-stats"
        wire:loading.class="therapist-details__whatsapp-stats--loading"
        wire:target="setWhatsAppPeriod, applyWhatsAppDateRange, clearWhatsAppDateRange"
    >
        <div class="therapist-details__whatsapp-stat therapist-details__whatsapp-stat--total">
            <p class="therapist-details__whatsapp-stat-label">Total sends</p>
            <p class="therapist-details__whatsapp-stat-value">{{ number_format($whatsappUsage['total'] ?? 0) }}</p>
        </div>
        <div class="therapist-details__whatsapp-stat">
            <p class="therapist-details__whatsapp-stat-label">Activation links</p>
            <p class="therapist-details__whatsapp-stat-value">{{ number_format($whatsappUsage['activation'] ?? 0) }}</p>
        </div>
        <div class="therapist-details__whatsapp-stat">
            <p class="therapist-details__whatsapp-stat-label">Appointment reminders</p>
            <p class="therapist-details__whatsapp-stat-value">{{ number_format($whatsappUsage['reminders'] ?? 0) }}</p>
        </div>
    </div>
</article>
