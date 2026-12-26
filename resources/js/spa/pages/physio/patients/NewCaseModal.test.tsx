// @vitest-environment jsdom
import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, submit, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { clearModalDrafts } from '@/lib/hooks/useModalDraft';
import { NewCaseModal } from './NewCaseModal';

const CASES = '/physio/patients/p1/cases';
const AREAS = ['Knee', 'Shoulder', 'Lower back'];

function Host({ patientId = 'p1' }: { patientId?: string }) {
  const [open, setOpen] = useState(false);

  return (
    <>
      <Button variant="secondary" type="button" onClick={() => setOpen(true)}>Open case</Button>
      <NewCaseModal patientId={patientId} areas={AREAS} open={open} onClose={() => setOpen(false)} />
    </>
  );
}

const loaded = async (routes: Record<string, Handler> = {}, locale: 'en' | 'ar' = 'en') =>
  renderPage(<Host />, {
    panel: null,
    locale,
    routes: { 'GET /physio/case-suggestions': { data: { titles: [], causes: [], injury_types: [] } }, [`POST ${CASES}`]: { data: { id: 'c9' } }, ...routes },
  });

const openIt = async (page: Awaited<ReturnType<typeof loaded>>, title: RegExp = /New case/): Promise<HTMLElement> => {
  await press(await waitFor(() => byRole(page.root, 'button', 'Open case'), 'the page'));
  return waitFor(() => byRole(page.root, 'dialog', title), 'the new case modal');
};

const closed = (page: Awaited<ReturnType<typeof loaded>>) => waitForGone(() => byRole(page.root, 'dialog', /New case|حالة جديدة/), 'the new case modal');

const sent = (page: Awaited<ReturnType<typeof loaded>>) => bodyOf<Record<string, string>>(page.api.last(`POST ${CASES}`));

afterEach(() => {
  clearModalDrafts();
  vi.useRealTimers();
});

