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
            `[data-designer-index="${targetIndex}"] .tpl-survey-section__title`,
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
    canvasSurveys.forEach((survey) => {
        if (survey && typeof survey.dispose === 'function') {
            survey.dispose();
        }
    });
    canvasSurveys = [];
}

function insertElement(element, atIndex) {
    const list = elements();
    const index = atIndex === null || atIndex === undefined ? list.length : atIndex;
    list.splice(Math.max(0, Math.min(index, list.length)), 0, element);
    selectedIndex = Math.max(0, Math.min(index, list.length - 1));
    renderDesigner();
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
}

function clearDesignerDropState() {
    document.querySelectorAll('.tpl-designer-card').forEach((node) => {
        node.classList.remove('is-drop-target', 'is-drop-before', 'is-drop-after', 'is-dragging');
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

    elements().splice(selectedIndex, 1);
    selectedIndex = elements().length === 0 ? null : Math.min(selectedIndex, elements().length - 1);
    renderDesigner();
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

    const heading = document.createElement('p');
    heading.className = 'tpl-designer__toolbox-label';
    heading.textContent = locked ? 'Locked question' : 'Question settings';
    host.appendChild(heading);

    const titleLabel = document.createElement('label');
    titleLabel.className = 'tpl-designer__field-label';
    titleLabel.setAttribute('for', 'tpl-prop-title');
    titleLabel.textContent = element.type === 'html' ? 'Section title' : 'Question title';
    host.appendChild(titleLabel);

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
    };
    titleInput.addEventListener('input', () => {
        if (titleInput.value.length > FIELD_LIMITS.labelMax) {
            titleInput.value = titleInput.value.slice(0, FIELD_LIMITS.labelMax);
        }
        applyQuestionTitle(element, titleInput.value, selectedIndex);
        syncTitleError();
    });
    titleInput.addEventListener('blur', syncTitleError);
    host.appendChild(titleInput);
    host.appendChild(titleCounter);
    host.appendChild(titleError);
    syncTitleError();

    if (element.type !== 'html') {
        const requiredWrap = document.createElement('label');
        requiredWrap.className = 'tpl-designer__check';
        const required = document.createElement('input');
        required.type = 'checkbox';
        required.checked = Boolean(element.isRequired);
        required.disabled = locked;
        required.addEventListener('change', () => {
            element.isRequired = required.checked;
            remountCardWidget(selectedIndex);
        });
        requiredWrap.appendChild(required);
        requiredWrap.appendChild(document.createTextNode(' Required'));
        host.appendChild(requiredWrap);
    }

    if (isOptionType(element) && !locked) {
        const optionsLabel = document.createElement('p');
        optionsLabel.className = 'tpl-designer__field-label';
        optionsLabel.textContent = 'Options';
        host.appendChild(optionsLabel);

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
            });
            row.appendChild(input);
            row.appendChild(remove);
            host.appendChild(row);
            host.appendChild(optionCounter);
            host.appendChild(optionError);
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
        });
        host.appendChild(addOption);
        if (choices.length >= FIELD_LIMITS.optionsMaxCount) {
            host.appendChild(designerError(`You can add at most ${FIELD_LIMITS.optionsMaxCount} options.`));
        }
    }

    if (isScaleType(element)) {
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
            });
            field.appendChild(label);
            field.appendChild(input);
            scaleGrid.appendChild(field);
        });
        host.appendChild(scaleGrid);
        host.appendChild(scaleError);
        syncScaleError();
    }

    const actions = document.createElement('div');
    actions.className = 'tpl-designer__prop-actions';

    const up = document.createElement('button');
    up.type = 'button';
    up.className = 'tpl-designer__ghost';
    up.textContent = 'Move up';
    up.disabled = selectedIndex === 0;
    up.addEventListener('click', () => moveElement(selectedIndex, selectedIndex - 1));

    const down = document.createElement('button');
    down.type = 'button';
    down.className = 'tpl-designer__ghost';
    down.textContent = 'Move down';
    down.disabled = selectedIndex === elements().length - 1;
    down.addEventListener('click', () => moveElement(selectedIndex, selectedIndex + 2));

    const del = document.createElement('button');
    del.type = 'button';
    del.className = 'tpl-designer__danger';
    del.textContent = 'Delete';
    del.addEventListener('click', removeSelected);

    actions.appendChild(up);
    actions.appendChild(down);
    actions.appendChild(del);
    host.appendChild(actions);
    revealDesignerPropsOnNarrowScreens();
}

