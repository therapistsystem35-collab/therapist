@php
    $transactionsById = $transactionsById ?? [];
    $allCategoriesByType = $allCategoriesByType ?? ['income' => [], 'expense' => []];
    $displayCurrency = $displayCurrency ?? 'USD';
    $createCategories = $createCategories ?? [];
    // Nested under IncomeStatement Alpine — do not use bare $wire (resolves to the page).
    $txLivewireId = $this->getId();
@endphp

{{-- Single root so wire:id lands on the Alpine host (not sibling JSON <script> roots). --}}
<div
    class="income-statement-transactions-island"
    data-income-tx-island
    x-data="{
        surface: 'transactions',
        editModalOpen: false,
        deleteModalOpen: false,
        createTransactionModalOpen: false,
        transactionCreateSubmitting: false,
        transactionEditSubmitting: false,
        transactionDeleteSubmitting: false,
        editingIdLocal: null,
        editDraft: {
            type: 'income',
            transactionCategoryId: '',
            description: '',
            amount: '',
            transactionDate: '',
        },
        deletingName: '',
        displayCurrency: @js($displayCurrency),
        rowsById: {},
        allCategoriesByType: { income: [], expense: [] },

        txWire() {
            if (window.Livewire) {
                var found = window.Livewire.find(@js($txLivewireId));
                if (found) {
                    return found;
                }
            }
            var root = this.$el?.closest?.('[data-income-tx-island]') ?? this.$el;
            var el = root?.hasAttribute?.('wire:id')
                ? root
                : root?.querySelector?.('[wire\\:id]');
            if (el && window.Livewire) {
                var byDom = window.Livewire.find(el.getAttribute('wire:id'));
                if (byDom) {
                    return byDom;
                }
            }
            throw new Error('Income transactions Livewire not found');
        },
        parseJsonPayload(elId) {
            var el = document.getElementById(elId);
            if (!el || !el.textContent) return null;
            try {
                return JSON.parse(el.textContent);
            } catch (error) {
                return null;
            }
        },
        syncTransactionsById() {
            var payload = this.parseJsonPayload('finance-transactions-rows-payload');
            if (!payload) return;
            this.rowsById = payload;
            window.financeTransactionPayload = payload;
        },
        syncCategoriesByType() {
            var payload = this.parseJsonPayload('finance-tx-categories-by-type-payload');
            if (!payload) return;
            this.allCategoriesByType = payload;
            window.financeAllCategoriesByType = payload;
        },
        syncFinanceClientPayloads() {
            this.syncTransactionsById();
            this.syncCategoriesByType();
        },
        stripAmountInput(val) {
            val = String(val || '').replace(/,/g, '');
            var match = val.match(/^\d*\.?\d{0,2}/);
            return match ? match[0] : '';
        },
        formatAmountDisplay(val) {
            val = this.stripAmountInput(val);
            if (!val) return '';
            var parts = val.split('.');
            parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            return parts.length > 1 ? parts[0] + '.' + parts[1] : parts[0];
        },
        onCreateAmountInput(ev) {
            var raw = this.stripAmountInput(ev.target.value);
            ev.target.value = this.formatAmountDisplay(raw);
        },
        onCreateAmountBlur(ev) {
            var raw = this.stripAmountInput(ev.target.value);
            ev.target.value = this.formatAmountDisplay(raw);
            this.txWire().set('createData.amount', raw);
        },
        submitCreateTransaction(formEl) {
            if (this.transactionCreateSubmitting) return;
            if (!formEl || !formEl.reportValidity()) return;
            var wire = this.txWire();
            var amountEl = formEl.querySelector('[data-is-create-amount]');
            if (amountEl) {
                wire.set('createData.amount', this.stripAmountInput(amountEl.value));
            }
            this.transactionCreateSubmitting = true;
            var self = this;
            Promise.resolve(wire.call('saveTransaction')).finally(function () { self.transactionCreateSubmitting = false; });
        },
        openCreateTransactionModal() {
            this.createTransactionModalOpen = true;
        },
        closeCreateTransactionModal() {
            if (this.transactionCreateSubmitting) return;
            this.createTransactionModalOpen = false;
            this.txWire().call('resetCreateForm');
        },
        closeCreateTransactionModalFromServer() {
            this.createTransactionModalOpen = false;
        },
        openEditModal(row) {
            if (!row || !row.id) return;
            this.syncCategoriesByType();
            this.editingIdLocal = Number(row.id);
            this.editDraft = {
                type: row.type || 'income',
                transactionCategoryId: String(row.transactionCategoryId || ''),
                description: row.description || '',
                amount: this.formatAmountDisplay(String(row.amount || '')),
                transactionDate: row.transactionDate || '',
            };
            this.editModalOpen = true;
        },
        openEditById(id) {
            this.syncTransactionsById();
            var rows = this.rowsById || {};
            var key = String(id);
            var row = rows[key] || rows[id];
            if (!row) return;
            this.openEditModal(row);
        },
        closeEditModal() {
            if (this.transactionEditSubmitting) return;
            this.editModalOpen = false;
            this.editDraft = { type: 'income', transactionCategoryId: '', description: '', amount: '', transactionDate: '' };
            this.txWire().call('resetEditForm');
        },
        closeEditModalFromServer() {
            this.editModalOpen = false;
            this.editDraft = { type: 'income', transactionCategoryId: '', description: '', amount: '', transactionDate: '' };
        },
        submitEditTransaction(formEl) {
            if (this.transactionEditSubmitting || !formEl || !formEl.reportValidity() || !this.editingIdLocal) return;
            this.transactionEditSubmitting = true;
            var self = this;
            Promise.resolve(this.txWire().call(
                'submitEditTransactionFromClient',
                Number(this.editingIdLocal),
                Object.assign({}, this.editDraft, {
                    amount: this.stripAmountInput(this.editDraft.amount),
                }),
            )).finally(function () { self.transactionEditSubmitting = false; });
        },
        openDeleteModal(id, name) {
            this.deletingName = name;
            this.deleteModalOpen = true;
            this.txWire().call('openDeleteModal', id);
        },
        closeDeleteModal() {
            if (this.transactionDeleteSubmitting) return;
            this.deleteModalOpen = false;
            this.deletingName = '';
        },
        closeDeleteModalFromServer() {
            this.deleteModalOpen = false;
            this.deletingName = '';
        },
        confirmDelete() {
            if (this.transactionDeleteSubmitting) return;
            this.transactionDeleteSubmitting = true;
            var self = this;
            Promise.resolve(this.txWire().call('deleteTransaction')).finally(function () { self.transactionDeleteSubmitting = false; });
        },
        editCategoriesForType() {
            return this.allCategoriesByType[this.editDraft.type] || [];
        },
        onFinanceCategoriesChanged(ev) {
            if (ev && ev.allCategoriesByType) {
                window.financeAllCategoriesByType = ev.allCategoriesByType;
                this.allCategoriesByType = ev.allCategoriesByType;
                var catsEl = document.getElementById('finance-tx-categories-by-type-payload');
                if (catsEl) {
                    catsEl.textContent = JSON.stringify(ev.allCategoriesByType);
                }
            }
            if (ev && ev.deletedCategoryId) {
                var deletedId = String(ev.deletedCategoryId);
                if (String(this.editDraft.transactionCategoryId) === deletedId) {
                    this.editDraft.transactionCategoryId = '';
                }
            }
        },
        syncFinanceTransactionPayload(transactionsById) {
            if (!transactionsById) return;
            window.financeTransactionPayload = transactionsById;
            this.rowsById = transactionsById;
            var rowsEl = document.getElementById('finance-transactions-rows-payload');
            if (rowsEl) {
                rowsEl.textContent = JSON.stringify(transactionsById);
            }
        },
        onFinanceDisplayCurrencyChanged(ev) {
            if (ev && ev.currency) {
                this.displayCurrency = ev.currency;
            }
            if (ev && ev.transactionsById) {
                this.syncFinanceTransactionPayload(ev.transactionsById);
            }
        },
        onDisplayCurrencyReverted(ev) {
            if (ev && ev.currency) {
                this.displayCurrency = ev.currency;
            }
            if (ev && ev.transactionsById) {
                this.syncFinanceTransactionPayload(ev.transactionsById);
            }
        },
        onIncomeViewChanged(ev) {
            if (ev && ev.view && (ev.view === 'transactions' || ev.view === 'manage')) {
                this.surface = ev.view;
            }
        },
    }"
    x-init="
        syncFinanceClientPayloads();
        const onFinancePayloadUpdated = () => syncFinanceClientPayloads();
        document.addEventListener('livewire:morph.updated', onFinancePayloadUpdated);
        document.addEventListener('livewire:navigated', onFinancePayloadUpdated);
    "
    x-on:close-edit-transaction-modal.window="closeEditModalFromServer()"
    x-on:close-delete-transaction-modal.window="closeDeleteModalFromServer()"
    x-on:close-transaction-modal.window="closeCreateTransactionModalFromServer()"
    x-on:finance-categories-changed.window="onFinanceCategoriesChanged($event.detail)"
    x-on:finance-display-currency-changed.window="onFinanceDisplayCurrencyChanged($event.detail)"
    x-on:display-currency-reverted.window="onDisplayCurrencyReverted($event.detail)"
    x-on:income-view-changed.window="onIncomeViewChanged($event.detail)"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('income-statement-tx', (editModalOpen || deleteModalOpen || createTransactionModalOpen))"
