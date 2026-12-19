// @vitest-environment jsdom
import { act } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { byLabel, byRole, hasText, press, submit, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { ProfileForm } from './ProfileTab';
import { settingsPayload } from './testing';

const pick = async (file: File) => {
  const input = document.querySelector<HTMLInputElement>('#pph-input')!;
  Object.defineProperty(input, 'files', { value: [file], configurable: true });
  await act(async () => {
    input.dispatchEvent(new Event('change', { bubbles: true }));
  });
};

const confirmSave = async (page: Awaited<ReturnType<typeof open>>) => {
  await submit(page.root.querySelector('form'));
  const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
  await press(byRole(dialog, 'button', 'Confirm save'));
};

const shellKey = ['shell', 'physio'];
const seedShell = (page: { client: { setQueryData: (key: unknown[], value: unknown) => void } }, avatar: string | null) =>
  page.client.setQueryData(shellKey, { user: { name: 'Maya Saab', email: 'maya@example.test', avatar_url: avatar } });
const shellAvatar = (page: { client: { getQueryData: (key: unknown[]) => unknown } }) =>
  (page.client.getQueryData(shellKey) as { user: { avatar_url: string | null } }).user.avatar_url;

const open = (extra: Parameters<typeof settingsPayload>[0] = {}, routes: Record<string, Handler> = {}) =>
  renderPage(<ProfileForm payload={settingsPayload(extra)} />, { routes: { 'PUT /physio/settings/profile': { data: { saved: true } }, ...routes } });

describe('ProfileForm', () => {
  it('asks before saving, then saves the edited profile', async () => {
    const page = await open();

    await typeInto(byLabel(page.root, /^Middle name/), 'Rose');
    await submit(page.root.querySelector('form'));

    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(dialog.textContent).toContain('Save changes?');
    expect(dialog.textContent).toContain('Apply changes to Profile?');
    expect(page.api.calls('PUT /physio/settings/profile')).toHaveLength(0);
    await press(byRole(dialog, 'button', 'Confirm save'));

    await waitFor(() => page.api.calls('PUT /physio/settings/profile').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/settings/profile'))).toEqual({
      first_name: 'Maya',
      middle_name: 'Rose',
      last_name: 'Saab',
      email: 'maya@example.test',
      phone: '+96170123456',
      gender: 'female',
    });
    await waitForGone(() => byRole(page.root, 'alertdialog'));
  });

  it('cancelling the confirm saves nothing', async () => {
    const page = await open();

    await submit(page.root.querySelector('form'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    await press(byRole(dialog, 'button', 'Cancel'));

    await waitForGone(() => byRole(page.root, 'alertdialog'));
    expect(page.api.calls('PUT /physio/settings/profile')).toHaveLength(0);
  });

  it('names both phone controls, submits edits without blur and connects the server error', async () => {
    const page = await open({}, { 'PUT /physio/settings/profile': invalid({ phone: ['Phone already in use.'] }) });
    const number = byLabel(page.root, /^Phone/) as HTMLInputElement;
    expect(number.type).toBe('tel');
    expect(number.required).toBe(true);
    expect(byRole(page.root, 'combobox', 'Country code')).not.toBeNull();
    await typeInto(number, '71123456');
    await confirmSave(page);
    await waitFor(() => hasText(page.root, 'Phone already in use.'));
    expect(bodyOf(page.api.last('PUT /physio/settings/profile'))).toMatchObject({ phone: '+96171123456' });
    expect(number.getAttribute('aria-invalid')).toBe('true');
    expect(document.getElementById(number.getAttribute('aria-describedby')!)?.textContent).toBe('Phone already in use.');
  });

  it('shows a 422 under its field', async () => {
    const page = await open({}, { 'PUT /physio/settings/profile': invalid({ email: ['The email has already been taken.'] }) });

    await confirmSave(page);

    await waitFor(() => hasText(page.root, 'The email has already been taken.'));
    expect(byLabel(page.root, /^Email/)?.getAttribute('aria-invalid')).toBe('true');
  });

  it('shows one card with the photo block first and titled sections', async () => {
    const page = await open();

    // The card has no title or description of its own since 2f3cf57b7 (`layout="stacked"`).
    expect(byRole(page.root, 'heading', 'Profile')).toBeNull();
    expect(hasText(page.root, 'Name and contact details used on patient records and reminders.')).toBe(false);
    expect(byRole(page.root, 'button', 'About your photo')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Upload photo')).not.toBeNull();
    expect(hasText(page.root, 'JPEG, PNG or WebP, up to 10 MB. Saved automatically.')).toBe(true);
    expect(page.root.querySelector<HTMLInputElement>('#pph-input')?.getAttribute('type')).toBe('file');
    expect(byRole(page.root, 'heading', 'Personal details')).not.toBeNull();
    expect(byRole(page.root, 'heading', 'Contact information')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Remove')).toBeNull();
  });

  it('offers Change photo, Remove and a large view when there is a photo', async () => {
    const page = await open({ photo_url: '/photos/maya.webp' });

    expect(byRole(page.root, 'button', 'Change photo')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Remove')).not.toBeNull();
    await press(byRole(page.root, 'button', 'View your photo larger'));
    const view = await waitFor(() => byRole(page.root, 'dialog', 'Your profile photo'));
    expect(view.querySelector('img')?.getAttribute('src')).toBe('/photos/maya.webp');
  });

  it('styles Remove as a danger outline and Change photo as the primary button', async () => {
    const page = await open({ photo_url: '/photos/maya.webp' });

    expect(byRole(page.root, 'button', 'Remove')?.className).toContain('text-destructive');
    expect(byRole(page.root, 'button', 'Remove')?.className).toContain('border-destructive');
    expect(byRole(page.root, 'button', 'Change photo')?.className).toContain('bg-primary');
  });

  it('zooms the large view between 1x and 3x, and Esc closes it', async () => {
    const page = await open({ photo_url: '/photos/maya.webp' });
    const trigger = byRole(page.root, 'button', 'View your photo larger')!;
    trigger.focus();
    await press(trigger);
    const view = await waitFor(() => byRole(document.body, 'dialog', 'Your profile photo'));
    const stage = () => view.querySelector('[data-testid="photo-stage"]')!.getAttribute('data-zoom');

    expect(stage()).toBe('1');
    for (let i = 0; i < 6; i += 1) await press(byRole(view, 'button', 'Zoom in'));
    expect(stage()).toBe('3');
    expect(byRole(view, 'button', 'Zoom in')?.hasAttribute('disabled')).toBe(true);
    await press(byRole(view, 'button', 'Zoom out'));
    expect(stage()).toBe('2.5');
    await press(byRole(view, 'button', 'Reset zoom'));
    expect(stage()).toBe('1');
    expect(byRole(view, 'button', 'Zoom out')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(view, 'button', 'Change photo')?.className).toContain('bg-primary');
    expect(byRole(view, 'button', 'Remove')).not.toBeNull();

    await act(async () => {
      view.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    });
    await waitForGone(() => byRole(document.body, 'dialog', 'Your profile photo'));
    await waitFor(() => document.activeElement === trigger);
  });

  it('opens the file picker from the initials circle when there is no photo', async () => {
    const page = await open();
    const input = document.querySelector<HTMLInputElement>('#pph-input')!;
    const click = vi.spyOn(input, 'click');

    await press(byRole(page.root, 'button', 'Upload photo'));

    expect(click).toHaveBeenCalled();
  });

  it('rejects a file that is not JPEG, PNG or WebP without opening the crop', async () => {
    const page = await open();

    await pick(new File(['x'], 'cv.pdf', { type: 'application/pdf' }));

    await waitFor(() => hasText(page.root, 'Upload a JPEG, PNG or WebP photo.'));
    expect(byRole(page.root, 'dialog', 'Adjust your photo')).toBeNull();
  });

  describe('crop', () => {
    const draw = vi.fn();
    const toBlob = vi.fn((callback: (blob: Blob | null) => void) => callback(new Blob(['jpeg'], { type: 'image/jpeg' })));

    beforeEach(() => {
      draw.mockClear();
      toBlob.mockClear();
      vi.stubGlobal('Image', class {
        naturalWidth = 800;
        naturalHeight = 600;
        onload: (() => void) | null = null;
        onerror: (() => void) | null = null;
        private source = '';
        get src() { return this.source; }
        set src(value: string) {
          this.source = value;
          queueMicrotask(() => this.onload?.());
        }
      });
      URL.createObjectURL = vi.fn(() => 'blob:photo');
      URL.revokeObjectURL = vi.fn();
      vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({ fillRect: vi.fn(), drawImage: draw, fillStyle: '', imageSmoothingQuality: '' } as unknown as CanvasRenderingContext2D);
      vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation(toBlob as unknown as HTMLCanvasElement['toBlob']);
    });

    afterEach(() => {
      vi.unstubAllGlobals();
      vi.restoreAllMocks();
    });

    const picked = async (extra: Parameters<typeof settingsPayload>[0] = {}) => {
      const page = await open(extra, { 'POST /physio/settings/photo': { data: { photo_url: '/photos/maya.webp' } } });
      await pick(new File(['x'], 'maya.png', { type: 'image/png' }));
      const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Adjust your photo'));
      await waitFor(() => byRole(dialog, 'button', 'Save photo')?.hasAttribute('disabled') === false);
      return { page, dialog };
    };

    it('opens after picking a file, with the copy, a labelled slider and a labelled preview', async () => {
      const { dialog } = await picked();

      expect(hasText(dialog, 'Drag to move it. Zoom so your face fits the circle.')).toBe(true);
      expect(byLabel(dialog, 'Zoom')?.getAttribute('max')).toBe('4');
      expect(byLabel(dialog, 'Zoom')?.getAttribute('min')).toBe('1');
      expect(byRole(dialog, 'group', /Photo preview/)?.getAttribute('tabindex')).toBe('0');
      expect(byRole(dialog, 'button', 'Reset')).not.toBeNull();
    });

    it('uploads nothing when cancelled', async () => {
      const { page, dialog } = await picked();

      await press(byRole(dialog, 'button', 'Cancel'));

      await waitForGone(() => byRole(page.root, 'dialog', 'Adjust your photo'));
      expect(page.api.calls('POST /physio/settings/photo')).toHaveLength(0);
    });

    it('uploads the framed square as a 1024 JPEG named photo', async () => {
      const { page, dialog } = await picked();

      await press(byRole(dialog, 'button', 'Save photo'));

      await waitFor(() => page.api.calls('POST /physio/settings/photo').length === 1);
      const upload = page.api.last('POST /physio/settings/photo');
      const sent = (upload?.data as FormData | undefined)?.get('photo') as File;
      expect(sent.type).toBe('image/jpeg');
      expect(toBlob.mock.calls[0]?.slice(1)).toEqual(['image/jpeg', 0.92]);
      expect(draw.mock.calls[0]?.slice(5)).toEqual([0, 0, 1024, 1024]);
      await waitForGone(() => byRole(page.root, 'dialog', 'Adjust your photo'));
    });

    it('puts the new photo into the shell avatars at once', async () => {
      const { page, dialog } = await picked();
      seedShell(page, null);

      await press(byRole(dialog, 'button', 'Save photo'));

      await waitFor(() => shellAvatar(page) === '/photos/maya.webp');
    });
  });

  it('removes the photo after confirming, with the approved copy', async () => {
    const page = await open({ photo_url: '/photos/maya.webp' }, { 'DELETE /physio/settings/photo': { data: { photo_url: null } } });

    await press(byRole(page.root, 'button', 'Remove'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Remove your photo?')).toBe(true);
    expect(hasText(dialog, 'Your initials show instead, here and on your booking page.')).toBe(true);
    expect(byRole(dialog, 'button', 'Keep photo')).not.toBeNull();
    await press(byRole(dialog, 'button', 'Remove photo'));

    await waitFor(() => page.api.calls('DELETE /physio/settings/photo').length === 1);
  });

  it('clears the photo from the shell avatars once it is removed', async () => {
    const page = await open({ photo_url: '/photos/maya.webp' }, { 'DELETE /physio/settings/photo': { data: { photo_url: null } } });
    seedShell(page, '/photos/maya.webp');

    await press(byRole(page.root, 'button', 'Remove'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    await press(byRole(dialog, 'button', 'Remove photo'));

    await waitFor(() => shellAvatar(page) === null);
  });

  it('keeps the photo when Keep photo is pressed', async () => {
    const page = await open({ photo_url: '/photos/maya.webp' });

    await press(byRole(page.root, 'button', 'Remove'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    await press(byRole(dialog, 'button', 'Keep photo'));

    await waitForGone(() => byRole(page.root, 'alertdialog'));
    expect(page.api.calls('DELETE /physio/settings/photo')).toHaveLength(0);
  });
});
