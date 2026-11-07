// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { byLabel, byRole, hasText, press, submit, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { ProfileForm } from './ProfileTab';
import { settingsPayload } from './testing';

const open = (extra: Parameters<typeof settingsPayload>[0] = {}, routes: Record<string, Handler> = {}) =>
  renderPage(<ProfileForm payload={settingsPayload(extra)} />, { routes: { 'PUT /physio/settings/profile': { data: { saved: true } }, ...routes } });

describe('ProfileForm', () => {
  it('saves the edited profile', async () => {
    const page = await open();

    await typeInto(byLabel(page.root, /^Middle name/), 'Rose');
    await submit(page.root.querySelector('form'));

    await waitFor(() => page.api.calls('PUT /physio/settings/profile').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/settings/profile'))).toEqual({
      first_name: 'Maya',
      middle_name: 'Rose',
      last_name: 'Saab',
      email: 'maya@example.test',
      phone: '+96170123456',
      gender: 'female',
    });
  });

  it('shows a 422 under its field', async () => {
    const page = await open({}, { 'PUT /physio/settings/profile': invalid({ email: ['The email has already been taken.'] }) });

    await submit(page.root.querySelector('form'));

    await waitFor(() => hasText(page.root, 'The email has already been taken.'));
    expect(byLabel(page.root, /^Email/)?.getAttribute('aria-invalid')).toBe('true');
  });

  it('uploads a picked photo at once', async () => {
    const page = await open({}, { 'POST /physio/settings/photo': { data: { photo_url: '/photos/maya.webp' } } });
    const input = page.root.querySelector<HTMLInputElement>('#pph-input')!;
    const photo = new File(['x'], 'maya.webp', { type: 'image/webp' });

    Object.defineProperty(input, 'files', { value: [photo], configurable: true });
    await act(async () => {
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });

    await waitFor(() => page.api.calls('POST /physio/settings/photo').length === 1);
    const body = page.api.last('POST /physio/settings/photo')?.data;
    expect(body instanceof FormData && body.get('photo')).toBe(photo);
  });

  it('names the photo picker and groups the fields under titled sections', async () => {
    const page = await open();

    expect(byLabel(page.root, /^Upload photo/)?.getAttribute('type')).toBe('file');
    expect(byRole(page.root, 'heading', 'Personal details')).not.toBeNull();
    expect(byRole(page.root, 'heading', 'Contact information')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Remove')).toBeNull();
  });

  it('removes the photo after confirming', async () => {
    const page = await open({ photo_url: '/photos/maya.webp' }, { 'DELETE /physio/settings/photo': { data: { photo_url: null } } });

    await press(byRole(page.root, 'button', 'Remove'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Remove photo?')).toBe(true);
    await press(byRole(dialog, 'button', 'Remove'));

    await waitFor(() => page.api.calls('DELETE /physio/settings/photo').length === 1);
  });
});