>
    <script
        type="application/json"
        id="finance-transactions-rows-payload"
        wire:key="finance-tx-rows-{{ collect($transactionsById)->keys()->join('-') }}-{{ count($transactionsById) }}-{{ $displayCurrency }}"
    >@json($transactionsById)</script>
    <script
        type="application/json"
        id="finance-tx-categories-by-type-payload"
        wire:key="finance-tx-cats-{{ md5(json_encode($allCategoriesByType)) }}"
    >@json($allCategoriesByType)</script>

    <div
        x-cloak
        x-show="surface === 'manage'"
        x-transition:enter="is-view-panel-enter"
        x-transition:enter-start="is-view-panel-enter-start"
        x-transition:enter-end="is-view-panel-enter-end"
    >
        @include('filament.physio.pages.finance.partials.quick-entry-card')
    </div>

    <div
        x-cloak
        x-show="surface === 'transactions'"
        x-transition:enter="is-view-panel-enter"
        x-transition:enter-start="is-view-panel-enter-start"
        x-transition:enter-end="is-view-panel-enter-end"
    >
        @include('filament.physio.pages.finance.partials.transactions-panel')
    </div>

    @include('filament.physio.pages.finance.partials.create-transaction-modal')

    <div wire:ignore>
        @include('filament.physio.pages.finance.partials.edit-transaction-modal')
    </div>

    <x-confirm-modal
        title="Delete Transaction"
        alpine-show="deleteModalOpen"
        lock-when="transactionDeleteSubmitting"
        alpine-close-method="closeDeleteModal"
    >
        <p class="text-sm text-gray-900 dark:text-white">
            Are you sure you want to delete
            <strong x-text="deletingName"></strong>?
            This action cannot be undone.
        </p>
        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="transactionDeleteSubmitting"
                x-on:click="closeDeleteModal()"
            >Cancel</button>
            <button
                type="button"
                class="tm-btn tm-btn--danger"
                x-bind:disabled="transactionDeleteSubmitting"
                x-on:click="confirmDelete()"
            >
                <x-loading.busy-button alpine-busy="transactionDeleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
            </button>
        </div>
    </x-confirm-modal>
</div>
