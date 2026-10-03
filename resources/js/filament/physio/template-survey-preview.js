const PREVIEW_HOST_ID = 'template-survey-preview-host';
const DETAILS_HOST_ID = 'template-survey-details-host';
const FILL_HOST_ID = 'template-survey-fill-host';
const DESIGNER_CANVAS_ID = 'template-survey-designer-canvas';
const DESIGNER_PROPS_ID = 'template-survey-designer-props';
const DESIGNER_SCHEMA_ID = 'template-survey-designer-schema';
const DESIGNER_LOCKED_IDS_ID = 'template-survey-designer-locked-ids';

/** Keep in sync with App\Domains\Templates\Support\TemplateAnswerValidator */
const FIELD_LIMITS = {
    labelMax: 255,
    optionMax: 255,
    optionsMaxCount: 50,
    textAnswerMax: 255,
    textareaAnswerMax: 5000,
    scaleValueMin: -100,
    scaleValueMax: 1000,
    scaleStepMin: 1,
    scaleStepMax: 100,
};

/** @type {object | null} */
let previewSurvey = null;

/** @type {object | null} */
let detailsSurvey = null;

/** @type {object | null} */
let fillSurvey = null;

/** @type {{ pages: Array<{ name: string, elements: Array<object> }> }} */
let designerSchema = { pages: [{ name: 'page1', elements: [] }] };

/** @type {number | null} */
let selectedIndex = null;

/** @type {number | null} */
let dragFromIndex = null;

/** @type {boolean} */
let dragPlaceAfter = false;

/** @type {string | null} */
let toolboxDragType = null;

/** @type {Set<number>} */
let lockedFieldIds = new Set();

/** @type {Array<object>} */
let canvasSurveys = [];

/** @type {ReturnType<typeof setTimeout> | null} */
let titleNotifyTimer = null;

/** @type {{ element: object, index: number } | null} */
let pendingUndoDelete = null;

/** @type {ReturnType<typeof setTimeout> | null} */
let undoDeleteTimer = null;

/** @type {number | null} */
let enteringCardIndex = null;

function surveyGlobal() {
    return window.Survey || null;
}

function applySurveyLibrarySettings(Survey) {
    if (! Survey || ! Survey.settings) {
        return;
    }

    const maxButtons = FIELD_LIMITS.scaleValueMax - FIELD_LIMITS.scaleValueMin + 1;
    const current = Number(Survey.settings.ratingMaximumRateValueCount || 0);
    Survey.settings.ratingMaximumRateValueCount = Math.max(current, maxButtons);
}

function scaleItemCount(element) {
    const min = Number(element.rateMin ?? 0);
    const max = Number(element.rateMax ?? 10);
    const step = Math.max(1, Number(element.rateStep ?? 1));

    return Math.floor((max - min) / step) + 1;
}

function applyScaleDisplayMode(element) {
    if (! isScaleType(element)) {
        return;
    }

    // Let SurveyJS recompute choices from min/max/step instead of a stale rateCount.
    delete element.rateCount;
    element.displayMode = scaleItemCount(element) > 20 ? 'dropdown' : 'buttons';
}

function eventPayload(payload) {
    if (payload && typeof payload === 'object' && !Array.isArray(payload)) {
        return payload;
    }

    if (Array.isArray(payload) && payload[0] && typeof payload[0] === 'object') {
        return payload[0];
    }

    return {};
}

function formLibraryTheme(host) {
    const root = host
        || document.querySelector('.tpl-survey-preview, .tpl-designer')
        || document.querySelector('.fi-panel-physio, .fi-panel-admin')
        || document.documentElement;
    const styles = getComputedStyle(root);
    const token = (name, fallback) => {
        const value = styles.getPropertyValue(name).trim();

        return value !== '' ? value : fallback;
    };

    const accent = token('--sjs-form-accent', '#1a6b9e');
    const accentHover = token('--sjs-form-accent-hover', '#155a7f');
    const accentSoft = token('--sjs-form-accent-soft', 'rgba(26, 107, 158, 0.12)');
    const onAccent = token('--sjs-primary-forecolor', '#ffffff');

    return {
        cssVariables: {
            '--sjs2-color-project-brand-600': accent,
            '--sjs2-color-utility-surface-survey': token('--sjs-form-surface', '#e8f2f8'),
            '--sjs-primary-backcolor': accent,
            '--sjs-primary-backcolor-dark': accentHover,
            '--sjs-primary-backcolor-light': accentSoft,
            '--sjs-primary-forecolor': onAccent,
            '--sjs-primary-forecolor-light': accent,
            '--sjs-secondary-backcolor': accent,
            '--sjs-general-backcolor': token('--sjs-general-backcolor', token('--physio-surface', '#ffffff')),
            '--sjs-general-backcolor-dim': token('--sjs-form-surface', '#e8f2f8'),
            '--sjs-questionpanel-backcolor': token('--sjs-questionpanel-backcolor', '#ffffff'),
            '--sjs-general-forecolor': token('--sjs-general-forecolor', token('--physio-text', '#0f172a')),
            '--sjs-general-forecolor-light': token('--sjs-general-forecolor-light', token('--physio-muted', '#6b7280')),
            '--sjs-border-default': token('--sjs-border-default', token('--physio-border', '#e5e7eb')),
            '--sjs-special-red': token('--physio-danger', '#dc2626'),
        },
    };
}

function destroyInstance(instance, hostId) {
    if (instance && typeof instance.dispose === 'function') {
        instance.dispose();
    }

    const host = document.getElementById(hostId);

    if (host) {
        host.innerHTML = '';
    }

    return null;
}

function mountInto(hostId, schema, previousData) {
    const Survey = surveyGlobal();
    const host = document.getElementById(hostId);

    if (!Survey || !host || !schema || typeof schema !== 'object') {
        return null;
    }

    applySurveyLibrarySettings(Survey);

    if (Array.isArray(schema?.pages?.[0]?.elements)) {
        schema.pages[0].elements.forEach((element) => {
            if (element && typeof element === 'object') {
                applyScaleDisplayMode(element);
            }
        });
    }

    const survey = new Survey.Model(schema);
    survey.showCompletedPage = false;
    survey.showNavigationButtons = false;
    survey.showQuestionNumbers = 'off';

    if (typeof survey.applyTheme === 'function') {
        survey.applyTheme(formLibraryTheme(host));
    }

    if (previousData && typeof previousData === 'object') {
        survey.data = previousData;
    }

    if (typeof survey.render === 'function') {
        survey.render(host);
    } else if (typeof Survey.renderSurvey === 'function') {
        Survey.renderSurvey(survey, host);
    }

    return survey;
}

function destroyPreview() {
    previewSurvey = destroyInstance(previewSurvey, PREVIEW_HOST_ID);
}

function mountPreview(schema) {
    destroyPreview();
    previewSurvey = mountInto(PREVIEW_HOST_ID, schema, null);
}

function applyErrorsTo(survey, errors) {
    if (!survey || !errors || typeof errors !== 'object') {
        return;
    }

    Object.keys(errors).forEach((name) => {
        const question = survey.getQuestionByName(name);

        if (!question) {
            return;
        }

        if (typeof question.clearErrors === 'function') {
            question.clearErrors();
        }

        if (typeof question.addError === 'function') {
            question.addError(String(errors[name]));
        }
    });
}

