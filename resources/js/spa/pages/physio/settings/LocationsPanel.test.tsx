// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { SettingsLocation } from '../../../lib/api/physio/settings';
import { LocationsPanel } from './LocationsPanel';
import { PHONE_COUNTRIES, settingsLocation } from './testing';

const hamra = settingsLocation('loc1', 'Hamra Clinic', { is_default: true, map_url: 'https://maps.google.com/?q=hamra' });
const achrafieh = settingsLocation('loc2', 'Achrafieh Clinic');

const open = (locations: SettingsLocation[], routes: Record<string, Handler> = {}) =>
  renderPage(<LocationsPanel locations={locations} reminders countries={PHONE_COUNTRIES} />, { routes: { 'POST /physio/settings/locations': { data: { locations } }, ...routes } });

async function openForm(root: HTMLElement, button: string) {
  await press(byRole(root, 'button', button));
  return waitFor(() => byRole(root, 'dialog'), 'the location form');
}

describe('LocationsPanel', () => {
  it('shows each location with its default badge and map link', async () => {
    const page = await open([hamra, achrafieh]);

    expect(hasText(page.root, 'Hamra ClinicDefault')).toBe(true);
    expect(byRole(page.root, 'link', 'View on map')?.getAttribute('href')).toBe('https://maps.google.com/?q=hamra');
    expect(allByRole(page.root, 'button', 'Edit')).toHaveLength(2);
    expect(allByRole(page.root, 'button', 'Add location')).toHaveLength(1);
  });

  it('offers one way to add the first location', async () => {
    const page = await open([]);

    expect(allByRole(page.root, 'button', 'Add location')).toHaveLength(1);
  });

  it('adds the first location as the default, with the pin read from the maps link', async () => {
    const page = await open([], { 'POST /physio/settings/locations/pin': { data: { pin: { latitude: '33.89', longitude: '35.48' } } } });
    expect(hasText(page.root, 'No clinic locations yet')).toBe(true);

    const dialog = await openForm(page.root, 'Add location');
    await typeInto(byLabel(dialog, /^Location name/), 'Hamra Clinic');
    const maps = byLabel(dialog, /^Google Maps link/)!;
    await typeInto(maps, 'https://maps.app.goo.gl/abc');
    await act(async () => {
      maps.dispatchEvent(new FocusEvent('focusout', { bubbles: true }));
    });
    await waitFor(() => page.api.calls('POST /physio/settings/locations/pin').length === 1);
    await press(byRole(dialog, 'button', 'Save location'));

    await waitFor(() => page.api.calls('POST /physio/settings/locations').length === 1);
    expect(bodyOf(page.api.last('POST /physio/settings/locations'))).toMatchObject({
      name: 'Hamra Clinic',
      maps_url: 'https://maps.app.goo.gl/abc',
      latitude: '33.89',
      longitude: '35.48',
      is_default: true,
    });
  });

  it('edits a location in place', async () => {
    const page = await open([achrafieh], { 'PUT /physio/settings/locations/:id': { data: { locations: [achrafieh] } } });

    const dialog = await openForm(page.root, 'Edit');
    expect(hasText(dialog, 'Edit location')).toBe(true);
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
    await press(byRole(dialog, 'button', 'Save location'));

    await waitFor(() => hasText(page.root, 'The name must be at least 2 characters.'));
    expect(byRole(page.root, 'dialog')).not.toBeNull();
  });

  it('makes another location the default, and deletes one after confirming', async () => {
    const page = await open([hamra, achrafieh], {
      'POST /physio/settings/locations/:id/default': { data: { locations: [hamra, achrafieh] } },
      'DELETE /physio/settings/locations/:id': { data: { locations: [hamra] } },
    });

    await key(byRole(page.root, 'button', 'More actions for Hamra Clinic'), 'Enter');
    expect(await waitFor(() => byRole(page.root, 'menuitem', 'Delete'), 'the Hamra menu')).not.toBeNull();
    expect(byRole(page.root, 'menuitem', 'Set default')).toBeNull();
    await key(byRole(page.root, 'menu'), 'Escape');
    await waitFor(() => !byRole(page.root, 'menu'), 'the menu to close');

    await key(byRole(page.root, 'button', 'More actions for Achrafieh Clinic'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Set default'), 'the Achrafieh menu'));
    await waitFor(() => page.api.calls('POST /physio/settings/locations/:id/default').length === 1);
    expect(page.api.last('POST /physio/settings/locations/:id/default')?.url).toBe('/physio/settings/locations/loc2/default');

    await key(byRole(page.root, 'button', 'More actions for Achrafieh Clinic'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Delete'), 'the Achrafieh menu'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Achrafieh Clinic')).toBe(true);
    await press(byRole(dialog, 'button', 'Delete location'));

    await waitFor(() => page.api.calls('DELETE /physio/settings/locations/:id').length === 1);
    expect(page.api.last('DELETE /physio/settings/locations/:id')?.url).toBe('/physio/settings/locations/loc2');
  });
});
