@php
    /** @var array{total?: int, defaultLibrary?: int, myCustom?: int, myActive?: int, myInactive?: int} $stats */
    $stats = is_array($this->libraryStats ?? null) ? $this->libraryStats : [];
    $statTotal = (int) ($stats['total'] ?? 0);
    $statDefault = (int) ($stats['defaultLibrary'] ?? 0);
    $statCustom = (int) ($stats['myCustom'] ?? 0);
@endphp
<section class="exercises-stats" aria-label="Library statistics">
    <article class="exercise-stat-card">
        <p class="exercise-stat-label">My exercises</p>
        <p class="exercise-stat-value" x-text="formatCount(libraryStats.myCustom)">{{ number_format($statCustom) }}</p>
        <p class="exercise-stat-meta">Private to your clinic</p>
    </article>
    <article class="exercise-stat-card exercise-stat-card--accent">
        <p class="exercise-stat-label">Default library</p>
        <p class="exercise-stat-value" x-text="formatCount(libraryStats.defaultLibrary)">{{ number_format($statDefault) }}</p>
        <p class="exercise-stat-meta">Shared, view only</p>
    </article>
</section>

<section class="exercises-filters" aria-label="Filter exercises">
    <div class="exercises-filters__row">
        <div class="filter-search exercises-filters__search">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M10.5 4a6.5 6.5 0 1 1 0 13a6.5 6.5 0 0 1 0-13Zm0-2a8.5 8.5 0 1 0 5.33 15.13l4.02 4.02l1.41-1.41l-4.02-4.02A8.5 8.5 0 0 0 10.5 2Z" />
            </svg>
            <input type="search" placeholder="Search exercises…" x-model.debounce.200ms="search" autocomplete="off" />
        </div>

        <label class="exercises-filters__field">
            <span class="exercises-filters__label">Library source</span>
            <select class="filter-select" x-model="librarySource">
                <option value="all">All sources</option>
                <option value="default">Default library only</option>
                <option value="mine">My exercises only</option>
            </select>
        </label>
        <label class="exercises-filters__field">
            <span class="exercises-filters__label">Status</span>
            <select class="filter-select" x-model="activeStatus">
                <option value="all">Active + inactive</option>
                <option value="active">Active only</option>
                <option value="inactive">Inactive only</option>
            </select>
        </label>
        <label class="exercises-filters__field">
            <span class="exercises-filters__label">Body area</span>
            <select class="filter-select" x-model="selectedBodyArea">
                <option value="">All areas</option>
                <template x-for="area in bodyAreaOptions" :key="'ba-' + area">
                    <option x-bind:value="area" x-text="formatBodyAreaLabel(area)"></option>
                </template>
            </select>
        </label>
        <label class="exercises-filters__field">
            <span class="exercises-filters__label">Target muscle</span>
            <select class="filter-select" x-model="selectedTargetMuscle">
                <option value="">All muscles</option>
                <template x-for="muscle in targetMuscleOptions" :key="'tm-' + muscle">
                    <option x-bind:value="muscle" x-text="formatTargetMuscleLabel(muscle)"></option>
                </template>
            </select>
        </label>
        <label class="exercises-filters__field">
            <span class="exercises-filters__label">Difficulty</span>
            <select class="filter-select" x-model="selectedDifficulty">
                <option value="">All levels</option>
                <template x-for="level in difficultyOptions" :key="'diff-' + level">
                    <option x-bind:value="level" x-text="formatDifficultyLabel(level)"></option>
                </template>
            </select>
        </label>
        <label class="exercises-filters__field">
            <span class="exercises-filters__label">Sort</span>
            <select class="filter-select" x-model="selectedSort">
                <option value="name">Name A to Z</option>
                <option value="difficulty">Difficulty</option>
                <option value="recent">Recently added</option>
            </select>
        </label>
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

    <div class="exercises-filters__foot">
        <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--section-edit exercises-filters__clear" x-show="hasActiveFilters()" x-on:click="clearFilters()" x-cloak>
            <span class="pcd-btn__label">Clear filters</span>
        </button>
        <p class="exercises-filters__summary" x-cloak>
            Showing <strong x-text="formatCount(visibleFilteredExercises.length)"></strong> on screen ·
            <strong x-text="formatCount(matchedTotal)"></strong> match ·
            <strong x-text="formatCount(libraryStats.total)"></strong> in library
        </p>
    </div>
</section>
