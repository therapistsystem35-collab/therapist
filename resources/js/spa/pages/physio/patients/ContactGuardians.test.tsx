// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
import { bodyOf, reply, type Handler, type RecordedRequest } from '@/test/api';
import { byLabel, byRole, choose, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { ContactGuardians } from './ContactGuardians';

const URL = '/physio/patients/p1/guardians';
const countries = [{ iso: 'LB', name: 'Lebanon', dial: '961', flag: '🇱🇧', example: '71 123 456', pinned: true }];
const maya = { id: 'g1', name: 'Maya Nasser', first_name: 'Maya', last_name: 'Nasser', phone: '+96171123456', phone_display: '+961 71 123 456', relationship: 'mother' };

const open = (guardians = [maya], routes: Record<string, Handler> = {}) =>
  renderPage(<ContactGuardians patientId="p1" patient={{ initials: 'LN', name: 'Lina Nasser', fileNo: 'P-7' }} />, {
    path: '/physio-dashboard/patients/profile',
    routes: { [`GET ${URL}`]: { data: guardians, phone_countries: countries }, ...routes },
  });

/** The phone field reports its number when it loses focus, as a click on anything else does. */
async function typePhone(dialog: HTMLElement, phone: string) {
  const input = dialog.querySelector<HTMLInputElement>('input[type="tel"]');
  await act(async () => input?.focus());
  await typeInto(input, phone);
  await act(async () => input?.blur());
}

async function fill(root: HTMLElement, first: string, last: string, phone: string, relationship: string) {
  const dialog = await waitFor(() => byRole(root, 'dialog'), 'the guardian dialog');
  await typeInto(byLabel(dialog, /First name/), first);
  await typeInto(byLabel(dialog, /Last name/), last);
  await typePhone(dialog, phone);
  await choose(byLabel(dialog, /Relationship/), relationship);
  return dialog;
}

describe('ContactGuardians (Flow 1, Phase 4.6)', () => {
  it('corrects a wrong guardian: Edit opens with the saved values and PUTs the new ones', async () => {
    const page = await open([maya], { [`PUT ${URL}/:id`]: { data: { saved: true } } });
    await waitFor(() => hasText(page.root, 'Maya Nasser'));

    await key(byRole(page.root, 'button', 'More actions for Maya Nasser'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Edit'), 'the Edit action'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    expect((byLabel(dialog, /First name/) as HTMLInputElement).value).toBe('Maya');
    await typeInto(byLabel(dialog, /First name/), 'Rima');
    await press(byRole(dialog, 'button', 'Save'));

    await waitFor(() => page.api.calls(`PUT ${URL}/:id`).length === 1);
    expect(page.api.last(`PUT ${URL}/:id`)?.url).toBe(`${URL}/g1`);
    expect(bodyOf<Record<string, unknown>>(page.api.last(`PUT ${URL}/:id`))).toMatchObject({ first_name: 'Rima', last_name: 'Nasser', relationship: 'mother' });
  });

  it('adds a second guardian and keeps the first', async () => {
    const page = await open([maya], { [`POST ${URL}`]: { data: { saved: true } } });
    await waitFor(() => hasText(page.root, 'Maya Nasser'));

    await press(byRole(page.root, 'button', /Add another/));
    const dialog = await fill(page.root, 'Sami', 'Nasser', '70222333', 'father');
    await press(byRole(dialog, 'button', 'Save'));

    await waitFor(() => page.api.calls(`POST ${URL}`).length === 1);
    expect(bodyOf<Record<string, unknown>>(page.api.last(`POST ${URL}`))).toMatchObject({ first_name: 'Sami', phone: '+96170222333', relationship: 'father', confirmed: false });
    expect(page.api.calls(`PUT ${URL}/:id`)).toHaveLength(0);
  });

  it('asks to confirm when the phone belongs to someone else, sends confirmed only after the tick, and drops it when the phone changes', async () => {
    const message = 'This number belongs to Karim Saleh. Confirm that this person is the guardian, or check the number.';
    const page = await open([], {
      [`POST ${URL}`]: (request: RecordedRequest) => (bodyOf<{ confirmed: boolean }>(request).confirmed ? { data: { saved: true } } : reply(422, { message, errors: { confirmed: [message] } })),
    });
    await press(await waitFor(() => byRole(page.root, 'button', /Add guardian/)));
    const dialog = await fill(page.root, 'Maya', 'Nasser', '70999888', 'mother');
    expect(byRole(dialog, 'checkbox')).toBeNull();
    await press(byRole(dialog, 'button', 'Save'));

    await waitFor(() => hasText(dialog, message), 'the confirm message');
    await press(await waitFor(() => byRole(dialog, 'checkbox'), 'the confirm box'));
    await typePhone(dialog, '70999889');
    await press(byRole(dialog, 'button', 'Save'));
    await waitFor(() => page.api.calls(`POST ${URL}`).length === 2);
    expect(bodyOf<{ confirmed: boolean }>(page.api.last(`POST ${URL}`)).confirmed).toBe(false);

    await press(await waitFor(() => byRole(dialog, 'checkbox'), 'the confirm box again'));
    await press(byRole(dialog, 'button', 'Save'));
    await waitFor(() => page.api.calls(`POST ${URL}`).length === 3);
    expect(bodyOf<{ confirmed: boolean }>(page.api.last(`POST ${URL}`)).confirmed).toBe(true);
    await waitFor(() => !byRole(page.root, 'dialog'), 'the dialog to close');
  });
});