function applyErrors(errors) {
    applyErrorsTo(previewSurvey, errors);
}

function getData() {
    return previewSurvey && previewSurvey.data ? previewSurvey.data : {};
}

function destroyDetails() {
    detailsSurvey = destroyInstance(detailsSurvey, DETAILS_HOST_ID);
}

function mountDetails(schema) {
    destroyDetails();
    detailsSurvey = mountInto(DETAILS_HOST_ID, schema, null);

    if (detailsSurvey) {
        detailsSurvey.mode = 'display';
        detailsSurvey.showTitle = false;
    }
}

function bootDetailsPreview() {
    const host = document.getElementById(DETAILS_HOST_ID);

    if (!host || host.dataset.ready === '1') {
        return;
    }

    host.dataset.ready = '1';
    mountDetails(parseJsonScript('template-survey-details-schema'));
}

function destroyFill() {
    fillSurvey = destroyInstance(fillSurvey, FILL_HOST_ID);
}

function mountFill(schema, data, readOnly, wireId) {
    destroyFill();
    fillSurvey = mountInto(FILL_HOST_ID, schema, data);

    if (!fillSurvey) {
        return;
    }

    if (readOnly) {
        fillSurvey.mode = 'display';

        return;
    }

    fillSurvey.onValueChanged.add((_, options) => {
        const component = wireId && window.Livewire?.find ? window.Livewire.find(wireId) : null;

        if (!component || typeof component.call !== 'function') {
            return;
        }

        component.call('saveSurveyFillAnswer', options.name, options.value ?? null);
    });
}

function fillFromEventPayload(payload) {
    const attemptMount = (attempt) => {
        const host = document.getElementById(FILL_HOST_ID);

        if (!host) {
            if (attempt < 12) {
                requestAnimationFrame(() => attemptMount(attempt + 1));
            }

            return;
        }

        const wireId = payload.wireId || host.getAttribute('data-livewire-id') || null;
        const schema = payload.schema || parseJsonScript('template-survey-fill-schema');
        const data = payload.data || parseJsonScript('template-survey-fill-data') || {};

        mountFill(schema, data, Boolean(payload.readOnly), wireId);
    };

    attemptMount(0);
}

function parseJsonScript(id) {
    const el = document.getElementById(id);

    if (!el || !el.textContent) {
        return null;
    }

    try {
        return JSON.parse(el.textContent);
    } catch {
        return null;
    }
}

function elements() {
    if (!designerSchema.pages || !designerSchema.pages[0]) {
        designerSchema = { pages: [{ name: 'page1', elements: [] }] };
    }

    if (!Array.isArray(designerSchema.pages[0].elements)) {
        designerSchema.pages[0].elements = [];
    }

    return designerSchema.pages[0].elements;
}

function uniqueName() {
    return `field_${Date.now()}_${Math.random().toString(36).slice(2, 7)}`;
}

function sectionHtml(title) {
    const safe = String(title ?? 'Section')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    return `<div class="tpl-survey-section"><p class="tpl-survey-section__eyebrow">Section</p><h3 class="tpl-survey-section__title">${safe}</h3></div>`;
}

function defaultElement(typeValue) {
    const name = uniqueName();

    switch (typeValue) {
        case 'number':
            return { type: 'text', inputType: 'number', name, title: 'Untitled question' };
        case 'date':
            return { type: 'text', inputType: 'date', name, title: 'Untitled question' };
        case 'textarea':
            return {
                type: 'comment',
                name,
                title: 'Untitled question',
                maxLength: FIELD_LIMITS.textareaAnswerMax,
            };
        case 'select':
            return { type: 'dropdown', name, title: 'Untitled question', choices: ['Option 1'] };
        case 'multiselect':
            return { type: 'checkbox', name, title: 'Untitled question', choices: ['Option 1'] };
        case 'boolean':
            return {
                type: 'radiogroup',
                name,
                title: 'Untitled question',
                choices: [
                    { value: '1', text: 'Yes' },
                    { value: '0', text: 'No' },
                ],
            };
        case 'scale':
            return {
                type: 'rating',
                name,
                title: 'Untitled question',
                rateMin: 0,
                rateMax: 10,
                rateStep: 1,
                displayMode: 'buttons',
            };
        case 'section':
            return {
                type: 'html',
                name,
                title: 'Untitled section',
                html: sectionHtml('Untitled section'),
            };
        default:
            return {
                type: 'text',
                name,
                title: 'Untitled question',
                maxLength: FIELD_LIMITS.textAnswerMax,
            };
    }
}

function typeLabel(element) {
    if (element.type === 'html') {
        return 'Section header';
    }

    if (element.type === 'text' && element.inputType === 'number') {
        return 'Number';
    }

    if (element.type === 'text' && element.inputType === 'date') {
        return 'Date';
    }

    if (element.type === 'comment') {
        return 'Textarea';
    }

    if (element.type === 'dropdown') {
        return 'Select';
    }

    if (element.type === 'checkbox') {
        return 'Multi-select';
    }

    if (element.type === 'radiogroup') {
        return 'Yes / No';
    }

    if (element.type === 'rating') {
        return 'Scale';
    }

    if (element.type === 'matrixdropdown') {
        return 'Grid';
    }

    return 'Text';
}

function fieldIdOf(element) {
    const id = Number(element?.theralinkFieldId);

    return id > 0 ? id : null;
}

function isLocked(element) {
    const id = fieldIdOf(element);

    return id !== null && lockedFieldIds.has(id);
}

function isOptionType(element) {
    return element.type === 'dropdown' || element.type === 'checkbox';
}

function isScaleType(element) {
    return element.type === 'rating';
}

function choiceTexts(element) {
    const choices = Array.isArray(element.choices) ? element.choices : [];

    return choices.map((choice) => {
        if (typeof choice === 'string' || typeof choice === 'number') {
            return String(choice);
        }

        return String(choice?.text ?? choice?.value ?? '');
    });
}

function designerError(message) {
    const error = document.createElement('p');
    error.className = 'tpl-designer__error';
    error.textContent = message;

    return error;
}

function designerHint(message) {
    const hint = document.createElement('p');
    hint.className = 'tpl-designer__limit-hint';
    hint.textContent = message;

    return hint;
}

function designerCounter(current, max) {
    const counter = document.createElement('p');
    counter.className = 'tpl-designer__counter';
    counter.textContent = `${current} / ${max}`;
    counter.classList.toggle('is-near-limit', current >= Math.floor(max * 0.9));
    counter.classList.toggle('is-at-limit', current >= max);

    return counter;
}

function syncCounter(counter, current, max) {
    counter.textContent = `${current} / ${max}`;
    counter.classList.toggle('is-near-limit', current >= Math.floor(max * 0.9));
    counter.classList.toggle('is-at-limit', current >= max);
}

function setDesignerInputInvalid(input, invalid) {
    input.classList.toggle('is-invalid', invalid);
    input.setAttribute('aria-invalid', invalid ? 'true' : 'false');
}

function notifyDesignerChanged() {
    window.dispatchEvent(new CustomEvent('theralink-template-designer-changed'));
}

