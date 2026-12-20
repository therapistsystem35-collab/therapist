// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply, type Handler } from '@/test/api';
import { byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { BriefDiff, BriefHistory } from './CaseBriefExtras';

const CASE = '/physio/patients/p1/cases/c1';

describe('BriefDiff', () => {
  const open = (answer: unknown) => renderPage(<BriefDiff patientId="p1" caseId="c1" />, { routes: { [`GET ${CASE}/brief/diff`]: answer } });

  it('lists what changed since the brief, before and now, by group', async () => {
    const page = await open({ data: { has_snapshot: true, groups: { Sessions: [{ path: 'Pain score', kind: 'changed', before: '7', after: '4' }] } } });

    await waitFor(() => hasText(page.root, 'Sessions'));
    expect(hasText(page.root, 'Pain score · Before')).toBe(true);
    expect(hasText(page.root, '7')).toBe(true);
    expect(hasText(page.root, 'Now')).toBe(true);
    expect(hasText(page.root, '4')).toBe(true);
  });

  it('says when there is no snapshot, or nothing new', async () => {
    const none = await open({ data: { has_snapshot: false, groups: {} } });
    await waitFor(() => hasText(none.root, 'No snapshot yet'));
    none.unmount();

    const same = await open({ data: { has_snapshot: true, groups: {} } });
    await waitFor(() => hasText(same.root, 'Nothing new since this brief'));
  });

  it('shows a retryable error when the comparison fails', async () => {
    const page = await open(reply(500, {}));
    await waitFor(() => byRole(page.root, 'alert'));
  });
});

describe('BriefHistory', () => {
  const items = [
    { id: 'b1', when: 'Nov 1, 2026', preview: 'Knee improving', canDelete: true },
    { id: 'b2', when: 'Oct 20, 2026', preview: 'First brief', canDelete: false },
  ];
  const entry = { data: { id: 'b1', when: 'Nov 1, 2026 10:00', can_delete: true, sections: [{ heading: 'Summary', body: 'Pain down from 7 to 4.', lines: ['Keep the home programme.'] }] } };
  const open = (routes: Record<string, Handler> = {}, list = items) => renderPage(<BriefHistory patientId="p1" caseId="c1" items={list} />, { routes });

  it('lists the older briefs, removable only when allowed', async () => {
    const page = await open();

    expect(hasText(page.root, 'Knee improving')).toBe(true);
    expect(page.root.querySelectorAll('button')).toHaveLength(3);
  });

  it('opens an older brief and goes back', async () => {
    const page = await open({ [`GET ${CASE}/brief/history/b1`]: entry });

    await press(byRole(page.root, 'button', 'Open'));
    await waitFor(() => hasText(page.root, 'Pain down from 7 to 4.'));
    expect(hasText(page.root, 'Keep the home programme.')).toBe(true);

    await press(byRole(page.root, 'button', 'Back to history'));
    expect(hasText(page.root, 'First brief')).toBe(true);
  });

  it('removes a brief after confirming', async () => {
    const page = await open({ [`DELETE ${CASE}/brief/history/b1`]: { data: { deleted: true } } });

    await press(byRole(page.root, 'button', 'Remove'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Your request count does not change.')).toBe(true);
    await press(byRole(dialog, 'button', 'Remove'));

    await waitFor(() => page.api.calls(`DELETE ${CASE}/brief/history/b1`).length === 1);
  });

  it('says when there are no older briefs', async () => {
    const page = await open({}, []);

    expect(hasText(page.root, 'No previous briefs')).toBe(true);
  });
});
