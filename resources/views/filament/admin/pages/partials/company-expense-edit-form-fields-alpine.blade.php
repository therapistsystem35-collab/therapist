<section class="tm-section">
    <h3 class="tm-section__title">Expense details</h3>
    <div class="tm-grid">
        <div class="tm-field tm-field--full">
            <label for="ee-category" class="tm-label">
                Category <span class="tm-required">*</span>
            </label>
            <select
                id="ee-category"
                name="expense_category_id"
                class="tm-input"
                x-model="editDraft.expense_category_id"
                required
            >
                <option value="">— Select —</option>
                @foreach ($this->activeCategories as $category)
                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
                <template x-if="editDraft.category_name && editDraft.expense_category_id">
                    <option
                        :value="editDraft.expense_category_id"
                        x-text="editDraft.category_name"
                        :selected="true"
                    ></option>
                </template>
            </select>
        </div>

        <div class="tm-field tm-field--full">
            <label for="ee-payee" class="tm-label">
                Payee <span class="tm-required">*</span>
            </label>
            <input
                id="ee-payee"
                name="payee"
                type="text"
                class="tm-input"
                x-model="editDraft.payee"
                required
                maxlength="255"
            />
        </div>

        <div class="tm-field">
            <label for="ee-amount" class="tm-label">
                Amount (USD) <span class="tm-required">*</span>
            </label>
            <input
                id="ee-amount"
                name="amount"
                type="number"
                step="0.01"
                min="0.01"
                class="tm-input"
                x-model="editDraft.amount"
                required
            />
        </div>

        <div class="tm-field">
            <label for="ee-paid-at" class="tm-label">
                Paid date <span class="tm-required">*</span>
            </label>
            <input
                id="ee-paid-at"
                name="paid_at"
                type="date"
                class="tm-input"
                x-model="editDraft.paid_at"
                required
            />
        </div>

        <div class="tm-field tm-field--full">
            <label for="ee-description" class="tm-label">Description</label>
            <textarea
                id="ee-description"
                name="description"
                rows="3"
                class="tm-input"
                x-model="editDraft.description"
                maxlength="5000"
            ></textarea>
        </div>
    </div>
</section>
