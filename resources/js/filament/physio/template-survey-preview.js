const PREVIEW_HOST_ID = 'template-survey-preview-host';
const DETAILS_HOST_ID = 'template-survey-details-host';
const FILL_HOST_ID = 'template-survey-fill-host';
const DESIGNER_CANVAS_ID = 'template-survey-designer-canvas';
const DESIGNER_PROPS_ID = 'template-survey-designer-props';
const DESIGNER_SCHEMA_ID = 'template-survey-designer-schema';
const DESIGNER_LOCKED_IDS_ID = 'template-survey-designer-locked-ids';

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

/** @type {string | null} */
let toolboxDragType = null;

/** @type {Set<number>} */
let lockedFieldIds = new Set();

/** @type {Array<object>} */
let canvasSurveys = [];

function surveyGlobal() {
    return window.Survey || null;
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
            return { type: 'comment', name, title: 'Untitled question' };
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
            };
        case 'section':
            return {
                type: 'html',
                name,
                title: 'Untitled section',
                html: sectionHtml('Untitled section'),
            };
        default:
            return { type: 'text', name, title: 'Untitled question' };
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
    titleInput.maxLength = 255;
    titleInput.value = element.title || '';
    titleInput.disabled = locked;
    titleInput.addEventListener('input', () => {
        element.title = titleInput.value;
        if (element.type === 'html') {
            element.html = sectionHtml(titleInput.value || 'Untitled section');
        }
        const titleEl = document.querySelector(`[data-designer-index="${selectedIndex}"] .tpl-designer-card__title`);
        if (titleEl) {
            titleEl.textContent = element.title || 'Untitled question';
        }
        remountCardWidget(selectedIndex);
    });
    host.appendChild(titleInput);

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

        choiceTexts(element).forEach((text, optionIndex) => {
            const row = document.createElement('div');
            row.className = 'tpl-designer__option-row';
            const input = document.createElement('input');
            input.className = 'tpl-designer__input';
            input.type = 'text';
            input.value = text;
            input.addEventListener('input', () => {
                const next = choiceTexts(element);
                next[optionIndex] = input.value;
                element.choices = next;
                remountCardWidget(selectedIndex);
            });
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
        });

        const addOption = document.createElement('button');
        addOption.type = 'button';
        addOption.className = 'tpl-designer__link';
        addOption.textContent = '+ Add option';
        addOption.addEventListener('click', () => {
            const next = choiceTexts(element);
            next.push(`Option ${next.length + 1}`);
            element.choices = next;
            renderDesigner();
        });
        host.appendChild(addOption);
    }

    if (isScaleType(element)) {
        ['rateMin', 'rateMax', 'rateStep'].forEach((key, i) => {
            const label = document.createElement('label');
            label.className = 'tpl-designer__field-label';
            label.textContent = ['Min', 'Max', 'Step'][i];
            const input = document.createElement('input');
            input.className = 'tpl-designer__input';
            input.type = 'number';
            input.value = String(element[key] ?? [0, 10, 1][i]);
            input.disabled = locked;
            input.addEventListener('change', () => {
                const parsed = Number.parseInt(input.value, 10);
                element[key] = Number.isFinite(parsed) ? parsed : [0, 10, 1][i];
                if (key === 'rateStep') {
                    element[key] = Math.max(1, element[key]);
                }
                remountCardWidget(selectedIndex);
            });
            host.appendChild(label);
            host.appendChild(input);
        });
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
}

function remountCardWidget(index) {
    const host = document.querySelector(`[data-designer-widget="${index}"]`);
    const element = elements()[index];
    const Survey = surveyGlobal();

    if (!host || !element || !Survey) {
        return;
    }

    const previous = canvasSurveys[index];
    if (previous && typeof previous.dispose === 'function') {
        previous.dispose();
    }

    host.innerHTML = '';
    const survey = new Survey.Model({
        showNavigationButtons: false,
        showCompletedPage: false,
        showQuestionNumbers: 'off',
        pages: [{ name: 'page1', elements: [JSON.parse(JSON.stringify(element))] }],
    });

    if (typeof survey.applyTheme === 'function') {
        survey.applyTheme(formLibraryTheme(host));
    }

    if (typeof survey.render === 'function') {
        survey.render(host);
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

        const handle = document.createElement('button');
        handle.type = 'button';
        handle.className = 'tpl-designer-card__handle';
        handle.setAttribute('aria-label', 'Drag to reorder');
        handle.draggable = true;
        handle.textContent = '⋮⋮';

        const meta = document.createElement('div');
        meta.className = 'tpl-designer-card__meta';
        const badge = document.createElement('span');
        badge.className = 'tpl-designer-card__badge';
        badge.textContent = typeLabel(element);
        const title = document.createElement('p');
        title.className = 'tpl-designer-card__title';
        title.textContent = element.title || 'Untitled question';
        meta.appendChild(badge);
        meta.appendChild(title);

        header.appendChild(handle);
        header.appendChild(meta);
        card.appendChild(header);

        const widget = document.createElement('div');
        widget.className = 'tpl-designer-card__widget';
        widget.dataset.designerWidget = String(index);
        card.appendChild(widget);

        handle.addEventListener('dragstart', (event) => {
            dragFromIndex = index;
            toolboxDragType = null;
            event.dataTransfer?.setData('text/plain', String(index));
            event.dataTransfer.effectAllowed = 'move';
        });

        handle.addEventListener('dragend', () => {
            dragFromIndex = null;
        });

        card.addEventListener('dragover', (event) => {
            event.preventDefault();
            card.classList.add('is-drop-target');
        });

        card.addEventListener('dragleave', () => {
            card.classList.remove('is-drop-target');
        });

        card.addEventListener('drop', (event) => {
            event.preventDefault();
            card.classList.remove('is-drop-target');

            if (toolboxDragType) {
                insertElement(defaultElement(toolboxDragType), index);
                toolboxDragType = null;

                return;
            }

            if (dragFromIndex !== null && dragFromIndex !== index) {
                moveElement(dragFromIndex, index);
            }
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

    window.Livewire.on('template-survey-designer-reset', () => {
        designerSchema = { pages: [{ name: 'page1', elements: [] }] };
        selectedIndex = null;
        const canvas = document.getElementById(DESIGNER_CANVAS_ID);
        if (canvas) {
            renderDesigner();
        }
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
