// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, reply, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { toast } from '../../../lib/toast/toast';
import type { SettingsLocation } from '../../../lib/api/physio/settings';
import { LocationsPanel } from './LocationsPanel';
import { PHONE_COUNTRIES, settingsLocation } from './testing';

vi.mock('../../../lib/toast/toast', () => ({ toast: vi.fn(), clientToast: vi.fn() }));

const hamra = settingsLocation('loc1', 'Hamra Clinic', { is_default: true, map_url: 'https://maps.google.com/?q=hamra' });
const achrafieh = settingsLocation('loc2', 'Achrafieh Clinic');

const open = (locations: SettingsLocation[], routes: Record<string, Handler> = {}, reminders = true) =>
  renderPage(<LocationsPanel locations={locations} reminders={reminders} countries={PHONE_COUNTRIES} />, { routes: { 'POST /physio/settings/locations': { data: { locations } }, ...routes } });

async function openForm(root: HTMLElement, button: string) {
  await press(byRole(root, 'button', button));
  return waitFor(() => byRole(root, 'dialog'), 'the location form');
}

/** Stubs the browser location: `ok` answers with a position, otherwise with the error code. */
function stubGeolocation(result: { latitude: number; longitude: number; accuracy: number } | { code: number }) {
  const getCurrentPosition = vi.fn((success: PositionCallback, failure: PositionErrorCallback, _options?: PositionOptions) => {
    if ('code' in result) failure({ code: result.code } as GeolocationPositionError);
    else success({ coords: result } as GeolocationPosition);
  });
  Object.defineProperty(navigator, 'geolocation', { value: { getCurrentPosition }, configurable: true });
  return getCurrentPosition;
}

afterEach(() => {
  vi.mocked(toast).mockClear();
  Reflect.deleteProperty(navigator, 'geolocation');
});

