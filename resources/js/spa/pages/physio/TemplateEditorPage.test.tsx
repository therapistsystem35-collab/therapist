// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { TemplateEditor, TemplateFieldRow } from '../../lib/api/physio/templates';
import { TemplateEditorPage } from './TemplateEditorPage';

// SurveyJS is heavy and has its own tests; the preview only has to receive the schema.
vi.mock('@/components/common/canvas/survey/SurveyForm', () => ({
  SurveyForm: ({ schema }: { schema: { title?: string } }) => <div data-survey-preview="">{`Survey: ${schema.title ?? ''}`}</div>,
}));

const EDITOR = '/physio/templates/editor';
const PREVIEW = '/physio/templates/editor/preview';
const RESPONSES = { 'GET /physio/templates/:id/responses': { data: { collecting: true, total: 0, filled: 0, first_entry_id: null, questions: [] } } };

const field = (uid: string, extra: Partial<TemplateFieldRow> = {}): TemplateFieldRow => ({
  id: null,
  uid,
  label: '',
  type: 'text',
  required: false,
  options: [],
  scale_min: 0,
  scale_max: 10,
  scale_step: 1,
  grid_rows: [],
  grid_columns: [],
  grid_input: { type: 'number', min: 0, max: 10, suffix: null },
  archived: false,
  ...extra,
});

function editor(extra: Partial<TemplateEditor> = {}): TemplateEditor {
  return {
    id: null,
    read_only: false,
    can_save_draft: true,
    status: 'draft',
    status_label: 'Draft',
    newTemplate_name: '',
    newTemplate_desc: null,
    newTemplate_appliesToCase: true,
    newTemplate_appliesToSession: false,
    newTemplate_allowsRepeat: true,
    newTemplate_fields: [],
    locked_field_ids: [],
    empty_field: field('new'),
    type_options: [
      { value: 'text', label: 'Short answer' },
      { value: 'select', label: 'Dropdown' },
      { value: 'multiselect', label: 'Checkboxes' },
      { value: 'scale', label: 'Linear scale' },
    ],
    option_types: ['select', 'multiselect'],
    scale_type: 'scale',
    section_type: 'section',
    scale_min: 0,
    scale_max: 100,
    preview: { pages: [] },
    links: { library: '/physio-dashboard/templates' },
    ...extra,
  };
}

const saved = editor({
  id: 'tpl9',
  status: 'published',
  status_label: 'Published',
  newTemplate_name: 'Knee intake',
  newTemplate_fields: [
    field('f1', { id: 1, label: 'Where does it hurt?', type: 'select', options: ['Front', 'Back'] }),
    field('f2', { id: 2, label: 'Pain score', type: 'scale' }),
  ],
  locked_field_ids: [1],
});

/** The builder's cards, by their accessible name ("Question 2", "Section 1"). */
const cards = (root: ParentNode, prefix: string) => Array.from(root.querySelectorAll<HTMLElement>(`section[aria-label^="${prefix} "]`));

const open = (search: string, source: TemplateEditor, routes: Record<string, Handler> = {}) =>
  renderPage(<TemplateEditorPage />, { path: `/physio-dashboard/templates/create${search}`, routes: { [`GET ${EDITOR}`]: { data: source }, ...routes } });

async function loaded(search: string, source: TemplateEditor, routes: Record<string, Handler> = {}) {
  const page = await open(search, source, routes);
  await waitFor(() => byLabel(page.root, 'Form title'), 'the editor');
  return page;
}

