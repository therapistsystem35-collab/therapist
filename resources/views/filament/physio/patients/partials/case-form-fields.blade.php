@props(['idPrefix' => 'case'])

<div class="tm-grid">
    <div class="tm-field tm-field--full">
        <label for="{{ $idPrefix }}-title" class="tm-label">Case title <span class="tm-required">*</span></label>
        <input
            id="{{ $idPrefix }}-title"
            type="text"
            required
            wire:model.blur="caseForm.title"
            class="tm-input @error('caseForm.title') is-invalid @enderror"
            placeholder="e.g. Left knee rehabilitation"
        />
        @error('caseForm.title') <span class="tm-error">{{ $message }}</span> @enderror
    </div>

    <div class="tm-field">
        <label for="{{ $idPrefix }}-body-area" class="tm-label">Body area <span class="tm-required">*</span></label>
        <select
            id="{{ $idPrefix }}-body-area"
            required
            wire:model.blur="caseForm.body_area"
            class="tm-input @error('caseForm.body_area') is-invalid @enderror"
        >
            <option value="">Select body area</option>
            @foreach (['Neck', 'Shoulder', 'Elbow', 'Wrist', 'Hand', 'Upper Back', 'Lower Back', 'Hip', 'Knee', 'Ankle', 'Foot', 'Other'] as $bodyArea)
                <option value="{{ $bodyArea }}">{{ $bodyArea }}</option>
            @endforeach
        </select>
        @error('caseForm.body_area') <span class="tm-error">{{ $message }}</span> @enderror
    </div>

    <div class="tm-field">
        <label for="{{ $idPrefix }}-severity" class="tm-label">Severity</label>
        <select
            id="{{ $idPrefix }}-severity"
            wire:model.blur="caseForm.severity"
            class="tm-input @error('caseForm.severity') is-invalid @enderror"
        >
            <option value="">—</option>
            <option value="mild">Mild</option>
            <option value="moderate">Moderate</option>
            <option value="severe">Severe</option>
        </select>
        @error('caseForm.severity') <span class="tm-error">{{ $message }}</span> @enderror
    </div>

    <div class="tm-field">
        <label for="{{ $idPrefix }}-injury-type" class="tm-label">Case type / injury type</label>
        <input
            id="{{ $idPrefix }}-injury-type"
            type="text"
            wire:model.blur="caseForm.injury_type"
            class="tm-input @error('caseForm.injury_type') is-invalid @enderror"
            placeholder="e.g. ACL tear"
        />
        @error('caseForm.injury_type') <span class="tm-error">{{ $message }}</span> @enderror
    </div>

    <div class="tm-field">
        <label for="{{ $idPrefix }}-injury-date" class="tm-label">Start date <span class="tm-required">*</span></label>
        <input
            id="{{ $idPrefix }}-injury-date"
            type="date"
            required
            max="{{ now()->toDateString() }}"
            wire:model.blur="caseForm.injury_date"
            class="tm-input @error('caseForm.injury_date') is-invalid @enderror"
        />
        @error('caseForm.injury_date') <span class="tm-error">{{ $message }}</span> @enderror
    </div>

    <div class="tm-field">
        <label for="{{ $idPrefix }}-cause" class="tm-label">Cause</label>
        <input
            id="{{ $idPrefix }}-cause"
            type="text"
            wire:model.blur="caseForm.cause"
            class="tm-input @error('caseForm.cause') is-invalid @enderror"
            placeholder="e.g. Sports injury"
        />
        @error('caseForm.cause') <span class="tm-error">{{ $message }}</span> @enderror
    </div>

    @if ($showStatus ?? false)
        <div class="tm-field">
            <label for="{{ $idPrefix }}-status" class="tm-label">Status <span class="tm-required">*</span></label>
            <select
                id="{{ $idPrefix }}-status"
                required
                wire:model.live="caseForm.status"
                class="tm-input @error('caseForm.status') is-invalid @enderror"
            >
                <option value="active">Active</option>
                <option value="on_hold">On hold</option>
                <option value="closed">Closed</option>
            </select>
            @error('caseForm.status') <span class="tm-error">{{ $message }}</span> @enderror
        </div>

        <div class="tm-field" x-show="$wire.caseForm.status === 'closed'" x-cloak>
            <label for="{{ $idPrefix }}-end-date" class="tm-label">End date</label>
            <input
                id="{{ $idPrefix }}-end-date"
                type="date"
                wire:model.blur="caseForm.end_date"
                class="tm-input @error('caseForm.end_date') is-invalid @enderror"
            />
            @error('caseForm.end_date') <span class="tm-error">{{ $message }}</span> @enderror
        </div>

        <div class="tm-field tm-field--full">
            <label for="{{ $idPrefix }}-discharge-summary" class="tm-label">Discharge Summary</label>
            <textarea
                id="{{ $idPrefix }}-discharge-summary"
                rows="2"
                wire:model.blur="caseForm.discharge_summary"
                class="tm-input @error('caseForm.discharge_summary') is-invalid @enderror"
                placeholder="Optional discharge summary"
            ></textarea>
            @error('caseForm.discharge_summary') <span class="tm-error">{{ $message }}</span> @enderror
        </div>
    @endif

    <div class="tm-field tm-field--full">
        <label for="{{ $idPrefix }}-diagnose" class="tm-label">Diagnosis</label>
        <textarea
            id="{{ $idPrefix }}-diagnose"
            rows="2"
            wire:model.blur="caseForm.diagnose"
            class="tm-input @error('caseForm.diagnose') is-invalid @enderror"
            placeholder="Clinical diagnosis"
        ></textarea>
        @error('caseForm.diagnose') <span class="tm-error">{{ $message }}</span> @enderror
    </div>

    <div class="tm-field tm-field--full">
        <label for="{{ $idPrefix }}-notes" class="tm-label">Notes</label>
        <textarea
            id="{{ $idPrefix }}-notes"
            rows="2"
            wire:model.blur="caseForm.notes"
            class="tm-input @error('caseForm.notes') is-invalid @enderror"
            placeholder="Additional notes"
        ></textarea>
        @error('caseForm.notes') <span class="tm-error">{{ $message }}</span> @enderror
    </div>
</div>
