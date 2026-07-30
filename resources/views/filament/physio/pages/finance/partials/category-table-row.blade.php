@php
    use Illuminate\Support\Str;

    $fullName    = (string) ($category['name'] ?? '');
    $displayName = Str::limit($fullName, $nameDisplayLimit);
    $isTruncated = $displayName !== $fullName;
@endphp
<tr
    wire:key="is-category-row-{{ $category['id'] }}"
    @if ($isOverflowLocked)
        x-show="{{ $lockedShowKey }}"
        x-cloak
        class="is-categories-table__row--locked-overflow"
    @endif
>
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
