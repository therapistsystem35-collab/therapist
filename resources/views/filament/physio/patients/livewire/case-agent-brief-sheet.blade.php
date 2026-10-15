@php
    $isPending = $status === 'pending';
    $isReady = $status === 'ready';
    $isFailed = $status === 'failed';
    $isDiff = $sheetTab === 'diff';
    $isHistory = $sheetTab === 'history';
    $hasCards = $sectionsEn !== [] || $sectionsAr !== [];
    $showReadyChrome = $hasCards || $isReady;
@endphp

<div
    class="pcd-agent-brief"
    data-case-agent-brief
    wire:key="case-agent-brief-{{ $caseId }}"
    wire:ignore.self
    x-data="{
        sheetOpen: false,
        sheetClosing: false,
        closeMs: 320,
        pane: @js($sheetTab),
        locale: @js($briefLocale === 'ar' ? 'ar' : 'en'),
        startSubmitting: false,
        settingsOpen: false,
        historyViewOpen: @entangle('historyViewOpen'),
        historyDeleteOpen: @entangle('historyDeleteOpen'),
        historyDeleting: false,
        briefLoaded: false,
        loadingBrief: false,
        openFromEvent() {
            if (this.sheetOpen || this.sheetClosing) {
                return;
            }

            this.sheetOpen = true;

            if (this.briefLoaded || this.loadingBrief) {
                return;
            }

            this.loadingBrief = true;
            this.$wire.loadForOpen()
                .then(() => {
                    this.briefLoaded = true;
                })
                .finally(() => {
                    this.loadingBrief = false;
                });
        },
        async closeSheet() {
            if (! this.sheetOpen || this.sheetClosing || this.historyViewOpen || this.historyDeleteOpen) {
                return;
            }

            const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            this.sheetClosing = true;

            if (! reduced) {
                await new Promise((resolve) => window.setTimeout(resolve, this.closeMs));
            }

            this.sheetOpen = false;
            this.sheetClosing = false;
        },
        async startBrief() {
            if (this.startSubmitting) {
                return;
            }

            this.locale = 'en';
            this.pane = 'brief';
            this.startSubmitting = true;

            try {
                await this.$wire.start();
            } finally {
                this.startSubmitting = false;
            }
        },
        closeHistoryView() {
            if (this.historyDeleting || this.historyDeleteOpen) {
                return;
            }

            this.historyViewOpen = false;
        },
        closeHistoryDelete() {
            if (this.historyDeleting) {
                return;
            }

            this.historyDeleteOpen = false;
        },
        async discardHistory() {
            if (this.historyDeleting) {
                return;
            }

            this.historyDeleting = true;

            try {
                await this.$wire.discardHistoryBrief();
            } finally {
                this.historyDeleting = false;
            }
        },
    }"
    x-on:open-case-agent-brief.window="openFromEvent()"
