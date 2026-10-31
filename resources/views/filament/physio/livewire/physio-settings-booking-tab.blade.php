@php
    $weekdayPreset = __('booking.settings.weekday_preset');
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
            <h2 id="bkset-heading" class="bkset__card-title">{{ __('booking.settings.heading') }}</h2>
            <span class="bkset__master">
                <span class="bkset__label-row">
                    <label id="bkset-enabled-label" class="bkset__master-label" for="bkset-enabled">{{ __('booking.settings.enabled_label') }}</label>
                    @include($info, ['id' => 'bkset-enabled-info', 'label' => __('booking.settings.enabled_label'), 'text' => __('booking.settings.enabled_info')])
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
            <span class="bkset__pagestatus-label">{{ __('booking.settings.page_label') }}</span>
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
            <ol class="bkset__steps" aria-label="{{ __('booking.settings.steps_label') }}">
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
                        <span class="bkset__sr">{{ $step['done'] ? __('booking.settings.step_done') : __('booking.settings.step_todo') }}</span>
                    </li>
                @endforeach
            </ol>
        @endif

        <div class="bkset__link-block">
            <span class="bkset__sr" id="bkset-link-label">{{ __('booking.settings.link_label') }}</span>
            <div class="bkset__link-row">
                <span class="bkset__link" id="bkset-link-text" dir="ltr">
                    <x-heroicon-o-link class="bkset__link-icon" aria-hidden="true" />
                    <span class="bkset__link-url">{{ $linkDisplay }}</span>
                </span>
                <div class="bkset__link-buttons">
                    <button type="button" class="tm-btn tm-btn--primary bkset__btn" x-bind:class="{ 'is-copied': copied }" x-on:click="copyLink(@js($linkUrl))">
                        <x-heroicon-o-clipboard-document class="bkset__btn-icon" aria-hidden="true" x-show="! copied" />
                        <x-heroicon-o-check class="bkset__btn-icon" aria-hidden="true" x-show="copied" x-cloak />
                        <span x-show="! copied">{{ __('booking.settings.copy_link') }}</span>
                        <span x-show="copied" x-cloak>{{ __('booking.settings.copied') }}</span>
                    </button>
                    <a class="tm-btn bkset__btn bkset__btn-quiet" href="{{ $whatsAppUrl }}" target="_blank" rel="noopener noreferrer">
                        <x-heroicon-o-chat-bubble-left-ellipsis class="bkset__btn-icon" aria-hidden="true" />
                        <span>{{ __('booking.settings.share_whatsapp') }}</span>
                    </a>
                    {{-- Reset breaks every shared link and QR code, so it sits behind a menu, away from the everyday actions. --}}
                    <div class="bkset__menu bkset__link-menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                        <button
                            type="button"
                            class="tm-btn bkset__btn bkset__btn-quiet bkset__link-menu-btn"
                            id="bkset-link-menu-btn"
                            aria-label="{{ __('booking.settings.link_menu') }}"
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
                                {{ __('booking.settings.reset_menu') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bkset__link-foot">
                <span class="bkset__qr" role="group" aria-label="{{ __('booking.settings.qr_group') }}">
                    <x-heroicon-o-qr-code class="bkset__foot-icon" aria-hidden="true" />
                    <span class="bkset__qr-label">{{ __('booking.settings.qr_label') }}</span>
                    <button type="button" class="bkset__text-btn" aria-label="{{ __('booking.settings.qr_png') }}" wire:click="downloadQr('png')">PNG</button>
                    <button type="button" class="bkset__text-btn" aria-label="{{ __('booking.settings.qr_svg') }}" wire:click="downloadQr('svg')">SVG</button>
                </span>
                <span class="bkset__month" data-month-stats>
                    <x-heroicon-o-chart-bar class="bkset__foot-icon" aria-hidden="true" />
                    {{-- Spec 5.7.5: "This month: N visits to your link, M bookings and requests from it." --}}
                    <span>{{ __('booking.settings.month_line', [
                        'visits' => trans_choice('booking.settings.month_visits', $monthStats['visits'], ['count' => number_format($monthStats['visits'])]),
                        'bookings' => trans_choice('booking.settings.month_bookings', $monthStats['bookings'], ['count' => number_format($monthStats['bookings'])]),
                    ]) }}</span>
                </span>
            </div>
        </div>
    </section>

    {{-- 2. Where and when --}}
    <section class="tm-settings-sheet bkset__card" id="bkset-where-and-when" aria-labelledby="bkset-where-heading">
        <header class="bkset__card-head">
            <span class="bkset__label-row">
                <h3 id="bkset-where-heading" class="bkset__card-title">{{ __('booking.settings.where_title') }}</h3>
                @include($info, ['id' => 'bkset-where-info', 'label' => __('booking.settings.where_title'), 'text' => __('booking.settings.where_info')])
            </span>
            <span class="bkset__chip" title="{{ __('booking.settings.timezone_title') }}">
                <x-heroicon-o-globe-alt class="bkset__chip-icon" aria-hidden="true" />
                <span><span class="bkset__sr">{{ __('booking.settings.timezone_sr') }} </span>{{ $practiceTimezone }}</span>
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
                                        <span>{{ __('booking.settings.quick_fill') }}</span>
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
                                        <button type="button" role="menuitem" class="bkset__menu-item" x-on:click="open = false" wire:click="copyToAllDays({{ $locId }})">{{ __('booking.settings.copy_all_days') }}</button>
                                        <button type="button" role="menuitem" class="bkset__menu-item" x-on:click="open = false" wire:click="applyWeekdayPreset({{ $locId }})">{{ $weekdayPreset }}</button>
                                    </div>
                                </div>
                            @endif
                            <span class="bkset__loc-toggle">
                                <label class="bkset__inline-switch" for="bkset-offered-{{ $locId }}">
                                    <input id="bkset-offered-{{ $locId }}" type="checkbox" role="switch" class="bkset__switch" wire:model.live="locationRows.{{ $i }}.offered">
                                    <span>{{ __('booking.settings.offered_online') }}</span>
                                </label>
                                @include($info, ['id' => 'bkset-offered-info-'.$locId, 'label' => __('booking.settings.offered_info_label', ['name' => $row['name']]), 'text' => __('booking.settings.offered_info')])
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
                                        @if ($isOpen)<span class="bkset__sr">{{ __('booking.settings.day_open') }}</span>@endif
                                    </div>

                                    <div class="bkset__day-body">
                                        @if ($isOpen)
                                            @foreach ($ranges as $idx => $range)
                                                <div class="bkset__range" wire:key="bkset-range-{{ $locId }}-{{ $wd }}-{{ $idx }}">
                                                    <div class="bkset__range-fields">
                                                        <input type="time" step="900" dir="ltr" class="tm-input bkset__time" aria-label="{{ __('booking.settings.start_time_label', ['day' => $dayNames[$wd]]) }}" wire:model.live.debounce.400ms="hours.{{ $locId }}.{{ $wd }}.{{ $idx }}.start">
                                                        <span class="bkset__to" aria-hidden="true">–</span>
                                                        <input type="time" step="900" dir="ltr" class="tm-input bkset__time" aria-label="{{ __('booking.settings.end_time_label', ['day' => $dayNames[$wd]]) }}" wire:model.live.debounce.400ms="hours.{{ $locId }}.{{ $wd }}.{{ $idx }}.end">
                                                        <button type="button" class="bkset__icon-btn" title="{{ __('booking.settings.remove') }}" aria-label="{{ count($ranges) > 1 ? __('booking.settings.remove_hours_range', ['day' => $dayNames[$wd], 'number' => $idx + 1]) : __('booking.settings.remove_hours', ['day' => $dayNames[$wd]]) }}" wire:click="removeRange({{ $locId }}, {{ $wd }}, {{ $idx }})">
                                                            <x-heroicon-o-x-mark class="bkset__icon-btn-icon" aria-hidden="true" />
                                                        </button>
                                                    </div>
                                                    @if (isset($rangeProblems[$locId][$wd][$idx]))
                                                        <p class="bkset__error bkset__range-error" role="alert">{{ $rangeProblems[$locId][$wd][$idx] }}</p>
                                                    @endif
                                                </div>
                                            @endforeach
                                            <button type="button" class="bkset__add" wire:click="addRange({{ $locId }}, {{ $wd }})" aria-label="{{ __('booking.settings.add_hours_label', ['day' => $dayNames[$wd]]) }}">
                                                <x-heroicon-o-plus class="bkset__add-icon" aria-hidden="true" />
                                                <span>{{ __('booking.settings.add_hours') }}</span>
                                            </button>
                                            @error("hours.{$locId}.{$wd}")<p class="bkset__error" role="alert">{{ $message }}</p>@enderror
                                        @else
                                            <span class="bkset__day-closed">{{ __('booking.settings.day_closed') }}</span>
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
                    :title="__('booking.settings.no_locations_title')"
                    :description="__('booking.settings.no_locations_lead')"
                >
                    <x-slot:actions>
                        <button type="button" class="tm-btn tm-btn--primary" x-on:click="typeof setTab === 'function' && setTab('practice')">{{ __('booking.settings.go_practice') }}</button>
                    </x-slot:actions>
                </x-ui.empty-state>
            @endforelse
        </div>
    </section>

    {{-- 3. Session length --}}
    <section class="tm-settings-sheet bkset__card" aria-labelledby="bkset-length-heading">
        <header class="bkset__card-head">
            <h3 id="bkset-length-heading" class="bkset__card-title">{{ __('booking.settings.length_title') }}</h3>
        </header>
        <div class="bkset__fields">
            @include('filament.physio.livewire.partials.booking-setting-select', [
                'field' => 'new_duration_min',
                'label' => __('booking.settings.new_patients'),
                'choices' => $options['new_duration_min'],
                'manual' => true,
            ])
            @include('filament.physio.livewire.partials.booking-setting-select', [
                'field' => 'returning_duration_min',
                'label' => __('booking.settings.returning_patients'),
                'choices' => $options['returning_duration_min'],
                'manual' => true,
            ])
        </div>
    </section>

    {{-- 4. Time off --}}
    <section class="tm-settings-sheet bkset__card" aria-labelledby="bkset-blocks-heading">
        <header class="bkset__card-head">
            <span class="bkset__label-row">
                <h3 id="bkset-blocks-heading" class="bkset__card-title">{{ __('booking.settings.time_off') }}</h3>
                @include($info, ['id' => 'bkset-blocks-info', 'label' => __('booking.settings.time_off'), 'text' => __('booking.blocks.info')])
            </span>
            <button type="button" class="tm-btn bkset__btn bkset__btn-quiet bkset__btn-small" x-on:click="blockOpen = true">
                <x-heroicon-o-plus class="bkset__btn-icon" aria-hidden="true" />
                <span>{{ __('booking.settings.add_time_off') }}</span>
            </button>
        </header>
        @if ($blocks->isEmpty())
            <p class="bkset__empty">{{ __('booking.settings.no_time_off') }}</p>
        @else
            <ul class="bkset__block-list">
                @foreach ($blocks as $block)
                    @php
                        $sameDay = $block->start_date->equalTo($block->end_date);
                        $startTime = $block->start_time !== null ? substr((string) $block->start_time, 0, 5) : null;
                        $endTime = $block->end_time !== null ? substr((string) $block->end_time, 0, 5) : null;
                        // A timed block across dates is one stretch, so each end carries its own time.
                        $startDay = $blockDate($block->start_date);
                        $endDay = $blockDate($block->end_date);
                        $when = match (true) {
                            $startTime !== null && ! $sameDay => __('booking.blocks.span', ['start' => __('booking.settings.block_when_time', ['date' => $startDay, 'time' => $startTime]), 'end' => __('booking.settings.block_when_time', ['date' => $endDay, 'time' => $endTime])]),
                            $startTime !== null => __('booking.settings.block_when_time', ['date' => $startDay, 'time' => __('booking.blocks.span', ['start' => $startTime, 'end' => $endTime])]),
                            $sameDay => $startDay,
                            default => __('booking.blocks.span', ['start' => $startDay, 'end' => $endDay]),
                        };
                        $where = $block->therapist_location_id === null ? __('booking.settings.all_locations') : ($locationNames[$block->therapist_location_id] ?? $block->therapistLocation?->name ?? __('booking.settings.a_location'));
                    @endphp
                    <li class="bkset__block" wire:key="bkset-block-{{ $block->id }}">
                        <x-heroicon-o-calendar-days class="bkset__block-icon" aria-hidden="true" />
                        <div class="bkset__block-main">
                            <span class="bkset__block-when">{{ $when }}</span>
                            <span class="bkset__hint">{{ $where }}</span>
                            @if ($block->label)
                                <span class="bkset__hint">{{ $block->label }}</span>
                            @endif
                        </div>
                        <button type="button" class="bkset__icon-btn" title="{{ __('booking.settings.remove') }}" aria-label="{{ __('booking.settings.remove_time_off_label', ['when' => $when]) }}" x-on:click="askDelete(@js($block->id), @js($when))">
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
                    <span class="bkset__card-title">{{ __('booking.settings.more_options') }}</span>
                    <span class="bkset__hint">{{ __('booking.settings.more_hint') }}</span>
                </span>
                <x-heroicon-o-chevron-down class="bkset__chevron" x-bind:class="{ 'is-open': more }" aria-hidden="true" />
            </button>
        </div>

        <div id="bkset-more-panel" class="bkset__more-panel" x-show="more" x-transition:enter="bkset-reveal-enter" x-transition:enter-start="bkset-reveal-from" x-cloak>
            <div class="bkset__subsection">
                <h4 class="bkset__sub-title">{{ __('booking.settings.window_title') }}</h4>
                <div class="bkset__fields bkset__fields--3">
                    @include('filament.physio.livewire.partials.booking-setting-select', [
                        'field' => 'min_notice_hours',
                        'label' => __('booking.settings.notice_label'),
                        'choices' => $options['min_notice_hours'],
                        'suffix' => __('booking.settings.notice_suffix'),
                        'hint' => __('booking.settings.notice_hint'),
                    ])
                    @include('filament.physio.livewire.partials.booking-setting-select', [
                        'field' => 'horizon_days',
                        'label' => __('booking.settings.horizon_label'),
                        'choices' => $options['horizon_days'],
                        'suffix' => __('booking.settings.horizon_suffix'),
                        'hint' => __('booking.settings.horizon_hint'),
                    ])
                    @include('filament.physio.livewire.partials.booking-setting-select', [
                        'field' => 'cancel_cutoff_hours',
                        'label' => __('booking.settings.cutoff_label'),
                        'choices' => $options['cancel_cutoff_hours'],
                        'suffix' => __('booking.settings.cutoff_suffix'),
                        'hint' => __('booking.settings.cutoff_hint'),
                    ])
                </div>
            </div>

            <div class="bkset__subsection">
                <h4 class="bkset__sub-title">{{ __('booking.settings.sessions_title') }}</h4>
                <div class="bkset__fields bkset__fields--3">
                    @include('filament.physio.livewire.partials.booking-setting-select', [
                        'field' => 'buffer_min',
                        'label' => __('booking.settings.buffer_label'),
                        'choices' => $options['buffer_min'],
                        'hint' => __('booking.settings.buffer_hint'),
                    ])
                    @include('filament.physio.livewire.partials.booking-setting-number', [
                        'field' => 'max_upcoming_per_phone',
                        'label' => __('booking.settings.upcoming_label'),
                        'min' => 1,
                        'max' => 10,
                        'hint' => __('booking.settings.upcoming_hint'),
                    ])
                    @php($capacityRows = array_filter($locationRows, fn (array $row): bool => $row['offered']))
                    @if (count($capacityRows) > 1)
                        {{-- Several places: one group, one dropdown per place labelled by its name, so labels stay short and line up. --}}
                        <div class="bkset__opt bkset__capacity" role="group" aria-labelledby="bkset-capacity-label">
                            <span class="bkset__label-row">
                                <span class="bkset__label" id="bkset-capacity-label">{{ __('booking.settings.capacity_label') }}</span>
                                @include($info, ['id' => 'bkset-capacity-info', 'label' => __('booking.settings.capacity_label'), 'text' => __('booking.settings.capacity_hint')])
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
                                'label' => __('booking.settings.capacity_label'),
                                'model' => "locationRows.{$i}.capacity",
                                'fieldId' => 'bkset-capacity-'.$row['location_id'],
                                'errorKey' => 'capacity-'.$row['location_id'],
                                'choices' => $options['capacity'][$row['location_id']],
                                'hint' => __('booking.settings.capacity_hint'),
                            ])
                        @endforeach
                    @endif
                </div>
            </div>

            <div class="bkset__subsection">
                <h4 class="bkset__sub-title">{{ __('booking.settings.emails_title') }}</h4>
                <div class="bkset__field bkset__field--switch">
                    <span class="bkset__label-row">
                        <label class="bkset__label" for="bkset-notify_email">{{ __('booking.settings.notify_label') }}</label>
                        @include($info, ['id' => 'bkset-notify-info', 'label' => __('booking.settings.notify_label'), 'text' => __('booking.settings.notify_info')])
                    </span>
                    <input id="bkset-notify_email" type="checkbox" role="switch" class="bkset__switch" wire:model.live="form.notify_email">
                </div>
                @error('notify_email')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror
            </div>
        </div>
    </section>

    {{-- 6. Save bar --}}
    @if ($dirty)
        <div id="bkset-savebar" class="bkset__savebar" role="region" aria-label="{{ __('booking.settings.savebar_label') }}">
            <div class="bkset__savebar-msg">
                @if ($failedParts !== [])
                    <p class="bkset__error" role="alert">{{ __('booking.settings.savebar_failed', ['parts' => implode(__('booking.settings.list_separator'), $failedParts)]) }}</p>
                @else
                    <p class="bkset__savebar-text"><span class="bkset__savebar-dot" aria-hidden="true"></span>{{ __('booking.settings.savebar_unsaved') }}</p>
                @endif
            </div>
            <div class="bkset__savebar-actions">
                <button type="button" class="tm-btn tm-btn--cancel bkset__btn" wire:click="discardChanges" wire:loading.attr="disabled" wire:target="saveChanges,discardChanges">{{ __('booking.settings.discard') }}</button>
                <button type="button" class="tm-btn tm-btn--primary bkset__btn" wire:click="saveChanges" wire:loading.attr="disabled" wire:target="saveChanges,discardChanges">
                    <span wire:loading.remove wire:target="saveChanges">{{ __('booking.settings.save') }}</span>
                    <span wire:loading wire:target="saveChanges">{{ __('booking.settings.saving') }}</span>
                </button>
            </div>
        </div>
    @endif

    {{-- Add time off --}}
    <x-form-modal
        :title="__('booking.settings.block_title')"
        :subtitle="__('booking.settings.block_subtitle')"
        alpine-show="blockOpen"
        alpine-close-method="closeBlock()"
        dialog-id="bkset-block"
        modal-class="bkset__modal"
    >
        <form class="bkset__block-form" wire:submit="submitBlock">
            <div class="bkset__grid">
                <div class="bkset__field">
                    <label class="bkset__label" for="bkset-block-kind">{{ __('booking.settings.block_type') }}</label>
                    <select id="bkset-block-kind" class="tm-input" wire:model.live="blockForm.kind">
                        <option value="full_day">{{ __('booking.settings.kind_full_day') }}</option>
                        <option value="range">{{ __('booking.settings.kind_range') }}</option>
                        <option value="partial">{{ __('booking.blocks.kind_timed') }}</option>
                    </select>
                    @error('kind')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                </div>

                <div class="bkset__field">
                    <label class="bkset__label" for="bkset-block-location">{{ __('booking.settings.block_where') }}</label>
                    <select id="bkset-block-location" class="tm-input" wire:model="blockForm.location_id">
                        <option value="all">{{ __('booking.settings.all_locations') }}</option>
                        @foreach ($locationRows as $row)
                            <option value="{{ $row['location_id'] }}">{{ $row['name'] }}</option>
                        @endforeach
                    </select>
                    @error('block_location_id')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                </div>

                <div class="bkset__field">
                    <label class="bkset__label" for="bkset-block-start">{{ match ($blockForm['kind'] ?? '') { 'range' => __('booking.settings.block_first_day'), 'partial' => __('booking.blocks.start_date'), default => __('booking.settings.block_date') } }}</label>
                    <input id="bkset-block-start" type="date" class="tm-input" min="{{ $today }}" wire:model="blockForm.start_date">
                    @error('start_date')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                </div>

                @if (($blockForm['kind'] ?? '') === 'range')
                    <div class="bkset__field">
                        <label class="bkset__label" for="bkset-block-end">{{ __('booking.settings.block_last_day') }}</label>
                        <input id="bkset-block-end" type="date" class="tm-input" min="{{ $today }}" wire:model="blockForm.end_date">
                        @error('end_date')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                    </div>
                @endif

                @if (($blockForm['kind'] ?? '') === 'partial')
                    <div class="bkset__field">
                        <label class="bkset__label" for="bkset-block-from">{{ __('booking.settings.block_from') }}</label>
                        <input id="bkset-block-from" type="time" dir="ltr" class="tm-input bkset__time" wire:model="blockForm.start_time">
                        @error('start_time')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                    </div>
                    {{-- Empty or the start date: hours on one day. A later date: one stretch across the days. --}}
                    <div class="bkset__field">
                        <label class="bkset__label" for="bkset-block-end-date">{{ __('booking.blocks.end_date') }}</label>
                        <input id="bkset-block-end-date" type="date" class="tm-input" min="{{ $today }}" wire:model="blockForm.end_date" aria-describedby="bkset-block-end-date-hint">
                        <span id="bkset-block-end-date-hint" class="bkset__hint">{{ __('booking.blocks.end_date_hint') }}</span>
                        @error('end_date')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                    </div>
                    <div class="bkset__field">
                        <label class="bkset__label" for="bkset-block-until">{{ __('booking.settings.block_until') }}</label>
                        <input id="bkset-block-until" type="time" dir="ltr" class="tm-input bkset__time" wire:model="blockForm.end_time">
                        @error('end_time')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                    </div>
                @endif

                <div class="bkset__field">
                    <label class="bkset__label" for="bkset-block-label">{{ __('booking.settings.block_note') }}</label>
                    <input id="bkset-block-label" type="text" class="tm-input" maxlength="100" placeholder="{{ __('booking.settings.block_note_placeholder') }}" wire:model="blockForm.label">
                    @error('label')<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
                </div>
            </div>

            @error('block')<p class="bkset__error" role="alert">{{ $message }}</p>@enderror

            @if ($blockPreview !== null)
                <div class="bkset__warning" role="alert">
                    @if ($blockPreview['appointments'] !== [])
                        <p class="bkset__warning-title">{{ __('booking.settings.preview_appointments') }}</p>
                        <p class="bkset__hint">{{ __('booking.settings.preview_appointments_hint') }}</p>
                        <ul class="bkset__warning-list">
                            @foreach ($blockPreview['appointments'] as $appt)
                                <li>{{ __('booking.settings.preview_item', ['patient' => $appt['patient'], 'date' => $blockDate(\Carbon\CarbonImmutable::parse($appt['date']), false), 'time' => $appt['time']]) }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($blockPreview['requests'] !== [])
                        <p class="bkset__warning-title">{{ __('booking.settings.preview_requests') }}</p>
                        <p class="bkset__hint">{{ __('booking.settings.preview_requests_hint') }}</p>
                        <ul class="bkset__warning-list">
                            @foreach ($blockPreview['requests'] as $req)
                                <li>{{ __('booking.settings.preview_item', ['patient' => $req['patient'], 'date' => $blockDate(\Carbon\CarbonImmutable::parse($req['date']), false), 'time' => $req['time']]) }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="bkset__actions">
                        <button type="button" class="tm-btn tm-btn--cancel" wire:click="cancelBlockPreview">{{ __('booking.settings.go_back') }}</button>
                        @if ($blockPreview['requests'] !== [])
                            <button type="button" class="tm-btn tm-btn--danger" wire:click="confirmBlockAndRejectRequests">{{ __('booking.settings.reject_all') }}</button>
                        @endif
                        <button type="button" class="tm-btn tm-btn--primary" wire:click="confirmBlock">
                            {{ $blockPreview['requests'] !== [] ? __('booking.settings.keep_and_add') : __('booking.settings.add_anyway') }}
                        </button>
                    </div>
                </div>
            @else
                <div class="bkset__actions">
                    <button type="button" class="tm-btn tm-btn--cancel" x-on:click="closeBlock()">{{ __('booking.settings.cancel') }}</button>
                    <button type="submit" class="tm-btn tm-btn--primary" wire:loading.attr="disabled" wire:target="submitBlock">
                        <span wire:loading.remove wire:target="submitBlock">{{ __('booking.settings.add_time_off') }}</span>
                        <span wire:loading wire:target="submitBlock">{{ __('booking.settings.checking') }}</span>
                    </button>
                </div>
            @endif
        </form>
    </x-form-modal>

    <x-confirm-modal
        :title="__('booking.settings.reset_title')"
        :subtitle="__('booking.settings.reset_subtitle')"
        alpine-show="resetOpen"
        lock-when="resetBusy"
        dialog-id="bkset-reset-confirm"
    >
        <p class="tm-confirm-text">
            {{ __('booking.settings.reset_text') }}
        </p>
        <x-slot name="footer">
            <button type="button" class="tm-btn tm-btn--cancel" x-bind:disabled="resetBusy" x-on:click="resetOpen = false">{{ __('booking.settings.keep_link') }}</button>
            <button type="button" class="tm-btn tm-btn--danger" x-bind:disabled="resetBusy" x-on:click="confirmReset()">
                <span x-show="! resetBusy">{{ __('booking.settings.reset_link') }}</span>
                <span x-show="resetBusy" x-cloak>{{ __('booking.settings.resetting') }}</span>
            </button>
        </x-slot>
    </x-confirm-modal>

    <x-confirm-modal
        :title="__('booking.settings.delete_title')"
        :subtitle="__('booking.settings.delete_subtitle')"
        alpine-show="deleteOpen"
        lock-when="deleteBusy"
        dialog-id="bkset-delete-confirm"
    >
        <p class="tm-confirm-text">
            <strong class="tm-confirm-name" x-text="pendingBlockLabel"></strong>
        </p>
        <x-slot name="footer">
            <button type="button" class="tm-btn tm-btn--cancel" x-bind:disabled="deleteBusy" x-on:click="cancelDelete()">{{ __('booking.settings.keep_it') }}</button>
            <button type="button" class="tm-btn tm-btn--danger" x-bind:disabled="deleteBusy" x-on:click="confirmDelete()">
                <span x-show="! deleteBusy">{{ __('booking.settings.remove_time_off') }}</span>
                <span x-show="deleteBusy" x-cloak>{{ __('booking.settings.removing') }}</span>
            </button>
        </x-slot>
    </x-confirm-modal>
</div>