describe('NewCaseModal', () => {
  it('has the Filament header, the three section labels shared with Edit case, and the footer', async () => {
    const page = await loaded();
    const dialog = await openIt(page);

    expect(hasText(dialog, 'Create a new injury or rehabilitation case for this patient.')).toBe(true);
    for (const section of ['Classification', 'Clinical', 'Clinical notes']) {
      expect(allByRole(dialog, 'heading', section), section).toHaveLength(1);
    }
    expect(byRole(dialog, 'button', 'Cancel')).not.toBeNull();
    expect(byRole(dialog, 'button', 'Create case')).not.toBeNull();
    expect(byRole(dialog, 'button', 'Save changes')).toBeNull();
  });

  it('lays the fields out in the Edit case order: title, area | date, severity, injury type | cause, diagnosis, notes', async () => {
    const page = await loaded();
    const dialog = await openIt(page);
    const order = ['Case title', 'Body area', 'Start date', 'Severity', 'Injury type', 'Cause', 'Diagnosis', 'Notes'];
    const positions = order.map((label) =>
      Array.from(dialog.querySelectorAll('label, [role="radiogroup"]')).find((el) => (el.textContent ?? '').startsWith(label) || el.getAttribute('aria-label') === label),
    );

    expect(positions.every((node) => node !== null && node !== undefined)).toBe(true);
    for (let index = 1; index < positions.length; index += 1) {
      expect(positions[index - 1]!.compareDocumentPosition(positions[index]!) & Node.DOCUMENT_POSITION_FOLLOWING, order[index]).toBeTruthy();
    }
    expect((byLabel(dialog, /^Case title/) as HTMLInputElement).placeholder).toBe('e.g. Left knee rehabilitation');
    expect((byLabel(dialog, /^Cause/) as HTMLInputElement).placeholder).toBe('e.g. Sports injury');
    expect((byLabel(dialog, /^Injury type/) as HTMLInputElement).placeholder).toBe('e.g. ACL tear');
    expect((byLabel(dialog, /^Diagnosis/) as HTMLTextAreaElement).placeholder).toBe('Clinical diagnosis');
    expect((byLabel(dialog, /^Notes/) as HTMLTextAreaElement).placeholder).toBe('Additional notes');
    expect((byLabel(dialog, /^Diagnosis/) as HTMLTextAreaElement).rows).toBe(2);
    expect((byLabel(dialog, /^Notes/) as HTMLTextAreaElement).rows).toBe(2);
    const area = byLabel(dialog, /^Body area/) as HTMLSelectElement;
    expect(Array.from(area.options).map((option) => option.textContent)).toEqual(['Select body area', ...AREAS]);
    expect(dialog.querySelector('select[aria-label="Status"], label[for*="status"]')).toBeNull();
    expect(hasText(dialog, 'Status')).toBe(false);
  });

  it('marks the title, body area and start date as required, and nothing else', async () => {
    const page = await loaded();
    const dialog = await openIt(page);

    for (const label of [/^Case title/, /^Body area/]) {
      expect(byLabel(dialog, label)?.getAttribute('aria-required'), String(label)).toBe('true');
      expect((byLabel(dialog, label) as HTMLInputElement).required, String(label)).toBe(true);
    }
    expect(dialog.querySelector('#new-case-injury-date')?.getAttribute('aria-required')).toBe('true');
    for (const label of [/^Cause/, /^Injury type/, /^Diagnosis/, /^Notes/]) {
      expect(byLabel(dialog, label)?.getAttribute('aria-required'), String(label)).toBeNull();
    }
    expect(Array.from(dialog.querySelectorAll('label')).filter((label) => label.textContent?.includes('*'))).toHaveLength(3);
  });

  it('offers three equal severity options with no default, tones, and clears on a second click', async () => {
    const page = await loaded();
    const dialog = await openIt(page);
    const group = byRole(dialog, 'radiogroup', 'Severity')!;
    const options = allByRole(group, 'radio');

    expect(options.map((option) => option.textContent)).toEqual(['Mild', 'Moderate', 'Severe']);
    expect(options.map((option) => option.getAttribute('aria-checked'))).toEqual(['false', 'false', 'false']);
    expect(options[0].className).toContain('data-[state=on]:bg-severity-mild');
    expect(options[1].className).toContain('data-[state=on]:bg-severity-moderate');
    expect(options[2].className).toContain('data-[state=on]:bg-severity-severe');

    await press(options[1]);
    expect(byRole(dialog, 'radio', 'Moderate')?.getAttribute('aria-checked')).toBe('true');
    await press(byRole(dialog, 'radio', 'Severe'));
    expect(byRole(dialog, 'radio', 'Moderate')?.getAttribute('aria-checked')).toBe('false');
    await press(byRole(dialog, 'radio', 'Severe'));
    expect(byRole(dialog, 'radio', 'Severe')?.getAttribute('aria-checked')).toBe('false');

    await press(byRole(dialog, 'button', 'Create case'));
    await waitFor(() => page.api.calls(`POST ${CASES}`).length === 1);
    expect(sent(page).severity).toBe('');
  });

  it('defaults the start date to the local day, not the UTC one, and blocks later days', async () => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date(2026, 10, 7, 23, 30));
    const page = await loaded();
    const dialog = await openIt(page);

    expect(hasText(dialog, 'Nov 7, 2026')).toBe(true);
    await press(dialog.querySelector('#new-case-injury-date'));
    const next = await waitFor(() => Array.from(document.querySelectorAll('button[data-day]')).find((day) => day.getAttribute('data-day') === '2026-11-08' || day.getAttribute('data-day') === '11/8/2026') ?? null, 'the calendar');
    expect((next as HTMLButtonElement).disabled).toBe(true);
    await key(document.body, 'Escape');
    await press(byRole(page.root, 'button', 'Create case') ?? document.querySelector('[form="new-case-form"]'));
    await waitFor(() => page.api.calls(`POST ${CASES}`).length === 1);
    expect(sent(page).injury_date).toBe('2026-11-07');
  });

  it('sends the entered values as flat fields, without a status', async () => {
    const page = await loaded();
    const dialog = await openIt(page);

    await typeInto(byLabel(dialog, /^Case title/), 'Left knee rehabilitation');
    await typeInto(byLabel(dialog, /^Cause/), 'Sports injury');
    await choose(byLabel(dialog, /^Body area/), 'Knee');
    await typeInto(byLabel(dialog, /^Injury type/), 'ACL tear');
    await press(byRole(dialog, 'radio', 'Severe'));
    await typeInto(byLabel(dialog, /^Diagnosis/), 'Grade II');
    await typeInto(byLabel(dialog, /^Notes/), 'Keep icing');
    await press(byRole(dialog, 'button', 'Create case'));

    await waitFor(() => page.api.calls(`POST ${CASES}`).length === 1);
    expect(page.api.last(`POST ${CASES}`)?.url).toBe(CASES);
    expect(sent(page)).toMatchObject({ title: 'Left knee rehabilitation', cause: 'Sports injury', body_area: 'Knee', injury_type: 'ACL tear', severity: 'severe', diagnose: 'Grade II', notes: 'Keep icing' });
    expect(Object.keys(sent(page)).sort()).toEqual(['body_area', 'cause', 'diagnose', 'injury_date', 'injury_type', 'notes', 'severity', 'title']);
    await closed(page);
  });

  it('submits on Enter through the form, and keeps the modal open with the 422 message', async () => {
    const page = await loaded({ [`POST ${CASES}`]: invalid({ title: ['The title is required.'] }) });
    const dialog = await openIt(page);

    await submit(dialog.querySelector('form'));

    await waitFor(() => hasText(dialog, 'The title is required.'));
    expect(page.api.calls(`POST ${CASES}`)).toHaveLength(1);
    expect(byRole(page.root, 'dialog', /New case/)).not.toBeNull();
  });

  describe('the silent draft', () => {
    it.each([
      ['the close button', async (dialog: HTMLElement) => press(byRole(dialog, 'button', 'Close'))],
      ['Escape', async (dialog: HTMLElement) => key(dialog, 'Escape')],
    ])('keeps what was typed when closed with %s, without asking, and restores it with a note', async (_name, closeIt) => {
      const page = await loaded();
      const dialog = await openIt(page);

      await typeInto(byLabel(dialog, /^Case title/), 'Shoulder pain');
      await press(byRole(dialog, 'radio', 'Mild'));
      await closeIt(dialog);

      await closed(page);
      expect(byRole(page.root, 'alertdialog')).toBeNull();

      const again = await openIt(page);
      expect(hasText(again, 'Restored unsaved changes')).toBe(true);
      expect((byLabel(again, /^Case title/) as HTMLInputElement).value).toBe('Shoulder pain');
      expect(byRole(again, 'radio', 'Mild')?.getAttribute('aria-checked')).toBe('true');
    });

    it('closes an untouched form without keeping a draft', async () => {
      const page = await loaded();
      const dialog = await openIt(page);

      await press(byRole(dialog, 'button', 'Close'));
      await closed(page);

      expect(hasText(await openIt(page), 'Restored unsaved changes')).toBe(false);
    });

    it('throws the draft away on Cancel', async () => {
      const page = await loaded();
      const dialog = await openIt(page);

      await typeInto(byLabel(dialog, /^Case title/), 'Shoulder pain');
      await press(byRole(dialog, 'button', 'Cancel'));
      await closed(page);

      const again = await openIt(page);
      expect(hasText(again, 'Restored unsaved changes')).toBe(false);
      expect((byLabel(again, /^Case title/) as HTMLInputElement).value).toBe('');
    });

    it('clears the draft once the case is created', async () => {
      const page = await loaded();
      const dialog = await openIt(page);

      await typeInto(byLabel(dialog, /^Case title/), 'Shoulder pain');
      await press(byRole(dialog, 'button', 'Close'));
      await closed(page);

      const restored = await openIt(page);
      await press(byRole(restored, 'button', 'Create case'));
      await closed(page);

      const fresh = await openIt(page);
      expect(hasText(fresh, 'Restored unsaved changes')).toBe(false);
      expect((byLabel(fresh, /^Case title/) as HTMLInputElement).value).toBe('');
    });

    it('never writes the draft to browser storage', async () => {
      const page = await loaded();
      const dialog = await openIt(page);

      await typeInto(byLabel(dialog, /^Case title/), 'Shoulder pain');
      await press(byRole(dialog, 'button', 'Close'));
      await closed(page);

      expect(window.localStorage.length).toBe(0);
      expect(window.sessionStorage.length).toBe(0);
    });
  });

  it('reads in Arabic with the Arabic copy', async () => {
    const page = await loaded({}, 'ar');
    const dialog = await openIt(page, /حالة جديدة/);

    expect(hasText(dialog, 'أنشئ حالة إصابة أو تأهيل جديدة لهذا المريض.')).toBe(true);
    for (const section of ['التصنيف', 'سريري', 'الملاحظات السريرية']) {
      expect(allByRole(dialog, 'heading', section), section).toHaveLength(1);
    }
    expect(byRole(dialog, 'radio', 'خفيفة')).not.toBeNull();
    expect(byRole(dialog, 'button', 'إنشاء الحالة')).not.toBeNull();
    expect((byLabel(dialog, /^عنوان الحالة/) as HTMLInputElement).placeholder).toBe('مثال: تأهيل الركبة اليسرى');
  });
});
