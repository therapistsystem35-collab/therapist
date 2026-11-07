// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { TemplateEditor, TemplateFieldRow } from '../../lib/api/physio/templates';
import { TemplateEditorPage } from './TemplateEditorPage';

// SurveyJS is heavy and has its own tests; the preview is not under test here.
vi.mock('@/components/common/canvas/survey/SurveyForm', () => ({ SurveyForm: () => <div data-survey-preview="" /> }));

const EDITOR = '/physio/templates/editor';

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
      { value: 'text', label: 'Short text' },
      { value: 'radio', label: 'Single choice' },
      { value: 'scale', label: 'Scale' },
    ],
    option_types: ['radio'],
    scale_type: 'scale',
    preview: { elements: [] } as unknown as TemplateEditor['preview'],
    links: { library: '/physio-dashboard/templates' },
    ...extra,
  };
}

const saved = editor({
  id: 'tpl9',
  status: 'published',
  status_label: 'Published',
  newTemplate_name: 'Knee intake',
  newTemplate_fields: [field('f1', { id: 1, label: 'Where does it hurt?', type: 'radio', options: ['Front', 'Back'] }), field('f2', { id: 2, label: 'Pain score', type: 'scale' })],
  locked_field_ids: [1],
});

const open = (search: string, source: TemplateEditor, routes: Record<string, Handler> = {}) =>
  renderPage(<TemplateEditorPage />, { path: `/physio-dashboard/templates/create${search}`, routes: { [`GET ${EDITOR}`]: { data: source }, ...routes } });

async function loaded(search: string, source: TemplateEditor, routes: Record<string, Handler> = {}) {
  const page = await open(search, source, routes);
  await waitFor(() => byLabel(page.root, 'Name'), 'the editor');
  return page;
}

describe('TemplateEditorPage', () => {
  it('builds a new template and publishes it, then moves to its id', async () => {
    const page = await loaded('', editor(), { [`POST ${EDITOR}`]: { data: saved } });
    expect(page.api.last(`GET ${EDITOR}`)?.params).toEqual({ template_id: undefined });
    expect(byRole(page.root, 'heading', 'Create template')).not.toBeNull();
    expect(byRole(page.root, 'tablist')).toBeNull();

    await typeInto(byLabel(page.root, 'Name'), 'Knee intake');
    await press(byRole(page.root, 'button', 'Add question'));
    await typeInto(byLabel(page.root, 'Question'), 'Where does it hurt?');
    await press(byRole(page.root, 'button', 'Publish'));

    await waitFor(() => page.api.calls(`POST ${EDITOR}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${EDITOR}`))).toMatchObject({
      template_id: null,
      publication: 'published',
      newTemplate_name: 'Knee intake',
      newTemplate_appliesToCase: true,
      newTemplate_fields: [{ uid: 'new-0', label: 'Where does it hurt?', type: 'text' }],
    });
    await waitFor(() => page.location().search === '?template_id=tpl9', 'the URL to take the new id');
  });

  it('saves a draft, and shows a 422 on the name', async () => {
    const page = await loaded('', editor(), { [`POST ${EDITOR}`]: invalid({ newTemplate_name: ['The name is required.'] }) });

    await press(byRole(page.root, 'button', 'Save draft'));

    await waitFor(() => hasText(page.root, 'The name is required.'));
    expect(bodyOf(page.api.last(`POST ${EDITOR}`))).toMatchObject({ publication: 'draft' });
  });

  it('keeps questions that already have answers from changing type or being removed', async () => {
    const page = await loaded('?template_id=tpl9', saved, { 'GET /physio/templates/:id/responses': { data: { collecting: true, total: 0, filled: 0, first_entry_id: null, questions: [] } } });

    const [locked, open_] = allByRole(page.root, 'combobox', 'Type');
    expect(locked.hasAttribute('disabled')).toBe(true);
    expect(open_.hasAttribute('disabled')).toBe(false);
    expect((byLabel(page.root, 'Options') as HTMLInputElement).value).toBe('Front, Back');
    expect(byLabel(page.root, 'Scale maximum')).not.toBeNull();
    expect(allByRole(page.root, 'button', 'Remove')).toHaveLength(1);
  });

  it('shows a read-only template without any way to edit it', async () => {
    const page = await loaded('?template_id=sys1', { ...saved, id: 'sys1', read_only: true, can_save_draft: false, status_label: 'System' });

    expect(hasText(page.root, 'System · Read only')).toBe(true);
    expect(byLabel(page.root, 'Name')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'button', 'Publish')).toBeNull();
    expect(byRole(page.root, 'button', 'Save draft')).toBeNull();
    expect(byRole(page.root, 'button', 'Add question')).toBeNull();
  });

  it('opens the responses of a saved template on its tab', async () => {
    const page = await loaded('?template_id=tpl9', saved, { 'GET /physio/templates/:id/responses': { data: { collecting: true, total: 0, filled: 0, first_entry_id: null, questions: [] } } });

    await press(byRole(page.root, 'tab', 'Responses'));

    await waitFor(() => hasText(page.root, 'Submissions will show up here after someone fills this template.'));
    expect(page.api.last('GET /physio/templates/:id/responses')?.url).toBe('/physio/templates/tpl9/responses');
  });
});