describe('TemplateEditorPage', () => {
  it('builds a new template with a choice question and publishes it, then moves to its id', async () => {
    const page = await loaded('', editor(), { [`POST ${EDITOR}`]: { data: saved } });
    expect(page.api.last(`GET ${EDITOR}`)?.params).toEqual({ template_id: undefined });
    expect(byRole(page.root, 'heading', 'Create template')).not.toBeNull();
    expect(hasText(page.root, 'No questions yet')).toBe(true);
    expect(byRole(page.root, 'tab', 'Responses')).toBeNull();

    await typeInto(byLabel(page.root, 'Form title'), 'Knee intake');
    await press(byRole(page.root, 'button', 'Add question'));
    expect(hasText(page.root, 'Unsaved changes')).toBe(true);
    await typeInto(byLabel(page.root, 'Question'), 'Where does it hurt?');
    await choose(byLabel(page.root, 'Question type'), 'select');

    // Switching to a dropdown seeds one option; Enter adds the next one.
    await typeInto(byLabel(page.root, 'Option 1'), 'Front');
    await key(byLabel(page.root, 'Option 1'), 'Enter');
    await typeInto(byLabel(page.root, 'Option 2'), 'Back');
    await press(byRole(page.root, 'switch', 'Required'));

    await press(byRole(page.root, 'button', 'Publish'));

    await waitFor(() => page.api.calls(`POST ${EDITOR}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${EDITOR}`))).toMatchObject({
      template_id: null,
      publication: 'published',
      newTemplate_name: 'Knee intake',
      newTemplate_appliesToCase: true,
      newTemplate_fields: [{ id: null, label: 'Where does it hurt?', type: 'select', options: ['Front', 'Back'], required: true }],
    });
    await waitFor(() => page.location().search === '?template_id=tpl9', 'the URL to take the new id');
    await waitFor(() => hasText(page.root, 'All changes saved'), 'the saved state');
  });

  it('adds a section, duplicates and deletes questions', async () => {
    const page = await loaded('', editor({ newTemplate_fields: [field('a', { label: 'Age' })] }), { [`POST ${EDITOR}`]: { data: saved } });

    await press(byRole(page.root, 'button', 'Duplicate Question 1'));
    expect(cards(page.root, 'Question')).toHaveLength(2);

    await press(byRole(page.root, 'button', 'Add section'));
    expect(cards(page.root, 'Section')).toHaveLength(1);

    await press(byRole(page.root, 'button', 'Delete Question 2'));
    expect(cards(page.root, 'Question')).toHaveLength(1);

    await press(byRole(page.root, 'button', 'Save draft'));
    await waitFor(() => page.api.calls(`POST ${EDITOR}`).length === 1);
    expect(bodyOf<{ newTemplate_fields: TemplateFieldRow[] }>(page.api.last(`POST ${EDITOR}`)).newTemplate_fields.map((row) => [row.label, row.type])).toEqual([
      ['Age', 'text'],
      ['', 'section'],
    ]);
  });

  it('puts a 422 on the question it belongs to, and on the title', async () => {
    const page = await loaded('', editor({ newTemplate_fields: [field('a', { label: 'Age' }), field('b')] }), {
      [`POST ${EDITOR}`]: invalid({ newTemplate_name: ['Template name is required.'], 'newTemplate_fields.1.label': ['The label field is required.'] }),
    });

    await press(byRole(page.root, 'button', 'Save draft'));

    await waitFor(() => hasText(page.root, 'The label field is required.'));
    expect(hasText(page.root, 'Template name is required.')).toBe(true);
    expect(cards(page.root, 'Question')[1].textContent).toContain('The label field is required.');
    expect(bodyOf(page.api.last(`POST ${EDITOR}`))).toMatchObject({ publication: 'draft' });
  });

  it('locks the content of an answered question but lets it be deactivated', async () => {
    const page = await loaded('?template_id=tpl9', saved, { ...RESPONSES, [`POST ${EDITOR}`]: { data: saved } });

    const [lockedType, openType] = allByRole(page.root, 'combobox', 'Question type');
    expect(lockedType.hasAttribute('disabled')).toBe(true);
    expect(openType.hasAttribute('disabled')).toBe(false);
    expect((byLabel(page.root, 'Option 1') as HTMLInputElement).value).toBe('Front');
    expect(byLabel(page.root, 'Option 1')?.hasAttribute('disabled')).toBe(true);
    expect(hasText(page.root, 'Has patient answers')).toBe(true);
    expect(byRole(page.root, 'button', 'Delete Question 1')).toBeNull();
    expect(byRole(page.root, 'button', 'Delete Question 2')).not.toBeNull();

    // A published template with nothing changed has nothing to save.
    expect(byRole(page.root, 'button', 'Save changes')?.hasAttribute('disabled')).toBe(true);

    await press(byRole(page.root, 'button', 'Deactivate Question 1'));
    expect(hasText(page.root, 'Deactivated')).toBe(true);
    await press(byRole(page.root, 'button', 'Save changes'));

    await waitFor(() => page.api.calls(`POST ${EDITOR}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${EDITOR}`))).toMatchObject({
      publication: 'published',
      newTemplate_fields: [{ id: 1, archived: true }, { id: 2, archived: false }],
    });
  });

  it('moves a question down from its menu', async () => {
    const page = await loaded('?template_id=tpl9', { ...saved, locked_field_ids: [] }, RESPONSES);

    await key(byRole(page.root, 'button', 'More actions for Question 1'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Move down'), 'the menu'));

    const labels = allByRole(page.root, 'textbox', 'Question').map((input) => (input as HTMLInputElement).value);
    expect(labels).toEqual(['Pain score', 'Where does it hurt?']);
  });

  it('keeps where the template is used on its own tab, and opens it for a 422 there', async () => {
    const page = await loaded('', editor({ newTemplate_name: 'Intake', newTemplate_fields: [field('a', { label: 'Age' })] }), {
      [`POST ${EDITOR}`]: invalid({ newTemplate_appliesToCase: ['Select at least one template context.'] }),
    });

    await press(byRole(page.root, 'tab', 'Settings'));
    await press(byRole(page.root, 'switch', 'Cases'));
    await press(byRole(page.root, 'switch', 'Sessions'));
    await press(byRole(page.root, 'tab', /^Questions/));
    await press(byRole(page.root, 'button', 'Publish'));

    await waitFor(() => hasText(page.root, 'Select at least one template context.'));
    expect(byRole(page.root, 'tab', 'Settings')?.getAttribute('aria-selected')).toBe('true');
    expect(bodyOf(page.api.last(`POST ${EDITOR}`))).toMatchObject({ newTemplate_appliesToCase: false, newTemplate_appliesToSession: true });
  });

  it('previews the unsaved questions, leaving deactivated ones to the server', async () => {
    const page = await loaded('', editor({ newTemplate_name: 'Intake', newTemplate_fields: [field('a', { label: 'Age' })] }), {
      [`POST ${PREVIEW}`]: { data: { title: 'Intake', pages: [] } },
    });
    await typeInto(byLabel(page.root, 'Question'), 'Age in years');

    await press(byRole(page.root, 'tab', 'Preview'));

    await waitFor(() => hasText(page.root, 'Survey: Intake'), 'the preview');
    expect(bodyOf(page.api.last(`POST ${PREVIEW}`))).toMatchObject({ newTemplate_name: 'Intake', newTemplate_fields: [{ label: 'Age in years' }] });
  });

  it('shows a read-only template without any way to edit it', async () => {
    const page = await loaded('?template_id=sys1', { ...saved, id: 'sys1', read_only: true, can_save_draft: false, status_label: 'System' }, RESPONSES);

    expect(hasText(page.root, 'Read only')).toBe(true);
    expect(byLabel(page.root, 'Form title')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'button', 'Publish')).toBeNull();
    expect(byRole(page.root, 'button', 'Save changes')).toBeNull();
    expect(byRole(page.root, 'button', 'Save draft')).toBeNull();
    expect(byRole(page.root, 'button', 'Add question')).toBeNull();
    expect(byRole(page.root, 'button', 'Delete Question 2')).toBeNull();
  });

  it('opens the responses of a saved template on its tab', async () => {
    const page = await loaded('?template_id=tpl9', saved, RESPONSES);

    await press(byRole(page.root, 'tab', 'Responses'));

    await waitFor(() => hasText(page.root, 'Submissions will show up here after someone fills this template.'));
    expect(page.api.last('GET /physio/templates/:id/responses')?.url).toBe('/physio/templates/tpl9/responses');
  });

  it('words the status badge and the question types in Arabic from their codes', async () => {
    const page = await renderPage(<TemplateEditorPage />, { path: '/physio-dashboard/templates/create?template_id=tpl9', locale: 'ar', routes: { [`GET ${EDITOR}`]: { data: saved }, ...RESPONSES } });
    await waitFor(() => hasText(page.root, 'Knee intake') || byLabel(page.root, 'عنوان النموذج'), 'the editor');

    expect(hasText(page.root, 'منشور')).toBe(true);
    expect(hasText(page.root, 'Published')).toBe(false);
    expect(hasText(page.root, 'قائمة منسدلة')).toBe(true);
    expect(hasText(page.root, 'Dropdown')).toBe(false);
  });
});
