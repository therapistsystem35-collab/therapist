<section class="tm-section">
    <h3 class="tm-section__title">Expense details</h3>
    <div class="tm-grid">
        <div class="tm-field tm-field--full">
            <label for="ce-category" class="tm-label">
                Category <span class="tm-required">*</span>
            </label>
            <select
                id="ce-category"
                name="expense_category_id"
                class="tm-input @error('createData.expense_category_id') is-invalid @enderror"
                wire:model.blur="createData.expense_category_id"
                required
            >
                <option value="">— Select —</option>
                @foreach ($this->activeCategories as $category)
                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
            </select>
            @error('createData.expense_category_id')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field tm-field--full">
            <label for="ce-payee" class="tm-label">
                Payee <span class="tm-required">*</span>
            </label>
            <input
                id="ce-payee"
                name="payee"
                type="text"
                class="tm-input @error('createData.payee') is-invalid @enderror"
                wire:model.blur="createData.payee"
                placeholder="Cloudflare, Twilio, freelancer…"
                required
                maxlength="255"
            />
            @error('createData.payee')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="ce-amount" class="tm-label">
                Amount (USD) <span class="tm-required">*</span>
            </label>
            <input
                id="ce-amount"
                name="amount"
                type="number"
                step="0.01"
                min="0.01"
                class="tm-input @error('createData.amount') is-invalid @enderror"
                wire:model.blur="createData.amount"
                required
            />
            @error('createData.amount')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="ce-paid-at" class="tm-label">
                Paid date <span class="tm-required">*</span>
            </label>
            <input
                id="ce-paid-at"
                name="paid_at"
                type="date"
                class="tm-input @error('createData.paid_at') is-invalid @enderror"
                wire:model.blur="createData.paid_at"
                required
            />
            @error('createData.paid_at')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field tm-field--full">
            <label for="ce-description" class="tm-label">
                Description
                <span class="tm-hint">Optional</span>
            </label>
            <textarea
                id="ce-description"
                name="description"
                rows="3"
                class="tm-input @error('createData.description') is-invalid @enderror"
                wire:model.blur="createData.description"
                maxlength="5000"
                placeholder="Invoice notes, plan tier, billing period…"
            ></textarea>
            @error('createData.description')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>
    </div>
</section>
