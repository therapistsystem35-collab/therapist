@php
    use Illuminate\Support\Str;

    $nameDisplayLimit = \App\Filament\Physio\Pages\Finance\IncomeStatement::categoryNameDisplayLimit();
    $paginatedRows    = $this->paginatedCategoryRows;
    $categoryTotal    = $this->categoryCount;
    $categoryPerPage  = 10;
    $categoryMaxPage  = max(1, (int) ceil($categoryTotal / $categoryPerPage));
@endphp

<div class="is-card is-categories-card" wire:key="is-categories-{{ $categoryFilterType }}-{{ $categoryCurrentPage }}">
    <div class="is-categories-card__header">
        <div>
            <h2 class="is-card-title">Categories</h2>
            <p class="is-categories-card__subtitle">Manage income and expense categories used in transactions.</p>
        </div>
        <button
            type="button"
            class="pcd-btn pcd-btn--primary pcd-btn--section-edit pcd-btn--compact"
            x-on:click="openAddCategoryModal()"
        >
            <span class="pcd-btn__label">Add category</span>
        </button>
    </div>

    <div class="is-categories-card__filters">
        <div class="is-filter-group is-filter-group--compact">
            <span class="is-filter-group__label">Type</span>
            <div class="is-period-pills">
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

    <div class="is-table-scroll" wire:loading.class="opacity-60" wire:target="setCategoryFilterType, saveCategoryForm, deleteCustomCategory, nextCategoryPage, prevCategoryPage">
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
                @forelse ($paginatedRows as $category)
                    @php
                        $fullName     = (string) ($category['name'] ?? '');
                        $displayName  = Str::limit($fullName, $nameDisplayLimit);
                        $isTruncated  = $displayName !== $fullName;
                    @endphp
                    <tr wire:key="is-category-row-{{ $category['id'] }}">
                        <td class="is-categories-table__name" data-label="Name" @if ($isTruncated) title="{{ $fullName }}" @endif>
                            {{ $displayName }}
                        </td>
                        <td data-label="Type">
                            <span class="is-category-type-pill is-category-type-pill--{{ $categoryFilterType }}">
                                {{ ucfirst($categoryFilterType) }}
                            </span>
                        </td>
                        <td data-label="Source">
                            @if ($category['isSystem'])
                                <span class="is-category-source-pill is-category-source-pill--system">System</span>
                            @else
                                <span class="is-category-source-pill is-category-source-pill--custom">Custom</span>
                            @endif
                        </td>
                        <td class="is-categories-table__num" data-label="Transactions">{{ number_format((int) ($category['transactionCount'] ?? 0)) }}</td>
                        <td class="is-categories-table__actions" data-label="Actions">
                            @if ($category['isSystem'])
                                <span class="is-categories-table__locked">Locked</span>
                            @else
                                <div class="is-table-actions is-categories-table__action-btns">
                                    <button
                                        type="button"
                                        class="pcd-icon-btn pcd-icon-btn--edit"
                                        title="Edit"
                                        x-on:click="openEditCategoryModal({{ $category['id'] }})"
                                        aria-label="Edit category"
                                    >
                                        <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                                    </button>
                                    <button
                                        type="button"
                                        class="pcd-icon-btn pcd-icon-btn--danger"
                                        @if (($category['transactionCount'] ?? 0) > 0)
                                            disabled
                                            title="Cannot delete — this category has transactions."
                                        @else
                                            title="Delete"
                                            x-on:click="openCategoryDeleteModal({{ $category['id'] }}, @js($fullName))"
                                        @endif
                                        aria-label="Delete category"
                                    >
                                        <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                                    </button>
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="is-categories-table__empty">
                            No categories found for this type.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($categoryTotal > $categoryPerPage)
        <div class="is-pagination-wrap is-categories-pagination">
            <x-ui.pagination-footer
                :total="$categoryTotal"
                :per-page="$categoryPerPage"
                :current-page="$categoryCurrentPage"
                :has-more="$categoryCurrentPage < $categoryMaxPage"
                :has-prev="$categoryCurrentPage > 1"
                next-cursor=""
                prev-cursor=""
                on-next="nextCategoryPage"
                on-prev="prevCategoryPage"
                label="categories"
            />
        </div>
    @endif
</div>
