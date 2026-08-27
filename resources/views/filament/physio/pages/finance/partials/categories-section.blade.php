@php
    $nameDisplayLimit = \App\Filament\Physio\Pages\Finance\IncomeStatement::categoryNameDisplayLimit();
    $previewCount     = \App\Filament\Physio\Pages\Finance\IncomeStatement::lockedCategoryPreviewCount();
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
        <button
            type="button"
            class="pcd-btn pcd-btn--primary pcd-btn--section-edit pcd-btn--compact is-categories-card__add-btn"
            x-on:click="openAddCategoryModal()"
        >
            <x-ui.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
            <span class="pcd-btn__label">Add category</span>
        </button>
    </div>

    <div class="is-categories-card__filters">
        <div class="is-filter-group is-filter-group--compact">
            <span class="is-filter-group__label">Type</span>
            <div class="is-period-pills is-type-pills" role="group" aria-label="Category type">
                <button
                    type="button"
                    class="{{ $categoryFilterType === 'income' ? 'is-active' : '' }}"
                    wire:click="setCategoryFilterType('income')"
                >Income</button>
                <button
                    type="button"
                    class="{{ $categoryFilterType === 'expense' ? 'is-active' : '' }}"
                    wire:click="setCategoryFilterType('expense')"
                >Expense</button>
            </div>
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
                        <td colspan="5" class="is-categories-table__empty">
                            No categories found for this type.
                        </td>
                    </tr>
                @endunless
            </tbody>
        </table>
    </div>
</div>
