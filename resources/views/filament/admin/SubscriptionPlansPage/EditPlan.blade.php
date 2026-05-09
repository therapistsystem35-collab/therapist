<div
    id="ep-overlay"
    onclick="if(event.target===this)closeEditPlan()"
    style="
        display:none;
        position:fixed;
        inset:0;
        z-index:9999;
        background:rgba(15,23,42,0.55);
        backdrop-filter:blur(4px);
        align-items:flex-start;
        justify-content:center;
        padding:2rem 1rem;
        overflow-y:auto;
    "
    role="dialog"
    aria-modal="true"
    aria-labelledby="ep-title"
>
    <div style="
        width:100%;
        max-width:760px;
        background:#fff;
        border-radius:1.25rem;
        border:1px solid #e5e7eb;
        box-shadow:0 24px 60px rgba(15,23,42,0.15);
        overflow:hidden;
        animation:epSlideIn 0.2s ease;
        margin:auto;
    ">

        {{-- HEADER --}}
        <div style="
            display:flex;align-items:center;justify-content:space-between;
            padding:1.25rem 1.5rem 1rem;
            border-bottom:1px solid #f1f5f9;
            background:#f8fafc;
        ">
            <div>
                <h2 id="ep-title" style="margin:0;font-size:1.05rem;font-weight:700;color:#111827;">
                    Edit subscription plan
                </h2>
                <p style="margin:0.2rem 0 0;font-size:0.82rem;color:#6b7280;">
                    Update pricing, limits, and availability for
                    <strong style="color:#374151;">{{ $editData['name'] !== '' ? $editData['name'] : '—' }}</strong>.
                </p>
            </div>
            <button
                onclick="closeEditPlan()"
                type="button"
                aria-label="Close"
                style="
                    width:2.2rem;height:2.2rem;border:none;border-radius:0.6rem;
                    background:transparent;cursor:pointer;color:#6b7280;
                    display:flex;align-items:center;justify-content:center;
                    flex-shrink:0;
                "
                onmouseover="this.style.background='#f1f5f9'"
                onmouseout="this.style.background='transparent'"
            >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M18 6 6 18M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- FORM --}}
        <form id="ep-form" wire:submit="updatePlan" novalidate>

            {{-- ── SECTION 1: Identity & pricing ── --}}
            <div style="padding:1.1rem 1.5rem 0;">
                <p style="font-size:0.63rem;font-weight:700;letter-spacing:0.13em;text-transform:uppercase;color:#9ca3af;margin:0 0 0.8rem;">
                    Plan identity & pricing
                </p>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.85rem 1.1rem;">

                    {{-- Name --}}
                    <div style="display:flex;flex-direction:column;gap:0.3rem;grid-column:1/-1;">
                        <label for="ep-name" style="font-size:0.78rem;font-weight:600;color:#374151;">
                            Plan name <span style="color:#ef4444;">*</span>
                        </label>
                        <input
                            id="ep-name" name="name" type="text"
                            wire:model.defer="editData.name"
                            placeholder="e.g. Professional" required maxlength="255"
                            style="height:2.5rem;padding:0 0.85rem;border:1px solid #d1d5db;border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;transition:border-color 0.15s,box-shadow 0.15s;"
                            onfocus="this.style.borderColor='#3e6ab3';this.style.boxShadow='0 0 0 3px rgba(62,106,179,0.12)'"
                            onblur="this.style.borderColor='#d1d5db';this.style.boxShadow='none'"
                        />
                        @error('editData.name')
                            <span style="font-size:0.73rem;color:#ef4444;">{{ $message }}</span>
                        @enderror
                    </div>

                    {{-- Price --}}
                    <div style="display:flex;flex-direction:column;gap:0.3rem;">
                        <label for="ep-price" style="font-size:0.78rem;font-weight:600;color:#374151;">
                            Price <span style="color:#ef4444;">*</span>
                        </label>
                        <input
                            id="ep-price" name="price" type="number" step="0.01" min="0"
                            wire:model.defer="editData.price"
                            placeholder="49.00" required
                            style="height:2.5rem;padding:0 0.85rem;border:1px solid #d1d5db;border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;transition:border-color 0.15s,box-shadow 0.15s;"
                            onfocus="this.style.borderColor='#3e6ab3';this.style.boxShadow='0 0 0 3px rgba(62,106,179,0.12)'"
                            onblur="this.style.borderColor='#d1d5db';this.style.boxShadow='none'"
                        />
                        @error('editData.price')
                            <span style="font-size:0.73rem;color:#ef4444;">{{ $message }}</span>
                        @enderror
                    </div>

                    {{-- Currency --}}
                    <div style="display:flex;flex-direction:column;gap:0.3rem;">
                        <label for="ep-currency" style="font-size:0.78rem;font-weight:600;color:#374151;">
                            Currency <span style="color:#ef4444;">*</span>
                        </label>
                        <input
                            id="ep-currency" name="currency" type="text"
                            wire:model.defer="editData.currency"
                            placeholder="USD" required maxlength="3" minlength="3"
                            style="height:2.5rem;padding:0 0.85rem;border:1px solid #d1d5db;border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;text-transform:uppercase;transition:border-color 0.15s,box-shadow 0.15s;"
                            onfocus="this.style.borderColor='#3e6ab3';this.style.boxShadow='0 0 0 3px rgba(62,106,179,0.12)'"
                            onblur="this.style.borderColor='#d1d5db';this.style.boxShadow='none'"
                        />
                        @error('editData.currency')
                            <span style="font-size:0.73rem;color:#ef4444;">{{ $message }}</span>
                        @enderror
                    </div>

                    {{-- Billing cycle --}}
                    <div style="display:flex;flex-direction:column;gap:0.3rem;">
                        <label for="ep-cycle" style="font-size:0.78rem;font-weight:600;color:#374151;">
                            Billing cycle <span style="color:#ef4444;">*</span>
                        </label>
                        <select
                            id="ep-cycle" name="billing_cycle" required
                            wire:model.defer="editData.billing_cycle"
                            style="height:2.5rem;padding:0 0.85rem;border:1px solid #d1d5db;border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;cursor:pointer;transition:border-color 0.15s;"
                            onfocus="this.style.borderColor='#3e6ab3'"
                            onblur="this.style.borderColor='#d1d5db'"
                        >
                            <option value="" disabled>Select cycle…</option>
                            @foreach ($this->billingCycleOptions as $option)
                                <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                            @endforeach
                        </select>
                        @error('editData.billing_cycle')
                            <span style="font-size:0.73rem;color:#ef4444;">{{ $message }}</span>
                        @enderror
                    </div>

                    {{-- Sort order --}}
                    <div style="display:flex;flex-direction:column;gap:0.3rem;">
                        <label for="ep-sort" style="font-size:0.78rem;font-weight:600;color:#374151;">
                            Sort order
                        </label>
                        <input
                            id="ep-sort" name="sort_order" type="number" min="0"
                            wire:model.defer="editData.sort_order"
                            placeholder="0"
                            style="height:2.5rem;padding:0 0.85rem;border:1px solid #d1d5db;border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;transition:border-color 0.15s,box-shadow 0.15s;"
                            onfocus="this.style.borderColor='#3e6ab3';this.style.boxShadow='0 0 0 3px rgba(62,106,179,0.12)'"
                            onblur="this.style.borderColor='#d1d5db';this.style.boxShadow='none'"
                        />
                        @error('editData.sort_order')
                            <span style="font-size:0.73rem;color:#ef4444;">{{ $message }}</span>
                        @enderror
                    </div>

                </div>
            </div>

            <div style="height:1px;background:#f1f5f9;margin:1.1rem 1.5rem 0;"></div>

            {{-- ── SECTION 2: Feature limits ── --}}
            <div style="padding:1.1rem 1.5rem 0;">
                <p style="font-size:0.63rem;font-weight:700;letter-spacing:0.13em;text-transform:uppercase;color:#9ca3af;margin:0 0 0.8rem;">
                    Feature limits
                </p>
                <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0.85rem 1.1rem;">

                    @php
                        $epLimits = [
                            ['id' => 'ep-max-patients', 'name' => 'max_patients', 'label' => 'Max patients'],
                            ['id' => 'ep-max-documents', 'name' => 'max_documents', 'label' => 'Max documents'],
                            ['id' => 'ep-max-templates', 'name' => 'max_templates', 'label' => 'Max templates'],
                            ['id' => 'ep-max-storage', 'name' => 'max_storage_mb', 'label' => 'Max storage (MB)'],
                            ['id' => 'ep-max-sessions', 'name' => 'max_workout_sessions_per_month', 'label' => 'Max workout sessions / month'],
                        ];
                    @endphp

                    @foreach ($epLimits as $field)
                        <div style="display:flex;flex-direction:column;gap:0.3rem;">
                            <label for="{{ $field['id'] }}" style="font-size:0.78rem;font-weight:600;color:#374151;">
                                {{ $field['label'] }} <span style="color:#ef4444;">*</span>
                            </label>
                            <input
                                id="{{ $field['id'] }}" name="{{ $field['name'] }}" type="number" min="0"
                                wire:model.defer="editData.{{ $field['name'] }}"
                                required
                                style="height:2.5rem;padding:0 0.85rem;border:1px solid #d1d5db;border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;transition:border-color 0.15s,box-shadow 0.15s;"
                                onfocus="this.style.borderColor='#3e6ab3';this.style.boxShadow='0 0 0 3px rgba(62,106,179,0.12)'"
                                onblur="this.style.borderColor='#d1d5db';this.style.boxShadow='none'"
                            />
                            @error('editData.'.$field['name'])
                                <span style="font-size:0.73rem;color:#ef4444;">{{ $message }}</span>
                            @enderror
                        </div>
                    @endforeach

                </div>
            </div>

            <div style="height:1px;background:#f1f5f9;margin:1.1rem 1.5rem 0;"></div>

            {{-- ── SECTION 3: Description & status ── --}}
            <div style="padding:1.1rem 1.5rem 0;">
                <p style="font-size:0.63rem;font-weight:700;letter-spacing:0.13em;text-transform:uppercase;color:#9ca3af;margin:0 0 0.8rem;">
                    Description & status
                </p>

                {{-- Description --}}
                <div style="display:flex;flex-direction:column;gap:0.3rem;margin-bottom:0.85rem;">
                    <label for="ep-desc" style="font-size:0.78rem;font-weight:600;color:#374151;">
                        Description
                    </label>
                    <textarea
                        id="ep-desc" name="desc" rows="3"
                        wire:model.defer="editData.desc"
                        placeholder="Short description shown to subscribers (optional)"
                        style="padding:0.55rem 0.85rem;border:1px solid #d1d5db;border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;resize:vertical;min-height:5rem;font-family:inherit;transition:border-color 0.15s,box-shadow 0.15s;"
                        onfocus="this.style.borderColor='#3e6ab3';this.style.boxShadow='0 0 0 3px rgba(62,106,179,0.12)'"
                        onblur="this.style.borderColor='#d1d5db';this.style.boxShadow='none'"
                    ></textarea>
                    @error('editData.desc')
                        <span style="font-size:0.73rem;color:#ef4444;">{{ $message }}</span>
                    @enderror
                </div>

                {{-- Active toggle --}}
                <label for="ep-active" style="display:flex;align-items:center;gap:0.55rem;cursor:pointer;user-select:none;">
                    <input
                        id="ep-active" name="is_active" type="checkbox"
                        wire:model.defer="editData.is_active"
                        style="width:1.05rem;height:1.05rem;cursor:pointer;accent-color:#3e6ab3;"
                    />
                    <span style="font-size:0.85rem;font-weight:600;color:#374151;">
                        Plan is active and visible to subscribers
                    </span>
                </label>
            </div>

            {{-- FOOTER --}}
            <div style="
                display:flex;align-items:center;justify-content:flex-end;gap:0.75rem;
                padding:1.25rem 1.5rem;
                margin-top:1.25rem;
                border-top:1px solid #f1f5f9;
                background:#f8fafc;
            ">
                <button
                    type="button"
                    onclick="closeEditPlan()"
                    style="
                        height:2.5rem;padding:0 1.2rem;
                        border:1px solid #d1d5db;border-radius:0.65rem;
                        background:#fff;color:#374151;
                        font-size:0.875rem;font-weight:600;cursor:pointer;
                        transition:background 0.15s;
                    "
                    onmouseover="this.style.background='#f9fafb'"
                    onmouseout="this.style.background='#fff'"
                >
                    Cancel
                </button>
                <button
                    id="ep-submit"
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="updatePlan"
                    style="
                        height:2.5rem;padding:0 1.25rem;
                        border:1px solid #3e6ab3;border-radius:0.65rem;
                        background:#3e6ab3;color:#fff;
                        font-size:0.875rem;font-weight:600;cursor:pointer;
                        display:inline-flex;align-items:center;gap:0.45rem;
                        transition:background 0.15s;
                    "
                    onmouseover="this.style.background='#2f55a0'"
                    onmouseout="this.style.background='#3e6ab3'"
                >
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <path d="M5 12l5 5L20 7"/>
                    </svg>
                    <span wire:loading.remove wire:target="updatePlan">Save changes</span>
                    <span wire:loading wire:target="updatePlan">Saving…</span>
                </button>
            </div>

        </form>
    </div>
</div>

<style>
    @keyframes epSlideIn {
        from { opacity:0; transform:translateY(-14px) scale(0.98); }
        to   { opacity:1; transform:translateY(0) scale(1); }
    }
</style>