function notifyDesignerChangedDebounced(delayMs = 220) {
    if (titleNotifyTimer) {
        clearTimeout(titleNotifyTimer);
    }

    titleNotifyTimer = setTimeout(() => {
        titleNotifyTimer = null;
        notifyDesignerChanged();
    }, delayMs);
}

function prefersReducedMotion() {
    return typeof window !== 'undefined'
        && typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function clearUndoDelete() {
    if (undoDeleteTimer) {
        clearTimeout(undoDeleteTimer);
        undoDeleteTimer = null;
    }

    pendingUndoDelete = null;
    document.getElementById('tpl-designer-undo')?.remove();
}

function showUndoDeleteToast() {
    document.getElementById('tpl-designer-undo')?.remove();

    const toast = document.createElement('div');
    toast.id = 'tpl-designer-undo';
    toast.className = 'tpl-designer-undo';
    toast.setAttribute('role', 'status');

    const copy = document.createElement('span');
    copy.className = 'tpl-designer-undo__copy';
    copy.textContent = 'Question deleted';

    const undo = document.createElement('button');
    undo.type = 'button';
    undo.className = 'tpl-designer-undo__btn';
    undo.textContent = 'Undo';
    undo.addEventListener('click', () => {
        undoDelete();
    });

    toast.appendChild(copy);
    toast.appendChild(undo);

    const canvas = document.getElementById(DESIGNER_CANVAS_ID);
    const host = canvas?.closest('.tpl-designer') || canvas?.parentElement || document.body;
    host.appendChild(toast);

    if (undoDeleteTimer) {
        clearTimeout(undoDeleteTimer);
    }

    undoDeleteTimer = setTimeout(() => {
        clearUndoDelete();
    }, 5000);
}

function undoDelete() {
    if (! pendingUndoDelete) {
        return;
    }

    const { element, index } = pendingUndoDelete;
    clearUndoDelete();
    insertElement(element, index);
    announceDesigner('Question restored');
}

function duplicateSelected() {
    if (selectedIndex === null || ! elements()[selectedIndex]) {
        return;
    }

    const source = elements()[selectedIndex];
    const clone = JSON.parse(JSON.stringify(source));
    clone.name = uniqueName();
    delete clone.theralinkFieldId;
    insertElement(clone, selectedIndex + 1);
    announceDesigner(`${typeLabel(clone)} duplicated`);
}

function applyPatientView(enabled) {
    const designer = document.querySelector('.tpl-designer');
    designer?.classList.toggle('tpl-designer--patient-view', enabled);

    const toggle = document.getElementById('tpl-patient-view-toggle');
    if (toggle instanceof HTMLInputElement && toggle.checked !== enabled) {
        toggle.checked = enabled;
    }

    try {
        window.sessionStorage.setItem('theralink-tpl-patient-view', enabled ? '1' : '0');
    } catch {
        // ignore storage failures
    }
}

function bindPatientViewToggle() {
    const toggle = document.getElementById('tpl-patient-view-toggle');
    if (! (toggle instanceof HTMLInputElement) || toggle.dataset.bound === '1') {
        return;
    }

    toggle.dataset.bound = '1';

    let enabled = false;
    try {
        enabled = window.sessionStorage.getItem('theralink-tpl-patient-view') === '1';
    } catch {
        enabled = false;
    }

    applyPatientView(enabled);
    toggle.addEventListener('change', () => {
        applyPatientView(toggle.checked);
    });
}

function announceDesigner(message) {
    let live = document.getElementById('tpl-designer-live');

    if (! live) {
        live = document.createElement('div');
        live.id = 'tpl-designer-live';
        live.className = 'tpl-designer-live';
        live.setAttribute('aria-live', 'polite');
        live.setAttribute('aria-atomic', 'true');
        document.body.appendChild(live);
    }

    live.textContent = '';
    window.requestAnimationFrame(() => {
        live.textContent = message;
    });
}

function moveSelectedBy(delta) {
    if (selectedIndex === null) {
        return;
    }

    const from = selectedIndex;
    const target = from + delta;

    if (target < 0 || target >= elements().length) {
        return;
    }

    moveElement(from, delta < 0 ? from - 1 : from + 2);
    announceDesigner(`Moved to position ${(selectedIndex ?? 0) + 1} of ${elements().length}`);
}

function appendPropsGroup(host, title) {
    const group = document.createElement('div');
    group.className = 'tpl-designer__group';
    const heading = document.createElement('p');
    heading.className = 'tpl-designer__group-title';
    heading.textContent = title;
    group.appendChild(heading);
    host.appendChild(group);

    return group;
}

function buildEmptyCanvas() {
    const empty = document.createElement('div');
    empty.className = 'tpl-designer__empty';

    const icon = document.createElement('div');
    icon.className = 'tpl-designer__empty-icon';
    icon.setAttribute('aria-hidden', 'true');
    icon.textContent = '+';

    const title = document.createElement('p');
    title.className = 'tpl-designer__empty-title';
    title.textContent = 'No questions yet';

    const copy = document.createElement('p');
    copy.className = 'tpl-designer__empty-copy';
    copy.textContent = 'Drag a type from the toolbox, or start with one of these:';

    const chips = document.createElement('div');
    chips.className = 'tpl-designer__empty-chips';

    [
        ['text', 'Text'],
        ['scale', 'Scale'],
        ['boolean', 'Yes / No'],
        ['section', 'Section'],
    ].forEach(([type, label]) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'tpl-designer__empty-chip';
        button.textContent = label;
        button.addEventListener('click', () => {
            insertElement(defaultElement(type), null);
        });
        chips.appendChild(button);
    });

    empty.appendChild(icon);
    empty.appendChild(title);
    empty.appendChild(copy);
    empty.appendChild(chips);

    return empty;
}

function bindDesignerKeyboard() {
    if (document.documentElement.dataset.tplDesignerKeys === '1') {
        return;
    }

    document.documentElement.dataset.tplDesignerKeys = '1';

    document.addEventListener('keydown', (event) => {
        const page = event.target instanceof Element
            ? event.target.closest('.template-builder-page')
            : null;
        const designer = event.target instanceof Element
            ? event.target.closest('.tpl-designer')
            : null;

        if (! page && ! designer) {
            return;
        }

        const typing = event.target instanceof HTMLElement
            && event.target.matches('input, textarea, select, [contenteditable="true"]');

        if (event.altKey && event.key === 'ArrowUp' && designer) {
            event.preventDefault();
            moveSelectedBy(-1);

            return;
        }

        if (event.altKey && event.key === 'ArrowDown' && designer) {
            event.preventDefault();
            moveSelectedBy(1);

            return;
        }

        if (typing) {
            return;
        }

        const key = event.key.toLowerCase();
        const mod = event.metaKey || event.ctrlKey;

        if (mod && key === 'd' && designer) {
            event.preventDefault();
            duplicateSelected();

            return;
        }

        if (mod && key === 'z' && pendingUndoDelete && ! event.shiftKey) {
            event.preventDefault();
            undoDelete();

            return;
        }

        if ((event.key === 'Delete' || event.key === 'Backspace') && designer) {
            event.preventDefault();
            removeSelected();

            return;
        }

        if (! mod && key === 'n' && designer) {
            event.preventDefault();
            insertElement(defaultElement('text'), null);
        }
    });
}

