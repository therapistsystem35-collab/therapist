// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, type Handler, type RecordedRequest } from '@/test/api';
import { byLabel, byRole, choose, hasText, press, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Button } from '@/components/common/Button';
import { BroadcastModal, useBroadcastForm } from './BroadcastModal';

const BROADCAST = '/admin/notifications/broadcast';

function Harness() {
  const form = useBroadcastForm();
  return (
    <>
      <Button type="button" onClick={() => form.openWith()}>
        Broadcast
      </Button>
      <BroadcastModal form={form} />
    </>
  );
}

const count = (request: RecordedRequest) => {
  const body = request.data as { audience: string; user_ids: string[] };
  return { data: { count: body.audience === 'specific_user' ? body.user_ids.length : body.audience === 'therapists_by_plan' ? 1 : 240 } };
};

async function open(routes: Record<string, Handler> = {}) {
  const page = await renderPage(<Harness />, {
    panel: 'admin',
    routes: {
      [`GET ${BROADCAST}`]: { data: { plans: [{ id: 'pl1', name: 'Pro' }] } },
      [`POST ${BROADCAST}/preview`]: count,
      [`GET ${BROADCAST}/users`]: { data: [{ id: 'u1', name: 'Rana Haddad', role: 'patient', phone: '+96170123456', phone_display: '+961 70 123 456', email: null }] },
      [`POST ${BROADCAST}`]: { data: { recipient_count: 240 } },
      ...routes,
    },
  });
  await press(byRole(page.root, 'button', 'Broadcast'));
  const dialog = await waitFor(() => byRole(page.root, 'dialog', /Broadcast notification/), 'the broadcast form');
  return { page, dialog };
}

async function write(dialog: HTMLElement) {
  await typeInto(byLabel(dialog, /^Title/), 'Maintenance tonight');
  await typeInto(byLabel(dialog, /^Message/), 'TheraLink will be down from 2 to 3 AM.');
}

describe('BroadcastModal', () => {
  it('checks the form before anything is sent', async () => {
    const { page, dialog } = await open();

    await press(byRole(dialog, 'button', 'Review & send'));

    expect(hasText(dialog, 'Enter a title.')).toBe(true);
    expect(hasText(dialog, 'Enter a message.')).toBe(true);
    expect(page.api.calls(`POST ${BROADCAST}`)).toHaveLength(0);
  });

  it('previews the reach, confirms, then sends to everyone', async () => {
    const { page, dialog } = await open();
    await waitFor(() => hasText(dialog, 'Recipients: 240 recipients'), 'the preview');
    await write(dialog);

    await press(byRole(dialog, 'button', 'Review & send'));
    const confirm = await waitFor(() => byRole(page.root, 'alertdialog'), 'the confirmation');
    expect(hasText(confirm, 'Send Maintenance tonight to 240 recipients?')).toBe(true);
    await press(byRole(confirm, 'button', 'Send broadcast'));

    await waitFor(() => page.api.calls(`POST ${BROADCAST}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${BROADCAST}`))).toEqual({ audience: 'all_users', title: 'Maintenance tonight', message: 'TheraLink will be down from 2 to 3 AM.', plan_id: null, user_ids: [] });
    await waitForGone(() => byRole(page.root, 'dialog', /Broadcast notification/), 'the form to close');
  });

  it('targets the therapists of one plan', async () => {
    const { page, dialog } = await open();
    await press(byRole(dialog, 'radio', 'Therapists on plan'));
    await write(dialog);

    await press(byRole(dialog, 'button', 'Review & send'));
    expect(hasText(dialog, 'Select a subscription plan.')).toBe(true);

    await choose(byLabel(dialog, /^Subscription plan/), 'pl1');
    await waitFor(() => hasText(dialog, 'Recipients: 1 recipient'), 'the plan preview');
    await press(byRole(dialog, 'button', 'Review & send'));
    const confirm = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(confirm, '1 therapist on the Pro plan')).toBe(true);
    await press(byRole(confirm, 'button', 'Send broadcast'));

    await waitFor(() => page.api.calls(`POST ${BROADCAST}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${BROADCAST}`))).toMatchObject({ audience: 'therapists_by_plan', plan_id: 'pl1' });
  });

  it('sends to picked users at once, without the confirmation', async () => {
    const { page, dialog } = await open();
    await press(byRole(dialog, 'radio', 'Specific User'));
    await write(dialog);

    await press(byRole(dialog, 'combobox', 'Add a recipient…'));
    const search = await waitFor(() => byRole(page.root, 'combobox', 'Name, phone, or email'), 'the user search');
    await typeInto(search, 'rana');
    await act(async () => {
      await new Promise((resolve) => setTimeout(resolve, 350));
    });
    await press(await waitFor(() => byRole(page.root, 'option', /Rana Haddad · patient/), 'the suggestion'));
    expect(hasText(dialog, 'Rana Haddad · patient')).toBe(true);
    expect(byRole(dialog, 'button', 'Remove Rana Haddad')).not.toBeNull();

    await press(byRole(dialog, 'button', 'Send notification'));

    await waitFor(() => page.api.calls(`POST ${BROADCAST}`).length === 1);
    expect(byRole(page.root, 'alertdialog')).toBeNull();
    expect(bodyOf(page.api.last(`POST ${BROADCAST}`))).toMatchObject({ audience: 'specific_user', user_ids: ['u1'] });
  });

  it('keeps the form open with the server’s 422', async () => {
    const { page, dialog } = await open({ [`POST ${BROADCAST}`]: invalid({ title: ['The title is too long.'] }) });
    await write(dialog);

    await press(byRole(dialog, 'button', 'Review & send'));
    await press(byRole(await waitFor(() => byRole(page.root, 'alertdialog')), 'button', 'Send broadcast'));

    await waitFor(() => hasText(dialog, 'The title is too long.'));
    expect(byRole(page.root, 'dialog', /Broadcast notification/)).not.toBeNull();
  });
});