describe('LocationsPanel', () => {
  it('lists the default first, each with its actions in view and no menu', async () => {
    const page = await open([achrafieh, hamra]);

    const names = allByRole(page.root, 'heading', /Clinic$/).map((heading) => heading.textContent);
    expect(names).toEqual(['Hamra Clinic', 'Achrafieh Clinic']);
    expect(hasText(page.root, 'Default')).toBe(true);
    expect(byRole(page.root, 'link', 'View on map')?.getAttribute('href')).toBe('https://maps.google.com/?q=hamra');
    expect(allByRole(page.root, 'link', 'View on map')).toHaveLength(1);
    expect(allByRole(page.root, 'button', 'Edit')).toHaveLength(2);
    expect(allByRole(page.root, 'button', 'Delete')).toHaveLength(2);
    expect(allByRole(page.root, 'button', 'Set default')).toHaveLength(1);
    expect(allByRole(page.root, 'button', 'Add location')).toHaveLength(1);
    expect(byRole(page.root, 'button', /More actions/)).toBeNull();
  });

  it('says "Not set" for a missing address or phone and shows the phone left to right', async () => {
    const page = await open([settingsLocation('loc3', 'Bare', { address: '', phone: '' }), settingsLocation('loc4', 'Full', { phone: '+96170123456' })]);

    expect(page.root.textContent?.match(/Not set/g)).toHaveLength(2);
    expect(page.root.querySelector('bdi[dir="ltr"]')?.textContent).toBe('+961 70 123 456');
  });

  it('shows the reminders tip only when reminders are on', async () => {
    const on = await open([hamra]);
    expect(byRole(on.root, 'button', 'Where this appears')).not.toBeNull();
    on.unmount();

    const off = await open([hamra], {}, false);
    expect(byRole(off.root, 'button', 'Where this appears')).toBeNull();
  });

  it('offers one way to add the first location', async () => {
    const page = await open([]);

    expect(hasText(page.root, 'No clinic locations yet')).toBe(true);
    expect(allByRole(page.root, 'button', 'Add location')).toHaveLength(1);
  });

  it('adds the first location as the default, with the pin read from the maps link', async () => {
    const page = await open([], { 'POST /physio/settings/locations/pin': { data: { pin: { latitude: '33.89', longitude: '35.48' } } } });

    const dialog = await openForm(page.root, 'Add location');
    expect(hasText(dialog, 'Clinic location')).toBe(true);
    expect(hasText(dialog, "These details power the clinic reminder's location and phone variables.")).toBe(true);
    await typeInto(byLabel(dialog, /^Location name/), 'Hamra Clinic');
    await typeInto(byLabel(dialog, /^Google Maps link/), 'https://maps.app.goo.gl/abc');
    expect(hasText(dialog, 'Reading the pin from this link…')).toBe(true);
    await waitFor(() => page.api.calls('POST /physio/settings/locations/pin').length === 1);
    await waitFor(() => hasText(dialog, 'Pin set'));
    await press(byRole(dialog, 'button', 'Add location'));

    await waitFor(() => page.api.calls('POST /physio/settings/locations').length === 1);
    expect(bodyOf(page.api.last('POST /physio/settings/locations'))).toMatchObject({
      name: 'Hamra Clinic',
      maps_url: 'https://maps.app.goo.gl/abc',
      latitude: '33.89',
      longitude: '35.48',
      is_default: true,
    });
  });

  it('says so when the link has no pin', async () => {
    const page = await open([], { 'POST /physio/settings/locations/pin': { data: { pin: null } } });

    const dialog = await openForm(page.root, 'Add location');
    await typeInto(byLabel(dialog, /^Google Maps link/), 'https://example.com/x');
    await waitFor(() => hasText(dialog, 'No pin found in this link. Patients still get the link.'));
  });

  it('captures the current location, asks to check it, and saves the pin once accepted', async () => {
    const getCurrentPosition = stubGeolocation({ latitude: 33.8938, longitude: 35.4781, accuracy: 24.4 });
    const page = await open([achrafieh], { 'PUT /physio/settings/locations/:id': { data: { locations: [achrafieh] } } });

    const dialog = await openForm(page.root, 'Edit');
    await press(byRole(dialog, 'button', 'Use my current location'));

    await waitFor(() => hasText(dialog, 'Check it lands on your clinic'));
    expect(hasText(dialog, '33.89380, 35.47810 · ±24 m')).toBe(true);
    expect(getCurrentPosition.mock.calls[0][2]).toMatchObject({ timeout: 15000, enableHighAccuracy: true });
    expect(byRole(dialog, 'link', 'Preview in Google Maps')?.getAttribute('href')).toContain('33.8938000%2C35.4781000');
    expect(byRole(dialog, 'button', 'Try again')).not.toBeNull();
    expect(byRole(dialog, 'button', 'Discard')).not.toBeNull();

    await press(byRole(dialog, 'button', 'Use pin'));
    await waitFor(() => hasText(dialog, 'Pin set'));
    expect((byLabel(dialog, /^Google Maps link/) as HTMLInputElement).value).toContain('google.com/maps/search');
    await press(byRole(dialog, 'button', 'Save location'));

    await waitFor(() => page.api.calls('PUT /physio/settings/locations/:id').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/settings/locations/:id'))).toMatchObject({ latitude: '33.8938000', longitude: '35.4781000' });
  });

  it('discards a capture and removes a set pin together with its link', async () => {
    stubGeolocation({ latitude: 33.8938, longitude: 35.4781, accuracy: 10 });
    const page = await open([achrafieh]);

    const dialog = await openForm(page.root, 'Edit');
    await press(byRole(dialog, 'button', 'Use my current location'));
    await waitFor(() => byRole(dialog, 'button', 'Discard'));
    await press(byRole(dialog, 'button', 'Discard'));
    expect(byRole(dialog, 'button', 'Use my current location')).not.toBeNull();

    await press(byRole(dialog, 'button', 'Use my current location'));
    await press(await waitFor(() => byRole(dialog, 'button', 'Use pin')));
    await press(await waitFor(() => byRole(dialog, 'button', 'Remove pin')));

    expect(hasText(dialog, 'Pin set')).toBe(false);
    expect((byLabel(dialog, /^Google Maps link/) as HTMLInputElement).value).toBe('');
  });

  it.each([
    [{ code: 1 }, 'Location access is turned off for this site. You can paste a Maps link instead.'],
    [{ code: 3 }, 'Finding your location took too long. Try again, or paste a Maps link instead.'],
    [{ code: 2 }, 'Your location is not available on this device. You can paste a Maps link instead.'],
  ])('explains a failed capture (%j)', async (failure, message) => {
    stubGeolocation(failure);
    const page = await open([]);

    const dialog = await openForm(page.root, 'Add location');
    await press(byRole(dialog, 'button', 'Use my current location'));

    await waitFor(() => hasText(dialog, message));
  });

  it('explains a browser without location', async () => {
    const page = await open([]);

    const dialog = await openForm(page.root, 'Add location');
    await press(byRole(dialog, 'button', 'Use my current location'));

    await waitFor(() => hasText(dialog, 'This browser cannot share your location here. You can paste a Maps link instead.'));
  });

  it('edits a location in place', async () => {
    const page = await open([achrafieh], { 'PUT /physio/settings/locations/:id': { data: { locations: [achrafieh] } } });

    const dialog = await openForm(page.root, 'Edit');
    expect(hasText(dialog, 'Clinic location')).toBe(true);
    await typeInto(byLabel(dialog, /^Address/), 'Sassine Square');
    await press(byRole(dialog, 'button', 'Save location'));

    await waitFor(() => page.api.calls('PUT /physio/settings/locations/:id').length === 1);
    expect(page.api.last('PUT /physio/settings/locations/:id')?.url).toBe('/physio/settings/locations/loc2');
    expect(bodyOf(page.api.last('PUT /physio/settings/locations/:id'))).toMatchObject({ name: 'Achrafieh Clinic', address: 'Sassine Square' });
  });

  it('keeps the form open on a 422', async () => {
    const page = await open([], { 'POST /physio/settings/locations': invalid({ name: ['The name must be at least 2 characters.'] }) });

    const dialog = await openForm(page.root, 'Add location');
    await typeInto(byLabel(dialog, /^Location name/), 'Ha');
    await press(byRole(dialog, 'button', 'Add location'));

    await waitFor(() => hasText(page.root, 'The name must be at least 2 characters.'));
    expect(byRole(page.root, 'dialog')).not.toBeNull();
  });

  it('makes another location the default straight from its card', async () => {
    const page = await open([hamra, achrafieh], { 'POST /physio/settings/locations/:id/default': { data: { locations: [hamra, achrafieh] } } });

    await press(byRole(page.root, 'button', 'Set default'));

    await waitFor(() => page.api.calls('POST /physio/settings/locations/:id/default').length === 1);
    expect(page.api.last('POST /physio/settings/locations/:id/default')?.url).toBe('/physio/settings/locations/loc2/default');
  });

  it('deletes a location after confirming', async () => {
    const page = await open([hamra, achrafieh], { 'DELETE /physio/settings/locations/:id': { data: { locations: [hamra] } } });

    await press(allByRole(page.root, 'button', 'Delete')[1]);
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Delete location?')).toBe(true);
    expect(hasText(dialog, 'This only works when the location is safe to remove.')).toBe(true);
    expect(hasText(dialog, 'Achrafieh Clinic')).toBe(true);
    expect(page.api.calls('DELETE /physio/settings/locations/:id')).toHaveLength(0);
    await press(byRole(dialog, 'button', 'Delete location'));

    await waitFor(() => page.api.calls('DELETE /physio/settings/locations/:id').length === 1);
    expect(page.api.last('DELETE /physio/settings/locations/:id')?.url).toBe('/physio/settings/locations/loc2');
  });

  it('toasts the server reason when a location cannot be deleted', async () => {
    const reason = 'Make another location the default before deleting this one.';
    const page = await open([hamra, achrafieh], { 'DELETE /physio/settings/locations/:id': reply(422, { message: reason }) });

    await press(allByRole(page.root, 'button', 'Delete')[0]);
    await press(byRole(await waitFor(() => byRole(page.root, 'alertdialog')), 'button', 'Delete location'));

    await waitFor(() => vi.mocked(toast).mock.calls.length === 1);
    expect(vi.mocked(toast).mock.calls[0][0]).toMatchObject({ title: 'Location cannot be deleted', body: reason, status: 'danger' });
  });
});