function applyQuestionTitle(element, rawValue, index = null) {
    const value = String(rawValue ?? '').slice(0, FIELD_LIMITS.labelMax);
    element.title = value;

    if (element.type === 'html') {
        element.html = sectionHtml(value || 'Untitled section');
    }

    const targetIndex = index === null ? selectedIndex : index;

    if (targetIndex === null) {
        return value;
    }

    const cardTitle = document.querySelector(
        `[data-designer-index="${targetIndex}"] .tpl-designer-card__title-input`,
    );
    if (cardTitle instanceof HTMLInputElement && document.activeElement !== cardTitle && cardTitle.value !== value) {
        cardTitle.value = value;
        cardTitle.classList.toggle('is-invalid', value.trim() === '');
    }

    // Keep section-header body preview in sync while typing (avoid full remount/focus loss).
    if (element.type === 'html') {
        const sectionTitle = document.querySelector(
            `[data-designer-index="${targetIndex}"] .tpl-fillout-section__title`,
        );
        if (sectionTitle) {
            sectionTitle.textContent = value.trim() === '' ? 'Untitled section' : value;
        }
    }

    const propsTitle = document.getElementById('tpl-prop-title');
    if (
        selectedIndex === targetIndex
        && propsTitle instanceof HTMLInputElement
        && document.activeElement !== propsTitle
        && propsTitle.value !== value
    ) {
        propsTitle.value = value;
        const empty = value.trim() === '';
        setDesignerInputInvalid(propsTitle, empty);
        const counter = propsTitle.nextElementSibling;
        if (counter?.classList?.contains('tpl-designer__counter')) {
            syncCounter(counter, value.length, FIELD_LIMITS.labelMax);
        }
        const error = counter?.nextElementSibling;
        if (error?.classList?.contains('tpl-designer__error')) {
            error.hidden = !empty;
        }
    }

    notifyDesignerChangedDebounced();

    return value;
}

function clampInt(value, min, max, fallback) {
    const parsed = Number.parseInt(String(value), 10);

    if (! Number.isFinite(parsed)) {
        return fallback;
    }

    return Math.min(max, Math.max(min, parsed));
}

function ensureAnswerLimits(element) {
    if (element.type === 'text' && ! element.inputType) {
        element.maxLength = FIELD_LIMITS.textAnswerMax;
    }

    if (element.type === 'comment') {
        element.maxLength = FIELD_LIMITS.textareaAnswerMax;
    }
}

function disposeCanvasSurveys() {
    canvasSurveys = [];
}

function appendChoiceGroup(host, choices, inputType) {
    const group = document.createElement('div');
    group.className = 'tpl-fillout-choice-group';

    choices.forEach((choice, index) => {
        const label = document.createElement('label');
        label.className = 'tpl-fillout-choice is-disabled';
        const input = document.createElement('input');
        input.type = inputType;
        input.disabled = true;
        input.tabIndex = -1;
        if (inputType === 'radio') {
            input.name = `designer-preview-${Date.now()}-${index}`;
            input.value = typeof choice === 'object' ? String(choice?.value ?? '') : String(choice);
        }
        const text = document.createElement('span');
        text.className = 'tpl-fillout-choice__label';
        text.textContent = typeof choice === 'object'
            ? String(choice?.text ?? choice?.value ?? '')
            : String(choice);
        label.appendChild(input);
        label.appendChild(text);
        group.appendChild(label);
    });

    host.appendChild(group);
}

