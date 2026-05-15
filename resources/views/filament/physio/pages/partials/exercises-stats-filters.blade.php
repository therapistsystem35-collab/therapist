<section class="exercises-stats" x-show="!loadingList" x-cloak aria-label="Library statistics">
    <article class="exercise-stat-card">
        <p class="exercise-stat-label">In your library</p>
        <p class="exercise-stat-value" x-text="formatCount(libraryStats.total)"></p>
        <p class="exercise-stat-meta">Default stock + your custom exercises</p>
    </article>
    <article class="exercise-stat-card exercise-stat-card--accent">
        <p class="exercise-stat-label">Default library</p>
        <p class="exercise-stat-value" x-text="formatCount(libraryStats.defaultLibrary)"></p>
        <p class="exercise-stat-meta">Shared · view only</p>
    </article>
    <article class="exercise-stat-card">
        <p class="exercise-stat-label">My exercises</p>
        <p class="exercise-stat-value" x-text="formatCount(libraryStats.myCustom)"></p>
        <p class="exercise-stat-meta">
            <span x-text="formatCount(libraryStats.myActive)"></span> active ·
            <span x-text="formatCount(libraryStats.myInactive)"></span> inactive
        </p>
    </article>
    <article class="exercise-stat-card exercise-stat-card--highlight">
        <p class="exercise-stat-label">Matching filters</p>
        <p class="exercise-stat-value" x-text="formatCount(filteredExercises.length)"></p>
        <p class="exercise-stat-meta" x-text="filterMatchMeta()"></p>
    </article>
    <article class="exercise-stat-card">
        <p class="exercise-stat-label">Fully documented</p>
        <p class="exercise-stat-value" x-text="formatCount(libraryStats.fullyDocumented)"></p>
        <p class="exercise-stat-meta">Description + instructions</p>
    </article>
    <article class="exercise-stat-card">
        <p class="exercise-stat-label">With equipment</p>
        <p class="exercise-stat-value" x-text="formatCount(libraryStats.withEquipment)"></p>
        <p class="exercise-stat-meta">Lists gear or tools</p>
    </article>
    <article class="exercise-stat-card">
        <p class="exercise-stat-label">Body areas</p>
        <p class="exercise-stat-value" x-text="formatCount(libraryStats.distinctBodyAreas)"></p>
        <p class="exercise-stat-meta">Unique regions covered</p>
    </article>
    <article class="exercise-stat-card">
        <p class="exercise-stat-label">Difficulty spread</p>
        <p class="exercise-stat-value exercise-stat-value--compact" x-text="libraryStats.difficultySpread"></p>
        <p class="exercise-stat-meta">Beginner / intermediate / advanced</p>
    </article>
</section>

<section class="exercises-filters" aria-label="Filter exercises">
    <div class="exercises-filters__search-row">
        <div class="filter-search">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M10.5 4a6.5 6.5 0 1 1 0 13a6.5 6.5 0 0 1 0-13Zm0-2a8.5 8.5 0 1 0 5.33 15.13l4.02 4.02l1.41-1.41l-4.02-4.02A8.5 8.5 0 0 0 10.5 2Z" />
            </svg>
            <input type="search" placeholder="Search name, muscle, equipment, instructions…" x-model.debounce.200ms="search" autocomplete="off" />
        </div>
    </div>

    <div class="exercises-filters__chips" aria-label="Quick filters">
        <span class="exercises-filters__chips-label">Quick</span>
        <button type="button" class="exercises-filter-chip" x-bind:class="{ 'exercises-filter-chip--active': librarySource === 'all' && activeStatus === 'all' && !hasAdvancedFiltersExceptSource() }" x-on:click="applyQuickFilter('all')">All</button>
        <button type="button" class="exercises-filter-chip" x-bind:class="{ 'exercises-filter-chip--active': librarySource === 'default' }" x-on:click="applyQuickFilter('default')">Default library</button>
        <button type="button" class="exercises-filter-chip" x-bind:class="{ 'exercises-filter-chip--active': librarySource === 'mine' && activeStatus === 'all' }" x-on:click="applyQuickFilter('mine')">My exercises</button>
        <button type="button" class="exercises-filter-chip" x-bind:class="{ 'exercises-filter-chip--active': librarySource === 'mine' && activeStatus === 'inactive' }" x-on:click="applyQuickFilter('my_inactive')">My inactive</button>
        <button type="button" class="exercises-filter-chip" x-bind:class="{ 'exercises-filter-chip--active': contentFilter === 'fully_documented' }" x-on:click="applyQuickFilter('documented')">Fully documented</button>
    </div>

    <div class="exercises-filters__grid">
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
            <span class="exercises-filters__label">Difficulty</span>
            <select class="filter-select" x-model="selectedDifficulty">
                <option value="">All levels</option>
                <template x-for="level in difficultyOptions" :key="'diff-' + level">
                    <option x-bind:value="level" x-text="formatDifficultyLabel(level)"></option>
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
            <span class="exercises-filters__label">Equipment</span>
            <select class="filter-select" x-model="equipmentFilter">
                <option value="all">Any</option>
                <option value="has">With equipment</option>
                <option value="without">Without equipment</option>
            </select>
        </label>
        <label class="exercises-filters__field">
            <span class="exercises-filters__label">Description</span>
            <select class="filter-select" x-model="descriptionFilter">
                <option value="all">Any</option>
                <option value="has">Has description</option>
                <option value="missing">Missing description</option>
            </select>
        </label>
        <label class="exercises-filters__field">
            <span class="exercises-filters__label">Instructions</span>
            <select class="filter-select" x-model="instructionsFilter">
                <option value="all">Any</option>
                <option value="has">Has instructions</option>
                <option value="missing">Missing instructions</option>
            </select>
        </label>
    </div>

    <div class="exercises-filters__foot">
        <button type="button" class="secondary-btn exercises-filters__clear" x-show="hasActiveFilters()" x-on:click="clearFilters()" x-cloak>
            Clear filters
        </button>
        <p class="exercises-filters__summary" x-cloak>
            Showing <strong x-text="formatCount(visibleFilteredExercises.length)"></strong> on screen ·
            <strong x-text="formatCount(filteredExercises.length)"></strong> match ·
            <strong x-text="formatCount(libraryStats.total)"></strong> in library
        </p>
    </div>
</section>