>
    <div
        class="pcd-agent-brief__backdrop"
        wire:ignore.self
        role="dialog"
        aria-modal="true"
        aria-labelledby="pcd-agent-brief-title"
        x-bind:class="{ 'is-open': sheetOpen && !sheetClosing, 'is-closing': sheetClosing }"
        x-bind:aria-hidden="(sheetOpen || sheetClosing) ? 'false' : 'true'"
        x-trap.noscroll="sheetOpen && !sheetClosing && !historyViewOpen && !historyDeleteOpen"
        x-on:keydown.escape.window="
            if (settingsOpen) { settingsOpen = false; return; }
            sheetOpen && !sheetClosing && !historyViewOpen && !historyDeleteOpen && closeSheet()
        "
        x-on:click.self="closeSheet()"
    >
        <aside
            class="pcd-agent-brief__panel"
            wire:ignore.self
            x-on:click.stop
        >
            <header class="pcd-agent-brief__header">
                <div class="pcd-agent-brief__header-main">
                    <p class="pcd-agent-brief__eyebrow">Case brief</p>
                    <h2 id="pcd-agent-brief-title" class="pcd-agent-brief__title">Therapist proposal</h2>
                </div>
                <div class="pcd-agent-brief__header-actions">
                    <div
                        class="pcd-agent-brief__settings"
                        x-on:click.outside="settingsOpen = false"
                    >
                        <button
                            type="button"
                            class="pcd-agent-brief__icon-btn"
                            x-on:click="settingsOpen = !settingsOpen"
                            x-bind:aria-expanded="settingsOpen ? 'true' : 'false'"
                            aria-haspopup="menu"
                            aria-controls="pcd-agent-brief-settings-menu"
                            aria-label="Brief options"
                        >
                            <x-physio.icon name="settings" class="size-5" />
                        </button>
                        <div
                            id="pcd-agent-brief-settings-menu"
                            class="pcd-agent-brief__settings-menu"
                            role="menu"
                            aria-label="Brief options"
                            x-show="settingsOpen"
                            x-cloak
                        >
                            <button
                                type="button"
                                role="menuitem"
                                class="pcd-agent-brief__settings-item"
                                wire:click="showDiff"
                                wire:loading.attr="disabled"
                                wire:target="showDiff"
                                x-on:click="settingsOpen = false; pane = 'diff'"
                                x-bind:aria-current="pane === 'diff' ? 'page' : 'false'"
                            >Diff</button>
                            <button
                                type="button"
                                role="menuitem"
                                class="pcd-agent-brief__settings-item"
                                wire:click="showHistory"
                                x-on:click="settingsOpen = false; pane = 'history'"
                                x-bind:aria-current="pane === 'history' ? 'page' : 'false'"
                            >History</button>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="pcd-agent-brief__icon-btn"
                        x-on:click="closeSheet()"
                        aria-label="Close case brief"
                    >
                        <x-physio.icon name="x-mark" class="size-5" />
                    </button>
                </div>
            </header>

            <div class="pcd-agent-brief__body tl-loading-section-anchor">
                @if ($isPending)
                    <div wire:poll.1s="refreshStatus" class="pcd-agent-brief__poll" aria-hidden="true"></div>
                @endif
                <div class="pcd-agent-brief__toolbar" wire:key="brief-toolbar">
                    <div class="pcd-agent-brief__tabs" role="tablist" aria-label="Brief view">
                        @if ($atLimit)
                            <button
                                type="button"
                                role="tab"
                                class="pcd-agent-brief__tab"
                                x-on:click="pane = 'history'"
                                x-bind:aria-selected="pane === 'history' ? 'true' : 'false'"
                            >History</button>
                        @endif
                        @if ($hasEnglish)
                            <button
                                type="button"
                                role="tab"
                                class="pcd-agent-brief__tab"
                                x-on:click="locale = 'en'; pane = 'brief'"
                                x-bind:aria-selected="pane === 'brief' && locale === 'en' ? 'true' : 'false'"
                            >English</button>
                        @endif
                        @if ($hasArabic)
                            <button
                                type="button"
                                role="tab"
                                class="pcd-agent-brief__tab"
                                x-on:click="locale = 'ar'; pane = 'brief'"
                                x-bind:aria-selected="pane === 'brief' && locale === 'ar' ? 'true' : 'false'"
                                lang="ar"
                            >العربية</button>
                        @endif
                    </div>
                    @if ($canGenerate)
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--primary"
                            x-on:click="startBrief()"
                            x-bind:disabled="startSubmitting"
                        >
                            <x-loading.busy-button
                                alpine-busy="startSubmitting"
                                :idle-label="$generateIdleLabel"
                                :busy-label="$generateBusyLabel"
                            />
                        </button>
                    @endif
                </div>
                @if ($isPending && ! $isHistory)
                    <ol class="pcd-agent-brief__steps" aria-live="polite" wire:key="brief-steps-{{ $stepIndex }}">
                        @foreach ($pendingSteps as $index => $step)
                            <li
                                wire:key="brief-step-{{ $index }}-{{ $stepIndex }}"
                                @class(['pcd-agent-brief__step', 'is-current' => $stepIndex === $index, 'is-done' => $stepIndex > $index])
                                @if ($stepIndex === $index) aria-current="step" @endif
                            >
                                <span class="pcd-agent-brief__step-mark" aria-hidden="true">
                                    @if ($stepIndex > $index)
                                        <x-physio.icon name="check" class="size-3.5" />
                                    @elseif ($stepIndex === $index)
                                        <span class="tl-loading-spinner pcd-agent-brief__step-spinner"></span>
                                    @endif
                                </span>
                                <span>{{ $step }}</span>
                            </li>
                        @endforeach
                    </ol>
                @elseif ($showReadyChrome)
                    <div
                        class="pcd-agent-brief__pane"
                        wire:ignore.self
                        wire:key="brief-pane"
                        @if ($isDiff || $isHistory) hidden @endif
                        x-bind:hidden="pane !== 'brief'"
                    >
                        <p class="pcd-agent-brief__lead">{{ $isFailed
                            ? 'Last generate failed. Showing the latest saved brief.'
                            : 'Clinic card — check it, then you decide.' }}</p>
                        <div wire:ignore>
                        @if ($sectionsEn !== [])
                            <div
                                class="pcd-agent-brief__sections"
                                dir="ltr"
                                lang="en"
                                x-show="locale === 'en'"
                                @if ($briefLocale !== 'en') x-cloak @endif
                            >
                                @foreach ($sectionsEn as $section)
                                    <article class="pcd-agent-brief__card">
                                        <h3 class="pcd-agent-brief__card-title">{{ $section['heading'] }}</h3>
                                        <ul class="pcd-agent-brief__list">
                                            @foreach ($section['lines'] as $line)
                                                <li class="pcd-agent-brief__list-item">{{ $line }}</li>
                                            @endforeach
                                        </ul>
                                    </article>
                                @endforeach
                            </div>
                        @endif
                        @if ($sectionsAr !== [])
                            <div
                                class="pcd-agent-brief__sections"
                                dir="rtl"
                                lang="ar"
                                x-show="locale === 'ar'"
                                @if ($briefLocale !== 'ar') x-cloak @endif
                            >
                                @foreach ($sectionsAr as $section)
                                    <article class="pcd-agent-brief__card">
                                        <h3 class="pcd-agent-brief__card-title">{{ $section['heading'] }}</h3>
                                        <ul class="pcd-agent-brief__list">
                                            @foreach ($section['lines'] as $line)
                                                <li class="pcd-agent-brief__list-item">{{ $line }}</li>
                                            @endforeach
                                        </ul>
                                    </article>
                                @endforeach
                            </div>
                        @endif
                        </div>
                    </div>
                    <div
                        class="pcd-agent-brief__pane"
                        wire:ignore.self
                        wire:key="diff-pane"
                        @if (! $isDiff) hidden @endif
                        x-bind:hidden="pane !== 'diff'"
                    >
                        <x-loading.section-overlay
                            wire:loading
                            wire:target="showDiff"
                            variant="pulse"
                            message="Comparing the case…"
                        />
                        <p class="pcd-agent-brief__lead">Only chart fields that were added or changed after this brief.</p>
                        @if (! $hasSnapshot)
                            <x-ui.empty-state
                                title="No snapshot yet"
                                description="Regenerate to capture what was sent."
                                icon="document-text"
                                size="compact"
                            />
                        @elseif ($diffGroups === [])
                            <x-ui.empty-state
                                title="Nothing new since this brief"
                                description="The live chart matches what was sent to the model."
                                icon="document-text"
                                size="compact"
                            />
                        @else
                            <div class="pcd-agent-brief__diff-table" role="table" aria-label="Chart changes since this brief">
                                <div class="pcd-agent-brief__diff-table-head" role="row">
                                    <span>Change</span>
                                    <span>Field</span>
                                    <span>Value</span>
                                </div>
                                @foreach ($diffGroups as $group => $rows)
                                    @foreach ($rows as $row)
                                        <div
                                            @class(['pcd-agent-brief__diff-table-row', 'pcd-agent-brief__diff-table-row--'.$row['kind']])
                                            role="row"
                                        >
                                            <span class="pcd-agent-brief__diff-kind">{{ ucfirst($row['kind']) }}</span>
                                            <span class="pcd-agent-brief__diff-path">{{ $group }} · {{ $row['path'] }}</span>
                                            @if ($row['kind'] === 'changed')
                                                <span class="pcd-agent-brief__diff-values">{{ $row['before'] }} → {{ $row['after'] }}</span>
                                            @elseif ($row['kind'] === 'added')
                                                <span class="pcd-agent-brief__diff-values">{{ $row['after'] }}</span>
                                            @else
                                                <span class="pcd-agent-brief__diff-values">{{ $row['before'] }}</span>
                                            @endif
                                        </div>
                                    @endforeach
                                @endforeach
                            </div>
                        @endif
                    </div>
                @elseif ($isFailed && ! $isHistory)
                    <x-ui.empty-state
                        title="Brief not generated"
                        :description="$failedMessage !== '' ? $failedMessage : 'The case brief could not be generated. Try again.'"
                        icon="exclamation-triangle"
                        size="compact"
                    />
                @elseif (! $isHistory)
                    <p class="pcd-agent-brief__lead" x-show="loadingBrief" x-cloak>Loading the brief…</p>
                    <div x-show="!loadingBrief">
                        <x-ui.empty-state
                            title="No brief yet"
                            :description="$caseClosed
                                ? 'This case has no saved brief.'
                                : ($failedMessage !== '' ? $failedMessage : 'Start to draft a therapist brief from this case.')"
                            icon="document-text"
                            size="compact"
                        />
                    </div>
                @endif
                <div
                    class="pcd-agent-brief__pane"
                    wire:ignore.self
                    wire:key="history-pane"
                    @if (! $isHistory) hidden @endif
                    x-bind:hidden="pane !== 'history'"
                >
                    <p class="pcd-agent-brief__lead">{{ $atLimit
                        ? 'You have used all case brief requests. Briefs for this case stay on file.'
                        : 'Previous briefs stay on file for the request count. Removing one only hides it here.' }}</p>
                    @if ($historyItems === [])
                        <x-ui.empty-state
                            title="No previous briefs"
                            :description="$atLimit && $failedMessage !== ''
                                ? $failedMessage
                                : 'Older briefs appear here after you regenerate.'"
                            icon="document-text"
                            size="compact"
                        />
                    @else
                        <ul class="pcd-agent-brief__history" aria-label="Previous briefs">
                            @foreach ($historyItems as $index => $item)
                                <li class="pcd-agent-brief__history-row">
                                    <div class="pcd-agent-brief__history-copy">
                                        <p class="pcd-agent-brief__history-when">{{ $item['when'] }}</p>
                                        <p class="pcd-agent-brief__history-preview">{{ $item['preview'] }}</p>
                                    </div>
                                    <div class="pcd-agent-brief__history-actions">
                                        <button
                                            type="button"
                                            class="pcd-agent-brief__history-open"
                                            wire:click="openHistoryAt({{ $index }})"
                                            wire:loading.attr="disabled"
                                            wire:target="openHistoryAt"
                                            x-bind:disabled="historyDeleting"
                                            aria-label="View previous brief from {{ $item['when'] }}"
                                        >
                                            <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                        </button>
                                        @if ($item['canDelete'] ?? false)
                                            <button
                                                type="button"
                                                class="pcd-agent-brief__history-delete"
                                                wire:click="askDiscardHistoryAt({{ $index }})"
                                                wire:loading.attr="disabled"
                                                wire:target="askDiscardHistoryAt"
                                                x-bind:disabled="historyDeleting"
                                                aria-label="Remove previous brief from {{ $item['when'] }}"
                                            >
                                                <x-physio.icon name="trash" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                            </button>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </aside>
    </div>

    <x-form-modal
        title="Previous brief"
        :subtitle="$historyWhen !== '' ? $historyWhen : 'Review this saved brief.'"
        alpine-show="historyViewOpen"
        alpine-close-method="closeHistoryView"
        lock-when="historyDeleting"
        dialog-id="case-agent-brief-history-view"
        teleport
    >
        <div class="pcd-agent-brief__history-modal">
            <div class="pcd-agent-brief__sections">
                @forelse ($historySections as $section)
                    <article class="pcd-agent-brief__card">
                        <h3 class="pcd-agent-brief__card-title">{{ $section['heading'] }}</h3>
                        <ul class="pcd-agent-brief__list">
                            @foreach ($section['lines'] as $line)
                                <li class="pcd-agent-brief__list-item">{{ $line }}</li>
                            @endforeach
                        </ul>
                    </article>
                @empty
                    <x-ui.empty-state
                        title="No cards saved"
                        description="This previous brief has no clinic cards."
                        icon="document-text"
                        size="compact"
                    />
                @endforelse
            </div>
            <div class="tm-footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-bind:disabled="historyDeleting"
                    x-on:click="closeHistoryView()"
                >
                    Close
                </button>
                @if ($historyCanDelete)
                    <button
                        type="button"
                        class="tm-btn tm-btn--danger"
                        x-bind:disabled="historyDeleting || $wire.historyBriefId < 1"
                        x-on:click="historyDeleteOpen = true"
                    >
                        Delete
                    </button>
                @endif
            </div>
        </div>
    </x-form-modal>

    <x-confirm-modal
        title="Remove from history"
        subtitle="The brief is hidden, not erased. Your request count stays the same."
        alpine-show="historyDeleteOpen"
        lock-when="historyDeleting"
        alpine-close-method="closeHistoryDelete"
        dialog-id="case-agent-brief-history-delete"
        teleport
    >
        <p class="tm-confirm-text">Remove this previous brief from history?</p>
        <x-slot name="footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="historyDeleting"
                x-on:click="closeHistoryDelete()"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--danger"
                x-bind:disabled="historyDeleting"
                x-on:click="discardHistory()"
            >
                <x-loading.busy-button
                    alpine-busy="historyDeleting"
                    idle-label="Remove from history"
                    busy-label="Removing…"
                />
            </button>
        </x-slot>
    </x-confirm-modal>
</div>
