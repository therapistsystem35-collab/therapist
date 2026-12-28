// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { reply, type Handler } from '@/test/api';
import { allByRole, byRole, hasText, key, press, textOf, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { AppointmentDetailContext } from '@/lib/api/physio/appointments';
import { AppointmentDetailModal, type AppointmentDetailModalProps } from './AppointmentDetailModal';
import type { AppointmentDetailView } from './appointmentDetail';

const CONTEXT = 'GET /physio/calendar/appointments/:id/context';
const STATUS = 'POST /physio/calendar/appointments/:id/status';

const view = (extra: Partial<AppointmentDetailView> = {}): AppointmentDetailView => ({
  id: 'a1',
  patientName: 'Ali Haddad',
  date: '2026-09-23',
  dateLabel: 'Wed, Sep 23',
  timeLabel: '9:00 AM',
  durationMinutes: 45,
  timezoneName: null,
  timezoneNote: null,
  typeClass: 'follow-up',
  typeLabel: 'Follow-up',
  isPrivate: false,
  locationLabel: 'Hamra Clinic',
  statusValue: 'scheduled',
  displayStatusValue: 'scheduled',
  statusLabel: 'Scheduled',
  canRevertToScheduled: false,
  hasStarted: true,
  phone: null,
  phoneDisplay: null,
  notes: null,
  remindersEnabled: true,
  isOnlineBooked: false,
  onlineBookedAt: null,
  onlinePatientType: null,
  patientProfileUrl: '/physio-dashboard/patients/profile?patient_id=p1',
  ...extra,
});

const context = (extra: Partial<AppointmentDetailContext> = {}): { data: AppointmentDetailContext } => ({
  data: { last_session: null, day_sessions: [], day_paid: false, day_paid_total_label: null, ...extra },
});

async function open(props: Partial<AppointmentDetailModalProps> = {}, routes: Record<string, Handler> = {}, locale: 'en' | 'ar' = 'en') {
  const page = await renderPage(
    <AppointmentDetailModal detail={view()} variant="calendar" onClose={() => undefined} onDelete={() => undefined} {...props} />,
    { locale, routes: { [CONTEXT]: context(), ...routes } },
  );
  const dialog = await waitFor(() => byRole(page.root, 'dialog'), 'the detail dialog');
  return { page, dialog };
}

const labels = (dialog: HTMLElement): string[] => Array.from(dialog.querySelectorAll('th[scope="row"]')).map((th) => textOf(th).trim());

describe('AppointmentDetailModal', () => {
  it('tells the therapist a returning online patient is not notified automatically', async () => {
    const { dialog } = await open({ detail: view({ isOnlineBooked: true, onlineBookedAt: 'Nov 3, 2026 10:15 AM', onlinePatientType: 'returning' }) });
    expect(textOf(dialog)).toContain('The patient is not notified automatically');
  });

  it('shows that note in Arabic, and not for a new online patient', async () => {
    const arabic = await open({ detail: view({ isOnlineBooked: true, onlineBookedAt: 'Nov 3, 2026 10:15 AM', onlinePatientType: 'returning' }) }, {}, 'ar');
    expect(textOf(arabic.dialog)).toContain('لا يُبلَّغ المريض تلقائياً');
  });

  it('leaves the note out for a new online patient', async () => {
    const { dialog } = await open({ detail: view({ isOnlineBooked: true, onlineBookedAt: 'Nov 3, 2026 10:15 AM', onlinePatientType: 'new' }) });
    expect(textOf(dialog)).not.toContain('not notified automatically');
  });

  it('lists the rows in Filament order and leaves the empty ones out', async () => {
    const { dialog } = await open({
      detail: view({ timezoneName: 'Beirut', phone: '+96170123456', phoneDisplay: '+961 70 123 456', notes: 'Bring the MRI' }),
    }, { [CONTEXT]: context({ last_session: { date: '2026-09-21', date_label: 'Sep 21, 2026' }, day_sessions: [{ id: 's1', case_title: 'Knee pain' }] }) });

    await waitFor(() => hasText(dialog, 'Sep 21, 2026') || null, 'the context rows');
    expect(labels(dialog)).toEqual(['Time zone', 'Type', 'Location', 'Status', 'Phone', 'Notes', 'Sessions this day', 'Last session']);
    expect(hasText(dialog, 'Wed, Sep 23 — 9:00 AM · 45 min')).toBe(true);
    expect(byRole(dialog, 'link', '+961 70 123 456')?.getAttribute('href')).toBe('tel:+96170123456');
  });

  it('shows only type, location and status when nothing else is known', async () => {
    const { dialog } = await open();

    expect(labels(dialog)).toEqual(['Type', 'Location', 'Status']);
  });

  it('shows one localized online booking detail row for online appointments only', async () => {
    const { page, dialog } = await open({ detail: view({ isOnlineBooked: true, onlineBookedAt: 'Nov 3, 2026 10:15 AM', onlinePatientType: 'returning' }) });
    expect(labels(dialog)).toEqual(['Booked online', 'Type', 'Location', 'Status']);
    expect(hasText(dialog, 'Nov 3, 2026 10:15 AM · Returning patient')).toBe(true);
    page.unmount();

    const arabic = await open({ detail: view({ isOnlineBooked: true, onlineBookedAt: 'Nov 3, 2026 10:15 AM', onlinePatientType: 'new' }) }, {}, 'ar');
    expect(labels(arabic.dialog)[0]).toBe('حُجز عبر الإنترنت');
    expect(hasText(arabic.dialog, 'مريض جديد')).toBe(true);
  });

  it('counts the day sessions, marks them paid with the amount, and notes the per-day fees', async () => {
    const { dialog } = await open({}, {
      [CONTEXT]: context({ day_sessions: [{ id: 's1', case_title: 'Knee pain' }, { id: 's2', case_title: null }], day_paid: true, day_paid_total_label: '$20.00' }),
    });

    await waitFor(() => hasText(dialog, '#1 · Knee pain') || null, 'the sessions');
    expect(labels(dialog)).toContain('Sessions this day (2)');
    expect(hasText(dialog, '#2 · Session')).toBe(true);
    const pills = Array.from(dialog.querySelectorAll('[data-slot="payment-pill"]'));
    expect(pills.map((pill) => pill.textContent)).toEqual(['Paid', 'Paid']);
    expect(pills[0].getAttribute('title')).toBe('Session fees recorded for this day: $20.00');
    expect(hasText(dialog, 'Session fees are recorded per day, not per session.')).toBe(true);
  });

  it('names a single session without a number, and marks it not paid', async () => {
    const { dialog } = await open({}, { [CONTEXT]: context({ day_sessions: [{ id: 's3', case_title: 'Session #3' }] }) });

    await waitFor(() => hasText(dialog, 'Not paid') || null, 'the session');
    expect(labels(dialog)).toContain('Sessions this day');
    expect(hasText(dialog, 'Session #3')).toBe(true);
    expect(hasText(dialog, 'per day, not per session')).toBe(false);
  });

  it('prints the last session in Arabic from its date', async () => {
    const { dialog } = await open({}, { [CONTEXT]: context({ last_session: { date: '2026-09-21', date_label: 'Sep 21, 2026' } }) }, 'ar');

    await waitFor(() => (hasText(dialog, 'آخر جلسة') ? true : null), 'the last session row');
    expect(hasText(dialog, 'Sep 21, 2026')).toBe(false);
  });

  it('leaves the two context rows out when the context fails', async () => {
    const { page, dialog } = await open({}, { [CONTEXT]: reply(500, {}) });

    await waitFor(() => page.api.calls(CONTEXT).length === 1);
    expect(labels(dialog)).toEqual(['Type', 'Location', 'Status']);
  });

  it('says reminders are off', async () => {
    const { dialog } = await open({ detail: view({ remindersEnabled: false }) });

    expect(hasText(dialog, 'Reminders are off for this patient')).toBe(true);
  });

  it('offers View patient (when there is a patient) and Delete on the calendar', async () => {
    const { page, dialog } = await open();

    await key(byRole(dialog, 'button', 'Appointment actions'), 'Enter');
    const menu = await waitFor(() => byRole(page.root, 'menu', 'Appointment actions'), 'the menu');
    expect(allByRole(menu, 'menuitem').map((item) => textOf(item).trim())).toEqual(['View patient', 'Delete']);
  });

  it('hides View patient for a walk-in', async () => {
    const { page, dialog } = await open({ detail: view({ patientProfileUrl: null }) });

    await key(byRole(dialog, 'button', 'Appointment actions'), 'Enter');
    const menu = await waitFor(() => byRole(page.root, 'menu', 'Appointment actions'), 'the menu');
    expect(allByRole(menu, 'menuitem').map((item) => textOf(item).trim())).toEqual(['Delete']);
  });

  it('offers Edit when the page can edit, and reports it', async () => {
    const onEdit = vi.fn();
    const { page, dialog } = await open({ onEdit });

    await key(byRole(dialog, 'button', 'Appointment actions'), 'Enter');
    const menu = await waitFor(() => byRole(page.root, 'menu', 'Appointment actions'), 'the menu');
    expect(allByRole(menu, 'menuitem').map((item) => textOf(item).trim())).toEqual(['View patient', 'Edit', 'Delete']);
    await press(byRole(menu, 'menuitem', 'Edit'));
    expect(onEdit).toHaveBeenCalledWith(expect.objectContaining({ id: 'a1' }));
  });

  it('offers only Delete on the chain, and reports it', async () => {
    const onDelete = vi.fn();
    const { page, dialog } = await open({ variant: 'chain', onDelete });

    await key(byRole(dialog, 'button', 'Appointment actions'), 'Enter');
    const menu = await waitFor(() => byRole(page.root, 'menu', 'Appointment actions'), 'the menu');
    expect(allByRole(menu, 'menuitem').map((item) => textOf(item).trim())).toEqual(['Delete']);
    await press(byRole(menu, 'menuitem', 'Delete'));
    expect(onDelete).toHaveBeenCalledWith(expect.objectContaining({ id: 'a1' }));
  });

  it('shows the status buttons of the matrix', async () => {
    const { dialog } = await open({ detail: view({ statusValue: 'completed', displayStatusValue: 'completed', canRevertToScheduled: true }) });

    const buttons = allByRole(dialog, 'button').map((button) => textOf(button).trim()).filter((name) => ['✓ Complete', 'Missed', 'Cancel', 'Scheduled'].includes(name));
    expect(buttons).toEqual(['Missed', 'Cancel', 'Scheduled']);
  });

  it('shows the busy labels on every status button while one is saving, then closes', async () => {
    let release: (value: unknown) => void = () => undefined;
    const onClose = vi.fn();
    const onStatusChanged = vi.fn();
    const { page, dialog } = await open({ onClose, onStatusChanged }, { [STATUS]: () => new Promise((resolve) => { release = resolve; }) });

    await press(byRole(dialog, 'button', '✓ Complete'));
    await waitFor(() => page.api.calls(STATUS).length === 1);
    await waitFor(() => (hasText(dialog, 'Completing…') ? true : null), 'the busy label');
    expect(page.api.last(STATUS)?.data).toEqual({ status: 'completed' });
    expect(onClose).not.toHaveBeenCalled();

    release({ data: { saved: true } });
    await waitFor(() => (onClose.mock.calls.length === 1 ? true : null), 'the modal to close');
    expect(onStatusChanged).toHaveBeenCalledTimes(1);
  });

  it('stays open when the status change fails', async () => {
    const onClose = vi.fn();
    const { page, dialog } = await open({ onClose }, { [STATUS]: reply(500, {}) });

    await press(byRole(dialog, 'button', 'Missed'));
    await waitFor(() => page.api.calls(STATUS).length === 1);
    await waitFor(() => (byRole(dialog, 'button', 'Missed') as HTMLButtonElement | null)?.disabled === false || null, 'the button to settle');
    expect(onClose).not.toHaveBeenCalled();
  });
});
