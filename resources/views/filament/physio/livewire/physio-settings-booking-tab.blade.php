@php
    $weekdayPreset = 'Weekdays 9 to 5';
    $info = 'filament.physio.livewire.partials.booking-info';
@endphp

<div
    class="bkset"
    data-bkset-dirty="{{ $dirty ? '1' : '0' }}"
    x-data="{
        livewireId: @js($this->getId()),
        unsavedKey: 'settings.booking',
        // Leaving with unsaved changes (sidebar link, back button) asks Keep editing / Discard / Save, the same
        // dialog as the patient file. The server's own dirty flag (data-bkset-dirty) is the source of truth.
        init() {
            const store = window.Alpine?.store('unsavedChanges');
            if (! store) { return; }
            store.register(this.unsavedKey, {
                save: async () => {
                    await this.wire()?.call('saveChanges');
                    await new Promise((resolve) => setTimeout(resolve, 0));
                    if (this.isDirty()) {
                        store.keepEditing();
                        document.getElementById('bkset-savebar')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                },
                // Discard here only ever runs while leaving the page, and leaving already drops the unsaved state.
                // Calling the server too would race the navigation and morph a component that is gone.
                discard: () => {},
            });
            this.syncDirty();
            new MutationObserver(() => this.syncDirty()).observe(this.$root, { attributes: true, attributeFilter: ['data-bkset-dirty'] });
        },
        isDirty() {
            return this.$root.dataset.bksetDirty === '1';
        },
        syncDirty() {
            const store = window.Alpine?.store('unsavedChanges');
            if (! store) { return; }
            if (this.isDirty()) {
                store.markDirty(this.unsavedKey);
            } else if (store.entries[this.unsavedKey]?.dirty) {
                store.continueAfterSave(this.unsavedKey);
            }
        },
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
    {{-- 1. Status --}}
    @php
        $switchLocked = ! $status['canEnable'] && ! ($form['enabled'] ?? false);
    @endphp
    <section class="tm-settings-sheet bkset__card bkset__status" aria-labelledby="bkset-heading">
        <header class="bkset__card-head">
            <h2 id="bkset-heading" class="bkset__card-title">Online booking</h2>
            <span class="bkset__master">
                <span class="bkset__label-row">
                    <label id="bkset-enabled-label" class="bkset__master-label" for="bkset-enabled">Accept online bookings</label>
                    @include($info, ['id' => 'bkset-enabled-info', 'label' => 'Accept online bookings', 'text' => 'Patients book from your link. Returning patients confirm with their phone and file number and are booked right away. New patients send a request, and you contact them to confirm. While this is off, your page says you are not taking online bookings.'])
                </span>
                <input
                    id="bkset-enabled"
                    type="checkbox"
                    role="switch"
                    class="bkset__switch bkset__switch--lg"
                    wire:model.live="form.enabled"
                    aria-describedby="bkset-enabled-info @if ($switchLocked) bkset-enabled-reason @endif"
                    @disabled($switchLocked)
                >
            </span>
        </header>

        <p class="bkset__pagestatus bkset__pagestatus--{{ $pageStatus['tone'] }}" data-page-status="{{ $pageStatus['state'] }}" role="status">
            <span class="bkset__pagestatus-dot" aria-hidden="true"></span>
            <span class="bkset__pagestatus-label">Your booking page</span>
            <span class="bkset__pagestatus-text">{{ $pageStatus['text'] }}</span>
            @if ($pageStatus['linkUrl'])
                <a class="bkset__pagestatus-link" href="{{ $pageStatus['linkUrl'] }}" @if ($pageStatus['state'] === 'live') target="_blank" rel="noopener noreferrer" @endif>
                    <span>{{ $pageStatus['linkLabel'] }}</span>
                    @if ($pageStatus['state'] === 'live')
                        <x-heroicon-o-arrow-top-right-on-square class="bkset__pagestatus-icon" aria-hidden="true" />
                    @endif
                </a>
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
            <span class="bkset__sr" id="bkset-link-label">Your booking link</span>
            <div class="bkset__link-row">
                <span class="bkset__link" id="bkset-link-text" dir="ltr">
                    <x-heroicon-o-link class="bkset__link-icon" aria-hidden="true" />
                    <span class="bkset__link-url">{{ $linkDisplay }}</span>
                </span>
                <div class="bkset__link-buttons">
                    <button type="button" class="tm-btn tm-btn--primary bkset__btn" x-bind:class="{ 'is-copied': copied }" x-on:click="copyLink(@js($linkUrl))">
                        <x-heroicon-o-clipboard-document class="bkset__btn-icon" aria-hidden="true" x-show="! copied" />
                        <x-heroicon-o-check class="bkset__btn-icon" aria-hidden="true" x-show="copied" x-cloak />
                        <span x-show="! copied">Copy link</span>
                        <span x-show="copied" x-cloak>Copied</span>
                    </button>
                    <a class="tm-btn bkset__btn bkset__btn-quiet" href="{{ $whatsAppUrl }}" target="_blank" rel="noopener noreferrer">
                        <x-heroicon-o-chat-bubble-left-ellipsis class="bkset__btn-icon" aria-hidden="true" />
                        <span>Share on WhatsApp</span>
                    </a>
                    {{-- Reset breaks every shared link and QR code, so it sits behind a menu, away from the everyday actions. --}}
                    <div class="bkset__menu bkset__link-menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                        <button
                            type="button"
                            class="tm-btn bkset__btn bkset__btn-quiet bkset__link-menu-btn"
                            id="bkset-link-menu-btn"
                            aria-label="More link actions"
                            aria-haspopup="menu"
                            aria-controls="bkset-link-menu"
                            aria-expanded="false"
                            x-bind:aria-expanded="open.toString()"
                            x-on:click="open = ! open"
                        >
                            <x-heroicon-o-ellipsis-horizontal class="bkset__btn-icon" aria-hidden="true" />
                        </button>
                        <div
                            id="bkset-link-menu"
                            class="bkset__menu-list"
                            role="menu"
                            aria-labelledby="bkset-link-menu-btn"
                            x-show="open"
                            x-transition:enter="bkset-pop-enter"
                            x-transition:enter-start="bkset-pop-from"
                            x-transition:leave="bkset-pop-leave"
                            x-transition:leave-end="bkset-pop-from"
                            x-cloak
                        >
                            <button type="button" role="menuitem" class="bkset__menu-item bkset__menu-item--danger" x-on:click="open = false; resetOpen = true">
                                <x-heroicon-o-arrow-path class="bkset__btn-icon" aria-hidden="true" />
                                Reset link…
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bkset__link-foot">
                <span class="bkset__qr" role="group" aria-label="Download QR code">
                    <x-heroicon-o-qr-code class="bkset__foot-icon" aria-hidden="true" />
                    <span class="bkset__qr-label">QR code</span>
                    <button type="button" class="bkset__text-btn" aria-label="Download QR code as PNG" wire:click="downloadQr('png')">PNG</button>
                    <span class="bkset__dot" aria-hidden="true">·</span>
                    <button type="button" class="bkset__text-btn" aria-label="Download QR code as SVG" wire:click="downloadQr('svg')">SVG</button>
                </span>
                <span class="bkset__month" data-month-stats>
                    <x-heroicon-o-chart-bar class="bkset__foot-icon" aria-hidden="true" />
                    <span><strong class="bkset__month-num">{{ number_format($monthStats['visits']) }}</strong> {{ \Illuminate\Support\Str::plural('visit', $monthStats['visits']) }}<span class="bkset__dot" aria-hidden="true"> · </span><span class="bkset__sr">, </span><strong class="bkset__month-num">{{ number_format($monthStats['bookings']) }}</strong> {{ $monthStats['bookings'] === 1 ? 'booking or request' : 'bookings and requests' }} this month</span>
                </span>
            </div>
        </div>
    </section>

    {{-- 2. Where and when --}}
    <section class="tm-settings-sheet bkset__card" id="bkset-where-and-when" aria-labelledby="bkset-where-heading">
        <header class="bkset__card-head">
            <span class="bkset__label-row">
                <h3 id="bkset-where-heading" class="bkset__card-title">Where and when</h3>
                @include($info, ['id' => 'bkset-where-info', 'label' => 'Where and when', 'text' => 'Choose where patients can book and the hours they can pick from. Each place you offer needs its own weekly hours.'])
            </span>
            <span class="bkset__chip" title="Your practice time zone">
                <x-heroicon-o-globe-alt class="bkset__chip-icon" aria-hidden="true" />
                <span><span class="bkset__sr">Times are in your practice time zone: </span>{{ $practiceTimezone }}</span>
            </span>
        </header>

        @error('locations')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror
        @error('location')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror

        <div class="bkset__locs">
            @forelse ($locationRows as $i => $row)
                @php $locId = $row['location_id']; @endphp
                <section class="bkset__loc @if ($row['offered']) is-offered @endif" wire:key="bkset-loc-{{ $locId }}" aria-labelledby="bkset-loc-name-{{ $locId }}">
                    <header class="bkset__loc-head">
                        <div class="bkset__loc-main">
                            <h4 id="bkset-loc-name-{{ $locId }}" class="bkset__loc-name">{{ $row['name'] }}</h4>
                            @if ($row['address'] !== '')
                                <span class="bkset__hint">{{ $row['address'] }}</span>
                            @endif
                        </div>
                        <div class="bkset__loc-actions">
                            @if ($row['offered'])
                                <div class="bkset__menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                                    <button
                                        type="button"
                                        class="tm-btn bkset__btn bkset__btn-quiet bkset__btn-small bkset__menu-btn"
                                        id="bkset-quickfill-{{ $locId }}"
                                        aria-haspopup="menu"
                                        aria-controls="bkset-quickfill-menu-{{ $locId }}"
                                        aria-expanded="false"
                                        x-bind:aria-expanded="open.toString()"
                                        x-on:click="open = ! open"
                                    >
                                        <x-heroicon-o-bolt class="bkset__btn-icon" aria-hidden="true" />
                                        <span>Quick fill</span>
                                        <x-heroicon-o-chevron-down class="bkset__menu-chevron" x-bind:class="{ 'is-open': open }" aria-hidden="true" />
                                    </button>
                                    <div
                                        id="bkset-quickfill-menu-{{ $locId }}"
                                        class="bkset__menu-list"
                                        role="menu"
                                        aria-labelledby="bkset-quickfill-{{ $locId }}"
                                        x-show="open"
                                        x-transition:enter="bkset-pop-enter"
                                        x-transition:enter-start="bkset-pop-from"
                                        x-transition:leave="bkset-pop-leave"
                                        x-transition:leave-end="bkset-pop-from"
                                        x-cloak
                                    >
                                        <button type="button" role="menuitem" class="bkset__menu-item" x-on:click="open = false" wire:click="copyToAllDays({{ $locId }})">Copy to all days</button>
                                        <button type="button" role="menuitem" class="bkset__menu-item" x-on:click="open = false" wire:click="applyWeekdayPreset({{ $locId }})">{{ $weekdayPreset }}</button>
                                    </div>
                                </div>
                            @endif
                            <span class="bkset__loc-toggle">
                                <label class="bkset__inline-switch" for="bkset-offered-{{ $locId }}">
                                    <input id="bkset-offered-{{ $locId }}" type="checkbox" role="switch" class="bkset__switch" wire:model.live="locationRows.{{ $i }}.offered">
                                    <span>Offered online</span>
                                </label>
                                @include($info, ['id' => 'bkset-offered-info-'.$locId, 'label' => 'Offered online at '.$row['name'], 'text' => 'Turn this on to let patients book here. Then set the hours they can pick from.'])
                            </span>
                        </div>
                    </header>

                    @if ($row['offered'])
                        <div class="bkset__week">
                            @foreach ($weekdayOrder as $wd)
                                @php
                                    $ranges = array_values($hours[$locId][$wd] ?? []);
                                    $isOpen = $ranges !== [];
                                    $dayId = "bkset-day-{$locId}-{$wd}";
                                @endphp
                                <div class="bkset__day @if ($isOpen) is-open @endif" wire:key="bkset-day-{{ $locId }}-{{ $wd }}">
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
                                        @if ($isOpen)<span class="bkset__sr">Open</span>@endif
                                    </div>

                                    <div class="bkset__day-body">
                                        @if ($isOpen)
                                            @foreach ($ranges as $idx => $range)
                                                <div class="bkset__range" wire:key="bkset-range-{{ $locId }}-{{ $wd }}-{{ $idx }}">
                                                    <div class="bkset__range-fields">
                                                        <input type="time" step="900" dir="ltr" class="tm-input bkset__time" aria-label="{{ $dayNames[$wd] }} start time" wire:model.live.debounce.400ms="hours.{{ $locId }}.{{ $wd }}.{{ $idx }}.start">
                                                        <span class="bkset__to" aria-hidden="true">–</span>
                                                        <input type="time" step="900" dir="ltr" class="tm-input bkset__time" aria-label="{{ $dayNames[$wd] }} end time" wire:model.live.debounce.400ms="hours.{{ $locId }}.{{ $wd }}.{{ $idx }}.end">
                                                        <button type="button" class="bkset__icon-btn" title="Remove" aria-label="Remove {{ $dayNames[$wd] }} hours{{ count($ranges) > 1 ? ', range '.($idx + 1) : '' }}" wire:click="removeRange({{ $locId }}, {{ $wd }}, {{ $idx }})">
                                                            <x-heroicon-o-x-mark class="bkset__icon-btn-icon" aria-hidden="true" />
                                                        </button>
                                                    </div>
                                                    @if (isset($rangeProblems[$locId][$wd][$idx]))
                                                        <p class="bkset__error bkset__range-error" role="alert">{{ $rangeProblems[$locId][$wd][$idx] }}</p>
                                                    @endif
                                                </div>
                                            @endforeach
                                            <button type="button" class="bkset__add" wire:click="addRange({{ $locId }}, {{ $wd }})" aria-label="Add hours on {{ $dayNames[$wd] }}">
                                                <x-heroicon-o-plus class="bkset__add-icon" aria-hidden="true" />
                                                <span>Add hours</span>
                                            </button>
                                            @error("hours.{$locId}.{$wd}")<p class="bkset__error" role="alert">{{ $message }}</p>@enderror
                                        @else
                                            <span class="bkset__day-closed">Closed</span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        @error("hours.{$locId}")<p class="bkset__error" role="alert">{{ $message }}</p>@enderror
                    @endif
                </section>
            @empty
                <x-ui.empty-state
                    icon="map-pin"
                    size="compact"
                    title="No locations yet"
                    description="Add a location under the Practice tab, then come back to offer it online."
                >
                    <x-slot:actions>
                        <button type="button" class="tm-btn tm-btn--primary" x-on:click="typeof setTab === 'function' && setTab('practice')">Go to Practice</button>
                    </x-slot:actions>
                </x-ui.empty-state>
            @endforelse
        </div>
    </section>

    {{-- 3. Session length --}}
    <section class="tm-settings-sheet bkset__card" aria-labelledby="bkset-length-heading">
        <header class="bkset__card-head">
            <h3 id="bkset-length-heading" class="bkset__card-title">Session length</h3>
        </header>
        <div class="bkset__fields">
            @include('filament.physio.livewire.partials.booking-setting-select', [
                'field' => 'new_duration_min',
                'label' => 'New patients',
                'choices' => $options['new_duration_min'],
                'manual' => true,
            ])
            @include('filament.physio.livewire.partials.booking-setting-select', [
                'field' => 'returning_duration_min',
                'label' => 'Returning patients',
                'choices' => $options['returning_duration_min'],
                'manual' => true,
            ])
        </div>
    </section>

    {{-- 4. Time off --}}
    <section class="tm-settings-sheet bkset__card" aria-labelledby="bkset-blocks-heading">
        <header class="bkset__card-head">
            <span class="bkset__label-row">
                <h3 id="bkset-blocks-heading" class="bkset__card-title">Time off</h3>
                @include($info, ['id' => 'bkset-blocks-info', 'label' => 'Time off', 'text' => 'Block a day, a holiday or part of a day so patients cannot book online. Appointments you already have are never changed.'])
            </span>
            <button type="button" class="tm-btn bkset__btn bkset__btn-quiet bkset__btn-small" x-on:click="blockOpen = true">
                <x-heroicon-o-plus class="bkset__btn-icon" aria-hidden="true" />
                <span>Add time off</span>
            </button>
        </header>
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
                        <x-heroicon-o-calendar-days class="bkset__block-icon" aria-hidden="true" />
                        <div class="bkset__block-main">
                            <span class="bkset__block-when">{{ $when }}</span>
                            <span class="bkset__hint">{{ $where }}@if ($block->label) · {{ $block->label }}@endif</span>
                        </div>
                        <button type="button" class="bkset__icon-btn" title="Remove" aria-label="Remove time off {{ $when }}" x-on:click="askDelete(@js($block->id), @js($when))">
                            <x-heroicon-o-trash class="bkset__icon-btn-icon" aria-hidden="true" />
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif
        @error('block')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror
    </section>

    {{-- 5. More options --}}
    <section class="tm-settings-sheet bkset__card bkset__more" aria-labelledby="bkset-more-toggle">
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
                <span class="bkset__more-text">
                    <span class="bkset__card-title">More options</span>
                    <span class="bkset__hint">Booking window, cancellations and emails</span>
                </span>
                <x-heroicon-o-chevron-down class="bkset__chevron" x-bind:class="{ 'is-open': more }" aria-hidden="true" />
            </button>
        </div>

        <div id="bkset-more-panel" class="bkset__more-panel" x-show="more" x-transition:enter="bkset-reveal-enter" x-transition:enter-start="bkset-reveal-from" x-cloak>
            <div class="bkset__subsection">
                <h4 class="bkset__sub-title">Booking window</h4>
                <div class="bkset__fields bkset__fields--3">
                    @include('filament.physio.livewire.partials.booking-setting-select', [
                        'field' => 'min_notice_hours',
                        'label' => 'Booking closes',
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
                        'field' => 'cancel_cutoff_hours',
                        'label' => 'Patients can cancel up to',
                        'choices' => $options['cancel_cutoff_hours'],
                        'suffix' => 'before',
                        'hint' => 'After that, patients need to contact you to cancel.',
                    ])
                </div>
            </div>

            <div class="bkset__subsection">
                <h4 class="bkset__sub-title">Sessions</h4>
                <div class="bkset__fields bkset__fields--3">
                    @include('filament.physio.livewire.partials.booking-setting-select', [
                        'field' => 'buffer_min',
                        'label' => 'Break between sessions',
                        'choices' => $options['buffer_min'],
                        'hint' => 'Time kept free after each session.',
                    ])
                    @include('filament.physio.livewire.partials.booking-setting-number', [
                        'field' => 'max_upcoming_per_phone',
                        'label' => 'Upcoming bookings per patient',
                        'min' => 1,
                        'max' => 10,
                        'hint' => 'How many future appointments a returning patient can book online at the same time.',
                    ])
                    @php($capacityRows = array_filter($locationRows, fn (array $row): bool => $row['offered']))
                    @if (count($capacityRows) > 1)
                        {{-- Several places: one group, one dropdown per place labelled by its name, so labels stay short and line up. --}}
                        <div class="bkset__opt bkset__capacity" role="group" aria-labelledby="bkset-capacity-label">
                            <span class="bkset__label-row">
                                <span class="bkset__label" id="bkset-capacity-label">Patients at the same time</span>
                                @include($info, ['id' => 'bkset-capacity-info', 'label' => 'Patients at the same time', 'text' => 'How many patients you see in the same time slot.'])
                            </span>
                            <div class="bkset__capacity-grid">
                                @foreach ($capacityRows as $i => $row)
                                    @include('filament.physio.livewire.partials.booking-setting-select', [
                                        'field' => 'capacity',
                                        'label' => $row['name'],
                                        'model' => "locationRows.{$i}.capacity",
                                        'fieldId' => 'bkset-capacity-'.$row['location_id'],
                                        'errorKey' => 'capacity-'.$row['location_id'],
                                        'choices' => $options['capacity'][$row['location_id']],
                                    ])
                                @endforeach
                            </div>
                        </div>
                    @else
                        @foreach ($capacityRows as $i => $row)
                            @include('filament.physio.livewire.partials.booking-setting-select', [
                                'field' => 'capacity',
                                'label' => 'Patients at the same time',
                                'model' => "locationRows.{$i}.capacity",
                                'fieldId' => 'bkset-capacity-'.$row['location_id'],
                                'errorKey' => 'capacity-'.$row['location_id'],
                                'choices' => $options['capacity'][$row['location_id']],
                                'hint' => 'How many patients you see in the same time slot.',
                            ])
                        @endforeach
                    @endif
                </div>
            </div>

            <div class="bkset__subsection">
                <h4 class="bkset__sub-title">Emails</h4>
                <div class="bkset__field bkset__field--switch">
                    <span class="bkset__label-row">
                        <label class="bkset__label" for="bkset-notify_email">Email me about online bookings</label>
                        @include($info, ['id' => 'bkset-notify-info', 'label' => 'Email me about online bookings', 'text' => 'You always see them in the app. This also sends you an email.'])
                    </span>
                    <input id="bkset-notify_email" type="checkbox" role="switch" class="bkset__switch" wire:model.live="form.notify_email">
                </div>
                @error('notify_email')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror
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
                    <p class="bkset__savebar-text"><span class="bkset__savebar-dot" aria-hidden="true"></span>You have unsaved changes.</p>
                @endif
            </div>
            <div class="bkset__savebar-actions">
                <button type="button" class="tm-btn tm-btn--cancel bkset__btn" wire:click="discardChanges" wire:loading.attr="disabled" wire:target="saveChanges,discardChanges">Discard</button>
                <button type="button" class="tm-btn tm-btn--primary bkset__btn" wire:click="saveChanges" wire:loading.attr="disabled" wire:target="saveChanges,discardChanges">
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
            <button type="button" class="tm-btn tm-btn--danger" x-bind:disabled="resetBusy" x-on:click="confirmReset()">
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
            <button type="button" class="tm-btn tm-btn--danger" x-bind:disabled="deleteBusy" x-on:click="confirmDelete()">
                <span x-show="! deleteBusy">Remove time off</span>
                <span x-show="deleteBusy" x-cloak>Removing…</span>
            </button>
        </x-slot>
    </x-confirm-modal>
</div>
