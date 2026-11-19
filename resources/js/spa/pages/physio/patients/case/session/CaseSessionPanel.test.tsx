// @vitest-environment jsdom
import { act } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { invalid, reply, bodyOf, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, hasText, press, typeInto, waitFor, waitForGone } from '@/test/dom';
import { LAYOUT_CHANGED_EVENT } from '../caseLayoutPrefs';
import { renderPage } from '@/test/renderPage';
import { CaseUnsavedProvider, useCaseHasUnsaved } from '../caseUnsaved';
import { CaseSessionPanel, type CaseSessionPanelProps } from './CaseSessionPanel';
import { BASE, caseDetail, library, session } from './testing';

function Dirty() {
  return <output aria-label="dirty">{useCaseHasUnsaved() ? 'dirty' : 'clean'}</output>;
}

const props = (over: Partial<CaseSessionPanelProps> = {}): CaseSessionPanelProps => ({
  patientId: 'p1',
  caseId: 'c1',
  sessionId: 's1',
  caseClosed: false,
  onDeleted: vi.fn(),
  onChanged: vi.fn(),
  ...over,
});

async function open(over: Partial<CaseSessionPanelProps> = {}, routes: Record<string, Handler> = {}, locale: 'en' | 'ar' = 'en') {
  const given = props(over);
  const page = await renderPage(
    <CaseUnsavedProvider>
      <CaseSessionPanel {...given} />
      <Dirty />
    </CaseUnsavedProvider>,
    {
      path: '/physio-dashboard/patients/case',
      locale,
      routes: {
        [`GET ${BASE}`]: session(),
        'GET /physio/patients/p1/cases/c1': caseDetail,
        'GET /physio/exercises': library(['Squat', 'Step up']),
        ...routes,
      },
    },
  );
  await waitFor(() => hasText(page.root, 'Session Info') || hasText(page.root, 'Session not found') || hasText(page.root, 'معلومات الجلسة') || byRole(page.root, 'alert'), 'the panel');
  return { page, given };
}

