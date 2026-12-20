// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply, type Handler, type RecordedRequest } from '@/test/api';
import { byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { TemplateQuestionSummary, TemplateResponsesOverview, TemplateSubmission } from '../../lib/api/physio/templates';
import { TemplateResponsesPanel } from './TemplateResponsesPanel';

const OVERVIEW = 'GET /physio/templates/tpl9/responses';
const ENTRY = 'GET /physio/templates/tpl9/responses/:entry';

const question = (number: number, extra: Partial<TemplateQuestionSummary>): TemplateQuestionSummary => ({
  number,
  label: `Question ${number}`,
  type_label: 'Single choice',
  response_count: 2,
  deactivated: false,
  kind: 'choice',
  buckets: [],
  average: null,
  minimum: null,
  maximum: null,
  samples: [],
  sample_total: 0,
  ...extra,
});

const overview = (extra: Partial<TemplateResponsesOverview> = {}): { data: TemplateResponsesOverview } => ({
  data: {
    collecting: true,
    total: 3,
    filled: 2,
    first_entry_id: 'e1',
    questions: [
      question(1, { label: 'Where does it hurt?', buckets: [{ label: 'Front', count: 2, percent: 100 }] }),
      question(2, { label: 'Pain score', kind: 'scale', type_label: 'Scale', average: '6.5', minimum: '4', maximum: '9' }),
      question(3, { label: 'Anything else?', kind: 'text', type_label: 'Long text', response_count: 1, samples: [{ patient: 'Rana Haddad', value: 'Worse at night' }], sample_total: 4, deactivated: true }),
    ],
    ...extra,
  },
});

const submission = (id: string, index: number, extra: Partial<TemplateSubmission> = {}): { data: TemplateSubmission } => ({
  data: {
    id,
    patient: index === 1 ? 'Rana Haddad' : 'Omar Khalil',
    context: 'Knee pain case',
    filled_at: 'Nov 2, 2026',
    index,
    total: 2,
    previous_id: index === 1 ? null : 'e1',
    next_id: index === 1 ? 'e2' : null,
    lines: [
      { kind: 'section', label: 'Pain', value: '', deactivated: false },
      { kind: 'answer', label: 'Where does it hurt?', value: index === 1 ? 'Front' : 'Back', deactivated: false },
    ],
    ...extra,
  },
});

const entries = (request: RecordedRequest) => (request.url.endsWith('/e1') ? submission('e1', 1) : request.url.endsWith('/e2') ? submission('e2', 2) : reply(404, {}));

const open = (routes: Record<string, Handler>) => renderPage(<TemplateResponsesPanel templateId="tpl9" />, { routes });

describe('TemplateResponsesPanel', () => {
  it('says when the template does not collect yet, or has no submissions', async () => {
    const draft = await open({ [OVERVIEW]: overview({ collecting: false }) });
    await waitFor(() => hasText(draft.root, 'Publish this template before it can be assigned.'));
    draft.unmount();

    const empty = await open({ [OVERVIEW]: overview({ total: 0, filled: 0, first_entry_id: null }) });
    await waitFor(() => hasText(empty.root, 'Submissions will show up here after someone fills this template.'));
  });

  it('summarises each question: choices, the scale average and range, and text samples', async () => {
    const page = await open({ [OVERVIEW]: overview() });
    await waitFor(() => hasText(page.root, 'Overview'));

    expect(hasText(page.root, '2 filled of 3 assigned')).toBe(true);
    expect(hasText(page.root, 'Front · 2 · 100%')).toBe(true);
    expect(hasText(page.root, 'Average 6.5')).toBe(true);
    expect(hasText(page.root, 'Range 4 to 9')).toBe(true);
    expect(hasText(page.root, 'Worse at night')).toBe(true);
    expect(hasText(page.root, 'Showing 1 of 4 answers.')).toBe(true);
    expect(hasText(page.root, 'Question 3 · Long text · 1 response')).toBe(true);
    expect(hasText(page.root, 'Deactivated')).toBe(true);
  });

  it('steps through the submissions one at a time and back to the overview', async () => {
    const page = await open({ [OVERVIEW]: overview(), [ENTRY]: entries });
    await waitFor(() => hasText(page.root, 'Overview'));
    expect(byRole(page.root, 'button', 'Previous submission')?.hasAttribute('disabled')).toBe(true);

    await press(byRole(page.root, 'button', 'Next submission'));
    await waitFor(() => hasText(page.root, '1 of 2 · Rana Haddad'));
    expect(hasText(page.root, 'Knee pain case · Filled Nov 2, 2026')).toBe(true);
    expect(hasText(page.root, 'Front')).toBe(true);

    await press(byRole(page.root, 'button', 'Next submission'));
    await waitFor(() => hasText(page.root, '2 of 2 · Omar Khalil'));
    expect(byRole(page.root, 'button', 'Next submission')?.hasAttribute('disabled')).toBe(true);

    await press(byRole(page.root, 'button', 'Previous submission'));
    await waitFor(() => hasText(page.root, '1 of 2 · Rana Haddad'));
    await press(byRole(page.root, 'button', 'Previous submission'));
    await waitFor(() => hasText(page.root, '2 filled of 3 assigned'));
  });

  it('says a submission is gone when it answers 404', async () => {
    const page = await open({ [OVERVIEW]: overview({ first_entry_id: 'gone' }), [ENTRY]: entries });
    await waitFor(() => hasText(page.root, 'Overview'));

    await press(byRole(page.root, 'button', 'Next submission'));

    await waitFor(() => hasText(page.root, 'That response could not be found'));
    expect(byRole(page.root, 'alert')).toBeNull();
  });

  it('shows a retryable error when the overview fails', async () => {
    const page = await open({ [OVERVIEW]: reply(500, {}) });
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on(OVERVIEW, overview());
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Overview'));
  });
});
