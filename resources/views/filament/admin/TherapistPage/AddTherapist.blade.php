
<div
        id="at-overlay"
        onclick="if(event.target===this)closeAddTherapist()"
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
        aria-labelledby="at-title"
    >
        <div style="
            width:100%;
            max-width:680px;
            background:#fff;
            border-radius:1.25rem;
            border:1px solid #e5e7eb;
            box-shadow:0 24px 60px rgba(15,23,42,0.15);
            overflow:hidden;
            animation:atSlideIn 0.2s ease;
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
                    <h2 id="at-title" style="margin:0;font-size:1.05rem;font-weight:700;color:#111827;">
                        Add new therapist
                    </h2>
                    <p style="margin:0.2rem 0 0;font-size:0.82rem;color:#6b7280;">
                        Fill in the details below to create a new therapist account.
                    </p>
                </div>
                <button
                    onclick="closeAddTherapist()"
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
            <form id="at-form" wire:submit="createTherapist" novalidate>

                {{-- ── SECTION 1: Account credentials ── --}}
                <div style="padding:1.1rem 1.5rem 0;">
                    <p style="font-size:0.63rem;font-weight:700;letter-spacing:0.13em;text-transform:uppercase;color:#9ca3af;margin:0 0 0.8rem;">
                        Account credentials
                    </p>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.85rem 1.1rem;">

                        {{-- Email --}}
                        <div style="display:flex;flex-direction:column;gap:0.3rem;">
                            <label for="at-email" style="font-size:0.78rem;font-weight:600;color:#374151;">
                                Email address <span style="color:#ef4444;">*</span>
                            </label>
                            <input
                                id="at-email" name="email" type="email"
                                wire:model.blur="createData.email"
                                placeholder="doctor@clinic.com" required autocomplete="off"
                                class="@error('createData.email') border-red-500 @enderror"
                                style="height:2.5rem;padding:0 0.85rem;border:1px solid {{ $errors->has('createData.email') ? '#ef4444' : '#d1d5db' }};border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;transition:border-color 0.15s,box-shadow 0.15s;"
                                onfocus="this.style.borderColor='#3e6ab3';this.style.boxShadow='0 0 0 3px rgba(62,106,179,0.12)'"
                                onblur="this.style.borderColor='{{ $errors->has('createData.email') ? '#ef4444' : '#d1d5db' }}';this.style.boxShadow='none'"
                            />
                            @error('createData.email')
                                <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                            @enderror
                        </div>

                        {{-- Password --}}
                        <div style="display:flex;flex-direction:column;gap:0.3rem;">
                            <label for="at-password" style="font-size:0.78rem;font-weight:600;color:#374151;">
                                Password <span style="color:#ef4444;">*</span>
                            </label>
                            <div style="position:relative;">
                                <input
                                    id="at-password" name="password" type="password"
                                    wire:model.blur="createData.password"
                                    placeholder="Min. 8 characters" required autocomplete="new-password"
                                    class="@error('createData.password') border-red-500 @enderror"
                                    style="height:2.5rem;padding:0 2.6rem 0 0.85rem;border:1px solid {{ $errors->has('createData.password') ? '#ef4444' : '#d1d5db' }};border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;transition:border-color 0.15s,box-shadow 0.15s;"
                                    onfocus="this.style.borderColor='#3e6ab3';this.style.boxShadow='0 0 0 3px rgba(62,106,179,0.12)'"
                                    onblur="this.style.borderColor='{{ $errors->has('createData.password') ? '#ef4444' : '#d1d5db' }}';this.style.boxShadow='none'"
                                />
                                <button
                                    type="button" onclick="atTogglePw()"
                                    aria-label="Toggle password"
                                    style="position:absolute;right:0.75rem;top:50%;transform:translateY(-50%);border:none;background:none;cursor:pointer;color:#9ca3af;padding:0;display:flex;align-items:center;"
                                >
                                    <svg id="at-pw-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M1.5 12s4-7.5 10.5-7.5S22.5 12 22.5 12s-4 7.5-10.5 7.5S1.5 12 1.5 12z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                </button>
                            </div>
                            @error('createData.password')
                                <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                            @enderror
                        </div>

                    </div>
                </div>

                <div style="height:1px;background:#f1f5f9;margin:1.1rem 1.5rem 0;"></div>

                {{-- ── SECTION 2: Personal information ── --}}
                <div style="padding:1.1rem 1.5rem 0;">
                    <p style="font-size:0.63rem;font-weight:700;letter-spacing:0.13em;text-transform:uppercase;color:#9ca3af;margin:0 0 0.8rem;">
                        Personal information
                    </p>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.85rem 1.1rem;">

                        {{-- First name --}}
                        <div style="display:flex;flex-direction:column;gap:0.3rem;">
                            <label for="at-first-name" style="font-size:0.78rem;font-weight:600;color:#374151;">
                                First name <span style="color:#ef4444;">*</span>
                            </label>
                            <input
                                id="at-first-name" name="first_name" type="text"
                                wire:model.blur="createData.first_name"
                                placeholder="Jane" required
                                class="@error('createData.first_name') border-red-500 @enderror"
                                style="height:2.5rem;padding:0 0.85rem;border:1px solid {{ $errors->has('createData.first_name') ? '#ef4444' : '#d1d5db' }};border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;transition:border-color 0.15s,box-shadow 0.15s;"
                                onfocus="this.style.borderColor='#3e6ab3';this.style.boxShadow='0 0 0 3px rgba(62,106,179,0.12)'"
                                onblur="this.style.borderColor='{{ $errors->has('createData.first_name') ? '#ef4444' : '#d1d5db' }}';this.style.boxShadow='none'"
                            />
                            @error('createData.first_name')
                                <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                            @enderror
                        </div>

                        {{-- Last name --}}
                        <div style="display:flex;flex-direction:column;gap:0.3rem;">
                            <label for="at-last-name" style="font-size:0.78rem;font-weight:600;color:#374151;">
                                Last name <span style="color:#ef4444;">*</span>
                            </label>
                            <input
                                id="at-last-name" name="last_name" type="text"
                                wire:model.blur="createData.last_name"
                                placeholder="Doe" required
                                class="@error('createData.last_name') border-red-500 @enderror"
                                style="height:2.5rem;padding:0 0.85rem;border:1px solid {{ $errors->has('createData.last_name') ? '#ef4444' : '#d1d5db' }};border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;transition:border-color 0.15s,box-shadow 0.15s;"
                                onfocus="this.style.borderColor='#3e6ab3';this.style.boxShadow='0 0 0 3px rgba(62,106,179,0.12)'"
                                onblur="this.style.borderColor='{{ $errors->has('createData.last_name') ? '#ef4444' : '#d1d5db' }}';this.style.boxShadow='none'"
                            />
                            @error('createData.last_name')
                                <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                            @enderror
                        </div>

                        {{-- Middle name (optional) --}}
                        <div style="display:flex;flex-direction:column;gap:0.3rem;grid-column:1/-1;">
                            <label for="at-middle-name" style="font-size:0.78rem;font-weight:600;color:#374151;">
                                Middle name <span style="font-weight:400;color:#9ca3af;">(optional)</span>
                            </label>
                            <input
                                id="at-middle-name" name="middle_name" type="text"
                                wire:model.blur="createData.middle_name"
                                placeholder="Middle name"
                                class="@error('createData.middle_name') border-red-500 @enderror"
                                style="height:2.5rem;padding:0 0.85rem;border:1px solid {{ $errors->has('createData.middle_name') ? '#ef4444' : '#d1d5db' }};border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;transition:border-color 0.15s,box-shadow 0.15s;"
                                onfocus="this.style.borderColor='#3e6ab3';this.style.boxShadow='0 0 0 3px rgba(62,106,179,0.12)'"
                                onblur="this.style.borderColor='{{ $errors->has('createData.middle_name') ? '#ef4444' : '#d1d5db' }}';this.style.boxShadow='none'"
                            />
                            @error('createData.middle_name')
                                <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                            @enderror
                        </div>

                        {{-- Phone --}}
                        <div style="display:flex;flex-direction:column;gap:0.3rem;">
                            <label for="at-phone" style="font-size:0.78rem;font-weight:600;color:#374151;">
                                Phone number <span style="color:#ef4444;">*</span>
                            </label>
                            <input
                                id="at-phone" name="phone" type="tel"
                                wire:model.blur="createData.phone"
                                placeholder="+1 (555) 000-0000"
                                required
                                class="@error('createData.phone') border-red-500 @enderror"
                                style="height:2.5rem;padding:0 0.85rem;border:1px solid {{ $errors->has('createData.phone') ? '#ef4444' : '#d1d5db' }};border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;transition:border-color 0.15s,box-shadow 0.15s;"
                                onfocus="this.style.borderColor='#3e6ab3';this.style.boxShadow='0 0 0 3px rgba(62,106,179,0.12)'"
                                onblur="this.style.borderColor='{{ $errors->has('createData.phone') ? '#ef4444' : '#d1d5db' }}';this.style.boxShadow='none'"
                            />
                            @error('createData.phone')
                                <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                            @enderror
                        </div>

                        {{-- Date of birth --}}
                        <div style="display:flex;flex-direction:column;gap:0.3rem;">
                            <label for="at-dob" style="font-size:0.78rem;font-weight:600;color:#374151;">
                                Date of birth <span style="color:#ef4444;">*</span>
                            </label>
                            <input
                                id="at-dob" name="dob" type="date" required
                                max="{{ now()->format('Y-m-d') }}"
                                wire:model.blur="createData.dob"
                                class="@error('createData.dob') border-red-500 @enderror"
                                style="height:2.5rem;padding:0 0.85rem;border:1px solid {{ $errors->has('createData.dob') ? '#ef4444' : '#d1d5db' }};border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;transition:border-color 0.15s,box-shadow 0.15s;"
                                onfocus="this.style.borderColor='#3e6ab3';this.style.boxShadow='0 0 0 3px rgba(62,106,179,0.12)'"
                                onblur="this.style.borderColor='{{ $errors->has('createData.dob') ? '#ef4444' : '#d1d5db' }}';this.style.boxShadow='none'"
                            />
                            @error('createData.dob')
                                <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                            @enderror
                        </div>

                    </div>
                </div>

                <div style="height:1px;background:#f1f5f9;margin:1.1rem 1.5rem 0;"></div>

                {{-- ── SECTION 3: Professional ── --}}
                <div style="padding:1.1rem 1.5rem 0;">
                    <p style="font-size:0.63rem;font-weight:700;letter-spacing:0.13em;text-transform:uppercase;color:#9ca3af;margin:0 0 0.8rem;">
                        Professional details
                    </p>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.85rem 1.1rem;">

                        {{-- Therapist type --}}
                        <div style="display:flex;flex-direction:column;gap:0.3rem;">
                            <label for="at-type" style="font-size:0.78rem;font-weight:600;color:#374151;">
                                Therapist type <span style="color:#ef4444;">*</span>
                            </label>
                            <select
                                id="at-type" name="type" required
                                wire:model.blur="createData.type"
                                class="@error('createData.type') border-red-500 @enderror"
                                style="height:2.5rem;padding:0 0.85rem;border:1px solid {{ $errors->has('createData.type') ? '#ef4444' : '#d1d5db' }};border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;cursor:pointer;transition:border-color 0.15s;"
                                onfocus="this.style.borderColor='#3e6ab3'"
                                onblur="this.style.borderColor='{{ $errors->has('createData.type') ? '#ef4444' : '#d1d5db' }}'"
                            >
                                <option value="" disabled selected>Select type…</option>
                                <option value="Physical Therapist">Physical Therapist</option>
                            </select>
                            @error('createData.type')
                                <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                            @enderror
                        </div>

                        {{-- License number --}}
                        <div style="display:flex;flex-direction:column;gap:0.3rem;">
                            <label for="at-license-nb" style="font-size:0.78rem;font-weight:600;color:#374151;">
                                License number
                            </label>
                            <input
                                id="at-license-nb" name="license_nb" type="text"
                                wire:model.blur="createData.license_nb"
                                placeholder="e.g. PT-2024-00123"
                                class="@error('createData.license_nb') border-red-500 @enderror"
                                style="height:2.5rem;padding:0 0.85rem;border:1px solid {{ $errors->has('createData.license_nb') ? '#ef4444' : '#d1d5db' }};border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;transition:border-color 0.15s,box-shadow 0.15s;"
                                onfocus="this.style.borderColor='#3e6ab3';this.style.boxShadow='0 0 0 3px rgba(62,106,179,0.12)'"
                                onblur="this.style.borderColor='{{ $errors->has('createData.license_nb') ? '#ef4444' : '#d1d5db' }}';this.style.boxShadow='none'"
                            />
                            @error('createData.license_nb')
                                <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                            @enderror
                        </div>

                        {{-- Clinic address --}}
                        <div style="display:flex;flex-direction:column;gap:0.3rem;grid-column:1/-1;">
                            <label for="at-clinic-address" style="font-size:0.78rem;font-weight:600;color:#374151;">
                                Clinic address
                            </label>
                            <input
                                id="at-clinic-address" name="clinic_address" type="text"
                                wire:model.blur="createData.clinic_address"
                                placeholder="123 Main St, City, State"
                                class="@error('createData.clinic_address') border-red-500 @enderror"
                                style="height:2.5rem;padding:0 0.85rem;border:1px solid {{ $errors->has('createData.clinic_address') ? '#ef4444' : '#d1d5db' }};border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;transition:border-color 0.15s,box-shadow 0.15s;"
                                onfocus="this.style.borderColor='#3e6ab3';this.style.boxShadow='0 0 0 3px rgba(62,106,179,0.12)'"
                                onblur="this.style.borderColor='{{ $errors->has('createData.clinic_address') ? '#ef4444' : '#d1d5db' }}';this.style.boxShadow='none'"
                            />
                            @error('createData.clinic_address')
                                <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                            @enderror
                        </div>

                    </div>
                </div>

                <div style="height:1px;background:#f1f5f9;margin:1.1rem 1.5rem 0;"></div>

                {{-- ── SECTION 4: Subscription ── --}}
                <div style="padding:1.1rem 1.5rem 0;">
                    <p style="font-size:0.63rem;font-weight:700;letter-spacing:0.13em;text-transform:uppercase;color:#9ca3af;margin:0 0 0.8rem;">
                        Subscription
                    </p>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.85rem 1.1rem;">

                        {{-- Subscription plan --}}
                        <div style="display:flex;flex-direction:column;gap:0.3rem;">
                            <label for="at-plan" style="font-size:0.78rem;font-weight:600;color:#374151;">
                                Plan <span style="color:#ef4444;">*</span>
                            </label>
                            <select
                                id="at-plan" name="plan_id" required
                                wire:model.blur="createData.plan_id"
                                class="@error('createData.plan_id') border-red-500 @enderror"
                                style="height:2.5rem;padding:0 0.85rem;border:1px solid {{ $errors->has('createData.plan_id') ? '#ef4444' : '#d1d5db' }};border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;cursor:pointer;transition:border-color 0.15s;"
                                onfocus="this.style.borderColor='#3e6ab3'"
                                onblur="this.style.borderColor='{{ $errors->has('createData.plan_id') ? '#ef4444' : '#d1d5db' }}'"
                            >
                                <option value="" disabled selected>Select plan…</option>
                                @foreach ($this->selectableSubscriptionPlans as $plan)
                                    <option value="{{ $plan->id }}">
                                        {{ ucfirst($plan->name) }} — ${{ number_format((float) $plan->price, 0) }} / mo
                                    </option>
                                @endforeach
                            </select>
                            @error('createData.plan_id')
                                <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                            @enderror
                        </div>

                        {{-- Subscription duration --}}
                        <div style="display:flex;flex-direction:column;gap:0.3rem;">
                            <label for="at-duration" style="font-size:0.78rem;font-weight:600;color:#374151;">
                                Duration <span style="color:#ef4444;">*</span>
                            </label>
                            <select
                                id="at-duration" name="duration_months" required
                                wire:model.blur="createData.duration_months"
                                class="@error('createData.duration_months') border-red-500 @enderror"
                                style="height:2.5rem;padding:0 0.85rem;border:1px solid {{ $errors->has('createData.duration_months') ? '#ef4444' : '#d1d5db' }};border-radius:0.6rem;font-size:0.875rem;color:#111827;background:#fff;outline:none;width:100%;box-sizing:border-box;cursor:pointer;transition:border-color 0.15s;"
                                onfocus="this.style.borderColor='#3e6ab3'"
                                onblur="this.style.borderColor='{{ $errors->has('createData.duration_months') ? '#ef4444' : '#d1d5db' }}'"
                            >
                                <option value="" disabled selected>Select duration…</option>
                                <option value="3">3 months</option>
                                <option value="6">6 months</option>
                                <option value="12">12 months</option>
                            </select>
                            @error('createData.duration_months')
                                <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                            @enderror
                        </div>

                    </div>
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
                        onclick="closeAddTherapist()"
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
                        id="at-submit"
                        type="submit"
                        wire:loading.attr="disabled"
                        wire:target="createTherapist"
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
                            <path d="M12 5v14M5 12h14"/>
                        </svg>
                        <span wire:loading.remove wire:target="createTherapist">Create therapist</span>
                        <span wire:loading wire:target="createTherapist">Creating…</span>
                    </button>
                </div>

            </form>
        </div>
    </div>

    <style>
        @keyframes atSlideIn {
            from { opacity:0; transform:translateY(-14px) scale(0.98); }
            to   { opacity:1; transform:translateY(0) scale(1); }
        }
        @keyframes atSpin {
            to { transform:rotate(360deg); }
        }
    </style>