function buildNativePreviewControl(element) {
    const wrap = document.createElement('div');
    wrap.className = 'tpl-designer-native';

    if (element.type === 'html') {
        const section = document.createElement('div');
        section.className = 'tpl-fillout-section';
        const eyebrow = document.createElement('p');
        eyebrow.className = 'tpl-fillout-section__eyebrow';
        eyebrow.textContent = 'Section';
        const title = document.createElement('h3');
        title.className = 'tpl-fillout-section__title';
        title.textContent = element.title || 'Untitled section';
        section.appendChild(eyebrow);
        section.appendChild(title);
        wrap.appendChild(section);

        return wrap;
    }

    if (element.type === 'matrixdropdown') {
        const rows = Array.isArray(element.rows) ? element.rows : [];
        const columns = Array.isArray(element.columns) ? element.columns : [];
        const tableWrap = document.createElement('div');
        tableWrap.className = 'tpl-fillout-grid-wrap';
        const table = document.createElement('table');
        table.className = 'tpl-fillout-grid-table';
        const thead = document.createElement('thead');
        const headRow = document.createElement('tr');
        headRow.appendChild(document.createElement('th'));
        columns.forEach((column) => {
            const th = document.createElement('th');
            th.textContent = String(column?.title ?? column?.name ?? '');
            headRow.appendChild(th);
        });
        thead.appendChild(headRow);
        table.appendChild(thead);
        const tbody = document.createElement('tbody');
        rows.forEach((row) => {
            const tr = document.createElement('tr');
            const rowLabel = document.createElement('td');
            rowLabel.textContent = String(row?.text ?? row?.value ?? '');
            tr.appendChild(rowLabel);
            columns.forEach(() => {
                const td = document.createElement('td');
                const input = document.createElement('input');
                input.type = 'number';
                input.className = 'tpl-fillout-grid-input';
                input.disabled = true;
                input.tabIndex = -1;
                td.appendChild(input);
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        });
        table.appendChild(tbody);
        tableWrap.appendChild(table);
        wrap.appendChild(tableWrap);

        return wrap;
    }

    if (element.type === 'comment') {
        const input = document.createElement('textarea');
        input.className = 'tpl-designer-underline';
        input.rows = 2;
        input.disabled = true;
        input.tabIndex = -1;
        input.placeholder = 'Type your answer';
        wrap.appendChild(input);

        return wrap;
    }

    if (element.type === 'dropdown') {
        const select = document.createElement('select');
        select.className = 'tpl-fillout-input';
        select.disabled = true;
        select.tabIndex = -1;
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = '— Select —';
        select.appendChild(placeholder);
        choiceTexts(element).forEach((optionText) => {
            const option = document.createElement('option');
            option.value = optionText;
            option.textContent = optionText;
            select.appendChild(option);
        });
        wrap.appendChild(select);

        return wrap;
    }

    if (element.type === 'checkbox') {
        appendChoiceGroup(wrap, choiceTexts(element), 'checkbox');

        return wrap;
    }

    if (element.type === 'radiogroup') {
        const choices = Array.isArray(element.choices) && element.choices.length > 0
            ? element.choices
            : [
                { value: '1', text: 'Yes' },
                { value: '0', text: 'No' },
            ];
        appendChoiceGroup(wrap, choices, 'radio');

        return wrap;
    }

    if (element.type === 'rating') {
        const min = Number(element.rateMin ?? 0);
        const max = Number(element.rateMax ?? 10);
        const step = Math.max(1, Number(element.rateStep ?? 1));
        const labels = document.createElement('div');
        labels.className = 'tpl-fillout-scale-labels';
        const minLabel = document.createElement('span');
        minLabel.textContent = String(min);
        const maxLabel = document.createElement('span');
        maxLabel.textContent = String(max);
        labels.appendChild(minLabel);
        labels.appendChild(maxLabel);
        wrap.appendChild(labels);
        const grid = document.createElement('div');
        grid.className = 'tpl-fillout-scale-grid';
        for (let level = min; level <= max; level += step) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'tpl-fillout-scale-btn';
            button.disabled = true;
            button.tabIndex = -1;
            button.textContent = String(level);
            grid.appendChild(button);
        }
        wrap.appendChild(grid);

        return wrap;
    }

    const input = document.createElement('input');
    input.className = 'tpl-designer-underline';
    input.disabled = true;
    input.tabIndex = -1;
    if (element.type === 'text' && element.inputType === 'number') {
        input.type = 'text';
        input.inputMode = 'decimal';
        input.placeholder = 'Enter a number';
    } else if (element.type === 'text' && element.inputType === 'date') {
        input.type = 'text';
        input.placeholder = 'Select a date';
    } else {
        input.type = 'text';
        input.placeholder = 'Type your answer';
    }
    wrap.appendChild(input);

    return wrap;
}

function remountCardWidget(index) {
    const element = elements()[index];
    const card = document.querySelector(`[data-designer-index="${index}"]`);

    if (!element || !card) {
        return;
    }

    let host = card.querySelector(`[data-designer-widget="${index}"]`);
    if (host) {
        host.remove();
    }

    host = document.createElement('div');
    host.className = 'tpl-designer-card__widget';
    host.dataset.designerWidget = String(index);
    if (element.type === 'html') {
        host.classList.add('tpl-designer-card__widget--section');
        card.classList.add('tpl-designer-card--section');
    }
    host.appendChild(buildNativePreviewControl(element));
    card.appendChild(host);
}

function insertElement(element, atIndex) {
    const list = elements();
    const index = atIndex === null || atIndex === undefined ? list.length : atIndex;
    list.splice(Math.max(0, Math.min(index, list.length)), 0, element);
    selectedIndex = Math.max(0, Math.min(index, list.length - 1));
    enteringCardIndex = selectedIndex;
    renderDesigner();
    notifyDesignerChanged();
    announceDesigner(`${typeLabel(element)} added`);
}

function moveElement(from, to) {
    const list = elements();

    if (from < 0 || from >= list.length || to < 0 || to > list.length || from === to) {
        return;
    }

    const [moved] = list.splice(from, 1);
    const dest = to > from ? to - 1 : to;
    list.splice(dest, 0, moved);
    selectedIndex = dest;
    renderDesigner();
    notifyDesignerChanged();
}

function clearDesignerDropState() {
    document.querySelectorAll('.tpl-designer-card').forEach((node) => {
        node.classList.remove('is-drop-target', 'is-drop-before', 'is-drop-after', 'is-dragging');
        node.removeAttribute('aria-grabbed');
    });

    const canvas = document.getElementById(DESIGNER_CANVAS_ID);
    canvas?.classList.remove('is-reordering');
}

function beginCardDrag(event, index) {
    dragFromIndex = index;
    toolboxDragType = null;
    dragPlaceAfter = false;

    const transfer = event.dataTransfer;
    if (transfer) {
        transfer.effectAllowed = 'move';
        transfer.setData('text/plain', `reorder:${index}`);
    }

    const card = event.currentTarget.closest('.tpl-designer-card');
    card?.classList.add('is-dragging');
    card?.setAttribute('aria-grabbed', 'true');
    document.getElementById(DESIGNER_CANVAS_ID)?.classList.add('is-reordering');
}

function updateCardDropIndicator(card, event) {
    const rect = card.getBoundingClientRect();
    const placeAfter = event.clientY > rect.top + (rect.height / 2);
    dragPlaceAfter = placeAfter;

    document.querySelectorAll('.tpl-designer-card').forEach((node) => {
        if (node === card) {
            return;
        }

        node.classList.remove('is-drop-target', 'is-drop-before', 'is-drop-after');
    });

    card.classList.add('is-drop-target');
    card.classList.toggle('is-drop-before', !placeAfter);
    card.classList.toggle('is-drop-after', placeAfter);
}

function finishCardDrop(event, targetIndex) {
    event.preventDefault();
    event.stopPropagation();

    const from = dragFromIndex;
    const placeAfter = dragPlaceAfter;
    clearDesignerDropState();

    if (toolboxDragType) {
        const insertAt = placeAfter ? targetIndex + 1 : targetIndex;
        insertElement(defaultElement(toolboxDragType), insertAt);
        toolboxDragType = null;
        dragFromIndex = null;

        return;
    }

    if (from === null || from === targetIndex) {
        dragFromIndex = null;

        return;
    }

    const to = placeAfter ? targetIndex + 1 : targetIndex;
    moveElement(from, to);
    dragFromIndex = null;
}

function removeSelected() {
    if (selectedIndex === null) {
        return;
    }

    const element = elements()[selectedIndex];

    if (! element || isLocked(element)) {
        return;
    }

    const removedIndex = selectedIndex;
    const snapshot = JSON.parse(JSON.stringify(element));
    elements().splice(selectedIndex, 1);
    selectedIndex = elements().length === 0 ? null : Math.min(selectedIndex, elements().length - 1);
    pendingUndoDelete = { element: snapshot, index: removedIndex };
    renderDesigner();
    notifyDesignerChanged();
    announceDesigner('Question removed');
    showUndoDeleteToast();
}

function bindToolbox() {
    document.querySelectorAll('[data-toolbox-type]').forEach((button) => {
        if (button.dataset.bound === '1') {
            return;
        }

        button.dataset.bound = '1';

        button.addEventListener('click', () => {
            insertElement(defaultElement(button.getAttribute('data-toolbox-type')), null);
        });

        button.addEventListener('dragstart', (event) => {
            toolboxDragType = button.getAttribute('data-toolbox-type');
            dragFromIndex = null;
            event.dataTransfer?.setData('text/plain', toolboxDragType || '');
            event.dataTransfer.effectAllowed = 'copy';
        });

        button.addEventListener('dragend', () => {
            toolboxDragType = null;
        });
    });
}

function revealDesignerPropsOnNarrowScreens() {
    if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
        return;
    }

    if (! window.matchMedia('(max-width: 1100px)').matches) {
        return;
    }

    const host = document.getElementById(DESIGNER_PROPS_ID);
    if (! host) {
        return;
    }

    requestAnimationFrame(() => {
        host.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
    });
}

