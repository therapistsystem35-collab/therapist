<div class="is-card is-entry-card">
    <div class="is-entry-card__header">
        <h2 class="is-card-title is-entry-card__title">Quick Entry</h2>
        <div class="is-entry-card__header-actions">
            <a
                href="{{ \App\Filament\Physio\Pages\Settings::getUrl(['section' => 'categories'], panel: 'physio') }}"
                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit pcd-btn--compact is-entry-card__categories-btn"
                wire:navigate
            >
                <x-heroicon-o-cog-6-tooth class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                <span class="pcd-btn__label">Categories</span>
            </a>
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit is-entry-card__mobile-cta"
                x-on:click="openCreateTransactionModal()"
            >
                <x-ui.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                <span class="pcd-btn__label">Add transaction</span>
            </button>
        </div>
    </div>

    <form class="is-entry-card__form" x-on:submit.prevent="submitCreateTransaction($el)">
        <fieldset class="is-form-grid" x-bind:disabled="transactionCreateSubmitting">
            <div class="is-field is-field--type">
                <label for="is-create-type">Type <span class="is-required">*</span></label>
                <select
                    id="is-create-type"
                    class="is-input @error('createData.type') is-invalid @enderror"
                    required
                    wire:model.live="createData.type"
                >
                    <option value="income">Income</option>
                    <option value="expense">Expense</option>
                </select>
                @error('createData.type')<span class="is-error">{{ $message }}</span>@enderror
            </div>

            <div class="is-field is-field--category">
                <label for="is-create-cat">Category <span class="is-required">*</span></label>
                <select
                    id="is-create-cat"
                    class="is-input @error('createData.transactionCategoryId') is-invalid @enderror"
                    required
                    wire:model.live="createData.transactionCategoryId"
                >
                    <option value="">Select…</option>
                    @foreach ($createCategories as $cat)
                        <option value="{{ $cat['id'] }}">{{ $cat['name'] }}</option>
                    @endforeach
                </select>
                @error('createData.transactionCategoryId')<span class="is-error">{{ $message }}</span>@enderror
            </div>

            <div class="is-field is-field--desc">
                <label for="is-create-desc">Description</label>
                <input
                    id="is-create-desc"
                    type="text"
                    class="is-input @error('createData.description') is-invalid @enderror"
                    maxlength="255"
                    placeholder="e.g. Session payment / Rent"
                    wire:model.blur="createData.description"
                >
                @error('createData.description')<span class="is-error">{{ $message }}</span>@enderror
            </div>

            <div class="is-field is-field--amount">
                <label for="is-create-amount">
                    Amount
                    @if ($displayCurrency === 'LBP')
                        <span class="is-field-hint">(L.L)</span>
                    @else
                        <span class="is-field-hint">($)</span>
                    @endif
                    <span class="is-required">*</span>
                </label>
                <input
                    id="is-create-amount"
                    data-is-create-amount
                    type="text"
                    inputmode="decimal"
                    class="is-input @error('createData.amount') is-invalid @enderror"
                    required
                    placeholder="{{ $displayCurrency === 'LBP' ? 'e.g. 100,000 L.L' : 'e.g. 100$' }}"
                    x-on:input="onCreateAmountInput($event)"
                    x-on:blur="onCreateAmountBlur($event)"
                    x-on:finance-create-amount-reset.window="$el.value = ''"
                >
                @error('createData.amount')<span class="is-error">{{ $message }}</span>@enderror
            </div>

            <div class="is-field is-field--date">
                <label for="is-create-date">Date <span class="is-required">*</span></label>
                <input
                    id="is-create-date"
                    type="date"
                    class="is-input @error('createData.transactionDate') is-invalid @enderror"
                    required
                    wire:model.blur="createData.transactionDate"
                >
                @error('createData.transactionDate')<span class="is-error">{{ $message }}</span>@enderror
            </div>

            <div class="is-field is-field--submit">
                <button type="submit" class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit" x-bind:disabled="transactionCreateSubmitting">
                    <x-loading.busy-button alpine-busy="transactionCreateSubmitting" idle-label="Save" busy-label="Saving…" />
                </button>
            </div>
        </fieldset>
    </form>
</div>
