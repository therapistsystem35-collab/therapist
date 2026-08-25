@props(['idPrefix' => 'case'])

@once
    <script>
        window.theralinkCatalogTypeahead = function (items, wirePath) {
            return {
                items: Array.isArray(items) ? items : [],
                wirePath: String(wirePath || ''),
                q: '',
                open: false,
                active: 0,
                get matches() {
                    const q = this.q.trim().toLowerCase();
                    if (q.length < 1) {
                        return [];
                    }

                    const starts = [];
                    const contains = [];

                    for (const item of this.items) {
                        const lower = String(item).toLowerCase();
                        if (lower.startsWith(q)) {
                            starts.push(item);
                        } else if (lower.includes(q)) {
                            contains.push(item);
                        }
                    }

                    return starts.concat(contains).slice(0, 8);
                },
                init() {
                    this.q = this.$refs.catalogInput ? this.$refs.catalogInput.value : '';
                },
                onInput(event) {
                    this.q = event.target.value;
                    this.open = this.q.trim().length > 0;
                    this.active = 0;
                },
                onFocus() {
                    this.open = this.q.trim().length > 0;
                },
                closeIfLeft(event) {
                    if (! this.$el.contains(event.relatedTarget)) {
                        this.open = false;
                    }
                },
                select(value) {
                    this.q = value;
                    this.open = false;
                    if (this.$refs.catalogInput) {
                        this.$refs.catalogInput.value = value;
                    }
                    this.$wire.set(this.wirePath, value);
                },
                move(delta) {
                    const count = this.matches.length;
                    if (! count) {
                        return;
                    }
                    this.active = (this.active + delta + count) % count;
                },
                pickActive(event) {
                    if (! this.open || this.matches.length === 0) {
                        return;
                    }
                    event.preventDefault();
                    this.select(this.matches[this.active] ?? this.matches[0]);
                },
            };
        };
    </script>
@endonce

