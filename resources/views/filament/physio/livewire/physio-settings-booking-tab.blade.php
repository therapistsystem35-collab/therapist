@php
    $numberFields = [
        ['new_duration_min', 'New patient session length', 'Minutes. 15 to 180, in steps of 5.', 15, 180, 5],
        ['returning_duration_min', 'Returning patient session length', 'Minutes. 15 to 180, in steps of 5.', 15, 180, 5],
        ['buffer_min', 'Break after each session', 'Minutes kept free after a session. 0 to 60.', 0, 60, 1],
        ['min_notice_hours', 'Minimum notice', 'Hours before a time that patients can still book it. 0 to 72.', 0, 72, 1],
        ['horizon_days', 'How far ahead patients can book', 'Days from today. 1 to 90.', 1, 90, 1],
        ['response_window_hours', 'Time to respond to a request', 'Hours before an unanswered request expires. 2 to 72.', 2, 72, 1],
        ['cancel_cutoff_hours', 'Patient cancel cutoff', 'Hours before the start when patients can no longer cancel. 0 to 72.', 0, 72, 1],
        ['strike_limit', 'No-show limit', 'Missed online bookings before a phone number is blocked from booking online. 1 to 5.', 1, 5, 1],
        ['max_upcoming_per_phone', 'Upcoming bookings per phone', 'Online appointments one phone number can have at the same time. 1 to 5.', 1, 5, 1],
    ];
    $offeredRows = collect($locationRows)->filter(fn ($row) => $row['offered'])->values();
@endphp

<div
    class="bkset"
    x-data="{
        livewireId: @js($this->getId()),
        resetOpen: false,
        resetBusy: false,
        deleteOpen: false,
        deleteBusy: false,
        pendingBlockId: null,
        pendingBlockLabel: '',
        copied: false,
        wire() {
            return window.Livewire?.find(this.livewireId);
        },
        async copyLink(url) {
            try {
                await navigator.clipboard.writeText(url);
            } catch (error) {
                const field = document.createElement('textarea');
                field.value = url;
                field.setAttribute('readonly', '');
                field.style.position = 'fixed';
                field.style.opacity = '0';
                document.body.appendChild(field);
                field.select();
                try { document.execCommand('copy'); } catch (e) {}
                document.body.removeChild(field);
            }
            this.copied = true;
            setTimeout(() => { this.copied = false; }, 2000);
        },
        askDelete(id, label) {
            this.pendingBlockId = id;
            this.pendingBlockLabel = label;
            this.deleteOpen = true;
        },
        cancelDelete() {
            if (this.deleteBusy) { return; }
            this.deleteOpen = false;
            this.pendingBlockId = null;
        },
        confirmDelete() {
            const component = this.wire();
            if (this.deleteBusy || ! component || this.pendingBlockId === null) { return; }
            this.deleteBusy = true;
            component.call('deleteBlock', this.pendingBlockId)
                .catch(() => {})
                .finally(() => {
                    this.deleteBusy = false;
                    this.deleteOpen = false;
                    this.pendingBlockId = null;
                });
        },
        confirmReset() {
            const component = this.wire();
            if (this.resetBusy || ! component) { return; }
            this.resetBusy = true;
            component.call('resetLink')
                .catch(() => {})
                .finally(() => {
                    this.resetBusy = false;
                    this.resetOpen = false;
                });
        },
    }"
