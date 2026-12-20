// @vitest-environment jsdom
import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { describe, expect, it } from 'vitest';
import { Button } from '@/components/common/Button';
import { byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CaseUnsavedProvider, useCaseGuard, useCaseHasUnsaved, useCaseLeaveGuard, useCaseUnsaved } from './caseUnsaved';

/** A part of the page that reports its edits, as the session panel's inline editors do. */
function Editor() {
  const [dirty, setDirty] = useState(false);
  useCaseUnsaved('session-treatment', dirty);
  return <Button onClick={() => setDirty((value) => !value)}>Edit</Button>;
}

function Host() {
  const unsaved = useCaseHasUnsaved();
  const { guard, pending, confirm, cancel } = useCaseGuard(unsaved);
  const [went, setWent] = useState(false);
  const [mounted, setMounted] = useState(true);

  return (
    <>
      {mounted ? <Editor /> : null}
      <Button onClick={() => setMounted(false)}>Unmount</Button>
      <Button onClick={() => guard(() => setWent(true))}>Go</Button>
      <p>{unsaved ? 'dirty' : 'clean'}</p>
      <p>{went ? 'went' : 'stayed'}</p>
      {pending ? <Button onClick={confirm}>Discard</Button> : null}
      {pending ? <Button onClick={cancel}>Keep</Button> : null}
    </>
  );
}

const open = () => renderPage(<CaseUnsavedProvider><Host /></CaseUnsavedProvider>, { path: '/x', routes: {} });

describe('the case page unsaved registry', () => {
  it('runs a guarded action at once while nothing is dirty', async () => {
    const page = await open();

    await press(byRole(page.root, 'button', 'Go'));

    expect(hasText(page.root, 'went')).toBe(true);
  });

  it('holds a guarded action while a part is dirty, until it is discarded', async () => {
    const page = await open();

    await press(byRole(page.root, 'button', 'Edit'));
    expect(hasText(page.root, 'dirty')).toBe(true);
    await press(byRole(page.root, 'button', 'Go'));
    expect(hasText(page.root, 'stayed')).toBe(true);

    await press(byRole(page.root, 'button', 'Keep'));
    expect(hasText(page.root, 'stayed')).toBe(true);
    await press(byRole(page.root, 'button', 'Go'));
    await press(byRole(page.root, 'button', 'Discard'));
    expect(hasText(page.root, 'went')).toBe(true);
  });

  it('clears a part when it unmounts', async () => {
    const page = await open();

    await press(byRole(page.root, 'button', 'Edit'));
    expect(hasText(page.root, 'dirty')).toBe(true);
    await press(byRole(page.root, 'button', 'Unmount'));

    expect(hasText(page.root, 'clean')).toBe(true);
  });

  it('does nothing outside the provider', async () => {
    const page = await renderPage(<Editor />, { path: '/x', routes: {} });

    await press(byRole(page.root, 'button', 'Edit'));

    expect(byRole(page.root, 'button', 'Edit')).not.toBeNull();
  });
});

/** A page with the whole leave guard: its own guarded switch, a switch it makes on its own, and Back. */
function LeaveHost() {
  const unsaved = useCaseHasUnsaved();
  const [params, setParams] = useSearchParams();
  const leaves = (current: { search: string }, next: { search: string }) => current.search !== next.search;
  const { guard, pass, asking, confirm, cancel } = useCaseLeaveGuard(unsaved, leaves);
  const go = (tab: string) => setParams({ tab });

  return (
    <>
      <Editor />
      <p>{`at ${params.get('tab') ?? 'start'}`}</p>
      <Button onClick={() => guard(() => go('files'))}>Guarded</Button>
      <Button onClick={() => pass(() => go('own'))}>Own</Button>
      <Button onClick={() => go('raw')}>Raw</Button>
      {asking ? <Button onClick={confirm}>Discard</Button> : null}
      {asking ? <Button onClick={cancel}>Keep</Button> : null}
    </>
  );
}

const openLeave = () => renderPage(<CaseUnsavedProvider><LeaveHost /></CaseUnsavedProvider>, { path: '/x?tab=overview', route: '/x', routes: {} });

describe('the case page leave guard', () => {
  it('asks once for its own guarded switch: confirming does not ask again through the blocker', async () => {
    const page = await openLeave();
    await press(byRole(page.root, 'button', 'Edit'));

    await press(byRole(page.root, 'button', 'Guarded'));
    expect(hasText(page.root, 'at overview')).toBe(true);
    await press(byRole(page.root, 'button', 'Discard'));

    expect(hasText(page.root, 'at files')).toBe(true);
    expect(byRole(page.root, 'button', 'Discard')).toBeNull();
  });

  it('blocks a navigation it did not start (a link, Back) while dirty: Keep stays, Discard goes', async () => {
    const page = await openLeave();
    await press(byRole(page.root, 'button', 'Raw'));
    expect(hasText(page.root, 'at raw')).toBe(true);
    await press(byRole(page.root, 'button', 'Edit'));

    await page.visit(-1 as unknown as string);
    expect(hasText(page.root, 'at raw')).toBe(true);
    await press(byRole(page.root, 'button', 'Keep'));
    expect(hasText(page.root, 'at raw')).toBe(true);
    expect(byRole(page.root, 'button', 'Discard')).toBeNull();

    await page.visit(-1 as unknown as string);
    await press(byRole(page.root, 'button', 'Discard'));
    await waitFor(() => hasText(page.root, 'at overview') || null, 'Back to go through');
  });

  it('lets a switch the page makes on its own through, and does not ask while clean', async () => {
    const page = await openLeave();
    await press(byRole(page.root, 'button', 'Raw'));
    expect(hasText(page.root, 'at raw')).toBe(true);

    await press(byRole(page.root, 'button', 'Edit'));
    await press(byRole(page.root, 'button', 'Own'));
    expect(hasText(page.root, 'at own')).toBe(true);
    expect(byRole(page.root, 'button', 'Discard')).toBeNull();
  });
});
