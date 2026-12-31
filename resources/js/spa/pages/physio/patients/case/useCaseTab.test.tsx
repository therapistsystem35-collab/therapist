// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { Button } from '@/components/common/Button';
import { press, byRole, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CASE_TABS, leavesCaseView, resolveCaseTab, useCaseTab, visibleCaseTabs, type CaseTab } from './useCaseTab';

const BASE = '/physio-dashboard/patients/case';

function Probe() {
  const { tab, sessionId, setTab, openSession } = useCaseTab();
  return (
    <div>
      <p role="status" aria-label="state">{`${tab}|${sessionId}`}</p>
      <Button onClick={() => setTab('files')}>go files</Button>
      <Button onClick={() => setTab('overview')}>go overview</Button>
      <Button onClick={() => openSession('s9')}>open s9</Button>
      <Button onClick={() => openSession(null)}>close session</Button>
      <Button onClick={() => openSession('s7', { replace: true })}>replace s7</Button>
    </div>
  );
}

const state = (root: HTMLElement) => byRole(root, 'status', 'state')?.textContent;
const open = (search: string, hash = '') => renderPage(<Probe />, { path: `${BASE}${search}${hash}`, route: BASE });

describe('resolveCaseTab', () => {
  const cases: Array<[string, string, string, CaseTab]> = [
    ['valid tab', 'tab=background', '', 'background'],
    ['tab beats section, hash, session_id and action', 'tab=sessions&section=files&session_id=s1&action=assign', '#case-info-section', 'sessions'],
    ['section=files', 'section=files', '', 'files'],
    ['section=files beats hash', 'section=files', '#case-info-section', 'files'],
    ['sessions hash', '', '#patient-case-sessions', 'sessions'],
    ['info hash', '', '#case-info-section', 'overview'],
    ['discharge hash', '', '#discharge-summary-card', 'overview'],
    ['referral hash', '', '#case-referral-assessment', 'assessments'],
    ['hash beats session_id', 'session_id=s1', '#case-info-section', 'overview'],
    ['session_id alone', 'session_id=s1', '', 'sessions'],
    ['empty session_id', 'session_id=', '', 'overview'],
    ['session_id beats action=assign', 'session_id=s1&action=assign', '', 'sessions'],
    ['action=assign', 'action=assign', '', 'assessments'],
    ['action=upload', 'action=upload', '', 'overview'],
    ['legacy exam tab opens assessments', 'tab=exam', '', 'assessments'],
    ['invalid tab falls through', 'tab=nope', '', 'overview'],
    ['invalid tab with session_id', 'tab=nope&session_id=s1', '', 'sessions'],
    ['unknown hash', '', '#elsewhere', 'overview'],
    ['nothing', '', '', 'overview'],
  ];

  it.each(cases)('%s', (_name, search, hash, expected) => {
    expect(resolveCaseTab(new URLSearchParams(search), hash)).toBe(expected);
  });
});

describe('leavesCaseView', () => {
  const at = (search: string, hash = '', pathname = BASE) => ({ pathname, search, hash });

  it('counts another page, another case, another tab or another session as leaving', () => {
    expect(leavesCaseView(at('?case_id=c1'), at('?case_id=c1', '', '/elsewhere'))).toBe(true);
    expect(leavesCaseView(at('?case_id=c1'), at('?case_id=c2'))).toBe(true);
    expect(leavesCaseView(at('?case_id=c1&tab=sessions&session_id=s1'), at('?case_id=c1&tab=overview'))).toBe(true);
    expect(leavesCaseView(at('?case_id=c1&tab=sessions&session_id=s1'), at('?case_id=c1&tab=sessions&session_id=s2'))).toBe(true);
    expect(leavesCaseView(at('?case_id=c1&tab=sessions&session_id=s1'), at('?case_id=c1&tab=sessions'))).toBe(true);
    expect(leavesCaseView(at('?case_id=c1&tab=sessions'), at('?case_id=c1&tab=sessions&compare=s1,s2'))).toBe(true);
    expect(leavesCaseView(at('?case_id=c1&tab=sessions&compare=s1,s2'), at('?case_id=c1&tab=sessions&compare=s2,s3'))).toBe(true);
  });

  it('lets a rewrite through that keeps the tab and the session', () => {
    expect(leavesCaseView(at('?case_id=c1&action=assign'), at('?case_id=c1&tab=assessments'))).toBe(false);
    expect(leavesCaseView(at('?case_id=c1', '#patient-case-sessions'), at('?case_id=c1&tab=sessions'))).toBe(false);
    expect(leavesCaseView(at('?case_id=c1&session_id=s1'), at('?case_id=c1&session_id=s1&tab=sessions'))).toBe(false);
  });
});

