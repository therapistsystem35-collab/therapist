// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, reply, type Handler } from '@/test/api';
import { byLabel, byRole, choose, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Button } from '@/components/common/Button';
import type { PlanOption } from '../../lib/api/admin/therapists';
import { TherapistCreateModal, useTherapistCreateForm } from './TherapistCreateModal';

const plans: PlanOption[] = [
  { id: 'pl1', name: 'Pro', price: 30, durations: [1, 12], duration_days: 14, allows_custom: true, discount: { type: 'percentage', value: 10, label: '10% off', desc: '', durations: [12] } },
];

const options = { data: { plans, phone_countries: [{ iso: 'LB', name: 'Lebanon', dial: '961', flag: '' }] } };

function Harness({ onCreated }: { onCreated: () => void }) {
  const form = useTherapistCreateForm(onCreated);
  return (
    <>
      <Button type="button" onClick={() => form.openWith()}>
        Add therapist
      </Button>
      <TherapistCreateModal form={form} countries={[]} />
    </>
  );
}

async function open(routes: Record<string, Handler> = {}, onCreated = vi.fn()) {
  const page = await renderPage(<Harness onCreated={onCreated} />, { panel: 'admin', routes: { 'GET /admin/therapists/options': options, ...routes } });
  await press(byRole(page.root, 'button', 'Add therapist'));
  const dialog = await waitFor(() => byRole(page.root, 'dialog'), 'the form');
  await waitFor(() => byLabel(dialog, /^Subscription plan/)?.querySelector('option[value="pl1"]'), 'the plans');
  return { page, dialog, onCreated };
}

async function fillBasics(dialog: HTMLElement) {
  await typeInto(byLabel(dialog, /^First name/), 'Maya');
  await typeInto(byLabel(dialog, /^Last name/), 'Saab');
  await typeInto(dialog.querySelector('#at-phone-local'), '70123456');
  await choose(byLabel(dialog, /^Subscription plan/), 'pl1');
}

describe('TherapistCreateModal', () => {
  it('creates a therapist with a plan and its discount', async () => {
    const { page, dialog, onCreated } = await open({ 'POST /admin/therapists': { data: { id: 'th9' } } });

    await fillBasics(dialog);
    await choose(byLabel(dialog, /^Duration/), '12');
    await press(byRole(dialog, 'checkbox', 'Apply discount (10% off)'));
    await press(byRole(dialog, 'button', 'Create therapist'));

    await waitFor(() => page.api.calls('POST /admin/therapists').length === 1);
    expect(bodyOf(page.api.last('POST /admin/therapists'))).toMatchObject({
      first_name: 'Maya',
      last_name: 'Saab',
      phone: '+96170123456',
      type: 'Physical Therapist',
      plan_id: 'pl1',
      duration_months: '12',
      include_discount: '1',
      custom_discount_percent: null,
    });
    await waitFor(() => onCreated.mock.calls.length === 1);
  });

  it('offers the plan’s durations, a trial in days, and a custom length with its own discount', async () => {
    const { page, dialog } = await open({ 'POST /admin/therapists': { data: { id: 'th9' } } });
    await fillBasics(dialog);
    const duration = byLabel(dialog, /^Duration/) as HTMLSelectElement;

    expect(Array.from(duration.options, (option) => option.textContent)).toEqual(['Select a duration', '1 month', '12 months', '14 days', 'Custom']);
    await choose(duration, 'c:custom');
    await typeInto(byLabel(dialog, 'Custom months'), '6');
    await typeInto(byLabel(dialog, /^Custom discount/), '25');
    expect(byRole(dialog, 'checkbox', /Apply discount/)).toBeNull();
    await press(byRole(dialog, 'button', 'Create therapist'));

    await waitFor(() => page.api.calls('POST /admin/therapists').length === 1);
    expect(bodyOf(page.api.last('POST /admin/therapists'))).toMatchObject({ duration_months: 'c:6', custom_discount_percent: '25' });
  });

  it('keeps the form open with the 422 under its field', async () => {
    const { dialog } = await open({ 'POST /admin/therapists': invalid({ phone: ['This phone number is already registered.'] }) });

    await fillBasics(dialog);
    await choose(byLabel(dialog, /^Duration/), '1');
    await press(byRole(dialog, 'button', 'Create therapist'));

    await waitFor(() => hasText(dialog, 'This phone number is already registered.'));
  });

  it('does not submit when the plans could not load', async () => {
    const page = await renderPage(<Harness onCreated={vi.fn()} />, { panel: 'admin', routes: { 'GET /admin/therapists/options': reply(500, {}) } });
    await press(byRole(page.root, 'button', 'Add therapist'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    await waitFor(() => byRole(dialog, 'alert'), 'the options error');

    await press(byRole(dialog, 'button', 'Create therapist'));
    expect(page.api.calls('POST /admin/therapists')).toHaveLength(0);
  });
});
