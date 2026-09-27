<div
    class="physio-daily-briefing"
    x-data="{
        autoOpening: false,
        sheetOpen: false,
        sheetClosing: false,
        closeMs: 280,
        isDesktop() {
            return window.matchMedia('(min-width: 1024px)').matches;
        },
        async tryAutoOpen() {
            if (this.autoOpening || this.$wire.open || this.sheetOpen || this.sheetClosing) {
                return;
            }
            if (! this.$wire.pendingAutoOpen || ! this.isDesktop()) {
                return;
            }
            this.autoOpening = true;
            try {
                await this.$wire.openBriefing();
            } finally {
                this.autoOpening = false;
            }
        },
        syncOpenFromWire() {
            if (this.$wire.open && ! this.sheetOpen && ! this.sheetClosing) {
                this.sheetOpen = true;
            }
        },
        async closeSheet() {
            if (! this.sheetOpen || this.sheetClosing) {
                return;
            }

            const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            this.sheetClosing = true;

            if (! reduced) {
                await new Promise((resolve) => window.setTimeout(resolve, this.closeMs));
            }

            await this.$wire.close();
            this.sheetOpen = false;
            this.sheetClosing = false;
        },
    }"
    x-init="
        syncOpenFromWire();
        $nextTick(() => tryAutoOpen());
        $wire.$watch('pendingAutoOpen', (value) => {
            if (value) {
                $nextTick(() => tryAutoOpen());
            }
        });
        $wire.$watch('open', () => syncOpenFromWire());
    "
