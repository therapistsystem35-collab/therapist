{{--
    Nested under CaseSessionPanel: keep in-island (no Alpine body teleport —
    Livewire morph + multi-teleport flashes wire:id). Parent Alpine must expose
    `_assignWire` + `submitAssignTemplate()`. Case page may teleport.
--}}
@php
    $teleportAssignModal = (bool) ($teleportAssignModal ?? true);
@endphp
<x-form-modal
    title="Assign template"
    subtitle="Choose an active template for this {{ $this->templateAssignmentContext() }}."
    dialog-id="assign-template"
    dirty-key="case.assign-template"
    alpine-show="assignTemplateModalOpen"
    alpine-close-method="assignTemplateDraftAccidentalClose(_assignWire)"
    lock-when="assignTemplateSubmitting"
    modal-class="at-assign-modal"
    :teleport="$teleportAssignModal"
    overlay-class="{{ $teleportAssignModal ? '' : 'tl-modal-overlay' }}"
>
    <form
        wire:ignore
        x-on:submit.prevent="submitAssignTemplate()"
    >
        <x-modal-draft-restored prefix="assignTemplate" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="assignTemplateSubmitting"
            x-on:input.debounce.400ms="assignTemplateDraftQueueSave(_assignWire)"
            x-on:change="assignTemplateDraftQueueSave(_assignWire)"
        >
            <div class="tm-section">
                <div class="at-assign-intro">
                    <p class="at-modal-lead">Assign a reusable template to capture structured answers on this {{ $this->templateAssignmentContext() }}.</p>
                    <p class="at-modal-copy">Only active templates are shown here. You can fill the template right away or come back to it later from the assigned templates list.</p>
                </div>

                <div class="tm-field tm-field--full at-assign-field">
                    <label for="assign-template-select" class="tm-label">
                        Template <span class="tm-required">*</span>
                    </label>
                    <div
                        class="at-template-combobox"
                        x-data="{
                            open: false,
                            query: '',
                            selectedId: null,
                            options: @js(collect($this->assignPickerTemplates)->map(fn ($template) => [
                                'id' => (int) $template->id,
                                'name' => (string) $template->name,
                            ])->values()->all()),
                            get selected() {
                                return this.options.find((row) => Number(row.id) === Number(this.selectedId)) || null;
                            },
                            matches() {
                                const q = this.query.trim().toLowerCase();
                                if (q === '') {
                                    return this.options;
                                }

                                return this.options.filter((row) => String(row.name || '').toLowerCase().includes(q));
                            },
                            assignWire() {
                                // Prefer session-island raw $wire (not Alpine-wrapped).
                                const sessionHost = this.$el.closest('[data-session-assigned-templates]');
                                if (sessionHost?.__tlAssignWire) {
                                    return sessionHost.__tlAssignWire;
                                }

                                // Case page host (assign modal is body-teleported).
                                const caseHost = document.querySelector('[data-case-assign-host]');
                                if (caseHost?.__tlAssignWire) {
                                    return caseHost.__tlAssignWire;
                                }

                                // Fall back: walk Alpine parent scopes for _assignWire.
                                const stack = this.$el._x_dataStack || [];
                                for (const scope of stack) {
                                    if (! scope) {
                                        continue;
                                    }

                                    try {
                                        const wire = scope._assignWire;
                                        if (wire != null && typeof wire.call === 'function') {
                                            return wire;
                                        }
                                    } catch (e) {
                                        // Getter may throw if host not ready.
                                    }
                                }

                                return null;
                            },
                            readSelectedFromWire() {
                                const wire = this.assignWire();
                                if (! wire) {
                                    this.selectedId = null;

                                    return;
                                }

                                const value = typeof wire.get === 'function'
                                    ? wire.get('assignPickerTemplateId')
                                    : wire.assignPickerTemplateId;

                                this.selectedId = value == null || value === '' ? null : Number(value);
                            },
                            writeSelectedToWire(value) {
                                const wire = this.assignWire();
                                if (! wire) {
                                    return;
                                }

                                if (typeof wire.set === 'function') {
                                    wire.set('assignPickerTemplateId', value, false);
                                } else {
                                    wire.assignPickerTemplateId = value;
                                }
                            },
                            select(row) {
                                this.selectedId = Number(row.id);
                                this.writeSelectedToWire(this.selectedId);
                                this.open = false;
                                this.query = '';
                                this.$root.assignTemplateDraftQueueSave?.(this.assignWire());
                            },
                            resetIfMissing() {
                                if (this.selectedId === null || this.selected !== null) {
                                    return;
                                }

                                this.selectedId = null;
                                this.writeSelectedToWire(null);
                            },
                            init() {
                                const sync = () => {
                                    this.readSelectedFromWire();
                                    this.resetIfMissing();
                                };
                                sync();
                                this.$watch(() => this.$root.assignTemplateModalOpen, (open) => {
                                    if (open) {
                                        this.$nextTick(sync);
                                    }
                                });
                                this.$watch(() => this.$root.assignTemplateDraftRestored, () => sync());
                            },
                        }"
                        x-on:assign-template-picker-sync.window="readSelectedFromWire(); resetIfMissing()"
                        x-on:keydown.escape.window="open = false"
                        x-on:click.outside="open = false"
                    >
                        <input
                            id="assign-template-select"
                            type="text"
                            class="sr-only"
                            tabindex="-1"
                            required
                            autocomplete="off"
                            x-bind:value="selectedId ? String(selectedId) : ''"
                        >

                        <button
                            type="button"
                            class="at-template-combobox__trigger tm-input"
                            x-bind:class="{ 'at-template-combobox__trigger--open': open }"
                            x-on:click="open = !open; if (open) { $nextTick(() => $refs.templateQuery?.focus()) }"
                            x-bind:aria-expanded="open.toString()"
                            aria-haspopup="listbox"
                            aria-labelledby="assign-template-select"
                        >
                            <span
                                class="at-template-combobox__value"
                                x-bind:class="{ 'at-template-combobox__value--placeholder': selected === null }"
                                x-text="selected ? selected.name : '— Select template —'"
                            ></span>
                            <x-ui.icon name="chevron-right" class="at-template-combobox__chevron" />
                        </button>

                        <div
                            class="at-template-combobox__panel"
                            x-show="open"
                            x-cloak
                            x-transition.opacity.duration.120ms
                            role="listbox"
                            aria-labelledby="assign-template-select"
                        >
                            <div class="at-template-combobox__search">
                                <input
                                    type="search"
                                    class="tm-input at-template-combobox__search-input"
                                    placeholder="Search templates by name…"
                                    autocomplete="off"
                                    x-ref="templateQuery"
                                    x-model="query"
                                    x-on:keydown.escape.stop="open = false"
                                />
                            </div>

                            <ul class="at-template-combobox__list">
                                <template x-for="row in matches()" :key="row.id">
                                    <li>
                                        <button
                                            type="button"
                                            class="at-template-combobox__option"
                                            role="option"
                                            x-on:click="select(row)"
                                        >
                                            <span class="at-template-combobox__option-name" x-text="row.name"></span>
                                        </button>
                                    </li>
                                </template>
                            </ul>

                            <p
                                class="at-template-combobox__empty"
                                x-show="matches().length === 0"
                                x-cloak
                            >
                                No templates match that name.
                            </p>
                        </div>
                    </div>
                    <p class="at-modal-hint">
                        {{ count($this->assignPickerTemplates) }} active {{ count($this->assignPickerTemplates) === 1 ? 'template is' : 'templates are' }} available for this {{ $this->templateAssignmentContext() }}.
                    </p>
                </div>
            </div>
        </fieldset>

        <div class="tm-form-footer">
            <button
                type="button"
                class="tm-btn tm-btn--ghost"
                x-on:click="if (!assignTemplateSubmitting) assignTemplateDraftCancel(_assignWire)"
                x-bind:disabled="assignTemplateSubmitting"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="assignTemplateSubmitting"
            >
                <x-loading.busy-button
                    alpine-busy="assignTemplateSubmitting"
                    idle-label="Assign"
                    busy-label="Assigning…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
