// @vitest-environment jsdom
import type { FormEvent } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
import { Button } from '@/components/common/Button';
import { renderPage } from '@/test/renderPage';
import { StickySaveBar } from './StickySaveBar';

describe('StickySaveBar', () => {
  it('notes unsaved edits and saves', async () => {
    const onSave = vi.fn();
    const page = await renderPage(<StickySaveBar dirty onSave={onSave} />);

    expect(hasText(page.root, 'You have unsaved changes')).toBe(true);
    await press(byRole(page.root, 'button', 'Save'));
    expect(onSave).toHaveBeenCalledTimes(1);
  });

  it('keeps Save off with nothing to save, and on when the page cannot tell', async () => {
    const clean = await renderPage(<StickySaveBar dirty={false} onSave={() => undefined} />);
    expect(byRole(clean.root, 'button', 'Save')?.hasAttribute('disabled')).toBe(true);
    expect(hasText(clean.root, 'You have unsaved changes')).toBe(false);
    clean.unmount();

    const unknown = await renderPage(<StickySaveBar onSave={() => undefined} message="Changes apply to new bookings" />);
    expect(byRole(unknown.root, 'button', 'Save')?.hasAttribute('disabled')).toBe(false);
    expect(hasText(unknown.root, 'Changes apply to new bookings')).toBe(true);
  });

  it('submits the page form by id', async () => {
    const onSubmit = vi.fn((event: FormEvent) => event.preventDefault());
    const onSave = vi.fn();
    const page = await renderPage(
      <>
        <form id="settings-form" onSubmit={onSubmit} />
        <StickySaveBar dirty formId="settings-form" onSave={onSave} />
      </>,
    );

    await press(byRole(page.root, 'button', 'Save'));
    expect(onSubmit).toHaveBeenCalledTimes(1);
    expect(onSave).not.toHaveBeenCalled();
  });

  it('cancels, and turns both buttons off while saving', async () => {
    const onCancel = vi.fn();
    const idle = await renderPage(<StickySaveBar dirty onSave={() => undefined} onCancel={onCancel} cancelLabel="Discard" />);
    await press(byRole(idle.root, 'button', 'Discard'));
    expect(onCancel).toHaveBeenCalledTimes(1);
    idle.unmount();

    const busy = await renderPage(<StickySaveBar dirty busy busyLabel="Saving…" onSave={() => undefined} onCancel={onCancel} cancelLabel="Discard" />);
    expect(byRole(busy.root, 'button', 'Discard')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(busy.root, 'button', 'Saving…')?.hasAttribute('disabled')).toBe(true);
  });
});

describe('StickySaveBar actions', () => {
  it('puts extra actions beside Save', async () => {
    const onDraft = vi.fn();
    const page = await renderPage(<StickySaveBar dirty onSave={() => undefined} actions={<Button variant="secondary" onClick={onDraft}>Save as draft</Button>} />);

    await press(byRole(page.root, 'button', 'Save as draft'));
    expect(onDraft).toHaveBeenCalledTimes(1);
    expect(byRole(page.root, 'button', 'Save')).not.toBeNull();
  });
});
