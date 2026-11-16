{{--
    Actions for the selected leads. Shown only while at least one lead is selected. It sticks to the
    bottom of the viewport; on narrow screens the actions fold behind an "Actions" toggle.
--}}
<section
    class="leads-page__bulk-bar"
    aria-label="Actions for selected leads"
    x-data="{ actionsOpen: false }"
    x-bind:class="{ 'leads-page__bulk-bar--open': actionsOpen }"
>
    <div class="leads-page__bulk-head">
        <p class="leads-page__bulk-count" aria-live="polite">
            <strong>{{ number_format($selectedCount) }}</strong> {{ \Illuminate\Support\Str::plural('lead', $selectedCount) }} selected
        </p>
        <button
            type="button"
            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit leads-page__bulk-toggle"
            x-on:click="actionsOpen = ! actionsOpen"
            x-bind:aria-expanded="actionsOpen ? 'true' : 'false'"
            aria-controls="leads-bulk-actions"
        >
            <span class="pcd-btn__label" x-text="actionsOpen ? 'Hide actions' : 'Actions'">Actions</span>
        </button>
        <button
            type="button"
            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
            wire:click="clearSelection"
            aria-label="Clear selection"
        >
            <span class="pcd-btn__label">Clear</span>
        </button>
    </div>

    <div class="leads-page__bulk-actions" id="leads-bulk-actions">
        <div class="leads-page__bulk-group">
            <label class="leads-page__sr-only" for="leads-bulk-status">New status for the selected leads</label>
            <select id="leads-bulk-status" class="leads-page__select" wire:model="bulkStatus">
                <option value="">Change status</option>
                @foreach ($this->statusOptions as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                wire:click="applyBulkStatus"
                wire:loading.attr="disabled"
                wire:target="applyBulkStatus"
            >
                <span class="pcd-btn__label">Apply</span>
            </button>
            @error('bulkStatus')
                <span class="leads-page__bulk-error" role="alert">{{ $message }}</span>
            @enderror
        </div>

        <div class="leads-page__bulk-group">
            <label class="leads-page__sr-only" for="leads-bulk-follow-up">Follow-up date for the selected leads</label>
            <input id="leads-bulk-follow-up" type="date" class="leads-page__input" wire:model="bulkFollowUpDate">
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                wire:click="applyBulkFollowUp"
                wire:loading.attr="disabled"
                wire:target="applyBulkFollowUp,clearBulkFollowUp"
            >
                <span class="pcd-btn__label">Set date</span>
            </button>
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                wire:click="clearBulkFollowUp"
                wire:loading.attr="disabled"
                wire:target="applyBulkFollowUp,clearBulkFollowUp"
            >
                <span class="pcd-btn__label">Clear date</span>
            </button>
            @error('bulkFollowUpDate')
                <span class="leads-page__bulk-error" role="alert">{{ $message }}</span>
            @enderror
        </div>

        <div class="leads-page__bulk-group">
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                wire:click="exportSelected"
                wire:loading.attr="disabled"
                wire:target="exportSelected"
            >
                <x-heroicon-o-arrow-down-tray class="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                <span class="pcd-btn__label">Export to Excel</span>
            </button>
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit leads-page__bulk-delete"
                x-on:click="bulkDeleteModalOpen = true"
            >
                <x-heroicon-o-trash class="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                <span class="pcd-btn__label">Delete</span>
            </button>
        </div>
    </div>
</section>
