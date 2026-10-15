@php
    /** @var array{total?: int, active?: int, defaultLibrary?: int, defaultActive?: int, myCustom?: int, myActive?: int, myInactive?: int} $stats */
    $stats = is_array($this->libraryStats ?? null) ? $this->libraryStats : [];
    $statTotal = (int) ($stats['total'] ?? 0);
    $statDefault = (int) ($stats['defaultLibrary'] ?? 0);
    $statCustom = (int) ($stats['myCustom'] ?? 0);
    $manageLibraryUrl = \App\Filament\Physio\Pages\Settings::getUrl(panel: 'physio').'?section=exercises';
@endphp
<section class="exercises-filters" aria-label="Filter exercises" x-on:keydown.escape.window="if (filtersPanelOpen) filtersPanelOpen = false">
    <div class="exercises-filters__sources">
        <div class="exercises-filters__pills" role="tablist" aria-label="Library source">
            <button
                type="button"
                class="exercises-filters__pill"
                role="tab"
                x-bind:class="{ 'is-on': librarySource === 'all' }"
                x-bind:aria-selected="librarySource === 'all' ? 'true' : 'false'"
                x-on:click="librarySource = 'all'"
            >
                All · <span x-text="formatCount(libraryStats.total)">{{ number_format($statTotal) }}</span>
            </button>
            <button
                type="button"
                class="exercises-filters__pill"
                role="tab"
                x-bind:class="{ 'is-on': librarySource === 'mine' }"
                x-bind:aria-selected="librarySource === 'mine' ? 'true' : 'false'"
                x-on:click="librarySource = 'mine'"
            >
                My exercises · <span x-text="formatCount(libraryStats.myCustom)">{{ number_format($statCustom) }}</span>
            </button>
            <button
                type="button"
                class="exercises-filters__pill"
                role="tab"
                x-bind:class="{ 'is-on': librarySource === 'default' }"
                x-bind:aria-selected="librarySource === 'default' ? 'true' : 'false'"
                x-on:click="librarySource = 'default'"
            >
                Default library · <span x-text="formatCount(libraryStats.defaultLibrary)">{{ number_format($statDefault) }}</span>
            </button>
        </div>
        <div class="exercises-filters__source-end">
            <div class="exercises-filters__view" role="group" aria-label="Exercise layout">
                <button
                    type="button"
                    class="exercises-filters__view-btn"
                    x-bind:class="{ 'is-on': libraryView === 'grid' }"
                    x-bind:aria-pressed="libraryView === 'grid' ? 'true' : 'false'"
                    aria-label="Grid view"
                    x-on:click="libraryView = 'grid'"
                >
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path fill="currentColor" d="M4 4h7v7H4V4zm9 0h7v7h-7V4zM4 13h7v7H4v-7zm9 0h7v7h-7v-7z" />
                    </svg>
                </button>
                <button
                    type="button"
                    class="exercises-filters__view-btn"
                    x-bind:class="{ 'is-on': libraryView === 'table' }"
                    x-bind:aria-pressed="libraryView === 'table' ? 'true' : 'false'"
                    aria-label="Table view"
                    x-on:click="libraryView = 'table'"
                >
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path fill="currentColor" d="M4 5h16v3H4V5zm0 5.5h16v3H4v-3zM4 16h16v3H4v-3z" />
                    </svg>
                </button>
            </div>
            <a class="exercises-filters__manage" href="{{ $manageLibraryUrl }}">Manage library</a>
            <button
                type="button"
                class="exercises-filters__toggle"
                x-on:click="filtersPanelOpen = !filtersPanelOpen"
                x-bind:aria-expanded="filtersPanelOpen ? 'true' : 'false'"
                aria-controls="exercises-filter-form"
            >
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M4 6h16M7 12h10M10 18h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                </svg>
                <span>Filters</span>
                <span class="exercises-filters__toggle-dot" x-show="hasAdvancedFiltersExceptSource()" x-cloak></span>
            </button>
        </div>
    </div>

    <div
        id="exercises-filter-form"
        class="exercises-filters__form"
        x-bind:class="{ 'is-open': filtersPanelOpen }"
    >
        <div class="filter-search exercises-filters__search">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M10.5 4a6.5 6.5 0 1 1 0 13a6.5 6.5 0 0 1 0-13Zm0-2a8.5 8.5 0 1 0 5.33 15.13l4.02 4.02l1.41-1.41l-4.02-4.02A8.5 8.5 0 0 0 10.5 2Z" />
            </svg>
            <input type="search" placeholder="Search exercises" x-model.debounce.200ms="search" autocomplete="off" />
        </div>

        <label class="exercises-filters__field">
            <span class="exercises-filters__select-label">Body area</span>
            <select class="filter-select" x-model="selectedBodyArea">
                <option value="">Body area</option>
                <template x-for="area in bodyAreaOptions" :key="'ba-' + area">
                    <option x-bind:value="area" x-text="formatBodyAreaLabel(area)"></option>
                </template>
            </select>
        </label>
        <label class="exercises-filters__field">
            <span class="exercises-filters__select-label">Target muscle</span>
            <select class="filter-select" x-model="selectedTargetMuscle">
                <option value="">Target muscle</option>
                <template x-for="muscle in targetMuscleOptions" :key="'tm-' + muscle">
                    <option x-bind:value="muscle" x-text="formatTargetMuscleLabel(muscle)"></option>
                </template>
            </select>
        </label>
        <label class="exercises-filters__field">
            <span class="exercises-filters__select-label">Difficulty</span>
            <select class="filter-select" x-model="selectedDifficulty">
                <option value="">Difficulty</option>
                <template x-for="level in difficultyOptions" :key="'diff-' + level">
                    <option x-bind:value="level" x-text="formatDifficultyLabel(level)"></option>
                </template>
            </select>
        </label>
        <label class="exercises-filters__field">
            <span class="exercises-filters__select-label">Status</span>
            <select class="filter-select" x-model="activeStatus">
                <option value="active">Active only</option>
                <option value="all">Active + inactive</option>
                <option value="inactive">Inactive only</option>
            </select>
        </label>
        <label class="exercises-filters__field">
            <span class="exercises-filters__select-label">Sort</span>
            <select class="filter-select" x-model="selectedSort">
                <option value="name">Name A–Z</option>
                <option value="difficulty">Difficulty</option>
                <option value="recent">Recently added</option>
            </select>
        </label>
        <button
            type="button"
            class="exercises-filters__select-btn"
            x-bind:class="{ 'is-on': selectMode }"
            x-bind:aria-pressed="selectMode ? 'true' : 'false'"
            x-on:click="toggleSelectMode()"
        >
            <span x-text="selectMode ? 'Done selecting' : 'Select'">Select</span>
        </button>
    </div>

    <div class="exercises-filters__chips" x-show="activeFilterChips.length > 0" x-cloak>
        <template x-for="chip in activeFilterChips" :key="chip.key">
            <button type="button" class="exercise-filter-chip" x-on:click="removeFilterChip(chip.key)">
                <span x-text="chip.label"></span>
                <span aria-hidden="true">×</span>
            </button>
        </template>
        <button type="button" class="exercise-filter-chip exercise-filter-chip--clear" x-on:click="clearFilters()">Clear all</button>
    </div>
</section>