function renderProps() {
    const host = document.getElementById(DESIGNER_PROPS_ID);

    if (!host) {
        return;
    }

    host.innerHTML = '';
    host.classList.toggle('is-open', selectedIndex !== null && Boolean(elements()[selectedIndex]));

    if (selectedIndex === null || !elements()[selectedIndex]) {
        const empty = document.createElement('p');
        empty.className = 'tpl-designer__hint';
        empty.textContent = 'Select a question to edit its wording, options, and required state.';
        host.appendChild(empty);

        return;
    }

    const element = elements()[selectedIndex];
    const locked = isLocked(element);
    ensureAnswerLimits(element);

    const sheetHead = document.createElement('div');
    sheetHead.className = 'tpl-designer__props-head';
    const heading = document.createElement('p');
    heading.className = 'tpl-designer__toolbox-label';
    heading.textContent = locked ? 'Locked question' : 'Question settings';
    sheetHead.appendChild(heading);

    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'tpl-designer__props-close';
    close.setAttribute('aria-label', 'Close settings');
    close.textContent = '×';
    close.addEventListener('click', () => {
        selectedIndex = null;
        document.querySelectorAll('.tpl-designer-card').forEach((node) => {
            node.classList.remove('is-selected');
        });
        renderProps();
    });
    sheetHead.appendChild(close);
    host.appendChild(sheetHead);

    if (locked) {
        const lockedNote = document.createElement('p');
        lockedNote.className = 'tpl-designer__hint tpl-designer__hint--locked';
        lockedNote.textContent = 'This question already has patient answers, so its structure stays locked.';
        host.appendChild(lockedNote);
    }

    const wording = appendPropsGroup(host, 'Wording');

    const titleLabel = document.createElement('label');
    titleLabel.className = 'tpl-designer__field-label';
    titleLabel.setAttribute('for', 'tpl-prop-title');
    titleLabel.textContent = element.type === 'html' ? 'Section title' : 'Question title';
    wording.appendChild(titleLabel);

    const titleInput = document.createElement('input');
    titleInput.id = 'tpl-prop-title';
    titleInput.className = 'tpl-designer__input';
    titleInput.type = 'text';
    titleInput.required = true;
    titleInput.minLength = 1;
    titleInput.maxLength = FIELD_LIMITS.labelMax;
    titleInput.value = (element.title || '').slice(0, FIELD_LIMITS.labelMax);
    titleInput.disabled = locked;
    const titleCounter = designerCounter(titleInput.value.length, FIELD_LIMITS.labelMax);
    const titleError = designerError('Question title is required.');
    const syncTitleError = () => {
        const empty = titleInput.value.trim() === '';
        titleError.hidden = !empty;
        setDesignerInputInvalid(titleInput, empty);
        syncCounter(titleCounter, titleInput.value.length, FIELD_LIMITS.labelMax);
        const card = document.querySelector(`[data-designer-index="${selectedIndex}"]`);
        card?.classList.toggle('is-invalid', empty);
    };
    titleInput.addEventListener('input', () => {
        if (titleInput.value.length > FIELD_LIMITS.labelMax) {
            titleInput.value = titleInput.value.slice(0, FIELD_LIMITS.labelMax);
        }
        applyQuestionTitle(element, titleInput.value, selectedIndex);
        syncTitleError();
    });
    titleInput.addEventListener('blur', syncTitleError);
    wording.appendChild(titleInput);
    wording.appendChild(titleCounter);
    wording.appendChild(titleError);
    syncTitleError();

    if (element.type !== 'html') {
        const behavior = appendPropsGroup(host, 'Behavior');
        const requiredWrap = document.createElement('label');
        requiredWrap.className = 'tpl-designer__check';
        const required = document.createElement('input');
        required.type = 'checkbox';
        required.checked = Boolean(element.isRequired);
        required.disabled = locked;
        required.addEventListener('change', () => {
            element.isRequired = required.checked;
            remountCardWidget(selectedIndex);
            notifyDesignerChanged();
        });
        requiredWrap.appendChild(required);
        requiredWrap.appendChild(document.createTextNode(' Required'));
        behavior.appendChild(requiredWrap);
    }

    if (isOptionType(element) && !locked) {
        const optionsGroup = appendPropsGroup(host, 'Options');
        const optionsHint = document.createElement('p');
        optionsHint.className = 'tpl-designer__limit-hint';
        optionsHint.textContent = `Up to ${FIELD_LIMITS.optionsMaxCount} options.`;
        optionsGroup.appendChild(optionsHint);

        const choices = choiceTexts(element);
        choices.forEach((text, optionIndex) => {
            const row = document.createElement('div');
            row.className = 'tpl-designer__option-row';
            const input = document.createElement('input');
            input.className = 'tpl-designer__input';
            input.type = 'text';
            input.required = true;
            input.maxLength = FIELD_LIMITS.optionMax;
            input.value = text.slice(0, FIELD_LIMITS.optionMax);
            const optionCounter = designerCounter(input.value.length, FIELD_LIMITS.optionMax);
            const optionError = designerError('Option text is required.');
            const syncOptionError = () => {
                const empty = input.value.trim() === '';
                optionError.hidden = !empty;
                setDesignerInputInvalid(input, empty);
                syncCounter(optionCounter, input.value.length, FIELD_LIMITS.optionMax);
            };
            input.addEventListener('input', () => {
                if (input.value.length > FIELD_LIMITS.optionMax) {
                    input.value = input.value.slice(0, FIELD_LIMITS.optionMax);
                }
                const next = choiceTexts(element);
                next[optionIndex] = input.value;
                element.choices = next;
                remountCardWidget(selectedIndex);
                syncOptionError();
                notifyDesignerChanged();
            });
            input.addEventListener('blur', syncOptionError);
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'tpl-designer__link';
            remove.textContent = 'Remove';
            remove.addEventListener('click', () => {
                const next = choiceTexts(element).filter((_, index) => index !== optionIndex);
                element.choices = next.length > 0 ? next : ['Option 1'];
                renderDesigner();
                notifyDesignerChanged();
            });
            row.appendChild(input);
            row.appendChild(remove);
            optionsGroup.appendChild(row);
            optionsGroup.appendChild(optionCounter);
            optionsGroup.appendChild(optionError);
            syncOptionError();
        });

        const addOption = document.createElement('button');
        addOption.type = 'button';
        addOption.className = 'tpl-designer__link';
        addOption.textContent = '+ Add option';
        addOption.disabled = choices.length >= FIELD_LIMITS.optionsMaxCount;
        addOption.addEventListener('click', () => {
            const next = choiceTexts(element);
            if (next.length >= FIELD_LIMITS.optionsMaxCount) {
                return;
            }
            next.push(`Option ${next.length + 1}`);
            element.choices = next;
            renderDesigner();
            notifyDesignerChanged();
        });
        optionsGroup.appendChild(addOption);
        if (choices.length >= FIELD_LIMITS.optionsMaxCount) {
            optionsGroup.appendChild(designerError(`You can add at most ${FIELD_LIMITS.optionsMaxCount} options.`));
        }
    }

    if (isScaleType(element)) {
        const scaleGroup = appendPropsGroup(host, 'Scale');
        const scaleHint = document.createElement('p');
        scaleHint.className = 'tpl-designer__limit-hint';
        scaleHint.textContent = 'Maximum must be greater than or equal to minimum.';
        scaleGroup.appendChild(scaleHint);

        const scaleError = designerError('Maximum must be ≥ minimum, and step must be at least 1.');
        const syncScaleError = () => {
            const min = Number(element.rateMin ?? 0);
            const max = Number(element.rateMax ?? 10);
            const step = Number(element.rateStep ?? 1);
            const invalid = max < min
                || step < FIELD_LIMITS.scaleStepMin
                || step > FIELD_LIMITS.scaleStepMax
                || min < FIELD_LIMITS.scaleValueMin
                || max > FIELD_LIMITS.scaleValueMax;
            scaleError.hidden = !invalid;
        };

        const scaleGrid = document.createElement('div');
        scaleGrid.className = 'tpl-designer__scale-grid';

        [
            ['rateMin', 'Min', FIELD_LIMITS.scaleValueMin, FIELD_LIMITS.scaleValueMax, 0],
            ['rateMax', 'Max', FIELD_LIMITS.scaleValueMin, FIELD_LIMITS.scaleValueMax, 10],
            ['rateStep', 'Step', FIELD_LIMITS.scaleStepMin, FIELD_LIMITS.scaleStepMax, 1],
        ].forEach(([key, labelText, min, max, fallback]) => {
            const field = document.createElement('div');
            field.className = 'tpl-designer__scale-field';
            const label = document.createElement('label');
            label.className = 'tpl-designer__field-label';
            label.textContent = labelText;
            const input = document.createElement('input');
            input.className = 'tpl-designer__input';
            input.type = 'number';
            input.inputMode = 'numeric';
            input.min = String(min);
            input.max = String(max);
            input.step = '1';
            input.value = String(element[key] ?? fallback);
            input.disabled = locked;
            input.addEventListener('change', () => {
                element[key] = clampInt(input.value, min, max, fallback);
                input.value = String(element[key]);
                applyScaleDisplayMode(element);
                remountCardWidget(selectedIndex);
                syncScaleError();
                notifyDesignerChanged();
            });
            input.addEventListener('blur', syncScaleError);
            field.appendChild(label);
            field.appendChild(input);
            scaleGrid.appendChild(field);
        });
        scaleGroup.appendChild(scaleGrid);
        scaleGroup.appendChild(scaleError);
        syncScaleError();
    }

    const orderGroup = appendPropsGroup(host, 'Order');
    const actions = document.createElement('div');
    actions.className = 'tpl-designer__prop-actions';

    const up = document.createElement('button');
    up.type = 'button';
    up.className = 'tpl-designer__ghost';
    up.textContent = 'Move up';
    up.title = 'Alt + ↑';
    up.disabled = selectedIndex === 0;
    up.addEventListener('click', () => moveSelectedBy(-1));

    const down = document.createElement('button');
    down.type = 'button';
    down.className = 'tpl-designer__ghost';
    down.textContent = 'Move down';
    down.title = 'Alt + ↓';
    down.disabled = selectedIndex === elements().length - 1;
    down.addEventListener('click', () => moveSelectedBy(1));

    const del = document.createElement('button');
    del.type = 'button';
    del.className = 'tpl-designer__danger';
    del.textContent = 'Delete';
    del.disabled = locked;
    del.addEventListener('click', removeSelected);

    actions.appendChild(up);
    actions.appendChild(down);
    actions.appendChild(del);
    orderGroup.appendChild(actions);

    const shortcutHint = document.createElement('p');
    shortcutHint.className = 'tpl-designer__limit-hint';
    shortcutHint.textContent = 'Keyboard: Alt + ↑ / ↓ to reorder.';
    orderGroup.appendChild(shortcutHint);

    revealDesignerPropsOnNarrowScreens();
}

