/**
 * Alpine draft factory for Physio template builder (EditTemplate).
 * Page-scoped: loaded from edit-template.blade.php as template-builder.js.
 *
 * Registers as Alpine.data so Filament SPA (wire:navigate) can resolve
 * x-data="templateBuilderDraft(...)" after the asset lands.
 */
(function () {
    'use strict';

    function createTemplateBuilderDraft(config) {
        config = config || {};

        function showSystemToast(toast) {
            if (!toast || !toast.title || typeof window.FilamentNotification !== 'function') {
                return;
            }
            var notification = new window.FilamentNotification().title(String(toast.title));
            if (toast.status === 'danger') {
                notification.danger();
            } else {
                notification.success();
            }
            notification.send();
        }

        function resolveWire(component) {
            if (component.$wire) {
                return component.$wire;
            }
            var root = component.$root;
            if (!root || !window.Livewire || typeof window.Livewire.find !== 'function') {
                return null;
            }
            var host = root.closest('[wire\\:id]');
            if (!host) {
                return null;
            }
            var id = host.getAttribute('wire:id');
            if (!id) {
                return null;
            }
            return window.Livewire.find(id);
        }

        return {
            saveSubmitting: false,
            discardSubmitting: false,
            previewModalOpen: false,
            previewFillSubmitting: false,
            patientView: !!config.patientView,
            settingsOpen: false,
            questionsReadOnly: !!config.questionsReadOnly,
            activeIndex: config.activeIndex === undefined ? null : config.activeIndex,
            activeFieldKey: null,
            saveStatus: 'idle',
            saveIntent: '',
            formPane: 'questions',
            canSaveDraft: config.canSaveDraft !== false,
            templateStatus: config.templateStatus || 'draft',
            savedTimer: null,
            fields: Array.isArray(config.fields) ? config.fields : [],
            lockedFieldIds: Array.isArray(config.lockedFieldIds) ? config.lockedFieldIds : [],
            emptyFieldRow: config.emptyFieldRow || {},
            creatableTypeOptions: Array.isArray(config.creatableTypeOptions) ? config.creatableTypeOptions : [],
            typeChipOptions: Array.isArray(config.typeChipOptions) ? config.typeChipOptions : [],
            optionBearingTypes: Array.isArray(config.optionBearingTypes) ? config.optionBearingTypes : [],
            scaleType: config.scaleType || '',
            sectionType: config.sectionType || '',
            gridType: config.gridType || '',
            booleanType: config.booleanType || '',
            textareaType: config.textareaType || '',
            dateType: config.dateType || '',
            numberType: config.numberType || '',
            multiselectType: config.multiselectType || '',
            scaleValueMin: Number(config.scaleValueMin ?? 0),
            scaleValueMax: Number(config.scaleValueMax ?? 10),
            scaleStepMin: Number(config.scaleStepMin ?? 1),
            scaleStepMax: Number(config.scaleStepMax ?? 10),
            fieldErrors: {},
            fieldsBagError: '',

            markDirty() {
                if (this.questionsReadOnly) return;
                if (this.saveSubmitting || this.discardSubmitting) return;
                if (this.saveStatus === 'saving') return;
                this.saveStatus = 'dirty';
            },

            statusLabel() {
                return ({
                    idle: '',
                    dirty: 'Unsaved changes',
                    saving: 'Saving…',
                    saved: 'Saved',
                    error: 'Could not save',
                })[this.saveStatus] || '';
            },

            newUid() {
                if (window.crypto?.getRandomValues) {
                    const bytes = new Uint8Array(8);
                    window.crypto.getRandomValues(bytes);
                    return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
                }
                return 'f' + Date.now().toString(16) + Math.random().toString(16).slice(2, 10);
            },

            cloneDeep(value) {
                // Alpine wraps x-data values in Proxies; structuredClone cannot clone those.
                return JSON.parse(JSON.stringify(value));
            },

            fieldKey(field) {
                if (!field) return '';
                if (field.id) return 'field-id-' + field.id;
                return 'field-uid-' + (field.uid || '');
            },

            ensureFieldUid(field) {
                if (!field || field.id || field.uid) return;
                field.uid = this.newUid();
            },

            isSelected(field) {
                return !this.patientView && !!field && this.activeFieldKey !== null && this.activeFieldKey === this.fieldKey(field);
            },

            focusField(field) {
                if (!field) {
                    this.activeFieldKey = null;
                    this.activeIndex = null;
                    this.$nextTick(() => this.syncSelectedCard());
                    return;
                }
                this.ensureFieldUid(field);
                this.activeFieldKey = this.fieldKey(field);
                const index = this.fields.findIndex((item) => this.fieldKey(item) === this.activeFieldKey);
                this.activeIndex = index >= 0 ? index : null;
                this.$nextTick(() => this.syncSelectedCard());
            },

            selectField(field) {
                if (this.patientView) return;
                this.focusField(field);
            },

            syncSelectedCard() {
                const root = this.$root?.querySelector('[data-tpl-sortable]');
                if (!root) return;
                const key = this.activeFieldKey;
                root.querySelectorAll('[data-field-key].tpl-forms-q').forEach((card) => {
                    card.classList.toggle('is-active', !!key && card.getAttribute('data-field-key') === key);
                });
            },

            isLocked(field) {
                const id = field?.id;
                if (id === null || id === undefined) return false;
                return this.lockedFieldIds.includes(Number(id));
            },

            isArchived(field) {
                return field?.archived === true || field?.archived === 1 || field?.archived === '1';
            },

            canEditOrDelete(field) {
                if (this.questionsReadOnly || !field) return false;
                if (this.isSection(field.type)) return true;
                return !this.isLocked(field);
            },

            canDeactivate(field) {
                if (this.questionsReadOnly || !field || this.isSection(field.type)) return false;
                return this.isLocked(field) && !this.isArchived(field);
            },

            canActivate(field) {
                if (this.questionsReadOnly || !field || this.isSection(field.type)) return false;
                return this.isLocked(field) && this.isArchived(field);
            },

            deactivatedCount() {
                return this.fields.filter((field) => this.isArchived(field)).length;
            },

            activeBuilderSection() {
                const wire = resolveWire(this);
                if (wire && wire.builderTab === 'responses') {
                    return 'responses';
                }

                return this.formPane === 'deactivated' ? 'deactivated' : 'questions';
            },

            syncTabMarker() {
                this.$nextTick(() => {
                    const nav = this.$refs.builderTabs;
                    const marker = this.$refs.builderTabMarker;
                    if (!nav || !marker) {
                        return;
                    }

                    const active = nav.querySelector('.tpl-builder-tabs__tab[aria-current="page"]');
                    if (!active) {
                        marker.style.opacity = '0';
                        return;
                    }

                    marker.style.opacity = '1';
                    marker.style.width = `${active.offsetWidth}px`;
                    marker.style.transform = `translateX(${active.offsetLeft}px)`;
                });
            },

            openBuilderSection(section) {
                const wire = resolveWire(this);

                if (section === 'responses') {
                    if (wire && typeof wire.setBuilderTab === 'function') {
                        Promise.resolve(wire.setBuilderTab('responses')).finally(() => this.syncTabMarker());
                    } else {
                        this.syncTabMarker();
                    }
                    return;
                }

                this.formPane = section === 'deactivated' ? 'deactivated' : 'questions';
                if (wire && wire.builderTab === 'responses' && typeof wire.setBuilderTab === 'function') {
                    Promise.resolve(wire.setBuilderTab('questions')).finally(() => this.syncTabMarker());
                    return;
                }

                this.syncTabMarker();
            },

            activeFieldCount() {
                return this.fields.length - this.deactivatedCount();
            },

            typeLabel(type) {
                const match = this.creatableTypeOptions.find((opt) => opt.value === type);
                if (match && match.label) return match.label;
                if (type === this.sectionType) return 'Section';
                if (type === this.gridType) return 'Grid';
                return 'Question';
            },

            bearsOptions(type) {
                return this.optionBearingTypes.includes(type);
            },

            bearsScale(type) {
                return type === this.scaleType;
            },

            isSection(type) {
                return type === this.sectionType;
            },

            reconcileType(field) {
                const type = field.type;
                if (type === this.sectionType) {
                    field.required = false;
                    field.options = [];
                    return;
                }
                if (this.bearsOptions(type)) {
                    if (!Array.isArray(field.options) || field.options.length === 0) {
                        field.options = [''];
                    }
                    return;
                }
                if (this.bearsScale(type)) {
                    field.options = [];
                    field.scale_min = Number(field.scale_min ?? 0);
                    field.scale_max = Number(field.scale_max ?? 10);
                    field.scale_step = Math.max(1, Number(field.scale_step ?? 1));
                    return;
                }
                field.options = [];
            },

            makeField(type) {
                const row = this.cloneDeep(this.emptyFieldRow);
                row.uid = this.newUid();
                row.id = null;
                row._errors = null;
                if (type) row.type = type;
                this.reconcileType(row);
                return row;
            },

            clearFieldErrors() {
                this.fieldErrors = {};
                this.fieldsBagError = '';
                this.syncFieldErrorFlags();
            },

            flattenErrorBag(errors, prefix) {
                const flat = {};
                if (!errors || typeof errors !== 'object') return flat;
                Object.entries(errors).forEach(([key, value]) => {
                    const path = prefix ? prefix + '.' + key : String(key);
                    if (Array.isArray(value) || typeof value === 'string') {
                        flat[path] = value;
                        return;
                    }
                    if (value && typeof value === 'object') {
                        Object.assign(flat, this.flattenErrorBag(value, path));
                    }
                });
                return flat;
            },

            incompleteFieldErrors() {
                const errors = {};
                this.fields.forEach((field, index) => {
                    if (this.isArchived(field)) return;
                    const bag = {};
                    if (!String(field?.label || '').trim()) {
                        bag.label = 'The label field is required.';
                    }
                    if (this.bearsOptions(field?.type)) {
                        const options = (Array.isArray(field.options) ? field.options : [])
                            .map((option) => String(option || '').trim())
                            .filter((option) => option !== '');
                        if (options.length === 0) {
                            bag.options = 'Select fields need at least one option.';
                        }
                    }
                    if (Object.keys(bag).length > 0) {
                        errors[index] = bag;
                    }
                });
                return errors;
            },

            syncFieldErrorFlags() {
                this.fields.forEach((field, index) => {
                    const bag = this.fieldErrors?.[index];
                    field._errors = bag && typeof bag === 'object' && Object.keys(bag).length > 0 ? bag : null;
                });
            },

            applyServerErrors(errors) {
                this.fieldErrors = {};
                this.fieldsBagError = '';
                const flat = this.flattenErrorBag(errors);
                Object.entries(flat).forEach(([key, messages]) => {
                    const msg = Array.isArray(messages) ? (messages[0] || '') : String(messages || '');
                    if (key === 'newTemplate_fields' || key === 'status') {
                        this.fieldsBagError = msg;
                        return;
                    }
                    const match = key.match(/^newTemplate_fields\.(\d+)\.(.+)$/);
                    if (!match) return;
                    const index = match[1];
                    const attr = match[2];
                    if (!this.fieldErrors[index]) this.fieldErrors[index] = {};
                    this.fieldErrors[index][attr] = msg;
                });
                Object.entries(this.incompleteFieldErrors()).forEach(([index, bag]) => {
                    if (!this.fieldErrors[index]) this.fieldErrors[index] = {};
                    Object.entries(bag).forEach(([attr, msg]) => {
                        if (!this.fieldErrors[index][attr]) {
                            this.fieldErrors[index][attr] = msg;
                        }
                    });
                });
                this.syncFieldErrorFlags();
            },

            fieldError(index, attr) {
                return this.fieldErrors?.[index]?.[attr] || '';
            },

            hasFieldError(index) {
                const bag = this.fieldErrors?.[index];
                return bag != null && typeof bag === 'object' && Object.keys(bag).length > 0;
            },

            shiftFieldErrors(removedIndex) {
                const next = {};
                Object.entries(this.fieldErrors || {}).forEach(([key, bag]) => {
                    const current = Number(key);
                    if (!Number.isInteger(current) || current === removedIndex) return;
                    next[current > removedIndex ? current - 1 : current] = bag;
                });
                this.fieldErrors = next;
                this.syncFieldErrorFlags();
            },

            revealFirstFieldError() {
                const indexes = Object.keys(this.fieldErrors)
                    .map((key) => Number(key))
                    .filter((index) => Number.isInteger(index) && this.hasFieldError(index) && !this.isArchived(this.fields[index]))
                    .sort((a, b) => a - b);
                if (indexes.length === 0) return;
                const index = indexes[0];
                const field = this.fields[index];
                if (!field) return;
                this.formPane = 'questions';
                this.focusField(field);
                const scrollToCard = () => {
                    this.$nextTick(() => {
                        const root = this.$root;
                        if (!root) return;
                        const key = this.fieldKey(field);
                        const escaped = window.CSS && typeof window.CSS.escape === 'function'
                            ? window.CSS.escape(key)
                            : key;
                        const cards = root.querySelectorAll('[data-field-key="' + escaped + '"]');
                        const card = Array.from(cards).find((el) => el.getClientRects().length > 0) || cards[0];
                        if (!card || typeof card.scrollIntoView !== 'function') return;
                        card.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    });
                };
                const wire = resolveWire(this);
                if (wire && wire.builderTab === 'responses' && typeof wire.setBuilderTab === 'function') {
                    Promise.resolve(wire.setBuilderTab('questions')).then(scrollToCard).catch(scrollToCard);
                    return;
                }
                scrollToCard();
            },

            applySnapshot(snapshot) {
                if (!snapshot) return;
                if (Array.isArray(snapshot.fields)) {
                    this.fields = this.cloneDeep(snapshot.fields);
                }
                if (Array.isArray(snapshot.lockedFieldIds)) {
                    this.lockedFieldIds = snapshot.lockedFieldIds.map(Number);
                }
                this.syncFieldErrorFlags();
                this.focusField(this.fields.length > 0 ? this.fields[0] : null);
            },

            saveTemplate(publication) {
                if (this.questionsReadOnly) return;
                if (this.saveSubmitting || this.discardSubmitting) return;
                publication = publication === 'published' ? 'published' : 'draft';
                if (publication === 'draft' && !this.canSaveDraft) return;
                const wire = resolveWire(this);
                if (!wire) return;
                this.saveIntent = publication;
                this.saveSubmitting = true;
                this.saveStatus = 'saving';
                this.clearFieldErrors();
                if (this.savedTimer) {
                    clearTimeout(this.savedTimer);
                    this.savedTimer = null;
                }
                wire.saveTemplate(this.fields, publication).then((result) => {
                    if (result && result.toast) {
                        showSystemToast(result.toast);
                    }
                    if (!result || !result.ok) {
                        this.applyServerErrors(result?.errors || {});
                        this.saveStatus = 'error';
                        this.revealFirstFieldError();
                        return;
                    }
                    if (typeof result.canSaveDraft === 'boolean') {
                        this.canSaveDraft = result.canSaveDraft;
                    }
                    if (result.templateStatus) {
                        this.templateStatus = result.templateStatus;
                    }
                    this.applySnapshot(result);
                    this.clearFieldErrors();
                    this.saveStatus = 'saved';
                    this.savedTimer = setTimeout(() => {
                        if (this.saveStatus === 'saved') this.saveStatus = 'idle';
                    }, 2200);
                }).catch(() => {
                    showSystemToast({ status: 'danger', title: 'Template could not be saved.' });
                    this.applyServerErrors({});
                    this.saveStatus = 'error';
                    this.revealFirstFieldError();
                }).finally(() => {
                    this.saveSubmitting = false;
                    this.saveIntent = '';
                });
            },

            discardChanges() {
                if (this.questionsReadOnly) return;
                if (this.saveSubmitting || this.discardSubmitting) return;
                if (this.saveStatus === 'dirty' || this.saveStatus === 'error') {
                    const ok = window.confirm(
                        'Discard unsaved edits to this template? Question order, wording, and details changes on this page will be lost.',
                    );
                    if (!ok) return;
                }
                const wire = resolveWire(this);
                if (!wire) return;
                this.discardSubmitting = true;
                this.saveStatus = 'idle';
                this.clearFieldErrors();
                wire.discardUnsavedChanges().then((result) => {
                    this.applySnapshot(result);
                }).finally(() => {
                    this.discardSubmitting = false;
                });
            },

            openPreview() {
                if (this.saveSubmitting || this.discardSubmitting || this.previewFillSubmitting) return;
                const wire = resolveWire(this);
                if (!wire) return;
                wire.previewTemplateFromClient(this.fields).then(() => {
                    this.previewModalOpen = true;
                }).catch(() => {});
            },

            closePreviewModal() {
                if (this.previewFillSubmitting) return;
                this.previewModalOpen = false;
                const wire = resolveWire(this);
                if (wire) {
                    wire.resetPreviewFill();
                }
            },

            submitPreviewFill() {
                if (this.previewFillSubmitting) return;
                const wire = resolveWire(this);
                if (!wire) return;
                this.previewFillSubmitting = true;
                const data = window.TheraLinkTemplateSurvey?.getData?.() || {};
                wire.completePreviewFill(data).finally(() => {
                    this.previewFillSubmitting = false;
                });
            },

            addQuestion(type) {
                if (this.questionsReadOnly) return;
                const row = this.makeField(type || null);
                this.fields.push(row);
                this.markDirty();
                this.patientView = false;
                this.focusField(row);
            },

            addAfterActive() {
                if (this.questionsReadOnly) return;
                if (this.activeIndex === null || this.activeIndex === undefined) {
                    this.addQuestion(null);
                    return;
                }
                const row = this.makeField(null);
                this.fields.splice(this.activeIndex + 1, 0, row);
                this.markDirty();
                this.patientView = false;
                this.focusField(row);
            },

            duplicateActive(index) {
                const source = this.fields[index];
                if (!this.canEditOrDelete(source)) return;
                if (!source) return;
                const clone = this.cloneDeep(source);
                clone.id = null;
                clone.uid = this.newUid();
                clone.archived = false;
                clone._errors = null;
                const label = String(clone.label || '').trim();
                clone.label = label !== '' ? label + ' (copy)' : '';
                this.fields.splice(index + 1, 0, clone);
                this.markDirty();
                this.focusField(clone);
            },

            deactivateField(index) {
                const field = this.fields[index];
                if (!this.canDeactivate(field)) return;
                field.archived = true;
                this.markDirty();
            },

            restoreField(index) {
                const field = this.fields[index];
                if (!field || this.questionsReadOnly || !this.isArchived(field)) return;
                field.archived = false;
                this.fields.splice(index, 1);
                this.fields.push(field);
                this.formPane = 'questions';
                this.focusField(field);
                this.patientView = false;
                this.markDirty();
            },

            removeField(field) {
                if (!this.canEditOrDelete(field)) return;
                const key = this.fieldKey(field);
                const index = this.fields.findIndex((item) => this.fieldKey(item) === key);
                if (index < 0) return;
                const neighbor = this.fields[index + 1] || this.fields[index - 1] || null;
                this.fields.splice(index, 1);
                this.shiftFieldErrors(index);
                this.markDirty();
                this.focusField(neighbor && !this.isArchived(neighbor) ? neighbor : this.fields.find((item) => !this.isArchived(item)) || null);
            },

            addOption(index) {
                if (this.questionsReadOnly) return;
                const field = this.fields[index];
                if (!field || this.isLocked(field)) return;
                if (!Array.isArray(field.options)) field.options = [];
                field.options.push('');
                this.markDirty();
            },

            removeOption(index, optionIndex) {
                if (this.questionsReadOnly) return;
                const field = this.fields[index];
                if (!field || this.isLocked(field)) return;
                if (!Array.isArray(field.options) || field.options.length <= 1) return;
                field.options.splice(optionIndex, 1);
                this.markDirty();
            },

            onTypeChange(index) {
                const field = this.fields[index];
                if (!field || this.isLocked(field)) return;
                this.reconcileType(field);
                this.markDirty();
            },

            persistQuestionOrder(keys, draggedKey) {
                if (this.questionsReadOnly || this.patientView) return;
                if (!Array.isArray(keys) || keys.length === 0) return;
                const keyed = {};
                this.fields.forEach((field) => {
                    keyed[this.fieldKey(field)] = field;
                });
                const reordered = [];
                keys.forEach((key) => {
                    if (keyed[key]) {
                        reordered.push(keyed[key]);
                        delete keyed[key];
                    }
                });
                Object.values(keyed).forEach((field) => reordered.push(field));
                this.fields = reordered;
                this.markDirty();
                const dragged = reordered.find((item) => this.fieldKey(item) === draggedKey) || null;
                this.focusField(dragged);
            },

            scaleTicks(field) {
                let min = Number(field.scale_min ?? 0);
                let max = Number(field.scale_max ?? 10);
                const step = Math.max(1, Number(field.scale_step ?? 1));
                if (max < min) max = min;
                const ticks = [];
                for (let tick = min; tick <= max && ticks.length < 11; tick += step) {
                    ticks.push(tick);
                }
                return ticks;
            },

            scaleHasMore(field) {
                const min = Number(field.scale_min ?? 0);
                const max = Number(field.scale_max ?? 10);
                const step = Math.max(1, Number(field.scale_step ?? 1));
                return (min + (step * 10)) < max;
            },

            init() {
                this.fields.forEach((field) => {
                    this.ensureFieldUid(field);
                    if (field._errors === undefined) field._errors = null;
                });
                const initial = Number.isInteger(this.activeIndex) ? this.fields[this.activeIndex] : null;
                this.focusField(initial || null);
                if (this.questionsReadOnly) {
                    this.patientView = true;
                }
                window.addEventListener('theralink-template-designer-changed', () => this.markDirty());
                if (window.Livewire && typeof window.Livewire.on === 'function') {
                    window.Livewire.on('close-template-survey-preview', () => {
                        this.previewModalOpen = false;
                    });
                }

                this.syncTabMarker();
                this.$watch('formPane', () => this.syncTabMarker());
                this.$nextTick(() => {
                    const wire = resolveWire(this);
                    if (wire && typeof wire.$watch === 'function') {
                        wire.$watch('builderTab', () => this.syncTabMarker());
                    }
                });
                window.addEventListener('resize', () => this.syncTabMarker());
            },
        };
    }

    function register() {
        window.templateBuilderDraft = createTemplateBuilderDraft;

        if (!window.Alpine || typeof window.Alpine.data !== 'function') {
            return;
        }

        window.Alpine.data('templateBuilderDraft', createTemplateBuilderDraft);
    }

    if (window.Alpine) {
        register();
    } else {
        document.addEventListener('alpine:init', register);
    }

    // SPA navigations may inject this file after Alpine already started.
    document.addEventListener('livewire:navigated', register);
})();
