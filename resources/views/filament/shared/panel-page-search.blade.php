@php
    /** @var list<\App\Core\Filament\DTO\PanelSearchPageData> $pages */
    $serializedPages = collect($pages)
        ->map(static fn (\App\Core\Filament\DTO\PanelSearchPageData $page): array => [
            'label' => $page->label,
            'url' => $page->url,
            'group' => $page->group,
            'icon' => $page->icon,
        ])
        ->values()
        ->all();

    // Physio-only "Recent patients" section: only the Physio shell passes this URL.
    $recentPatientsUrl ??= null;
    $recentPatientsOption = is_string($recentPatientsUrl) && $recentPatientsUrl !== ''
        ? ', recentPatientsUrl: '.\Illuminate\Support\Js::from($recentPatientsUrl)->toHtml()
        : '';
@endphp

<div
    class="panel-page-search"
    x-data="panelPageSearch({ pages: @js($serializedPages){!! $recentPatientsOption !!} })"
    x-on:keydown.window="handleGlobalShortcut($event)"
    x-on:click.outside="close()"
    wire:ignore
>
    {{-- Desktop search input --}}
    <div class="panel-page-search__field-wrap" x-show="! mobileCollapsed" x-cloak>
        <label class="sr-only" for="panel-page-search-input-{{ $panelId }}">Search pages</label>
        <div class="panel-page-search__field">
            <x-heroicon-o-magnifying-glass class="panel-page-search__icon" aria-hidden="true" />
            <input
                id="panel-page-search-input-{{ $panelId }}"
                type="search"
                class="panel-page-search__input"
                placeholder="Search pages…"
                autocomplete="off"
                spellcheck="false"
                x-ref="input"
                x-model="query"
                x-on:focus="openDropdown()"
                x-on:input="openDropdown()"
                x-on:keydown.escape.prevent="close()"
                x-on:keydown.arrow-down.prevent="moveActive(1)"
                x-on:keydown.arrow-up.prevent="moveActive(-1)"
                x-on:keydown.enter.prevent="navigateActive()"
            />
            <button
                type="button"
                class="panel-page-search__clear"
                x-show="query.trim() !== ''"
                x-cloak
                x-on:click="clearQuery()"
                aria-label="Clear search"
            >
                <x-heroicon-o-x-mark class="panel-page-search__clear-icon" aria-hidden="true" />
            </button>
            <kbd class="panel-page-search__shortcut" aria-hidden="true">⌘K</kbd>
        </div>

        <div
            class="panel-page-search__dropdown"
            x-show="open && (filteredPages.length > 0 || query.trim() !== '')"
            x-transition.opacity.duration.150ms
            x-cloak
        >
@if ($recentPatientsOption !== '')
@include('filament.physio.laralcn._search-recent-patients', ['panelId' => $panelId])
@endif
            <template x-if="filteredPages.length === 0">
                <x-ui.empty-state
                    title="No pages match"
                    description="Try a different search term."
                    icon="magnifying-glass"
                    size="compact"
                />
            </template>

            <ul class="panel-page-search__results" role="listbox">
                <template x-for="(page, index) in filteredPages" :key="page.url">
                    <li role="presentation">
                        <a
                            class="panel-page-search__result"
                            :class="{ 'is-active': index === activeIndex }"
                            :href="page.url"
                            wire:navigate
                            role="option"
                            :aria-selected="index === activeIndex"
                            x-on:mouseenter="activeIndex = index"
                            x-on:click="close()"
                        >
                            <span class="panel-page-search__result-label" x-text="page.label"></span>
                            <span
                                class="panel-page-search__result-group"
                                x-show="page.group"
                                x-text="page.group"
                            ></span>
                        </a>
                    </li>
                </template>
            </ul>
        </div>
    </div>
</div>