>
    <div
        class="physio-daily-briefing__backdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="physio-daily-briefing-title"
        x-bind:class="{ 'is-open': sheetOpen && !sheetClosing, 'is-closing': sheetClosing }"
        x-bind:aria-hidden="(sheetOpen || sheetClosing) ? 'false' : 'true'"
        x-cloak
        x-trap.inert.noscroll="sheetOpen && !sheetClosing"
        x-on:keydown.escape.window="sheetOpen && !sheetClosing && closeSheet()"
        x-on:click.self="closeSheet()"
    >
        <aside
            class="physio-daily-briefing__panel"
            x-on:click.stop
        >
            <header class="physio-daily-briefing__header">
                <div class="physio-daily-briefing__header-main">
                    <p class="physio-daily-briefing__eyebrow">Daily briefing</p>
                    <h2 id="physio-daily-briefing-title" class="physio-daily-briefing__title">
                        {{ $dateLabel !== '' ? $dateLabel : 'Today' }}
                    </h2>
                </div>
                <button
                    type="button"
                    class="physio-daily-briefing__close"
                    x-on:click="closeSheet()"
                    aria-label="Close daily briefing"
                >
                    <x-heroicon-o-x-mark class="size-5" />
                </button>
            </header>

            <div class="physio-daily-briefing__body">
                @if ($loaded)
                    <p
                        class="physio-daily-briefing__greeting"
                        x-data="physioBriefingTypewriter(@js($greeting), 280)"
                        x-text="display"
                        x-init="start()"
                    >{{ $greeting }}</p>

                    <section class="physio-daily-briefing__section">
                        <div class="physio-daily-briefing__section-head">
                            <h3 class="physio-daily-briefing__section-title">Today</h3>
                            <a href="{{ $appointmentsUrl }}" class="physio-daily-briefing__link" wire:navigate>
                                Appointments
                            </a>
                        </div>
                        <p class="physio-daily-briefing__section-meta">
                            {{ $todayAppointmentCount }} {{ $todayAppointmentCount === 1 ? 'appointment' : 'appointments' }}
                        </p>
                        @if ($todayAppointments === [])
                            <x-ui.empty-state
                                title="No appointments today"
                                description="Your schedule is clear for today."
                                icon="calendar"
                                size="compact"
                            />
                        @else
                            <ul class="physio-daily-briefing__list">
                                @foreach ($todayAppointments as $index => $appointment)
                                    <li class="physio-daily-briefing__list-item" wire:key="briefing-appt-{{ $index }}">
                                        <span class="physio-daily-briefing__list-time">{{ $appointment['timeLabel'] }}</span>
                                        <span class="physio-daily-briefing__list-main">
                                            <span class="physio-daily-briefing__list-name">{{ $appointment['patientName'] }}</span>
                                            <span class="physio-daily-briefing__list-sub">{{ $appointment['typeLabel'] }}</span>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                            @if ($todayAppointmentCount > count($todayAppointments))
                                <p class="physio-daily-briefing__more">
                                    +{{ $todayAppointmentCount - count($todayAppointments) }} more on the schedule
                                </p>
                            @endif
                        @endif
                    </section>

                    <section class="physio-daily-briefing__section">
                        <div class="physio-daily-briefing__section-head">
                            <h3 class="physio-daily-briefing__section-title">Needs attention</h3>
                            <a href="{{ $patientsUrl }}" class="physio-daily-briefing__link" wire:navigate>
                                Patients
                            </a>
                        </div>
                        @if ($followUps === [])
                            <x-ui.empty-state
                                title="No follow-ups due"
                                description="Nothing needs attention right now."
                                icon="check-circle"
                                size="compact"
                            />
                        @else
                            <ul class="physio-daily-briefing__list">
                                @foreach ($followUps as $index => $followUp)
                                    <li class="physio-daily-briefing__list-item" wire:key="briefing-fu-{{ $index }}">
                                        <span class="physio-daily-briefing__list-main">
                                            @if (filled($followUp['caseUrl'] ?? null))
                                                <a href="{{ $followUp['caseUrl'] }}" class="physio-daily-briefing__list-name physio-daily-briefing__list-link" wire:navigate>{{ $followUp['patientName'] }}</a>
                                            @else
                                                <span class="physio-daily-briefing__list-name">{{ $followUp['patientName'] }}</span>
                                            @endif
                                            <span class="physio-daily-briefing__list-sub">
                                                {{ $followUp['caseTitle'] }}
                                                @if ($followUp['daysSinceLastSession'] !== null)
                                                    · {{ $followUp['daysSinceLastSession'] }}d since last visit
                                                @endif
                                            </span>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                            @if ($followUpTotal > count($followUps))
                                <p class="physio-daily-briefing__more">
                                    +{{ $followUpTotal - count($followUps) }} more follow-ups
                                </p>
                            @endif
                        @endif
                    </section>

                    <section class="physio-daily-briefing__section">
                        <h3 class="physio-daily-briefing__section-title">Snapshot</h3>
                        <div class="physio-daily-briefing__chips">
                            <a href="{{ $patientsUrl }}" class="physio-daily-briefing__chip" wire:navigate>
                                <span class="physio-daily-briefing__chip-value">{{ $openCaseCount }}</span>
                                <span class="physio-daily-briefing__chip-label">Open cases</span>
                            </a>
                            <a href="{{ $notificationsUrl }}" class="physio-daily-briefing__chip" wire:navigate>
                                <span class="physio-daily-briefing__chip-value">{{ $unreadNotificationCount }}</span>
                                <span class="physio-daily-briefing__chip-label">Unread</span>
                            </a>
                            <a href="{{ $appointmentsUrl }}" class="physio-daily-briefing__chip" wire:navigate>
                                <span class="physio-daily-briefing__chip-value">{{ $upcomingWeekCount }}</span>
                                <span class="physio-daily-briefing__chip-label">Upcoming this week</span>
                            </a>
                            <a href="{{ $appointmentsUrl }}" class="physio-daily-briefing__chip" wire:navigate>
                                <span class="physio-daily-briefing__chip-value">{{ $missedWeekCount }}</span>
                                <span class="physio-daily-briefing__chip-label">Missed this week</span>
                            </a>
                        </div>
                    </section>

                    @if (filled($insightMessage))
                        <section class="physio-daily-briefing__section">
                            <div class="physio-daily-briefing__section-head">
                                <h3 class="physio-daily-briefing__section-title">Insight</h3>
                                <a href="{{ $analysisUrl }}" class="physio-daily-briefing__link" wire:navigate>
                                    Analysis
                                </a>
                            </div>
                            <p
                                class="physio-daily-briefing__insight"
                                x-data="physioBriefingTypewriter(@js($insightMessage), 480)"
                                x-text="display"
                                x-init="start()"
                            >{{ $insightMessage }}</p>
                        </section>
                    @endif

                    <section class="physio-daily-briefing__section">
                        <div class="physio-daily-briefing__section-head">
                            <h3 class="physio-daily-briefing__section-title">This month</h3>
                            <a href="{{ $incomeStatementUrl }}" class="physio-daily-briefing__link" wire:navigate>
                                Income statement
                            </a>
                        </div>
                        <div class="physio-daily-briefing__finance">
                            <div class="physio-daily-briefing__finance-row">
                                <span>Revenue</span>
                                <strong>{{ $monthRevenueFormatted }}</strong>
                            </div>
                            <div class="physio-daily-briefing__finance-row">
                                <span>Expenses</span>
                                <strong>{{ $monthExpensesFormatted }}</strong>
                            </div>
                            <div class="physio-daily-briefing__finance-row physio-daily-briefing__finance-row--net">
                                <span>Net</span>
                                <strong>{{ $monthNetFormatted }}</strong>
                            </div>
                        </div>
                    </section>
                @endif
            </div>

            <footer class="physio-daily-briefing__footer">
                <button type="button" class="physio-daily-briefing__got-it" x-on:click="closeSheet()">
                    Got it
                </button>
            </footer>
        </aside>
    </div>
</div>

@script
<script>
    Alpine.data('physioBriefingTypewriter', (fullText, delayMs = 0) => ({
        fullText: String(fullText ?? ''),
        // Start empty so we never flash full text → wipe → retype.
        display: '',
        delayMs: delayMs,

        start() {
            const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (reduced || this.fullText === '') {
                this.display = this.fullText;
                return;
            }

            let i = 0;
            const tick = () => {
                if (i >= this.fullText.length) {
                    return;
                }
                this.display += this.fullText.charAt(i);
                i += 1;
                window.setTimeout(tick, 18);
            };

            window.setTimeout(tick, this.delayMs);
        },
    }));
</script>
@endscript
