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
                if (field?.id) return 'field-id-' + field.id;
                if (!field.uid) field.uid = this.newUid();
                return 'field-uid-' + field.uid;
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
                if (type) row.type = type;
                this.reconcileType(row);
                return row;
            },

            clearFieldErrors() {
                this.fieldErrors = {};
                this.fieldsBagError = '';
            },

            applyServerErrors(errors) {
                this.fieldErrors = {};
                this.fieldsBagError = '';
                if (!errors || typeof errors !== 'object') return;
                Object.entries(errors).forEach(([key, messages]) => {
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
            },

            fieldError(index, attr) {
                return this.fieldErrors?.[index]?.[attr] || '';
            },

            applySnapshot(snapshot) {
                if (!snapshot) return;
                if (Array.isArray(snapshot.fields)) {
                    this.fields = this.cloneDeep(snapshot.fields);
                }
                if (Array.isArray(snapshot.lockedFieldIds)) {
                    this.lockedFieldIds = snapshot.lockedFieldIds.map(Number);
                }
                this.activeIndex = this.fields.length > 0 ? 0 : null;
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
                    this.saveStatus = 'error';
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
                this.activeIndex = this.fields.length - 1;
                this.patientView = false;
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
                this.activeIndex = this.activeIndex + 1;
                this.patientView = false;
            },

            duplicateActive(index) {
                const source = this.fields[index];
                if (!this.canEditOrDelete(source)) return;
                if (!source) return;
                const clone = this.cloneDeep(source);
                clone.id = null;
                clone.uid = this.newUid();
                clone.archived = false;
                const label = String(clone.label || '').trim();
                clone.label = label !== '' ? label + ' (copy)' : '';
                this.fields.splice(index + 1, 0, clone);
                this.markDirty();
                this.activeIndex = index + 1;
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
                this.activeIndex = this.fields.length - 1;
                this.formPane = 'questions';
                this.patientView = false;
                this.markDirty();
            },

            removeField(index) {
                if (!this.canEditOrDelete(this.fields[index])) return;
                if (!this.fields[index]) return;
                this.fields.splice(index, 1);
                this.markDirty();
                if (this.fields.length === 0) {
                    this.activeIndex = null;
                    return;
                }
                if (this.activeIndex === null || this.activeIndex === undefined) return;
                if (this.activeIndex >= this.fields.length) {
                    this.activeIndex = this.fields.length - 1;
                } else if (this.activeIndex > index) {
                    this.activeIndex = this.activeIndex - 1;
                }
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
                const idx = keys.indexOf(draggedKey);
                if (idx >= 0) this.activeIndex = idx;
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
                if (this.questionsReadOnly) {
                    this.patientView = true;
                }
                window.addEventListener('theralink-template-designer-changed', () => this.markDirty());
                if (window.Livewire && typeof window.Livewire.on === 'function') {
                    window.Livewire.on('close-template-survey-preview', () => {
                        this.previewModalOpen = false;
                    });
                }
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