>
    <header class="bkset__intro">
        <h2 class="bkset__heading">Online booking</h2>
        <p class="bkset__lede">
            Let patients request an appointment from a link. You approve each request from your Appointments page.
        </p>
    </header>

    @if ($phoneMissing)
        <div class="bkset__notice" role="status">
            Add your WhatsApp number in Profile to get new request alerts on WhatsApp.
        </div>
    @endif

    {{-- General --}}
    <section class="tm-settings-card bkset__card" aria-labelledby="bkset-general-heading">
        <header class="tm-settings-card__head">
            <h3 id="bkset-general-heading" class="tm-settings-card__title">General</h3>
        </header>
        <form class="tm-settings-card__body bkset__form" wire:submit="saveGeneral">
            <div class="bkset__field bkset__field--switch">
                <label class="bkset__switch-label" for="bkset-enabled">
                    <span class="bkset__label">Accept online bookings</span>
                    <span class="bkset__hint">When off, your link tells patients you are not taking online bookings.</span>
                </label>
                <input id="bkset-enabled" type="checkbox" role="switch" class="bkset__switch" wire:model="form.enabled">
            </div>
            @error('enabled')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror

            <div class="bkset__grid">
                @foreach ($numberFields as [$key, $label, $hint, $min, $max, $step])
                    <div class="bkset__field">
                        <label class="bkset__label" for="bkset-{{ $key }}">{{ $label }}</label>
                        <input
                            id="bkset-{{ $key }}"
                            type="number"
                            inputmode="numeric"
                            class="tm-input"
                            min="{{ $min }}"
                            max="{{ $max }}"
                            step="{{ $step }}"
                            wire:model="form.{{ $key }}"
                            aria-describedby="bkset-{{ $key }}-hint"
                        >
                        <span id="bkset-{{ $key }}-hint" class="bkset__hint">{{ $hint }}</span>
                        @error($key)<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                    </div>
                @endforeach

                <div class="bkset__field">
                    <label class="bkset__label" for="bkset-slot_step_min">Gap between start times</label>
                    <select id="bkset-slot_step_min" class="tm-input" wire:model="form.slot_step_min" aria-describedby="bkset-slot_step_min-hint">
                        <option value="">Same as the session length</option>
                        <option value="15">Every 15 minutes</option>
                        <option value="30">Every 30 minutes</option>
                    </select>
                    <span id="bkset-slot_step_min-hint" class="bkset__hint">How often a new start time is offered.</span>
                    @error('slot_step_min')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                </div>

                <div class="bkset__field">
                    <label class="bkset__label" for="bkset-daily_cap">Daily limit</label>
                    <input
                        id="bkset-daily_cap"
                        type="number"
                        inputmode="numeric"
                        class="tm-input"
                        min="1"
                        max="30"
                        step="1"
                        placeholder="No limit"
                        wire:model="form.daily_cap"
                        aria-describedby="bkset-daily_cap-hint"
                    >
                    <span id="bkset-daily_cap-hint" class="bkset__hint">Most online bookings per day. Leave empty for no limit. 1 to 30.</span>
                    @error('daily_cap')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                </div>
            </div>

            <div class="bkset__field bkset__field--switch">
                <label class="bkset__switch-label" for="bkset-intake_enabled">
                    <span class="bkset__label">Ask for medical details</span>
                    <span class="bkset__hint">Shows an optional step where patients can describe their complaint.</span>
                </label>
                <input id="bkset-intake_enabled" type="checkbox" role="switch" class="bkset__switch" wire:model="form.intake_enabled">
            </div>

            <div class="bkset__actions">
                <button type="submit" class="tm-btn tm-btn--primary" wire:loading.attr="disabled" wire:target="saveGeneral">
                    <span wire:loading.remove wire:target="saveGeneral">Save general settings</span>
                    <span wire:loading wire:target="saveGeneral">Saving…</span>
                </button>
            </div>
        </form>
    </section>

    {{-- Notifications (spec 5.5) --}}
    <section class="tm-settings-card bkset__card" aria-labelledby="bkset-notifications-heading">
        <header class="tm-settings-card__head">
            <h3 id="bkset-notifications-heading" class="tm-settings-card__title">Notifications</h3>
        </header>
        <form class="tm-settings-card__body bkset__form" wire:submit="saveNotifications">
            <div class="bkset__field bkset__field--switch">
                <label class="bkset__switch-label" for="bkset-notify_email">
                    <span class="bkset__label">Email me about online bookings</span>
                    <span class="bkset__hint">We email you when a returning patient books, when a new patient asks to book, and when a patient cancels. You always see these in the app.</span>
                </label>
                <input id="bkset-notify_email" type="checkbox" role="switch" class="bkset__switch" wire:model="form.notify_email">
            </div>
            @error('notify_email')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror

            <div class="bkset__actions">
                <button type="submit" class="tm-btn tm-btn--primary" wire:loading.attr="disabled" wire:target="saveNotifications">
                    <span wire:loading.remove wire:target="saveNotifications">Save notification setting</span>
                    <span wire:loading wire:target="saveNotifications">Saving…</span>
                </button>
            </div>
        </form>
    </section>

    {{-- Locations --}}
    <section class="tm-settings-card bkset__card" aria-labelledby="bkset-locations-heading">
        <header class="tm-settings-card__head">
            <h3 id="bkset-locations-heading" class="tm-settings-card__title">Locations</h3>
        </header>
        <form class="tm-settings-card__body bkset__form" wire:submit="saveLocations">
            @if (count($locationRows) === 0)
                <p class="bkset__hint">
                    You have no locations yet. Add one under the Appointment tab, then come back to offer it online.
                </p>
            @else
                <p class="bkset__hint">
                    Choose where patients can book. Patients at the same time is how many people you see in the same slot at that location.
                </p>
                <ul class="bkset__loc-list">
                    @foreach ($locationRows as $i => $row)
                        <li class="bkset__loc" wire:key="bkset-loc-{{ $row['location_id'] }}">
                            <div class="bkset__loc-main">
                                <span class="bkset__loc-name">{{ $row['name'] }}</span>
                                @if ($row['address'] !== '')
                                    <span class="bkset__hint">{{ $row['address'] }}</span>
                                @endif
                            </div>
                            <div class="bkset__loc-controls">
                                <label class="bkset__inline-switch" for="bkset-offered-{{ $row['location_id'] }}">
                                    <input id="bkset-offered-{{ $row['location_id'] }}" type="checkbox" role="switch" class="bkset__switch" wire:model.live="locationRows.{{ $i }}.offered">
                                    <span>Offered online</span>
                                </label>
                                <label class="bkset__capacity" for="bkset-capacity-{{ $row['location_id'] }}">
                                    <span>Patients at the same time</span>
                                    <input
                                        id="bkset-capacity-{{ $row['location_id'] }}"
                                        type="number"
                                        inputmode="numeric"
                                        class="tm-input bkset__capacity-input"
                                        min="1"
                                        max="10"
                                        step="1"
                                        wire:model="locationRows.{{ $i }}.capacity"
                                    >
                                </label>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @error('locations')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror
                @error('location')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror

                <div class="bkset__actions">
                    <button type="submit" class="tm-btn tm-btn--primary" wire:loading.attr="disabled" wire:target="saveLocations">
                        <span wire:loading.remove wire:target="saveLocations">Save locations</span>
                        <span wire:loading wire:target="saveLocations">Saving…</span>
                    </button>
                </div>
            @endif
        </form>
    </section>

    {{-- Weekly hours --}}
    <section class="tm-settings-card bkset__card" aria-labelledby="bkset-hours-heading">
        <header class="tm-settings-card__head">
            <h3 id="bkset-hours-heading" class="tm-settings-card__title">Weekly hours</h3>
        </header>
        <div class="tm-settings-card__body bkset__form">
            @if ($offeredRows->isEmpty())
                <p class="bkset__hint">Offer a location above to set the hours patients can book there.</p>
            @else
                <p class="bkset__hint">
                    Times are in your practice time zone ({{ $practiceTimezone }}), in 15 minute steps. Save each location after you change its hours.
                </p>
                @foreach ($offeredRows as $row)
                    @php $locId = $row['location_id']; @endphp
                    <div class="bkset__hours" wire:key="bkset-hours-{{ $locId }}">
                        <div class="bkset__hours-head">
                            <h4 class="bkset__hours-title">{{ $row['name'] }}</h4>
                            <button type="button" class="tm-btn bkset__btn-quiet" wire:click="copyMondayToWeekdays({{ $locId }})">
                                Copy Monday to Tuesday to Saturday
                            </button>
                        </div>

                        @foreach ($weekdayOrder as $wd)
                            @php $ranges = $hours[$locId][$wd] ?? []; @endphp
                            <div class="bkset__day" wire:key="bkset-day-{{ $locId }}-{{ $wd }}">
                                <span class="bkset__day-name">{{ $dayNames[$wd] }}</span>
                                <div class="bkset__ranges">
                                    @forelse ($ranges as $idx => $range)
                                        <div class="bkset__range" wire:key="bkset-range-{{ $locId }}-{{ $wd }}-{{ $idx }}">
                                            <input type="time" step="900" class="tm-input" aria-label="{{ $dayNames[$wd] }} start time" wire:model="hours.{{ $locId }}.{{ $wd }}.{{ $idx }}.start">
                                            <span class="bkset__to">to</span>
                                            <input type="time" step="900" class="tm-input" aria-label="{{ $dayNames[$wd] }} end time" wire:model="hours.{{ $locId }}.{{ $wd }}.{{ $idx }}.end">
                                            <button type="button" class="bkset__icon-btn" aria-label="Remove {{ $dayNames[$wd] }} range" wire:click="removeRange({{ $locId }}, {{ $wd }}, {{ $idx }})">Remove</button>
                                        </div>
                                    @empty
                                        <span class="bkset__closed">Closed</span>
                                    @endforelse
                                    <button type="button" class="bkset__add" wire:click="addRange({{ $locId }}, {{ $wd }})">Add hours</button>
                                </div>
                            </div>
                        @endforeach

                        @error("hours.{$locId}")<p class="bkset__error" role="alert">{{ $message }}</p>@enderror

                        <div class="bkset__actions">
                            <button type="button" class="tm-btn tm-btn--primary" wire:click="saveHours({{ $locId }})" wire:loading.attr="disabled" wire:target="saveHours({{ $locId }})">
                                <span wire:loading.remove wire:target="saveHours({{ $locId }})">Save hours for {{ $row['name'] }}</span>
                                <span wire:loading wire:target="saveHours({{ $locId }})">Saving…</span>
                            </button>
                        </div>
                    </div>
                @endforeach
            @endif
        </div>
    </section>

    {{-- Blocks --}}
    <section class="tm-settings-card bkset__card" aria-labelledby="bkset-blocks-heading">
        <header class="tm-settings-card__head">
            <h3 id="bkset-blocks-heading" class="tm-settings-card__title">Time off</h3>
        </header>
        <div class="tm-settings-card__body bkset__form">
            <p class="bkset__hint">
                Block a day, a holiday or part of a day so patients cannot book online. Appointments you already have are never changed.
            </p>

            @if ($blocks->isEmpty())
                <p class="bkset__empty">No upcoming blocks.</p>
            @else
                <ul class="bkset__block-list">
                    @foreach ($blocks as $block)
                        @php
                            $when = $block->start_date->equalTo($block->end_date)
                                ? $block->start_date->format('D j M Y')
                                : $block->start_date->format('D j M Y').' to '.$block->end_date->format('D j M Y');
                            if ($block->start_time !== null) {
                                $when .= ', '.substr((string) $block->start_time, 0, 5).' to '.substr((string) $block->end_time, 0, 5);
                            }
                            $where = $block->therapist_location_id === null ? 'All locations' : ($locationNames[$block->therapist_location_id] ?? $block->therapistLocation?->name ?? 'A location');
                        @endphp
                        <li class="bkset__block" wire:key="bkset-block-{{ $block->id }}">
                            <div class="bkset__block-main">
                                <span class="bkset__block-when">{{ $when }}</span>
                                <span class="bkset__hint">{{ $where }}@if ($block->label) · {{ $block->label }}@endif</span>
                            </div>
                            <button type="button" class="tm-btn bkset__btn-danger" x-on:click="askDelete(@js($block->id), @js($when))">Delete</button>
                        </li>
                    @endforeach
                </ul>
            @endif
            @error('block')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror

            <form class="bkset__block-form" wire:submit="submitBlock">
                <h4 class="bkset__hours-title">Add a block</h4>
                <div class="bkset__grid">
                    <div class="bkset__field">
                        <label class="bkset__label" for="bkset-block-kind">Type</label>
                        <select id="bkset-block-kind" class="tm-input" wire:model.live="blockForm.kind">
                            <option value="full_day">One full day</option>
                            <option value="range">Several days, such as a vacation</option>
                            <option value="partial">Part of a day</option>
                        </select>
                        @error('kind')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                    </div>

                    <div class="bkset__field">
                        <label class="bkset__label" for="bkset-block-location">Where</label>
                        <select id="bkset-block-location" class="tm-input" wire:model="blockForm.location_id">
                            <option value="all">All locations</option>
                            @foreach ($locationRows as $row)
                                <option value="{{ $row['location_id'] }}">{{ $row['name'] }}</option>
                            @endforeach
                        </select>
                        @error('block_location_id')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                    </div>

                    <div class="bkset__field">
                        <label class="bkset__label" for="bkset-block-start">{{ ($blockForm['kind'] ?? '') === 'range' ? 'First day' : 'Date' }}</label>
                        <input id="bkset-block-start" type="date" class="tm-input" min="{{ $today }}" wire:model="blockForm.start_date">
                        @error('start_date')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                    </div>

                    @if (($blockForm['kind'] ?? '') === 'range')
                        <div class="bkset__field">
                            <label class="bkset__label" for="bkset-block-end">Last day</label>
                            <input id="bkset-block-end" type="date" class="tm-input" min="{{ $today }}" wire:model="blockForm.end_date">
                            @error('end_date')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                        </div>
                    @endif

                    @if (($blockForm['kind'] ?? '') === 'partial')
                        <div class="bkset__field">
                            <label class="bkset__label" for="bkset-block-from">From</label>
                            <input id="bkset-block-from" type="time" class="tm-input" wire:model="blockForm.start_time">
                            @error('start_time')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                        </div>
                        <div class="bkset__field">
                            <label class="bkset__label" for="bkset-block-until">Until</label>
                            <input id="bkset-block-until" type="time" class="tm-input" wire:model="blockForm.end_time">
                            @error('end_time')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                        </div>
                    @endif

                    <div class="bkset__field">
                        <label class="bkset__label" for="bkset-block-label">Note (only you see it)</label>
                        <input id="bkset-block-label" type="text" class="tm-input" maxlength="100" placeholder="Optional, for example Summer holiday" wire:model="blockForm.label">
                        @error('label')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                    </div>
                </div>

                @if ($blockPreview !== null)
                    <div class="bkset__warning" role="alert">
                        @if ($blockPreview['appointments'] !== [])
                            <p class="bkset__warning-title">You already have appointments in this time.</p>
                            <p class="bkset__hint">They stay as they are. Contact these patients yourself if you need to move them.</p>
                            <ul class="bkset__warning-list">
                                @foreach ($blockPreview['appointments'] as $appt)
                                    <li>{{ \Carbon\CarbonImmutable::parse($appt['date'])->format('D j M') }}, {{ $appt['time'] }} · {{ $appt['patient'] }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($blockPreview['requests'] !== [])
                            <p class="bkset__warning-title">These booking requests are still waiting for you.</p>
                            <p class="bkset__hint">You can keep them waiting and answer each one from your Appointments page, or reject them all now. The patients are told "Time no longer available".</p>
                            <ul class="bkset__warning-list">
                                @foreach ($blockPreview['requests'] as $req)
                                    <li>{{ \Carbon\CarbonImmutable::parse($req['date'])->format('D j M') }}, {{ $req['time'] }} · {{ $req['patient'] }}</li>
                                @endforeach
                            </ul>
                        @endif
                        <div class="bkset__actions">
                            <button type="button" class="tm-btn tm-btn--cancel" wire:click="cancelBlockPreview">Go back</button>
                            @if ($blockPreview['requests'] !== [])
                                <button type="button" class="tm-btn tm-btn--danger" wire:click="confirmBlockAndRejectRequests">Reject all with message</button>
                            @endif
                            <button type="button" class="tm-btn tm-btn--primary" wire:click="confirmBlock">
                                {{ $blockPreview['requests'] !== [] ? 'Keep them and add the block' : 'Add the block anyway' }}
                            </button>
                        </div>
                    </div>
                @else
                    <div class="bkset__actions">
                        <button type="submit" class="tm-btn tm-btn--primary" wire:loading.attr="disabled" wire:target="submitBlock">
                            <span wire:loading.remove wire:target="submitBlock">Add block</span>
                            <span wire:loading wire:target="submitBlock">Checking…</span>
                        </button>
                    </div>
                @endif
            </form>
        </div>
    </section>

    {{-- Blocked numbers --}}
    <section class="tm-settings-card bkset__card" aria-labelledby="bkset-blocked-heading">
        <header class="tm-settings-card__head">
            <h3 id="bkset-blocked-heading" class="tm-settings-card__title">Blocked numbers</h3>
        </header>
        <div class="tm-settings-card__body bkset__form">
            <p class="bkset__hint">A blocked number cannot book online with you and is never told why. It also stops numbers that missed too many online bookings. You can still book them yourself. The number itself is not shown again, so add a note to remember who it is.</p>

            <form wire:submit="addBlockedNumber" class="bkset__form" novalidate>
                <label class="bkset__label" for="bkset-blocked-phone">Mobile number</label>
                <input id="bkset-blocked-phone" type="tel" class="bkset__input" wire:model="blockedPhone" placeholder="71 123 456 or +961 71 123 456" dir="ltr">
                @error('phone') <p class="bkset__error">{{ $message }}</p> @enderror

                <label class="bkset__label" for="bkset-blocked-note">Note (optional)</label>
                <input id="bkset-blocked-note" type="text" class="bkset__input" wire:model="blockedNote" maxlength="200" placeholder="Who this is, or why">
                @error('note') <p class="bkset__error">{{ $message }}</p> @enderror

                <div class="bkset__actions">
                    <button type="submit" class="tm-btn tm-btn--primary" wire:loading.attr="disabled" wire:target="addBlockedNumber">Block number</button>
                </div>
            </form>

            @if ($blocklist->isEmpty())
                <p class="bkset__hint">No blocked numbers.</p>
            @else
                <ul class="bkset__warning-list">
                    @foreach ($blocklist as $entry)
                        <li wire:key="blocked-{{ $entry->id }}">
                            {{ $entry->note ?: 'Blocked number' }} · {{ $entry->created_at?->format('j M Y') }}
                            <button type="button" class="tm-btn bkset__btn-quiet" wire:click="removeBlockedNumber({{ $entry->id }})">Unblock</button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    {{-- Link --}}
    <section class="tm-settings-card bkset__card" aria-labelledby="bkset-link-heading">
        <header class="tm-settings-card__head">
            <h3 id="bkset-link-heading" class="tm-settings-card__title">Your booking link</h3>
        </header>
        <div class="tm-settings-card__body bkset__form">
            <p class="bkset__hint">Share this link on WhatsApp, Instagram or anywhere your patients find you.</p>

            <div class="bkset__link-row">
                <span class="bkset__link" id="bkset-link-text">{{ $linkDisplay }}</span>
                <button type="button" class="tm-btn tm-btn--primary" x-on:click="copyLink(@js($linkUrl))">
                    <span x-show="! copied">Copy link</span>
                    <span x-show="copied" x-cloak>Copied</span>
                </button>
                <a class="tm-btn bkset__btn-quiet" href="{{ $whatsAppUrl }}" target="_blank" rel="noopener noreferrer">Share on WhatsApp</a>
            </div>

            @if ($slugEditing)
                <form class="bkset__slug-form" wire:submit="changeSlug">
                    <label class="bkset__label" for="bkset-slug">New link ending</label>
                    <div class="bkset__slug-input">
                        <span class="bkset__slug-prefix">{{ preg_replace('#[^/]*$#', '', $linkDisplay) }}</span>
                        <input id="bkset-slug" type="text" class="tm-input" maxlength="50" autocomplete="off" autocapitalize="none" spellcheck="false" wire:model="slugInput" aria-describedby="bkset-slug-hint">
                    </div>
                    <span id="bkset-slug-hint" class="bkset__hint">3 to 50 lowercase letters, digits or hyphens. Your old link will forward to the new one.</span>
                    @error('slug')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                    <div class="bkset__actions">
                        <button type="button" class="tm-btn tm-btn--cancel" wire:click="cancelSlugEdit">Cancel</button>
                        <button type="submit" class="tm-btn tm-btn--primary" wire:loading.attr="disabled" wire:target="changeSlug">Save link</button>
                    </div>
                </form>
            @else
                <div class="bkset__actions bkset__actions--start">
                    <button type="button" class="tm-btn bkset__btn-quiet" wire:click="startSlugEdit">Change link</button>
                    <button type="button" class="tm-btn bkset__btn-danger" x-on:click="resetOpen = true">Reset link</button>
                </div>
            @endif
        </div>
    </section>

    <x-confirm-modal
        title="Reset your booking link?"
        subtitle="Links you already shared will stop working."
        alpine-show="resetOpen"
        lock-when="resetBusy"
        dialog-id="bkset-reset-confirm"
    >
        <p class="tm-confirm-text">
            Your link gets a new random ending. Every link you shared before, including links that forward to your current one, will show "link no longer active". Patients with the old link will need the new one.
        </p>
        <x-slot name="footer">
            <button type="button" class="tm-btn tm-btn--cancel" x-bind:disabled="resetBusy" x-on:click="resetOpen = false">Keep my link</button>
            <button type="button" class="tm-btn tm-btn--primary" x-bind:disabled="resetBusy" x-on:click="confirmReset()">
                <span x-show="! resetBusy">Reset link</span>
                <span x-show="resetBusy" x-cloak>Resetting…</span>
            </button>
        </x-slot>
    </x-confirm-modal>

    <x-confirm-modal
        title="Delete this block?"
        subtitle="Patients will be able to book this time again."
        alpine-show="deleteOpen"
        lock-when="deleteBusy"
        dialog-id="bkset-delete-confirm"
    >
        <p class="tm-confirm-text">
            <strong class="tm-confirm-name" x-text="pendingBlockLabel"></strong>
        </p>
        <x-slot name="footer">
            <button type="button" class="tm-btn tm-btn--cancel" x-bind:disabled="deleteBusy" x-on:click="cancelDelete()">Keep block</button>
            <button type="button" class="tm-btn tm-btn--primary" x-bind:disabled="deleteBusy" x-on:click="confirmDelete()">
                <span x-show="! deleteBusy">Delete block</span>
                <span x-show="deleteBusy" x-cloak>Deleting…</span>
            </button>
        </x-slot>
    </x-confirm-modal>
</div>