describe('CaseSessionPanel', () => {
  it('shows the toolbar and the four sections open by default', async () => {
    const { page } = await open();

    expect(byRole(page.root, 'button', 'Add Payment')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Edit Session')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Delete Session')).not.toBeNull();
    for (const title of ['Session Info', 'Treatment', 'Exercises', 'Assigned Templates']) {
      expect(hasText(page.root, title)).toBe(true);
    }
    expect(hasText(page.root, 'Date, duration, notes, feedback, and payment status')).toBe(true);
    expect(hasText(page.root, 'Treatment recorded for this session')).toBe(true);
    expect(hasText(page.root, 'Exercise assignments for this patient')).toBe(true);
    expect(hasText(page.root, 'Re-assessment for this session')).toBe(true);
    expect(allByRole(page.root, 'button').filter((b) => b.getAttribute('aria-expanded') === 'true').length).toBeGreaterThanOrEqual(4);
  });

  it('says "Tap to expand" on a closed section', async () => {
    const { page } = await open();

    await press(byRole(page.root, 'button', 'Toggle Session Info'));

    expect(hasText(page.root, 'Tap to expand')).toBe(true);
    expect(hasText(page.root, 'Date, duration, notes, feedback, and payment status')).toBe(false);
  });

  it('lists the date, duration and payment in the therapist currency', async () => {
    const { page } = await open({}, { [`GET ${BASE}`]: session({ payment: { total: '1,800,000 L.L', count: 2 }, duration: null }) });

    expect(hasText(page.root, 'Nov 5, 2026')).toBe(true);
    expect(hasText(page.root, 'Paid: 1,800,000 L.L (2 payments)')).toBe(true);
    expect(hasText(page.root, '—')).toBe(true);
  });

  it('says "Not paid yet" and shows the empty feedback and notes texts', async () => {
    const { page } = await open({}, { [`GET ${BASE}`]: session({ payment: { total: '$0.00', count: 0 }, feedback: null, notes: null }) });

    expect(hasText(page.root, 'Not paid yet')).toBe(true);
    expect(hasText(page.root, 'No feedback recorded for this session.')).toBe(true);
    expect(hasText(page.root, 'No notes for this session.')).toBe(true);
  });

  it('previews the full feedback in a read-only modal', async () => {
    const { page } = await open();

    await press(byRole(page.root, 'button', 'View full feedback'));

    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Feedback'), 'the preview');
    expect(dialog.textContent).toContain('Felt better');
    await press(byRole(dialog, 'button', 'Close'));
    await waitForGone(() => byRole(page.root, 'dialog', 'Feedback'));
  });

  it('hides the toolbar and every edit action when the case is closed', async () => {
    const { page } = await open({ caseClosed: true });

    for (const name of ['Add Payment', 'Edit Session', 'Delete Session', 'Edit', 'Add Exercise', 'Create exercise', 'Assign Template']) {
      expect(byRole(page.root, 'button', name)).toBeNull();
    }
    expect(byRole(page.root, 'button', 'Download PDF')).not.toBeNull();
  });

  it('writes the treatment inline and registers the unsaved text with the page', async () => {
    const { page } = await open({}, { [`PUT ${BASE}/treatment`]: { data: { updated: true } } });
    expect(page.root.querySelector('output')?.textContent).toBe('clean');

    await press(byRole(page.root, 'button', 'Edit'));
    const field = await waitFor(() => byLabel(page.root, 'Treatment'), 'the editor');
    expect((field as HTMLTextAreaElement).value).toBe('Electrotherapy and mobilisation');
    expect(hasText(page.root, 'Save or cancel your changes below')).toBe(true);

    await typeInto(field, 'Ultrasound');
    expect(page.root.querySelector('output')?.textContent).toBe('dirty');

    await press(byRole(page.root, 'button', 'Save treatment'));
    await waitFor(() => page.api.last(`PUT ${BASE}/treatment`), 'the save');
    expect(bodyOf(page.api.last(`PUT ${BASE}/treatment`))).toEqual({ sessionTreatmentDraft: 'Ultrasound' });
    await waitForGone(() => byRole(page.root, 'button', 'Save treatment'));
    expect(page.root.querySelector('output')?.textContent).toBe('clean');
  });

  it('cancels the treatment edit without saving', async () => {
    const { page } = await open();

    await press(byRole(page.root, 'button', 'Edit'));
    await typeInto(await waitFor(() => byLabel(page.root, 'Treatment')), 'Draft');
    await press(byRole(page.root, 'button', 'Cancel'));

    expect(byRole(page.root, 'button', 'Save treatment')).toBeNull();
    expect(page.api.calls(`PUT ${BASE}/treatment`)).toHaveLength(0);
  });

  it('offers "Write treatment" and the empty text when nothing was recorded', async () => {
    const { page } = await open({}, { [`GET ${BASE}`]: session({ treatment: null }) });

    expect(hasText(page.root, 'No treatment recorded')).toBe(true);
    expect(hasText(page.root, 'Document techniques, equipment, and interventions for this session.')).toBe(true);
    expect(allByRole(page.root, 'button', 'Write treatment').length).toBeGreaterThan(0);
    expect(hasText(page.root, 'What was done in this session')).toBe(true);
  });

  it('cuts a long treatment and opens it in full from "View full"', async () => {
    const long = 'Mobilisation '.repeat(30);
    const { page } = await open({}, { [`GET ${BASE}`]: session({ treatment: long }) });

    await press(byRole(page.root, 'button', 'View full'));

    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Treatment'), 'the preview');
    expect(dialog.textContent).toContain(long.trim());
  });

  it('edits the session through the Edit Session modal', async () => {
    const { page, given } = await open({}, { [`PUT ${BASE}`]: { data: { updated: true } } });

    await press(byRole(page.root, 'button', 'Edit Session'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Edit Session'), 'the modal');
    expect(hasText(dialog, 'Update the details for this treatment session.')).toBe(true);
    expect(hasText(dialog, 'Session details')).toBe(true);
    expect((byLabel(dialog, /Duration/) as HTMLInputElement).value).toBe('45');

    await typeInto(byLabel(dialog, /Duration/), '60');
    await typeInto(byLabel(dialog, 'Notes'), 'New notes');
    expect(page.root.querySelector('output')?.textContent).toBe('dirty');
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.last(`PUT ${BASE}`), 'the save');
    expect(bodyOf(page.api.last(`PUT ${BASE}`))).toMatchObject({
      sessionEdit_date: '2026-11-05',
      sessionEdit_duration: 60,
      sessionEdit_progression: 'Improving',
      sessionEdit_pain_before: 6,
      sessionEdit_pain_after: 3,
      sessionEdit_notes: 'New notes',
      sessionEdit_feedback: 'Felt better',
    });
    await waitFor(() => (given.onChanged as ReturnType<typeof vi.fn>).mock.calls.length > 0, 'onChanged');
    await waitForGone(() => byRole(page.root, 'dialog', 'Edit Session'));
  });

  it('records a payment with its category and date', async () => {
    const { page } = await open({ currency: 'LBP' }, { [`POST ${BASE}/payment`]: reply(201, { data: { recorded: true } }) });

    await press(byRole(page.root, 'button', 'Add Payment'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Add Payment'), 'the modal');
    expect(hasText(dialog, 'Log a session fee for this visit.')).toBe(true);
    expect(hasText(dialog, 'Payment details')).toBe(true);
    expect(hasText(dialog, 'Session Fees')).toBe(true);
    const amount = byLabel(dialog, /^Amount/) as HTMLInputElement;
    expect(amount.getAttribute('step')).toBe('0.01');
    expect(amount.getAttribute('min')).toBe('0.01');
    expect(hasText(dialog, 'Amount (L.L)')).toBe(true);

    await typeInto(amount, '25.5');
    await press(byRole(dialog, 'button', 'Save payment'));

    await waitFor(() => page.api.last(`POST ${BASE}/payment`), 'the save');
    expect(bodyOf(page.api.last(`POST ${BASE}/payment`))).toEqual({ paymentForm: { amount: '25.5', transactionDate: '2026-11-05' } });
  });

  it('shows the server error under the amount and keeps the modal open', async () => {
    const { page } = await open({}, { [`POST ${BASE}/payment`]: invalid({ 'paymentForm.amount': ['Amount must be greater than zero.'] }) });

    await press(byRole(page.root, 'button', 'Add Payment'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Add Payment'), 'the modal');
    await typeInto(byLabel(dialog, /^Amount/), '0.5');
    await press(byRole(dialog, 'button', 'Save payment'));

    await waitFor(() => hasText(dialog, 'Amount must be greater than zero.'), 'the error');
    expect(byRole(page.root, 'dialog', 'Add Payment')).not.toBeNull();
  });

  it('deletes the session only after DELETE is typed', async () => {
    const { page, given } = await open({}, { [`DELETE ${BASE}`]: { data: { deleted: true } } });

    await press(byRole(page.root, 'button', 'Delete Session'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog', 'Delete Session'), 'the confirm');
    expect(hasText(dialog, 'This action cannot be undone')).toBe(true);
    expect(hasText(dialog, 'This will permanently delete the session and all its exercises. Type DELETE to confirm.')).toBe(true);
    const confirm = byRole(dialog, 'button', 'Delete Session') as HTMLButtonElement;
    expect(confirm.disabled).toBe(true);

    await typeInto(byLabel(dialog, 'Confirmation'), 'delete');
    expect((byRole(dialog, 'button', 'Delete Session') as HTMLButtonElement).disabled).toBe(true);
    await typeInto(byLabel(dialog, 'Confirmation'), 'DELETE');
    await press(byRole(dialog, 'button', 'Delete Session'));

    await waitFor(() => page.api.last(`DELETE ${BASE}`), 'the delete');
    expect(bodyOf(page.api.last(`DELETE ${BASE}`))).toEqual({ confirm: 'DELETE' });
    await waitFor(() => (given.onDeleted as ReturnType<typeof vi.fn>).mock.calls.length > 0, 'onDeleted');
  });

  it('says so when the session does not exist', async () => {
    const { page } = await open({}, { [`GET ${BASE}`]: reply(404, { message: 'Not found' }) });

    expect(hasText(page.root, 'Session not found')).toBe(true);
    expect(byRole(page.root, 'button', 'Edit Session')).toBeNull();
  });

  it('reads in Arabic with the Arabic copy', async () => {
    const { page } = await open({}, {}, 'ar');

    for (const text of ['معلومات الجلسة', 'التمارين', 'النماذج المسندة', 'مدفوع: $20.00 (دفعة واحدة)']) {
      expect(hasText(page.root, text)).toBe(true);
    }
    expect(byRole(page.root, 'button', 'إضافة دفعة')).not.toBeNull();
    expect(byRole(page.root, 'button', 'تعديل الجلسة')).not.toBeNull();
    expect(byRole(page.root, 'button', 'حذف الجلسة')).not.toBeNull();
    expect(page.api.unmatched.filter((request) => !request.url.includes('/physio/exercises'))).toEqual([]);
  });

  describe('page layout', () => {
    afterEach(() => window.localStorage.clear());

    it('hides the sections the stored layout turns off, keeping Session Info', async () => {
      window.localStorage.setItem('theralink.physio.sessionPanel.showTreatment', 'false');
      window.localStorage.setItem('theralink.physio.sessionPanel.showTemplates', 'false');
      const { page } = await open();

      expect(hasText(page.root, 'Session Info')).toBe(true);
      expect(byRole(page.root, 'button', 'Toggle Treatment')).toBeNull();
      expect(byRole(page.root, 'button', 'Toggle Assigned Templates')).toBeNull();
      expect(byRole(page.root, 'button', 'Toggle Exercises')).not.toBeNull();
    });

    it('follows the case page layout event', async () => {
      const { page } = await open();
      const detail = { showReferral: true, showPainProgression: true, showTreatment: true, showExercises: false, showTemplates: true };

      act(() => { window.dispatchEvent(new CustomEvent(LAYOUT_CHANGED_EVENT, { detail })); });
      await waitFor(() => (byRole(page.root, 'button', 'Toggle Exercises') === null ? true : null), 'Exercises to hide');
      expect(byRole(page.root, 'button', 'Toggle Treatment')).not.toBeNull();

      act(() => { window.dispatchEvent(new CustomEvent(LAYOUT_CHANGED_EVENT, { detail: { ...detail, showExercises: true, showTreatment: false } })); });
      await waitFor(() => byRole(page.root, 'button', 'Toggle Exercises'), 'Exercises to return');
      expect(byRole(page.root, 'button', 'Toggle Treatment')).toBeNull();
    });

    it('shows every section when storage is unreadable', async () => {
      const spy = vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => { throw new Error('blocked'); });
      try {
        const { page } = await open();
        expect(byRole(page.root, 'button', 'Toggle Treatment')).not.toBeNull();
      } finally {
        spy.mockRestore();
      }
    });
  });
});