describe('useCaseTab', () => {
  it('maps legacy hashes to a tab and drops the hash', async () => {
    const sessions = await open('?patient_id=p1&case_id=c1', '#patient-case-sessions');
    await waitFor(() => sessions.location().hash === '' || null);
    expect(sessions.location().search).toBe('?patient_id=p1&case_id=c1&tab=sessions');
    expect(state(sessions.root)).toBe('sessions|');
    sessions.unmount();

    const info = await open('?patient_id=p1&case_id=c1', '#case-info-section');
    await waitFor(() => info.location().hash === '' || null);
    expect(info.location().search).toBe('?patient_id=p1&case_id=c1&tab=overview');
    expect(state(info.root)).toBe('overview|');
  });

  it('keeps a valid tab and still drops a legacy hash', async () => {
    const page = await open('?case_id=c1&tab=files', '#case-info-section');
    await waitFor(() => page.location().hash === '' || null);
    expect(page.location().search).toBe('?case_id=c1&tab=files');
  });

  it('rewrites section=files to tab=files', async () => {
    const page = await open('?patient_id=p1&case_id=c1&section=files');
    await waitFor(() => page.location().search.includes('tab=files') || null);
    expect(page.location().search).toBe('?patient_id=p1&case_id=c1&tab=files');
  });

  it('strips action and keeps the other params in one write', async () => {
    const page = await open('?patient_id=p1&case_id=c1&section=files&action=upload&session_id=s1');
    await waitFor(() => !page.location().search.includes('action') || null);
    expect(page.location().search).toBe('?patient_id=p1&case_id=c1&session_id=s1&tab=files');
  });

  it('sends action=assign to Assessments and strips it', async () => {
    const page = await open('?patient_id=p1&case_id=c1&action=assign');
    await waitFor(() => !page.location().search.includes('action') || null);
    expect(page.location().search).toBe('?patient_id=p1&case_id=c1&tab=assessments');
    expect(state(page.root)).toBe('assessments|');
  });

  it('strips action=upload without adding a tab', async () => {
    const page = await open('?patient_id=p1&case_id=c1&action=upload');
    await waitFor(() => !page.location().search.includes('action') || null);
    expect(page.location().search).toBe('?patient_id=p1&case_id=c1');
    expect(state(page.root)).toBe('overview|');
  });

  it('replaces the removed exam tab with assessments', async () => {
    const page = await open('?case_id=c1&tab=exam');
    await waitFor(() => !page.location().search.includes('exam') || null);
    expect(page.location().search).toBe('?case_id=c1&tab=assessments');
  });

  it('replaces an invalid tab with the resolved one', async () => {
    const page = await open('?case_id=c1&tab=nope');
    await waitFor(() => !page.location().search.includes('nope') || null);
    expect(page.location().search).toBe('?case_id=c1&tab=overview');
  });

  it('opens Sessions for session_id without a tab and leaves the URL alone', async () => {
    const page = await open('?patient_id=p1&case_id=c1&session_id=s1');
    expect(state(page.root)).toBe('sessions|s1');
    expect(page.location().search).toBe('?patient_id=p1&case_id=c1&session_id=s1');
  });

  it('leaves a plain URL alone', async () => {
    const page = await open('?patient_id=p1&case_id=c1');
    expect(state(page.root)).toBe('overview|');
    expect(page.location().search).toBe('?patient_id=p1&case_id=c1');
  });

  it('setTab drops session_id off Sessions', async () => {
    const page = await open('?patient_id=p1&case_id=c1&tab=sessions&session_id=s1');
    await press(byRole(page.root, 'button', 'go files'));
    expect(page.location().search).toBe('?patient_id=p1&case_id=c1&tab=files');
    expect(state(page.root)).toBe('files|');
  });

  it('setTab writes tab=overview explicitly', async () => {
    const page = await open('?patient_id=p1&case_id=c1');
    await press(byRole(page.root, 'button', 'go overview'));
    expect(page.location().search).toBe('?patient_id=p1&case_id=c1&tab=overview');
  });

  it('openSession writes tab and session_id together, and null keeps the Sessions tab', async () => {
    const page = await open('?patient_id=p1&case_id=c1');
    await press(byRole(page.root, 'button', 'open s9'));
    expect(page.location().search).toBe('?patient_id=p1&case_id=c1&tab=sessions&session_id=s9');
    expect(state(page.root)).toBe('sessions|s9');
    await press(byRole(page.root, 'button', 'close session'));
    expect(page.location().search).toBe('?patient_id=p1&case_id=c1&tab=sessions');
    expect(state(page.root)).toBe('sessions|');
  });

  it('openSession with replace adds no history entry: Back skips it', async () => {
    const page = await open('?patient_id=p1&case_id=c1');
    await press(byRole(page.root, 'button', 'go files'));
    await press(byRole(page.root, 'button', 'open s9'));
    await press(byRole(page.root, 'button', 'replace s7'));
    expect(page.location().search).toBe('?patient_id=p1&case_id=c1&tab=sessions&session_id=s7');
    await page.visit(-1 as unknown as string);
    expect(page.location().search).toBe('?patient_id=p1&case_id=c1&tab=files');
  });

  it('follows the URL on back and forward navigation', async () => {
    const page = await open('?patient_id=p1&case_id=c1&tab=sessions');
    await page.visit(`${BASE}?patient_id=p1&case_id=c1&tab=background`);
    expect(state(page.root)).toBe('background|');
    await page.visit(`${BASE}?patient_id=p1&case_id=c1&tab=files`);
    expect(state(page.root)).toBe('files|');
  });
});

describe('visibleCaseTabs', () => {
  const all = CASE_TABS.map((id) => ({ id }));
  const ids = (tabs: Array<{ id: string }>) => tabs.map((tab) => tab.id);

  it('shows every tab when nothing is switched off', () => {
    expect(ids(visibleCaseTabs(all, [], 'overview'))).toEqual(['overview', 'sessions', 'progress', 'assessments', 'background', 'isncsci', 'icf', 'files']);
  });

  it('drops the switched-off tabs but keeps the open one and Overview', () => {
    expect(ids(visibleCaseTabs(all, ['sessions', 'icf', 'files', 'overview'], 'icf'))).toEqual(['overview', 'progress', 'assessments', 'background', 'isncsci', 'icf']);
  });
});