<div class="tm-grid">
    <div class="tm-field">
        <label for="{{ $idPrefix }}-title" class="tm-label">Case title <span class="tm-required">*</span></label>
        <div
            class="tm-typeahead"
            data-catalog-wire-path="caseForm.title"
            x-data="theralinkCatalogTypeahead({{ \Illuminate\Support\Js::from(\App\Domains\Injuries\Support\PhysiotherapyCaseTitles::values()) }}, {{ \Illuminate\Support\Js::from('caseForm.title') }})"
            x-on:mousedown.outside="open = false"
            x-on:focusout="closeIfLeft($event)"
        >
            <input
                id="{{ $idPrefix }}-title"
                type="text"
                required
                autocomplete="off"
                role="combobox"
                aria-autocomplete="list"
                aria-controls="{{ $idPrefix }}-title-suggestions"
                x-ref="catalogInput"
                x-bind:aria-expanded="Boolean(open && matches.length)"
                wire:model.blur="caseForm.title"
                class="tm-input @error('caseForm.title') is-invalid @enderror"
                placeholder="e.g. Left knee rehabilitation"
                x-on:input="onInput($event)"
                x-on:focus="onFocus()"
                x-on:keydown.arrow-down.prevent="move(1)"
                x-on:keydown.arrow-up.prevent="move(-1)"
                x-on:keydown.enter="pickActive($event)"
                x-on:keydown.escape.stop="open = false"
            />
            <ul
                id="{{ $idPrefix }}-title-suggestions"
                class="tm-typeahead__list"
                role="listbox"
                wire:ignore
                x-cloak
                x-show="open && matches.length"
            >
                <template x-for="(title, index) in matches" :key="title">
                    <li role="presentation">
                        <button
                            type="button"
                            class="tm-typeahead__option"
                            role="option"
                            x-bind:class="{ 'is-active': index === active }"
                            x-bind:aria-selected="index === active"
                            x-on:mousedown.prevent="select(title)"
                            x-text="title"
                        ></button>
                    </li>
                </template>
            </ul>
        </div>
        @error('caseForm.title') <span class="tm-error">{{ $message }}</span> @enderror
    </div>

    <div class="tm-field">
        <label for="{{ $idPrefix }}-cause" class="tm-label">Cause</label>
        <div
            class="tm-typeahead"
            data-catalog-wire-path="caseForm.cause"
            x-data="theralinkCatalogTypeahead({{ \Illuminate\Support\Js::from(\App\Domains\Injuries\Support\PhysiotherapyCaseCauses::values()) }}, {{ \Illuminate\Support\Js::from('caseForm.cause') }})"
            x-on:mousedown.outside="open = false"
            x-on:focusout="closeIfLeft($event)"
        >
            <input
                id="{{ $idPrefix }}-cause"
                type="text"
                autocomplete="off"
                role="combobox"
                aria-autocomplete="list"
                aria-controls="{{ $idPrefix }}-cause-suggestions"
                x-ref="catalogInput"
                x-bind:aria-expanded="Boolean(open && matches.length)"
                wire:model.blur="caseForm.cause"
                class="tm-input @error('caseForm.cause') is-invalid @enderror"
                placeholder="e.g. Sports injury"
                x-on:input="onInput($event)"
                x-on:focus="onFocus()"
                x-on:keydown.arrow-down.prevent="move(1)"
                x-on:keydown.arrow-up.prevent="move(-1)"
                x-on:keydown.enter="pickActive($event)"
                x-on:keydown.escape.stop="open = false"
            />
            <ul
                id="{{ $idPrefix }}-cause-suggestions"
                class="tm-typeahead__list"
                role="listbox"
                wire:ignore
                x-cloak
                x-show="open && matches.length"
            >
                <template x-for="(item, index) in matches" :key="item">
                    <li role="presentation">
                        <button
                            type="button"
                            class="tm-typeahead__option"
                            role="option"
                            x-bind:class="{ 'is-active': index === active }"
                            x-bind:aria-selected="index === active"
                            x-on:mousedown.prevent="select(item)"
                            x-text="item"
                        ></button>
                    </li>
                </template>
            </ul>
        </div>
        @error('caseForm.cause') <span class="tm-error">{{ $message }}</span> @enderror
    </div>

    <div class="tm-grid tm-grid--names">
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
            <label for="{{ $idPrefix }}-injury-type" class="tm-label">Case type / injury type</label>
            <div
                class="tm-typeahead"
                data-catalog-wire-path="caseForm.injury_type"
                x-data="theralinkCatalogTypeahead({{ \Illuminate\Support\Js::from(\App\Domains\Injuries\Support\PhysiotherapyInjuryTypes::values()) }}, {{ \Illuminate\Support\Js::from('caseForm.injury_type') }})"
                x-on:mousedown.outside="open = false"
                x-on:focusout="closeIfLeft($event)"
            >
                <input
                    id="{{ $idPrefix }}-injury-type"
                    type="text"
                    autocomplete="off"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-controls="{{ $idPrefix }}-injury-type-suggestions"
                    x-ref="catalogInput"
                    x-bind:aria-expanded="Boolean(open && matches.length)"
                    wire:model.blur="caseForm.injury_type"
                    class="tm-input @error('caseForm.injury_type') is-invalid @enderror"
                    placeholder="e.g. ACL tear"
                    x-on:input="onInput($event)"
                    x-on:focus="onFocus()"
                    x-on:keydown.arrow-down.prevent="move(1)"
                    x-on:keydown.arrow-up.prevent="move(-1)"
                    x-on:keydown.enter="pickActive($event)"
                    x-on:keydown.escape.stop="open = false"
                />
                <ul
                    id="{{ $idPrefix }}-injury-type-suggestions"
                    class="tm-typeahead__list"
                    role="listbox"
                    wire:ignore
                    x-cloak
                    x-show="open && matches.length"
                >
                    <template x-for="(item, index) in matches" :key="item">
                        <li role="presentation">
                            <button
                                type="button"
                                class="tm-typeahead__option"
                                role="option"
                                x-bind:class="{ 'is-active': index === active }"
                                x-bind:aria-selected="index === active"
                                x-on:mousedown.prevent="select(item)"
                                x-text="item"
                            ></button>
                        </li>
                    </template>
                </ul>
            </div>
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
    </div>

    <div @class(['tm-field', 'tm-field--full' => ! ($showStatus ?? false)])>
        <span class="tm-label" id="{{ $idPrefix }}-severity-label">Severity</span>
        <div
            class="tm-type-grid case-sev-toggle @error('caseForm.severity') is-invalid @enderror"
            x-data="{ selectedSeverity: @js($this->caseForm['severity'] ?? null) }"
            x-on:case-severity-sync.window="selectedSeverity = $wire.get('caseForm.severity') ?? null"
            role="radiogroup"
            aria-labelledby="{{ $idPrefix }}-severity-label"
        >
            @foreach (['mild' => 'Mild', 'moderate' => 'Moderate', 'severe' => 'Severe'] as $value => $label)
                @php
                    $isSelected = ($this->caseForm['severity'] ?? null) === $value;
                @endphp
                <button
                    type="button"
                    wire:key="{{ $idPrefix }}-severity-{{ $value }}"
                    class="tm-choice-btn case-sev-toggle__btn case-sev-toggle__btn--{{ $value }} {{ $isSelected ? 'is-selected' : '' }}"
                    x-bind:class="{ 'is-selected': selectedSeverity === '{{ $value }}' }"
                    x-on:click.stop="
                        selectedSeverity = selectedSeverity === '{{ $value }}' ? null : '{{ $value }}';
                        $wire.set('caseForm.severity', selectedSeverity, false);
                        if (typeof newCaseDraftQueueSave === 'function') newCaseDraftQueueSave($wire);
                        if (typeof editCaseDraftQueueSave === 'function') editCaseDraftQueueSave($wire);
                    "
                    role="radio"
                    x-bind:aria-checked="selectedSeverity === '{{ $value }}' ? 'true' : 'false'"
                >{{ $label }}</button>
            @endforeach
        </div>
        @error('caseForm.severity') <span class="tm-error">{{ $message }}</span> @enderror
    </div>

    @if ($showStatus ?? false)
        <div class="tm-field">
            <span class="tm-label" id="{{ $idPrefix }}-status-label">Status <span class="tm-required">*</span></span>
            <div
                class="tm-type-grid case-status-toggle @error('caseForm.status') is-invalid @enderror"
                role="radiogroup"
                aria-labelledby="{{ $idPrefix }}-status-label"
                aria-required="true"
            >
                @foreach (['active' => 'Active', 'on_hold' => 'On hold', 'closed' => 'Closed'] as $value => $label)
                    @php
                        $isSelected = ($this->caseForm['status'] ?? 'active') === $value;
                    @endphp
                    <button
                        type="button"
                        wire:key="{{ $idPrefix }}-status-{{ $value }}"
                        class="tm-choice-btn case-status-toggle__btn case-status-toggle__btn--{{ str_replace('_', '-', $value) }} {{ $isSelected ? 'is-selected' : '' }}"
                        x-on:click.stop
                        wire:click.prevent="$set('caseForm.status', '{{ $value }}')"
                        role="radio"
                        aria-checked="{{ $isSelected ? 'true' : 'false' }}"
                    >{{ $label }}</button>
                @endforeach
            </div>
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

    <div class="tm-field">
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

    <div class="tm-field">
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