function remountCardWidget(index) {
    const element = elements()[index];
    const Survey = surveyGlobal();
    const card = document.querySelector(`[data-designer-index="${index}"]`);

    if (!element || !Survey || !card) {
        return;
    }

    const previous = canvasSurveys[index];
    if (previous && typeof previous.dispose === 'function') {
        previous.dispose();
    }
    canvasSurveys[index] = null;

    // SurveyJS dispose can detach/empty the previous mount node — always remount into a fresh host.
    let host = card.querySelector(`[data-designer-widget="${index}"]`);
    if (host) {
        host.remove();
    }

    host = document.createElement('div');
    host.className = 'tpl-designer-card__widget';
    host.dataset.designerWidget = String(index);
    card.appendChild(host);

    const clone = JSON.parse(JSON.stringify(element));
    clone.titleLocation = 'hidden';
    ensureAnswerLimits(clone);
    applyScaleDisplayMode(clone);
    applySurveyLibrarySettings(Survey);
    const survey = new Survey.Model({
        showNavigationButtons: false,
        showCompletedPage: false,
        showQuestionNumbers: 'off',
        questionTitleLocation: 'hidden',
        widthMode: 'responsive',
        pages: [{ name: 'page1', elements: [clone] }],
    });

    if (typeof survey.applyTheme === 'function') {
        survey.applyTheme(formLibraryTheme(card.closest('.tpl-survey-preview') || card));
    }

    if (typeof survey.render === 'function') {
        survey.render(host);
    } else if (typeof Survey.renderSurvey === 'function') {
        Survey.renderSurvey(survey, host);
    }

    canvasSurveys[index] = survey;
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
        const empty = document.createElement('div');
        empty.className = 'tpl-designer__empty';
        empty.textContent = 'Drag a question type here, or click one in the toolbox.';
        canvas.appendChild(empty);
        renderProps();

        return;
    }

    list.forEach((element, index) => {
        const card = document.createElement('article');
        card.className = 'tpl-designer-card';
        card.dataset.designerIndex = String(index);

        if (index === selectedIndex) {
            card.classList.add('is-selected');
        }

        if (isLocked(element)) {
            card.classList.add('is-locked');
        }

        const header = document.createElement('div');
        header.className = 'tpl-designer-card__header';
        header.draggable = true;

        const handle = document.createElement('span');
        handle.className = 'tpl-designer-card__handle';
        handle.setAttribute('role', 'button');
        handle.setAttribute('aria-label', 'Drag to reorder');
        handle.setAttribute('title', 'Drag to reorder');
        handle.tabIndex = 0;
        handle.textContent = '⋮⋮';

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
        titleInput.classList.toggle('is-invalid', titleInput.value.trim() === '');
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
            titleInput.classList.toggle('is-invalid', titleInput.value.trim() === '');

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
        meta.appendChild(badge);
        meta.appendChild(titleInput);

        const actions = document.createElement('div');
        actions.className = 'tpl-designer-card__actions';
        const del = document.createElement('button');
        del.type = 'button';
        del.className = 'tpl-designer-card__action tpl-designer-card__action--danger';
        del.setAttribute('aria-label', 'Delete question');
        del.textContent = 'Delete';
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
    applySurveyLibrarySettings(surveyGlobal());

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
    renderDesigner();
}

window.TheraLinkTemplateSurvey = {
    mount: mountPreview,
    destroy: destroyPreview,
    applyErrors,
    getData,
    getDesignerJSON,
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

function bootPageSurveys() {
    bootDesigner();
    bootDetailsPreview();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootPageSurveys);
} else {
    bootPageSurveys();
}

document.addEventListener('livewire:navigated', bootPageSurveys);
