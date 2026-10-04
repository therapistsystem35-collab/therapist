@php
    $weekdayPreset = 'Weekdays 9 to 5';
    $info = 'filament.physio.livewire.partials.booking-info';
@endphp

<div
    class="bkset"
    x-data="{
        livewireId: @js($this->getId()),
        more: false,
        blockOpen: false,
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
        closeBlock() {
            this.blockOpen = false;
            const component = this.wire();
            if (component) { component.call('cancelBlockForm'); }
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
    x-on:bkset-block-saved.window="blockOpen = false"
>
    <header class="bkset__intro">
        <h2 class="bkset__heading">Online booking</h2>
        <p class="bkset__lede">
            Patients book from your link. Returning patients are confirmed right away, new patients wait for your approval.
        </p>
    </header>

    @if ($phoneMissing)
        <div class="bkset__notice" role="status">
            Add your WhatsApp number in Profile to get new request alerts on WhatsApp.
        </div>
    @endif

    {{-- 1. Status --}}
    <section class="tm-settings-card bkset__card bkset__status" aria-labelledby="bkset-enabled-label">
        <div class="tm-settings-card__body bkset__form">
            @php
                $switchLocked = ! $status['canEnable'] && ! ($form['enabled'] ?? false);
            @endphp

            <div class="bkset__status-top">
                <div class="bkset__switch-label">
                    <span class="bkset__label-row">
                        <label id="bkset-enabled-label" class="bkset__status-title" for="bkset-enabled">Accept online bookings</label>
                        @include($info, ['id' => 'bkset-enabled-info', 'label' => 'Accept online bookings', 'text' => 'Patients can book from your link only while this is on. Turning it off shows them that you are not taking online bookings.'])
                    </span>
                </div>
                <input
                    id="bkset-enabled"
                    type="checkbox"
                    role="switch"
                    class="bkset__switch bkset__switch--lg"
                    wire:model.live="form.enabled"
                    aria-describedby="bkset-enabled-info @if ($switchLocked) bkset-enabled-reason @endif"
                    @disabled($switchLocked)
                >
            </div>

            <p class="bkset__pagestatus bkset__pagestatus--{{ $pageStatus['tone'] }}" data-page-status="{{ $pageStatus['state'] }}" role="status">
                <span class="bkset__pagestatus-label">Your booking page</span>
                <span class="bkset__pagestatus-text">{{ $pageStatus['text'] }}</span>
                @if ($pageStatus['linkUrl'])
                    <a class="bkset__pagestatus-link" href="{{ $pageStatus['linkUrl'] }}" @if ($pageStatus['state'] === 'live') target="_blank" rel="noopener noreferrer" @endif>{{ $pageStatus['linkLabel'] }}</a>
                @endif
            </p>

            @if ($switchLocked)
                <p id="bkset-enabled-reason" class="bkset__reason">{{ $status['reason'] }}</p>
            @endif
            @error('enabled')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror

            @if (! $persistedEnabled)
                <ol class="bkset__steps" aria-label="Setup steps">
                    @foreach ($status['steps'] as $n => $step)
                        <li class="bkset__step @if ($step['done']) is-done @endif">
                            <span class="bkset__step-mark" aria-hidden="true">
                                @if ($step['done'])
                                    <x-heroicon-o-check class="bkset__step-icon" />
                                @else
                                    {{ $n + 1 }}
                                @endif
                            </span>
                            <span>{{ $step['label'] }}</span>
                            <span class="bkset__sr">{{ $step['done'] ? 'Done' : 'Not done yet' }}</span>
                        </li>
                    @endforeach
                </ol>
            @endif

            <div class="bkset__link-block">
                <span class="bkset__label">Your booking link</span>
                <div class="bkset__link-row">
                    <span class="bkset__link" id="bkset-link-text" dir="ltr">{{ $linkDisplay }}</span>
                    <div class="bkset__link-buttons">
                        <button type="button" class="tm-btn tm-btn--primary" x-on:click="copyLink(@js($linkUrl))">
                            <span x-show="! copied">Copy link</span>
                            <span x-show="copied" x-cloak>Copied</span>
                        </button>
                        <a class="tm-btn bkset__btn-quiet" href="{{ $whatsAppUrl }}" target="_blank" rel="noopener noreferrer">Share on WhatsApp</a>
                    </div>
                </div>

                <div class="bkset__text-actions">
                    <button type="button" class="bkset__text-btn bkset__text-btn--danger" x-on:click="resetOpen = true">Reset link</button>
                </div>
            </div>
        </div>
    </section>

    {{-- 2. Where and when --}}
    <div class="bkset__group" id="bkset-where-and-when">
        <header class="bkset__group-head">
            <span class="bkset__label-row">
                <h3 class="bkset__group-title">Where and when</h3>
                @include($info, ['id' => 'bkset-where-info', 'label' => 'Where and when', 'text' => 'Choose where patients can book and the hours they can pick from. Each place you offer needs its own weekly hours.'])
            </span>
            <p class="bkset__hint">Times are in your practice time zone ({{ $practiceTimezone }}).</p>
        </header>

        @error('locations')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror
        @error('location')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror

        @forelse ($locationRows as $i => $row)
            @php $locId = $row['location_id']; @endphp
            <section class="tm-settings-card bkset__card bkset__loc" wire:key="bkset-loc-{{ $locId }}" aria-labelledby="bkset-loc-name-{{ $locId }}">
                <header class="bkset__loc-head">
                    <div class="bkset__loc-main">
                        <h4 id="bkset-loc-name-{{ $locId }}" class="bkset__loc-name">{{ $row['name'] }}</h4>
                        @if ($row['address'] !== '')
                            <span class="bkset__hint">{{ $row['address'] }}</span>
                        @endif
                    </div>
                    <label class="bkset__inline-switch" for="bkset-offered-{{ $locId }}">
                        <input id="bkset-offered-{{ $locId }}" type="checkbox" role="switch" class="bkset__switch" wire:model.live="locationRows.{{ $i }}.offered">
                        <span>Offered online</span>
                    </label>
                    @include($info, ['id' => 'bkset-offered-info-'.$locId, 'label' => 'Offered online at '.$row['name'], 'text' => 'Turn this on to let patients book here. Then set the hours they can pick from.'])
                </header>

                @if ($row['offered'])
                    <div class="bkset__loc-body">
                        <div class="bkset__hours-tools">
                            <div class="bkset__menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                                <button
                                    type="button"
                                    class="tm-btn bkset__btn-quiet bkset__btn-small bkset__menu-btn"
                                    id="bkset-quickfill-{{ $locId }}"
                                    aria-haspopup="menu"
                                    aria-controls="bkset-quickfill-menu-{{ $locId }}"
                                    aria-expanded="false"
                                    x-bind:aria-expanded="open.toString()"
                                    x-on:click="open = ! open"
                                >
                                    <span>Quick fill</span>
                                    <x-heroicon-o-chevron-down class="bkset__menu-chevron" aria-hidden="true" />
                                </button>
                                <div id="bkset-quickfill-menu-{{ $locId }}" class="bkset__menu-list" role="menu" aria-labelledby="bkset-quickfill-{{ $locId }}" x-show="open" x-cloak>
                                    <button type="button" role="menuitem" class="bkset__menu-item" x-on:click="open = false" wire:click="copyToAllDays({{ $locId }})">Copy to all days</button>
                                    <button type="button" role="menuitem" class="bkset__menu-item" x-on:click="open = false" wire:click="applyWeekdayPreset({{ $locId }})">{{ $weekdayPreset }}</button>
                                </div>
                            </div>
                        </div>

                        @foreach ($weekdayOrder as $wd)
                            @php
                                $ranges = array_values($hours[$locId][$wd] ?? []);
                                $isOpen = $ranges !== [];
                                $dayId = "bkset-day-{$locId}-{$wd}";
                            @endphp
                            <div class="bkset__day" wire:key="bkset-day-{{ $locId }}-{{ $wd }}">
                                <div class="bkset__day-head">
                                    <input
                                        id="{{ $dayId }}"
                                        type="checkbox"
                                        role="switch"
                                        class="bkset__switch bkset__switch--sm"
                                        @checked($isOpen)
                                        wire:click="toggleDay({{ $locId }}, {{ $wd }})"
                                    >
                                    <label class="bkset__day-name" for="{{ $dayId }}">{{ $dayNames[$wd] }}</label>
                                    <span class="bkset__day-state @if ($isOpen) is-open @endif">{{ $isOpen ? 'Open' : 'Closed' }}</span>
                                </div>

                                @if ($isOpen)
                                    <div class="bkset__ranges">
                                        @foreach ($ranges as $idx => $range)
                                            <div class="bkset__range" wire:key="bkset-range-{{ $locId }}-{{ $wd }}-{{ $idx }}">
                                                <div class="bkset__range-fields">
                                                    <input type="time" step="900" dir="ltr" class="tm-input bkset__time" aria-label="{{ $dayNames[$wd] }} start time" wire:model.live.debounce.400ms="hours.{{ $locId }}.{{ $wd }}.{{ $idx }}.start">
                                                    <span class="bkset__to">to</span>
                                                    <input type="time" step="900" dir="ltr" class="tm-input bkset__time" aria-label="{{ $dayNames[$wd] }} end time" wire:model.live.debounce.400ms="hours.{{ $locId }}.{{ $wd }}.{{ $idx }}.end">
                                                    <button type="button" class="bkset__icon-btn" aria-label="Remove {{ $dayNames[$wd] }} hours" wire:click="removeRange({{ $locId }}, {{ $wd }}, {{ $idx }})">Remove</button>
                                                </div>
                                                @if (isset($rangeProblems[$locId][$wd][$idx]))
                                                    <p class="bkset__error bkset__range-error" role="alert">{{ $rangeProblems[$locId][$wd][$idx] }}</p>
                                                @endif
                                            </div>
                                        @endforeach
                                        <button type="button" class="bkset__add" wire:click="addRange({{ $locId }}, {{ $wd }})">Add hours</button>
                                        @error("hours.{$locId}.{$wd}")<p class="bkset__error" role="alert">{{ $message }}</p>@enderror
                                    </div>
                                @endif
                            </div>
                        @endforeach

                        @error("hours.{$locId}")<p class="bkset__error" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endif
            </section>
        @empty
            <section class="tm-settings-card bkset__card">
                <div class="tm-settings-card__body">
                    <p class="bkset__hint">
                        You have no locations yet. Add one under the Appointment tab, then come back to offer it online.
                    </p>
                </div>
            </section>
        @endforelse
    </div>

    {{-- 3. Session length --}}
    <section class="tm-settings-card bkset__card" aria-labelledby="bkset-length-heading">
        <header class="tm-settings-card__head">
            <h3 id="bkset-length-heading" class="tm-settings-card__title">Session length</h3>
        </header>
        <div class="tm-settings-card__body bkset__form">
            <div class="bkset__grid">
                @include('filament.physio.livewire.partials.booking-setting-select', [
                    'field' => 'new_duration_min',
                    'label' => 'New patients',
                    'choices' => $options['new_duration_min'],
                ])
                @include('filament.physio.livewire.partials.booking-setting-select', [
                    'field' => 'returning_duration_min',
                    'label' => 'Returning patients',
                    'choices' => $options['returning_duration_min'],
                ])
            </div>
        </div>
    </section>

    {{-- 4. Time off --}}
    <section class="tm-settings-card bkset__card" aria-labelledby="bkset-blocks-heading">
        <header class="tm-settings-card__head bkset__head-row">
            <span class="bkset__label-row">
                <h3 id="bkset-blocks-heading" class="tm-settings-card__title">Time off</h3>
                @include($info, ['id' => 'bkset-blocks-info', 'label' => 'Time off', 'text' => 'Block a day, a holiday or part of a day so patients cannot book online. Appointments you already have are never changed.'])
            </span>
            <button type="button" class="tm-btn bkset__btn-quiet bkset__btn-small" x-on:click="blockOpen = true">Add time off</button>
        </header>
        <div class="tm-settings-card__body bkset__form">
            @if ($blocks->isEmpty())
                <p class="bkset__empty">No upcoming time off.</p>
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
                            <button type="button" class="tm-btn bkset__btn-danger bkset__btn-small" x-on:click="askDelete(@js($block->id), @js($when))">Remove</button>
                        </li>
                    @endforeach
                </ul>
            @endif
            @error('block')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror
        </div>
    </section>

    {{-- 5. More options --}}
    <section class="tm-settings-card bkset__card" aria-labelledby="bkset-more-toggle">
        <div class="bkset__more-head">
            <button
                id="bkset-more-toggle"
                type="button"
                class="bkset__more-toggle"
                x-on:click="more = ! more"
                x-bind:aria-expanded="more.toString()"
                aria-expanded="false"
                aria-controls="bkset-more-panel"
            >
                <span class="tm-settings-card__title">More options</span>
                <x-heroicon-o-chevron-down class="bkset__chevron" x-bind:class="{ 'is-open': more }" aria-hidden="true" />
            </button>
            @include($info, ['id' => 'bkset-more-info', 'label' => 'More options', 'text' => 'Booking window, cancellations, limits and blocked numbers.'])
        </div>

        <div id="bkset-more-panel" class="bkset__more-panel" x-show="more" x-cloak>
            <div class="bkset__form">
                <div class="bkset__subsection">
                    <h4 class="bkset__sub-title">Booking window</h4>
                    @include('filament.physio.livewire.partials.booking-setting-select', [
                        'field' => 'min_notice_hours',
                        'label' => 'Patients can book up to',
                        'choices' => $options['min_notice_hours'],
                        'suffix' => 'before the session',
                        'hint' => 'Booking for a session closes this long before it starts.',
                    ])
                    @include('filament.physio.livewire.partials.booking-setting-select', [
                        'field' => 'horizon_days',
                        'label' => 'Patients can book up to',
                        'choices' => $options['horizon_days'],
                        'suffix' => 'ahead',
                        'hint' => 'How far into the future patients can pick a time.',
                    ])
                    @include('filament.physio.livewire.partials.booking-setting-select', [
                        'field' => 'response_window_hours',
                        'label' => 'New patient requests expire after',
                        'choices' => $options['response_window_hours'],
                        'hint' => 'A request you do not answer in this time expires.',
                    ])
                    @include('filament.physio.livewire.partials.booking-setting-select', [
                        'field' => 'cancel_cutoff_hours',
                        'label' => 'Patients can cancel up to',
                        'choices' => $options['cancel_cutoff_hours'],
                        'suffix' => 'before',
                        'hint' => 'After that, patients need to contact you to cancel.',
                    ])
                </div>

                <div class="bkset__subsection">
                    <h4 class="bkset__sub-title">Sessions</h4>
                    @include('filament.physio.livewire.partials.booking-setting-select', [
                        'field' => 'buffer_min',
                        'label' => 'Break between sessions',
                        'choices' => $options['buffer_min'],
                        'hint' => 'Time kept free after each session.',
                    ])
                    @include('filament.physio.livewire.partials.booking-setting-select', [
                        'field' => 'slot_step_min',
                        'label' => 'Offer a new start time every',
                        'choices' => $options['slot_step_min'],
                        'hint' => 'How often a new start time is offered. Automatic is every 30 minutes, or every 15 for sessions under 30 minutes.',
                    ])
                    @foreach ($locationRows as $i => $row)
                        @if ($row['offered'])
                            @include('filament.physio.livewire.partials.booking-setting-select', [
                                'field' => 'capacity',
                                'label' => count($locationRows) > 1 ? 'Patients at the same time at '.$row['name'] : 'Patients at the same time',
                                'model' => "locationRows.{$i}.capacity",
                                'fieldId' => 'bkset-capacity-'.$row['location_id'],
                                'errorKey' => 'capacity-'.$row['location_id'],
                                'choices' => $options['capacity'][$row['location_id']],
                                'hint' => 'How many patients you see in the same time slot.',
                            ])
                        @endif
                    @endforeach
                </div>

                <div class="bkset__subsection">
                    <h4 class="bkset__sub-title">Limits</h4>
                    @include('filament.physio.livewire.partials.booking-setting-select', [
                        'field' => 'daily_cap',
                        'label' => 'Most online bookings per day',
                        'choices' => $options['daily_cap'],
                        'hint' => 'Choose No limit to take as many as fit your hours.',
                    ])
                    @include('filament.physio.livewire.partials.booking-setting-select', [
                        'field' => 'strike_limit',
                        'label' => 'Block a number after',
                        'choices' => $options['strike_limit'],
                        'suffix' => 'missed online bookings',
                        'hint' => 'That number can no longer book online. You can still book them yourself.',
                    ])
                    @include('filament.physio.livewire.partials.booking-setting-select', [
                        'field' => 'max_upcoming_per_phone',
                        'label' => 'One number can have up to',
                        'choices' => $options['max_upcoming_per_phone'],
                        'suffix' => 'upcoming online bookings',
                        'hint' => 'Stops one number from filling your diary.',
                    ])
                </div>

                <div class="bkset__subsection">
                    <h4 class="bkset__sub-title">Patient details and emails</h4>
                    <div class="bkset__field bkset__field--switch">
                        <span class="bkset__switch-label">
                            <span class="bkset__label-row">
                                <label class="bkset__label" for="bkset-intake_enabled">Ask patients for medical details</label>
                                @include($info, ['id' => 'bkset-intake-info', 'label' => 'Ask patients for medical details', 'text' => 'Adds an optional step where patients can describe their complaint.'])
                            </span>
                        </span>
                        <input id="bkset-intake_enabled" type="checkbox" role="switch" class="bkset__switch" wire:model.live="form.intake_enabled">
                    </div>
                    <div class="bkset__field bkset__field--switch">
                        <span class="bkset__switch-label">
                            <span class="bkset__label-row">
                                <label class="bkset__label" for="bkset-notify_email">Email me about online bookings</label>
                                @include($info, ['id' => 'bkset-notify-info', 'label' => 'Email me about online bookings', 'text' => 'You always see them in the app. This also sends you an email.'])
                            </span>
                        </span>
                        <input id="bkset-notify_email" type="checkbox" role="switch" class="bkset__switch" wire:model.live="form.notify_email">
                    </div>
                    @error('notify_email')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror
                </div>

                <div class="bkset__subsection">
                    <span class="bkset__label-row">
                        <h4 class="bkset__sub-title">Blocked numbers</h4>
                        @include($info, ['id' => 'bkset-blocked-info', 'label' => 'Blocked numbers', 'text' => 'A blocked number cannot book online with you and is never told why. The number is not shown again, so add a note to remember who it is.'])
                    </span>

                    <form wire:submit="addBlockedNumber" class="bkset__form" novalidate>
                        <div class="bkset__grid">
                            <div class="bkset__field">
                                <label class="bkset__label" for="bkset-blocked-phone">Mobile number</label>
                                <input id="bkset-blocked-phone" type="tel" class="tm-input" wire:model="blockedPhone" placeholder="71 123 456 or +961 71 123 456" dir="ltr">
                                @error('phone')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                            </div>
                            <div class="bkset__field">
                                <label class="bkset__label" for="bkset-blocked-note">Note (optional)</label>
                                <input id="bkset-blocked-note" type="text" class="tm-input" wire:model="blockedNote" maxlength="200" placeholder="Who this is, or why">
                                @error('note')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                            </div>
                        </div>
                        <div class="bkset__actions">
                            <button type="submit" class="tm-btn bkset__btn-quiet" wire:loading.attr="disabled" wire:target="addBlockedNumber">Block a number</button>
                        </div>
                    </form>

                    @if ($blocklist->isEmpty())
                        <p class="bkset__empty">No blocked numbers.</p>
                    @else
                        <ul class="bkset__block-list">
                            @foreach ($blocklist as $entry)
                                <li class="bkset__block" wire:key="blocked-{{ $entry->id }}">
                                    <div class="bkset__block-main">
                                        <span class="bkset__block-when">{{ $entry->note ?: 'Blocked number' }}</span>
                                        <span class="bkset__hint">Blocked {{ $entry->created_at?->format('j M Y') }}</span>
                                    </div>
                                    <button type="button" class="tm-btn bkset__btn-quiet bkset__btn-small" wire:click="removeBlockedNumber({{ $entry->id }})">Unblock</button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </section>

    {{-- 6. Save bar --}}
    @if ($dirty)
        <div id="bkset-savebar" class="bkset__savebar" role="region" aria-label="Unsaved changes">
            <div class="bkset__savebar-msg">
                @if ($failedParts !== [])
                    <p class="bkset__error" role="alert">Not saved: {{ implode(', ', $failedParts) }}. Fix the messages above and save again.</p>
                @else
                    <p class="bkset__savebar-text">You have unsaved changes.</p>
                @endif
            </div>
            <div class="bkset__savebar-actions">
                <button type="button" class="tm-btn tm-btn--cancel" wire:click="discardChanges" wire:loading.attr="disabled" wire:target="saveChanges,discardChanges">Discard</button>
                <button type="button" class="tm-btn tm-btn--primary" wire:click="saveChanges" wire:loading.attr="disabled" wire:target="saveChanges,discardChanges">
                    <span wire:loading.remove wire:target="saveChanges">Save changes</span>
                    <span wire:loading wire:target="saveChanges">Saving…</span>
                </button>
            </div>
        </div>
    @endif

    {{-- Add time off --}}
    <x-form-modal
        title="Add time off"
        subtitle="Patients cannot book online during this time."
        alpine-show="blockOpen"
        alpine-close-method="closeBlock()"
        dialog-id="bkset-block"
        modal-class="bkset__modal"
    >
        <form class="bkset__block-form" wire:submit="submitBlock">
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
                        <input id="bkset-block-from" type="time" dir="ltr" class="tm-input bkset__time" wire:model="blockForm.start_time">
                        @error('start_time')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                    </div>
                    <div class="bkset__field">
                        <label class="bkset__label" for="bkset-block-until">Until</label>
                        <input id="bkset-block-until" type="time" dir="ltr" class="tm-input bkset__time" wire:model="blockForm.end_time">
                        @error('end_time')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                    </div>
                @endif

                <div class="bkset__field">
                    <label class="bkset__label" for="bkset-block-label">Note (only you see it)</label>
                    <input id="bkset-block-label" type="text" class="tm-input" maxlength="100" placeholder="Optional, for example Summer holiday" wire:model="blockForm.label">
                    @error('label')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                </div>
            </div>

            @error('block')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror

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
                    <button type="button" class="tm-btn tm-btn--cancel" x-on:click="closeBlock()">Cancel</button>
                    <button type="submit" class="tm-btn tm-btn--primary" wire:loading.attr="disabled" wire:target="submitBlock">
                        <span wire:loading.remove wire:target="submitBlock">Add time off</span>
                        <span wire:loading wire:target="submitBlock">Checking…</span>
                    </button>
                </div>
            @endif
        </form>
    </x-form-modal>

    <x-confirm-modal
        title="Reset your booking link?"
        subtitle="You get a new link with a new random code."
        alpine-show="resetOpen"
        lock-when="resetBusy"
        dialog-id="bkset-reset-confirm"
    >
        <p class="tm-confirm-text">
            Your old link will stop working. Anyone with it will see that the link is no longer active.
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
        title="Remove this time off?"
        subtitle="Patients will be able to book this time again."
        alpine-show="deleteOpen"
        lock-when="deleteBusy"
        dialog-id="bkset-delete-confirm"
    >
        <p class="tm-confirm-text">
            <strong class="tm-confirm-name" x-text="pendingBlockLabel"></strong>
        </p>
        <x-slot name="footer">
            <button type="button" class="tm-btn tm-btn--cancel" x-bind:disabled="deleteBusy" x-on:click="cancelDelete()">Keep it</button>
            <button type="button" class="tm-btn tm-btn--primary" x-bind:disabled="deleteBusy" x-on:click="confirmDelete()">
                <span x-show="! deleteBusy">Remove time off</span>
                <span x-show="deleteBusy" x-cloak>Removing…</span>
            </button>
        </x-slot>
    </x-confirm-modal>
</div>