function renderDesigner() {
    const canvas = document.getElementById(DESIGNER_CANVAS_ID);

    if (!canvas) {
        return;
    }

    disposeCanvasSurveys();
    canvas.innerHTML = '';

    const list = elements();

    if (list.length === 0) {
        canvas.appendChild(buildEmptyCanvas());
        selectedIndex = null;
        renderProps();

        return;
    }

    list.forEach((element, index) => {
        const card = document.createElement('article');
        card.className = 'tpl-designer-card';
        card.dataset.designerIndex = String(index);
        card.setAttribute('aria-grabbed', 'false');

        if (index === selectedIndex) {
            card.classList.add('is-selected');
        }

        if (isLocked(element)) {
            card.classList.add('is-locked');
        }

        const titleEmpty = String(element.title || '').trim() === '';
        if (titleEmpty) {
            card.classList.add('is-invalid');
        }

        if (enteringCardIndex === index && ! prefersReducedMotion()) {
            card.classList.add('is-entering');
        }

        const header = document.createElement('div');
        header.className = 'tpl-designer-card__header';
        header.draggable = true;

        const handle = document.createElement('span');
        handle.className = 'tpl-designer-card__handle';
        handle.setAttribute('role', 'button');
        handle.setAttribute('aria-label', 'Reorder. Drag, or use Alt + arrow keys when selected.');
        handle.setAttribute('title', 'Drag to reorder · Alt + ↑/↓');
        handle.tabIndex = 0;
        handle.textContent = '⋮⋮';
        handle.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowUp' && event.altKey) {
                event.preventDefault();
                selectedIndex = index;
                moveSelectedBy(-1);

                return;
            }

            if (event.key === 'ArrowDown' && event.altKey) {
                event.preventDefault();
                selectedIndex = index;
                moveSelectedBy(1);
            }
        });

        const meta = document.createElement('div');
        meta.className = 'tpl-designer-card__meta';
        const badge = document.createElement('span');
        badge.className = 'tpl-designer-card__badge';
        badge.textContent = typeLabel(element);
        const titleInput = document.createElement('input');
        titleInput.type = 'text';
        titleInput.className = 'tpl-designer-card__title-input';
        titleInput.value = (element.title || '').slice(0, FIELD_LIMITS.labelMax);
        titleInput.maxLength = FIELD_LIMITS.labelMax;
        titleInput.placeholder = element.type === 'html' ? 'Section title' : 'Question title';
        titleInput.setAttribute('aria-label', element.type === 'html' ? 'Section title' : 'Question title');
        titleInput.disabled = isLocked(element);
        titleInput.required = true;
        titleInput.classList.toggle('is-invalid', titleEmpty);
        titleInput.addEventListener('click', (event) => {
            event.stopPropagation();
            selectedIndex = index;
            document.querySelectorAll('.tpl-designer-card').forEach((node) => {
                node.classList.toggle('is-selected', node === card);
            });
            if (document.activeElement !== titleInput) {
                renderProps();
            }
        });
        titleInput.addEventListener('focus', () => {
            selectedIndex = index;
            document.querySelectorAll('.tpl-designer-card').forEach((node) => {
                node.classList.toggle('is-selected', node === card);
            });
            const propsTitle = document.getElementById('tpl-prop-title');
            if (!propsTitle) {
                renderProps();
            }
        });
        titleInput.addEventListener('input', () => {
            if (titleInput.value.length > FIELD_LIMITS.labelMax) {
                titleInput.value = titleInput.value.slice(0, FIELD_LIMITS.labelMax);
            }
            selectedIndex = index;
            applyQuestionTitle(element, titleInput.value, index);
            const empty = titleInput.value.trim() === '';
            titleInput.classList.toggle('is-invalid', empty);
            card.classList.toggle('is-invalid', empty);

            const propsTitle = document.getElementById('tpl-prop-title');
            if (!(propsTitle instanceof HTMLInputElement)) {
                renderProps();
            }
        });
        titleInput.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                titleInput.blur();
            }
            event.stopPropagation();
        });
        titleInput.addEventListener('mousedown', (event) => {
            event.stopPropagation();
        });
        meta.appendChild(titleInput);
        meta.appendChild(badge);
        if (isLocked(element)) {
            const lock = document.createElement('span');
            lock.className = 'tpl-designer-card__lock';
            lock.textContent = 'Locked';
            lock.title = 'Has patient answers — structure locked';
            meta.appendChild(lock);
        }

        const actions = document.createElement('div');
        actions.className = 'tpl-designer-card__actions';
        const del = document.createElement('button');
        del.type = 'button';
        del.className = 'tpl-designer-card__action tpl-designer-card__action--danger tpl-designer-card__action--icon';
        del.setAttribute('aria-label', 'Delete question');
        del.setAttribute('title', isLocked(element) ? 'Locked — cannot delete' : 'Delete question');
        del.textContent = '×';
        del.disabled = isLocked(element);
        del.addEventListener('click', (event) => {
            event.stopPropagation();
            selectedIndex = index;
            removeSelected();
        });
        actions.appendChild(del);

        header.appendChild(handle);
        header.appendChild(meta);
        header.appendChild(actions);
        card.appendChild(header);

        const widget = document.createElement('div');
        widget.className = 'tpl-designer-card__widget';
        widget.dataset.designerWidget = String(index);
        card.appendChild(widget);

        header.addEventListener('dragstart', (event) => {
            if (event.target.closest('.tpl-designer-card__action, .tpl-designer-card__title-input')) {
                event.preventDefault();

                return;
            }

            beginCardDrag(event, index);
        });

        header.addEventListener('dragend', () => {
            dragFromIndex = null;
            clearDesignerDropState();
        });

        card.addEventListener('dragover', (event) => {
            if (dragFromIndex === null && !toolboxDragType) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            updateCardDropIndicator(card, event);
        });

        card.addEventListener('dragenter', (event) => {
            if (dragFromIndex === null && !toolboxDragType) {
                return;
            }

            event.preventDefault();
        });

        card.addEventListener('dragleave', (event) => {
            const next = event.relatedTarget;
            if (next instanceof Node && card.contains(next)) {
                return;
            }

            card.classList.remove('is-drop-target', 'is-drop-before', 'is-drop-after');
        });

        card.addEventListener('drop', (event) => {
            finishCardDrop(event, index);
        });

        card.addEventListener('click', () => {
            selectedIndex = index;
            document.querySelectorAll('.tpl-designer-card').forEach((node) => {
                node.classList.toggle('is-selected', node === card);
            });
            renderProps();
        });

        canvas.appendChild(card);
        remountCardWidget(index);
    });

    if (enteringCardIndex !== null) {
        const entered = enteringCardIndex;
        enteringCardIndex = null;
        window.setTimeout(() => {
            document.querySelector(`[data-designer-index="${entered}"]`)?.classList.remove('is-entering');
        }, prefersReducedMotion() ? 0 : 260);
    }

    renderProps();
}

