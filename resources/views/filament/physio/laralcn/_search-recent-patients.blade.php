{{--
  Physio-only "Recent patients" section of the shared panel page search.
  Included by filament.shared.panel-page-search only when the Physio shell passes
  recentPatientsUrl. State lives in panelPageSearch (recentPatients, showRecentPatients);
  recent rows use negative activeIndex values so the page rows' indexes stay as they are.
--}}
<style nonce="{{ $cspNonce ?? '' }}">
    .panel-page-search__recent {
        padding: 0.35rem 0.35rem 0.25rem;
        border-bottom: 1px solid var(--panel-search-border);
    }

    .panel-page-search__recent-heading {
        margin: 0;
        padding: 0.35rem 0.65rem 0.25rem;
        font-size: 0.7rem;
        font-weight: 600;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: var(--panel-search-muted);
    }

    .panel-page-search__recent-list {
        padding: 0;
    }

    .panel-page-search__recent-row {
        justify-content: flex-start;
        gap: 0.65rem;
    }

    .panel-page-search__recent-avatar {
        display: inline-flex;
        flex-shrink: 0;
        align-items: center;
        justify-content: center;
        width: 1.85rem;
        height: 1.85rem;
        border-radius: 9999px;
        font-size: 0.7rem;
        font-weight: 600;
        color: var(--panel-search-primary);
        background: var(--panel-search-primary-soft);
    }

    .panel-page-search__recent-text {
        display: flex;
        min-width: 0;
        flex-direction: column;
    }

    .panel-page-search__recent-name {
        overflow: hidden;
        font-size: 0.875rem;
        font-weight: 500;
        color: var(--panel-search-text);
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .panel-page-search__recent-file {
        font-size: 0.75rem;
        color: var(--panel-search-muted);
    }
</style>

<div class="panel-page-search__recent" x-show="showRecentPatients" x-cloak>
    <p class="panel-page-search__recent-heading" id="panel-page-search-recent-heading-{{ $panelId }}">Recent patients</p>

    <ul
        class="panel-page-search__results panel-page-search__recent-list"
        role="listbox"
        aria-labelledby="panel-page-search-recent-heading-{{ $panelId }}"
    >
        <template x-for="(patient, index) in recentPatients" :key="patient.id">
            <li role="presentation">
                <a
                    class="panel-page-search__result panel-page-search__recent-row"
                    :class="{ 'is-active': index - recentPatients.length === activeIndex }"
                    :href="patient.url"
                    wire:navigate
                    role="option"
                    :aria-selected="index - recentPatients.length === activeIndex"
                    x-on:mouseenter="activeIndex = index - recentPatients.length"
                    x-on:click="close()"
                >
                    <span class="panel-page-search__recent-avatar" aria-hidden="true" x-text="patient.initials"></span>
                    <span class="panel-page-search__recent-text">
                        <span class="panel-page-search__recent-name" x-text="patient.name"></span>
                        <span
                            class="panel-page-search__recent-file"
                            x-show="patient.file_no"
                            x-text="patient.file_no ? 'File ' + patient.file_no : ''"
                        ></span>
                    </span>
                </a>
            </li>
        </template>
    </ul>
</div>
