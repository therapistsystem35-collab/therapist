// @vitest-environment jsdom
import { act } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { invalid, reply, bodyOf, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, hasText, key, nameOf, press, textOf, typeInto, waitFor, waitForGone } from '@/test/dom';
import { mockMedia } from '@/test/media';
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
  await waitFor(() => byRole(page.root, 'heading', /^(Session|الجلسة)/) ?? (hasText(page.root, 'Session not found') || byRole(page.root, 'alert')), 'the panel');
  return { page, given };
}

const dirty = (root: HTMLElement) => root.querySelector('output')?.textContent;

describe('CaseSessionPanel', () => {
  describe('heading', () => {
    it('titles the session by its case number and hands the h2 to the page once', async () => {
      const onHeadingReady = vi.fn();
      const { page } = await open({ onHeadingReady });

      const heading = byRole(page.root, 'heading', 'Session 2')!;
      expect(heading.tagName).toBe('H2');
      expect(heading.getAttribute('tabindex')).toBe('-1');
      await waitFor(() => onHeadingReady.mock.calls.length > 0, 'onHeadingReady');
      expect(onHeadingReady).toHaveBeenCalledTimes(1);
      expect(onHeadingReady).toHaveBeenCalledWith(heading);
    });

    it('distinguishes a pain-free reading from a missing score', async () => {
      const { page } = await open({}, { [`GET ${BASE}`]: session({ pain_before: 0, pain_after: null }) });
      const header = page.root.querySelector('[data-session-header]')!;
      expect(Array.from(header.querySelectorAll('dd')).slice(0, 2).map(textOf)).toEqual(['0/10', 'Not recorded']);
    });

    it('falls back to "Session" when the session has no case number', async () => {
      const { page } = await open({}, { [`GET ${BASE}`]: session({ case_ordinal: null }) });

      expect(byRole(page.root, 'heading', 'Session')).not.toBeNull();
    });

    it('labels clinical values separately from session actions', async () => {
      const { page } = await open({}, { [`GET ${BASE}`]: session({ payment: { total: '1,800,000 L.L', count: 2 } }) });
      const line = byRole(page.root, 'heading', 'Session 2')!.closest<HTMLElement>('[data-session-header]')!;

      expect(hasText(line, 'Nov 5, 2026')).toBe(true);
      expect(hasText(line, '45 min')).toBe(true);
      expect(Array.from(line.querySelectorAll('dd')).slice(0, 2).map(textOf)).toEqual(['6/10', '3/10']);
      expect(hasText(line, 'Paid: 1,800,000 L.L (2 payments)')).toBe(true);
    });

    it('distinguishes missing pain and duration from zero, and says "Not paid yet"', async () => {
      const { page } = await open({}, { [`GET ${BASE}`]: session({ duration: null, pain_before: null, pain_after: null, payment: { total: '$0.00', count: 0 } }) });
      const line = byRole(page.root, 'heading', 'Session 2')!.closest<HTMLElement>('[data-session-header]')!;

      expect(hasText(line, 'Nov 5, 2026')).toBe(true);
      expect(hasText(line, 'Not paid yet')).toBe(true);
      expect(hasText(line, '·')).toBe(false);
      expect(hasText(line, 'min')).toBe(false);
      expect(Array.from(line.querySelectorAll('dd')).slice(0,3).map(textOf)).toEqual(['Not recorded','Not recorded','Not recorded']);
    });

    it('keeps destructive actions in More', async () => {
      const { page } = await open();

      expect(byRole(page.root, 'button', 'Edit session')).not.toBeNull();
      expect(byRole(page.root, 'button', 'Add payment')).not.toBeNull();
      expect(byRole(page.root, 'button', 'Delete session')).toBeNull();
      expect(byRole(page.root, 'button', 'More session actions')).not.toBeNull();
    });

    it('below 768px keeps payment accessible beside its status', async () => {
      const restore = mockMedia(['(max-width: 767px)'], 390);
      try {
        const { page } = await open({}, { [`POST ${BASE}/payment`]: reply(201, { data: { recorded: true } }) });

        expect(byRole(page.root, 'button', 'Edit session')).not.toBeNull();
        expect(byRole(page.root, 'button', 'Add payment')).not.toBeNull();
        expect(byRole(page.root, 'button', 'Delete session')).toBeNull();

        await press(byRole(page.root, 'button', 'Add payment'));
        await waitFor(() => byRole(page.root, 'dialog', 'Add payment'), 'the payment modal');
      } finally {
        restore();
      }
    });

    it('hides the heading actions and every edit action when the case is closed', async () => {
      const { page } = await open({ caseClosed: true });

      for (const name of ['Edit session', 'Add payment', 'Delete session', 'Edit treatment', 'Edit notes and feedback', 'Add exercise', 'Create exercise', 'Assign template']) {
        expect(byRole(page.root, 'button', name)).toBeNull();
      }
      expect(byRole(page.root, 'button', 'Download PDF')).not.toBeNull();
    });

    it('hides the heading actions when the session itself is closed', async () => {
      const { page } = await open({}, { [`GET ${BASE}`]: session({ closed: true }) });

      expect(byRole(page.root, 'button', 'Edit session')).toBeNull();
      expect(byRole(page.root, 'button', 'Delete session')).toBeNull();
    });
  });

  it('shows the sections as plain cards with sentence-case titles and no toggles', async () => {
    const { page } = await open();

    expect(allByRole(page.root, 'heading').map(nameOf)).toEqual(['Session 2', 'Notes and feedback', 'Notes', 'Patient feedback', 'Treatment', 'Exercises', 'Session assessments']);
    for (const title of ['Notes and feedback', 'Treatment', 'Exercises', 'Session assessments']) {
      expect(byRole(page.root, 'region', title)).not.toBeNull();
    }
    expect(allByRole(page.root, 'button').filter((button) => button.hasAttribute('aria-expanded') && button.getAttribute('aria-haspopup') === null)).toHaveLength(0);
  });

  describe('notes and feedback', () => {
    it('cuts notes, feedback and treatment at eight lines with Show more and Show less', async () => {
      const scroll = Object.getOwnPropertyDescriptor(HTMLElement.prototype, 'scrollHeight');
      Object.defineProperty(HTMLElement.prototype, 'scrollHeight', { configurable: true, get: () => 400 });
      try {
        const { page } = await open();
        const card = byRole(page.root, 'region', 'Notes and feedback')!;

        expect(allByRole(card, 'button', 'Show more')).toHaveLength(2);
        await press(allByRole(card, 'button', 'Show more')[0]);
        expect(byRole(card, 'button', 'Show less')?.getAttribute('aria-expanded')).toBe('true');
        expect(byRole(byRole(page.root, 'region', 'Treatment')!, 'button', 'Show more')).not.toBeNull();
      } finally {
        if (scroll) Object.defineProperty(HTMLElement.prototype, 'scrollHeight', scroll);
        else Reflect.deleteProperty(HTMLElement.prototype, 'scrollHeight');
      }
    });

    it('shows the notes and the feedback side by side, with an Edit that opens the inline editor', async () => {
      const { page } = await open({}, { [`PUT ${BASE}/notes`]: { data: { updated: true } } });
      const card = byRole(page.root, 'region', 'Notes and feedback')!;

      expect(hasText(card, 'Warm up first')).toBe(true);
      expect(hasText(card, 'Felt better')).toBe(true);

      await press(byRole(card, 'button', 'Edit notes and feedback'));
      const notes = await waitFor(() => byLabel(page.root, 'Notes'), 'the notes editor');
      expect((notes as HTMLTextAreaElement).value).toBe('Warm up first');
      expect(byRole(page.root, 'dialog', 'Edit session')).toBeNull();
    });

    it('keeps two columns from lg when both texts are written, however long, and one column when only one is', async () => {
      const columns = (card: HTMLElement) => card.querySelector('.lg\\:grid-cols-2') !== null;
      const long = 'Pain eased after the second set. '.repeat(3);

      for (const [notes, feedback, two] of [['Warm up first', 'Felt better', true], [long, 'Felt better', true], ['Warm up first', 'Felt better\nSlept well', true], ['Warm up first', '', false]] as const) {
        const { page } = await open({}, { [`GET ${BASE}`]: session({ notes, feedback }) });

        expect(columns(byRole(page.root, 'region', 'Notes and feedback')!)).toBe(two);
        page.unmount();
      }
    });

    it('says which one is empty when only one was written', async () => {
      const { page } = await open({}, { [`GET ${BASE}`]: session({ feedback: null }) });
      const card = byRole(page.root, 'region', 'Notes and feedback')!;

      expect(hasText(card, 'Warm up first')).toBe(true);
      expect(hasText(card, 'No feedback recorded for this session.')).toBe(true);
    });

    it('collapses to one line with an Add link that opens the inline editor when both are empty', async () => {
      const { page } = await open({}, { [`GET ${BASE}`]: session({ feedback: null, notes: '  ' }), [`PUT ${BASE}/notes`]: { data: { updated: true } } });
      const card = byRole(page.root, 'region', 'Notes and feedback')!;

      expect(hasText(card, 'No notes or feedback yet')).toBe(true);
      expect(byRole(card, 'heading', 'Notes')).toBeNull();
      expect(byRole(card, 'button', 'Edit notes and feedback')).toBeNull();
      const add = byRole(card, 'button', 'Add notes or feedback')!;
      expect(textOf(add)).toBe('Add');

      await press(add);
      await waitFor(() => byLabel(page.root, 'Notes'), 'the notes editor');
      expect(byRole(page.root, 'dialog', 'Edit session')).toBeNull();
    });

    it('writes notes and feedback inline and registers the unsaved text with the page', async () => {
      const { page } = await open({}, { [`PUT ${BASE}/notes`]: { data: { updated: true } } });
      expect(dirty(page.root)).toBe('clean');

      await press(byRole(page.root, 'button', 'Edit notes and feedback'));
      const notes = await waitFor(() => byLabel(page.root, 'Notes'), 'the notes editor');
      await typeInto(notes, 'New note');
      expect(dirty(page.root)).toBe('dirty');

      await press(byRole(page.root, 'button', 'Save notes'));
      await waitFor(() => page.api.last(`PUT ${BASE}/notes`), 'the save');
      expect(bodyOf(page.api.last(`PUT ${BASE}/notes`))).toEqual({ sessionNotesDraft: 'New note', sessionFeedbackDraft: 'Felt better' });
      await waitForGone(() => byRole(page.root, 'button', 'Save notes'));
    });

    it('has no Add link on a closed case', async () => {
      const { page } = await open({ caseClosed: true }, { [`GET ${BASE}`]: session({ feedback: null, notes: null }) });

      expect(hasText(page.root, 'No notes or feedback yet')).toBe(true);
      expect(byRole(page.root, 'button', 'Add notes or feedback')).toBeNull();
    });
  });

  describe('treatment', () => {
    it('writes the treatment inline and registers the unsaved text with the page', async () => {
      const { page } = await open({}, { [`PUT ${BASE}/treatment`]: { data: { updated: true } } });
      expect(dirty(page.root)).toBe('clean');
      expect(hasText(byRole(page.root, 'region', 'Treatment')!, 'Electrotherapy and mobilisation')).toBe(true);

      await press(byRole(page.root, 'button', 'Edit treatment'));
      const field = await waitFor(() => byLabel(page.root, 'Treatment'), 'the editor');
      expect((field as HTMLTextAreaElement).value).toBe('Electrotherapy and mobilisation');
      expect(byRole(page.root, 'button', 'Edit treatment')).toBeNull();

      await typeInto(field, 'Ultrasound');
      expect(dirty(page.root)).toBe('dirty');

      await press(byRole(page.root, 'button', 'Save treatment'));
      await waitFor(() => page.api.last(`PUT ${BASE}/treatment`), 'the save');
      expect(bodyOf(page.api.last(`PUT ${BASE}/treatment`))).toEqual({ sessionTreatmentDraft: 'Ultrasound' });
      await waitForGone(() => byRole(page.root, 'button', 'Save treatment'));
      expect(dirty(page.root)).toBe('clean');
    });

    it('cancels the treatment edit without saving', async () => {
      const { page } = await open();

      await press(byRole(page.root, 'button', 'Edit treatment'));
      await typeInto(await waitFor(() => byLabel(page.root, 'Treatment')), 'Draft');
      expect(dirty(page.root)).toBe('dirty');
      await press(byRole(page.root, 'button', 'Cancel'));

      expect(byRole(page.root, 'button', 'Save treatment')).toBeNull();
      expect(page.api.calls(`PUT ${BASE}/treatment`)).toHaveLength(0);
      expect(dirty(page.root)).toBe('clean');
    });

    it('when empty, shows one line with an Add link that opens the editor and no header button', async () => {
      const { page } = await open({}, { [`GET ${BASE}`]: session({ treatment: null }) });
      const card = byRole(page.root, 'region', 'Treatment')!;

      expect(hasText(card, 'No treatment recorded yet')).toBe(true);
      expect(card.querySelector('img, svg[role="img"]')).toBeNull();
      expect(byRole(page.root, 'button', 'Write treatment')).toBeNull();
      const add = byRole(card, 'button', 'Add treatment')!;
      expect(textOf(add)).toBe('Add');

      await press(add);
      expect(byLabel(page.root, 'Treatment')).not.toBeNull();
    });

    it('says nothing was documented on a closed case, with no button', async () => {
      const { page } = await open({ caseClosed: true }, { [`GET ${BASE}`]: session({ treatment: null }) });

      expect(hasText(page.root, 'Nothing was documented for this session.')).toBe(true);
      expect(byRole(page.root, 'button', 'Add treatment')).toBeNull();
    });

    it('keeps a long treatment whole in the page, cut by the clamp instead of a preview modal', async () => {
      const long = 'Mobilisation '.repeat(30);
      const { page } = await open({}, { [`GET ${BASE}`]: session({ treatment: long }) });

      expect(hasText(byRole(page.root, 'region', 'Treatment')!, long.trim())).toBe(true);
      expect(byRole(page.root, 'button', 'View full')).toBeNull();
    });
  });

  it('edits the session through the Edit session modal', async () => {
    const { page, given } = await open({}, { [`PUT ${BASE}`]: { data: { updated: true } } });

    await press(byRole(page.root, 'button', 'Edit session'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Edit session'), 'the modal');
    expect(hasText(dialog, 'Update the details for this treatment session.')).toBe(true);
    expect(hasText(dialog, 'Session details')).toBe(true);
    expect((byLabel(dialog, /Duration/) as HTMLInputElement).value).toBe('45');

    await typeInto(byLabel(dialog, /Duration/), '60');
    await typeInto(byLabel(dialog, 'Notes'), 'New notes');
    expect(dirty(page.root)).toBe('dirty');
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
    await waitForGone(() => byRole(page.root, 'dialog', 'Edit session'));
  });

  it('records a payment with its category and date', async () => {
    const { page } = await open({ currency: 'LBP' }, { [`POST ${BASE}/payment`]: reply(201, { data: { recorded: true } }) });

    await press(byRole(page.root, 'button', 'Add payment'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Add payment'), 'the modal');
    expect(hasText(dialog, 'Log a session fee for this visit.')).toBe(true);
    expect(hasText(dialog, 'Payment details')).toBe(true);
    expect(hasText(dialog, 'Session Fees')).toBe(true);
    const amount = byLabel(dialog, /^Amount/) as HTMLInputElement;
    expect(amount.getAttribute('step')).toBe('0.01');
    expect(amount.getAttribute('min')).toBe('0.01');
    expect(hasText(dialog, 'Amount (L.L)')).toBe(true);

    await typeInto(amount, '25.5');
    expect(dirty(page.root)).toBe('dirty');
    await press(byRole(dialog, 'button', 'Save payment'));

    await waitFor(() => page.api.last(`POST ${BASE}/payment`), 'the save');
    expect(bodyOf(page.api.last(`POST ${BASE}/payment`))).toEqual({ paymentForm: { amount: '25.5', transactionDate: '2026-11-05' } });
  });

  it('shows the server error under the amount and keeps the modal open', async () => {
    const { page } = await open({}, { [`POST ${BASE}/payment`]: invalid({ 'paymentForm.amount': ['Amount must be greater than zero.'] }) });

    await press(byRole(page.root, 'button', 'Add payment'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Add payment'), 'the modal');
    await typeInto(byLabel(dialog, /^Amount/), '0.5');
    await press(byRole(dialog, 'button', 'Save payment'));

    await waitFor(() => hasText(dialog, 'Amount must be greater than zero.'), 'the error');
    expect(byRole(page.root, 'dialog', 'Add payment')).not.toBeNull();
  });

  it('deletes the session from the trash icon only after DELETE is typed', async () => {
    const { page, given } = await open({}, { [`DELETE ${BASE}`]: { data: { deleted: true } } });

    await key(byRole(page.root, 'button', 'More session actions'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Delete session')));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog', 'Delete session'), 'the confirm');
    expect(hasText(dialog, 'This action cannot be undone')).toBe(true);
    expect(hasText(dialog, 'This will permanently delete the session and all its exercises. Type DELETE to confirm.')).toBe(true);
    const confirm = byRole(dialog, 'button', 'Delete session') as HTMLButtonElement;
    expect(confirm.disabled).toBe(true);

    await typeInto(byLabel(dialog, 'Confirmation'), 'delete');
    expect((byRole(dialog, 'button', 'Delete session') as HTMLButtonElement).disabled).toBe(true);
    await typeInto(byLabel(dialog, 'Confirmation'), 'DELETE');
    await press(byRole(dialog, 'button', 'Delete session'));

    await waitFor(() => page.api.last(`DELETE ${BASE}`), 'the delete');
    expect(bodyOf(page.api.last(`DELETE ${BASE}`))).toEqual({ confirm: 'DELETE' });
    await waitFor(() => (given.onDeleted as ReturnType<typeof vi.fn>).mock.calls.length > 0, 'onDeleted');
  });

  it('says so when the session does not exist, and never reports a heading', async () => {
    const onHeadingReady = vi.fn();
    const { page } = await open({ onHeadingReady }, { [`GET ${BASE}`]: reply(404, { message: 'Not found' }) });

    expect(hasText(page.root, 'Session not found')).toBe(true);
    expect(byRole(page.root, 'button', 'Edit session')).toBeNull();
    expect(onHeadingReady).not.toHaveBeenCalled();
  });

  it('reads in Arabic with the Arabic copy', async () => {
    const { page } = await open({}, {}, 'ar');

    expect(byRole(page.root, 'heading', 'الجلسة ٢')).not.toBeNull();
    for (const text of ['الملاحظات وآراء المريض', 'التمارين', 'تقييمات الجلسة', 'مدفوع: \u2066$20.00\u2069 (دفعة واحدة)']) {
      expect(hasText(page.root, text)).toBe(true);
    }
    expect(byRole(page.root, 'button', 'تعديل الجلسة')).not.toBeNull();
    expect(byRole(page.root, 'button', 'إضافة دفعة')).not.toBeNull();
    expect(byRole(page.root, 'button', 'حذف الجلسة')).toBeNull();
    expect(page.api.unmatched.filter((request) => !request.url.includes('/physio/exercises'))).toEqual([]);
  });

  describe('page layout', () => {
    afterEach(() => window.localStorage.clear());

    it('hides the sections the stored layout turns off, keeping the heading and notes', async () => {
      window.localStorage.setItem('theralink.physio.sessionPanel.showTreatment', 'false');
      window.localStorage.setItem('theralink.physio.sessionPanel.showTemplates', 'false');
      const { page } = await open();

      expect(byRole(page.root, 'heading', 'Session 2')).not.toBeNull();
      expect(byRole(page.root, 'region', 'Notes and feedback')).not.toBeNull();
      expect(byRole(page.root, 'region', 'Treatment')).toBeNull();
      expect(byRole(page.root, 'region', 'Session assessments')).toBeNull();
      expect(byRole(page.root, 'region', 'Exercises')).not.toBeNull();
    });

    it('follows the case page layout event', async () => {
      const { page } = await open();
      const detail = { showReferral: true, showPainProgression: true, showTreatment: true, showExercises: false, showTemplates: true };

      act(() => { window.dispatchEvent(new CustomEvent(LAYOUT_CHANGED_EVENT, { detail })); });
      await waitFor(() => (byRole(page.root, 'region', 'Exercises') === null ? true : null), 'Exercises to hide');
      expect(byRole(page.root, 'region', 'Treatment')).not.toBeNull();

      act(() => { window.dispatchEvent(new CustomEvent(LAYOUT_CHANGED_EVENT, { detail: { ...detail, showExercises: true, showTreatment: false } })); });
      await waitFor(() => byRole(page.root, 'region', 'Exercises'), 'Exercises to return');
      expect(byRole(page.root, 'region', 'Treatment')).toBeNull();
    });

    it('shows every section when storage is unreadable', async () => {
      const spy = vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => { throw new Error('blocked'); });
      try {
        const { page } = await open();
        for (const title of ['Treatment', 'Exercises', 'Session assessments']) {
          expect(byRole(page.root, 'region', title)).not.toBeNull();
        }
      } finally {
        spy.mockRestore();
      }
    });
  });
});