function bindCanvasDrop(canvas) {
    canvas.addEventListener('dragover', (event) => {
        event.preventDefault();
    });

    canvas.addEventListener('drop', (event) => {
        if (!toolboxDragType) {
            return;
        }

        if (event.target.closest('.tpl-designer-card')) {
            return;
        }

        event.preventDefault();
        insertElement(defaultElement(toolboxDragType), null);
        toolboxDragType = null;
    });
}

function getDesignerJSON() {
    try {
        return JSON.parse(JSON.stringify(designerSchema));
    } catch {
        return { pages: [{ name: 'page1', elements: [] }] };
    }
}

function bootDesigner() {
    const canvas = document.getElementById(DESIGNER_CANVAS_ID);

    if (!canvas || canvas.dataset.ready === '1') {
        return;
    }

    canvas.dataset.ready = '1';

    const parsed = parseJsonScript(DESIGNER_SCHEMA_ID);
    designerSchema = parsed && typeof parsed === 'object'
        ? parsed
        : { pages: [{ name: 'page1', elements: [] }] };

    const ids = parseJsonScript(DESIGNER_LOCKED_IDS_ID);
    lockedFieldIds = new Set(
        Array.isArray(ids) ? ids.map((id) => Number(id)).filter((id) => id > 0) : [],
    );

    if (elements().length > 0) {
        selectedIndex = 0;
    }

    bindToolbox();
    bindCanvasDrop(canvas);
    bindDesignerKeyboard();
    bindPatientViewToggle();
    renderDesigner();
}

function bootPageSurveys() {
    bootDesigner();
    bootDetailsPreview();
}

window.TheraLinkTemplateSurvey = {
    mount: mountPreview,
    destroy: destroyPreview,
    applyErrors,
    getData,
    getDesignerJSON,
    undoDelete,
    duplicateSelected,
    applyPatientView,
    boot: bootPageSurveys,
};

let livewireBound = false;

function bindLivewire() {
    if (livewireBound || !window.Livewire || typeof window.Livewire.on !== 'function') {
        return;
    }

    livewireBound = true;

    window.Livewire.on('open-template-survey-preview', (...args) => {
        const payload = eventPayload(args[0]);
        requestAnimationFrame(() => mountPreview(payload.schema ?? null));
    });

    window.Livewire.on('template-survey-preview-errors', (...args) => {
        applyErrors(eventPayload(args[0]).errors ?? {});
    });

    window.Livewire.on('close-template-survey-preview', () => {
        destroyPreview();
    });

    window.Livewire.on('open-fill-template-modal', (...args) => {
        const payload = eventPayload(args[0]);
        requestAnimationFrame(() => fillFromEventPayload(payload));
    });

    window.Livewire.on('template-survey-fill-sync', (...args) => {
        const payload = eventPayload(args[0]);
        requestAnimationFrame(() => fillFromEventPayload(payload));
    });

    window.Livewire.on('template-survey-fill-errors', (...args) => {
        applyErrorsTo(fillSurvey, eventPayload(args[0]).errors ?? {});
    });

    window.Livewire.on('close-fill-template-modal', () => {
        destroyFill();
    });

    window.Livewire.on('template-survey-designer-reset', (...args) => {
        const payload = eventPayload(args[0]);
        const schema = payload.schema && typeof payload.schema === 'object'
            ? payload.schema
            : { pages: [{ name: 'page1', elements: [] }] };
        const ids = Array.isArray(payload.lockedIds) ? payload.lockedIds : [];

        designerSchema = schema;
        lockedFieldIds = new Set(
            ids.map((id) => Number(id)).filter((id) => id > 0),
        );
        selectedIndex = elements().length > 0 ? 0 : null;

        const schemaEl = document.getElementById(DESIGNER_SCHEMA_ID);
        if (schemaEl) {
            schemaEl.textContent = JSON.stringify(schema);
        }

        const lockedEl = document.getElementById(DESIGNER_LOCKED_IDS_ID);
        if (lockedEl) {
            lockedEl.textContent = JSON.stringify(ids);
        }

        requestAnimationFrame(() => renderDesigner());
    });
}

if (window.Livewire) {
    bindLivewire();
} else {
    document.addEventListener('livewire:init', bindLivewire);
}

document.addEventListener('livewire:navigating', () => {
    disposeCanvasSurveys();
    destroyPreview();
    destroyDetails();
    destroyFill();
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootPageSurveys);
} else {
    bootPageSurveys();
}

document.addEventListener('livewire:navigated', bootPageSurveys);
