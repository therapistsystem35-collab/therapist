@php
    $nameDisplayLimit = \App\Filament\Physio\Livewire\PhysioSettingsCategoriesTab::categoryNameDisplayLimit();
    $previewCount     = \App\Filament\Physio\Livewire\PhysioSettingsCategoriesTab::lockedCategoryPreviewCount();
    $rows             = collect($this->categoryRows);
    $customRows       = $rows->where('isSystem', false)->values();
    $systemRows       = $rows->where('isSystem', true)->values();
    $systemPreview    = $systemRows->take($previewCount);
    $systemOverflow   = $systemRows->slice($previewCount)->values();
    $overflowCount    = $systemOverflow->count();
    $hasRows          = $rows->isNotEmpty();
    $lockedShowKey    = "showAllLockedCategories.{$categoryFilterType}";
@endphp

<div class="is-card is-categories-card" wire:key="is-categories-{{ $categoryFilterType }}">
    <div class="is-categories-card__header">
        <div>
            <h2 class="is-card-title">Categories</h2>
            <p class="is-categories-card__subtitle">Manage income and expense categories used in transactions.</p>
        </div>
        <div class="is-categories-card__actions">
            <div class="is-filter-dropdown">
            <x-laralcn.dropdown-menu align="end" class="is-filter-menu">
                <x-slot:trigger>
                    <button
                        type="button"
                        class="is-filter-btn"
                        title="Category type"
                        aria-label="Category type"
                    >
                        <x-heroicon-o-funnel class="is-filter-btn__icon" aria-hidden="true" />
                        <span class="is-filter-btn__label">{{ $categoryFilterType === 'expense' ? 'Expense' : 'Income' }}</span>
                    </button>
                </x-slot:trigger>

                <div class="is-filters-popover">
                    <label class="is-filters-popover__label" for="is-category-type-filter">Type</label>
                    <select
                        id="is-category-type-filter"
                        class="is-filters-popover__select"
                        wire:change="setCategoryFilterType($event.target.value)"
                        aria-label="Filter categories by type"
                    >
                        <option value="income" @selected($categoryFilterType === 'income')>Income</option>
                        <option value="expense" @selected($categoryFilterType === 'expense')>Expense</option>
                    </select>
                </div>
            </x-laralcn.dropdown-menu>
            </div>

            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit pcd-btn--compact is-categories-card__add-btn"
                x-on:click="openAddCategoryModal()"
            >
                <x-ui.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                <span class="pcd-btn__label">Add category</span>
            </button>
        </div>
    </div>

    <p class="is-table-scroll-hint">Swipe horizontally to see all columns</p>
    <div class="is-table-scroll" wire:loading.class="opacity-60" wire:target="setCategoryFilterType, saveCategoryForm, deleteCustomCategory">
        <table class="is-table is-categories-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Type</th>
                    <th>Source</th>
                    <th class="is-categories-table__num">Transactions</th>
                    <th class="is-categories-table__actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($customRows as $category)
                    @include('filament.physio.pages.finance.partials.category-table-row', [
                        'category'           => $category,
                        'categoryFilterType' => $categoryFilterType,
                        'nameDisplayLimit'   => $nameDisplayLimit,
                        'isOverflowLocked'   => false,
                        'lockedShowKey'      => $lockedShowKey,
                    ])
                @endforeach

                @foreach ($systemPreview as $category)
                    @include('filament.physio.pages.finance.partials.category-table-row', [
                        'category'           => $category,
                        'categoryFilterType' => $categoryFilterType,
                        'nameDisplayLimit'   => $nameDisplayLimit,
                        'isOverflowLocked'   => false,
                        'lockedShowKey'      => $lockedShowKey,
                    ])
                @endforeach

                @foreach ($systemOverflow as $category)
                    @include('filament.physio.pages.finance.partials.category-table-row', [
                        'category'           => $category,
                        'categoryFilterType' => $categoryFilterType,
                        'nameDisplayLimit'   => $nameDisplayLimit,
                        'isOverflowLocked'   => true,
                        'lockedShowKey'      => $lockedShowKey,
                    ])
                @endforeach

                @if ($overflowCount > 0)
                    <tr class="is-categories-table__toggle-row" wire:key="is-categories-locked-toggle-{{ $categoryFilterType }}">
                        <td colspan="5">
                            <button
                                type="button"
                                class="is-categories-table__show-all"
                                x-on:click="{{ $lockedShowKey }} = ! {{ $lockedShowKey }}"
                                x-bind:aria-expanded="{{ $lockedShowKey }} ? 'true' : 'false'"
                            >
                                <span x-show="! {{ $lockedShowKey }}">
                                    Show all ({{ $overflowCount }} more)
                                </span>
                                <span x-show="{{ $lockedShowKey }}" x-cloak>
                                    Show less
                                </span>
                            </button>
                        </td>
                    </tr>
                @endif

                @unless ($hasRows)
                    <tr class="is-categories-table__empty-row">
                        <td colspan="5">
                            <x-ui.empty-state
                                title="No categories found"
                                description="No categories for this type yet."
                                icon="tag"
                                size="compact"
                            />
                        </td>
                    </tr>
                @endunless
            </tbody>
        </table>
    </div>
</div>
