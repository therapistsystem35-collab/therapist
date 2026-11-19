// @vitest-environment jsdom
import { useState } from 'react';
import { describe, expect, it } from 'vitest';
import { Button } from '@/components/common/Button';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CaseUnsavedProvider, useCaseGuard, useCaseHasUnsaved, useCaseUnsaved } from './caseUnsaved';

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
