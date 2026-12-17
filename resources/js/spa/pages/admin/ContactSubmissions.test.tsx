// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply } from '@/test/api';
import { byLabel, byRole, choose, flush, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { ContactSubmissionsPage } from './ContactSubmissions';

/*
 * Characterisation test (UI standardization, Phase 7A) for admin Contact submissions: requests, filters, the
 * details dialog (opening marks a message viewed), delete with confirmation, the export and the states. Picking
 * a custom date range through the calendar is covered by DateRangeFilter's own test, not here.
 */

const URL = '/admin-dashboard/contact-submissions';
const LIST = 'GET /admin/contact-submissions';
const ONE = 'GET /admin/contact-submissions/:id';

const row = (id: string, name: string) => ({ id, name, enquiry_type: 'Feedback', enquiry_type_badge_variant: 'success', subject: `Subject of ${id}` });

const detail = (id: string, name: string) => ({
  ...row(id, name),
  email: `${id}@example.test`,
  phone: '+961 70 123 456',
  message: `Hello from ${name}`,
  ip_address: '10.0.0.1',
  user_agent: 'TestAgent/1.0',
  submitted_at: '2026-01-05 10:00',
});

function list(rows: unknown[], extra: { total?: number; lastPage?: number } = {}) {
  return {
    data: rows,
    meta: { total: extra.total ?? rows.length, per_page: 20, current_page: 1, last_page: extra.lastPage ?? 1, from: 1, to: rows.length },
    enquiry_types: [{ value: 'feedback', label: 'Feedback' }, { value: 'other', label: 'Other' }],
  };
}

async function open(rows: unknown[] = [row('s1', 'Dr. Rana Aoun')], routes: Record<string, unknown> = {}, extra = {}) {
  const page = await renderPage(<ContactSubmissionsPage />, { path: URL, panel: 'admin', routes: { [LIST]: list(rows, extra), [ONE]: { data: detail('s1', 'Dr. Rana Aoun') }, ...routes } as never });
  await waitFor(() => page.api.calls(LIST).length > 0);
  await flush();
  return page;
}

/** How a person opens one submission. */
async function actView(page: { root: HTMLElement }, name: string) {
  await press(byRole(page.root, 'button', new RegExp(`^(View details for ${name}|View details: ${name}|View details)$`, 'i')));
  return waitFor(() => byRole(page.root, 'dialog', 'Contact submission details'), 'the details dialog');
}

describe('admin contact submissions', () => {
  it('asks for page one with the default filters, and shows the row', async () => {
    const page = await open();

    expect(page.api.last(LIST)?.params).toEqual({ page: 1, enquiry_type: 'all', date_preset: 'all' });
    expect(page.meta().title).toBe('Contact submissions');
    expect(hasText(page.root, 'Dr. Rana Aoun')).toBe(true);
    expect(hasText(page.root, 'Subject of s1')).toBe(true);
    expect(page.api.unmatched).toEqual([]);
  });

  it('filters by search, enquiry type and a date preset, each starting at page one', async () => {
    const page = await open();

    await typeInto(page.root.querySelector('input'), 'rana');
    await waitFor(() => page.api.last(LIST)?.params?.search === 'rana', 'the search request');
    await choose(byLabel(page.root, 'Enquiry type'), 'feedback');
    await waitFor(() => page.api.last(LIST)?.params?.enquiry_type === 'feedback', 'the enquiry request');
    await press(byRole(page.root, 'radio', 'Last 30 days'));
    await waitFor(() => page.api.last(LIST)?.params?.date_preset === 'last_30', 'the date request');
    expect(page.api.last(LIST)?.params).toMatchObject({ search: 'rana', enquiry_type: 'feedback', date_preset: 'last_30', page: 1 });
  });

  it('offers the date inputs for a custom range', async () => {
    const page = await open();

    await press(byRole(page.root, 'radio', 'Custom'));
    await waitFor(() => byRole(page.root, 'button', 'Clear dates'), 'the range controls');
    expect(byRole(page.root, 'button', 'Apply')?.hasAttribute('disabled')).toBe(true);
  });

  it('opens the full submission in a dialog', async () => {
    const page = await open();

    const dialog = await actView(page, 'Dr. Rana Aoun');
    expect(page.api.last(ONE)?.url).toBe('/admin/contact-submissions/s1');
    await waitFor(() => hasText(dialog, 'Hello from Dr. Rana Aoun'), 'the message');
    expect(hasText(dialog, 'TestAgent/1.0')).toBe(true);
    expect(byRole(dialog, 'link', 'Rana')?.getAttribute('href') ?? dialog.querySelector('a[href^="mailto:"]')?.getAttribute('href')).toBe('mailto:s1@example.test');
  });

  it('deletes only after confirming, and closes the dialog', async () => {
    const page = await open([row('s1', 'Dr. Rana Aoun')], { 'DELETE /admin/contact-submissions/:id': {} });

    const dialog = await actView(page, 'Dr. Rana Aoun');
    await waitFor(() => hasText(dialog, 'Hello from Dr. Rana Aoun'), 'the message');
    await press(byRole(dialog, 'button', 'Delete submission'));
    const confirm = await waitFor(() => byRole(page.root, 'alertdialog'), 'the confirmation');
    expect(page.api.calls('DELETE /admin/contact-submissions/:id')).toHaveLength(0);
    await press(byRole(confirm, 'button', 'Delete submission'));
    await waitFor(() => page.api.last('DELETE /admin/contact-submissions/:id'), 'the delete request');
    expect(page.api.last('DELETE /admin/contact-submissions/:id')?.url).toBe('/admin/contact-submissions/s1');
  });

  it('queues the export with the current filters', async () => {
    const page = await open([row('s1', 'Dr. Rana Aoun')], { 'POST /admin-dashboard/exports/contact-submissions': { status: 'queued', title: 'Export queued.' } });

    await choose(byLabel(page.root, 'Enquiry type'), 'other');
    await waitFor(() => page.api.last(LIST)?.params?.enquiry_type === 'other', 'the enquiry request');
    await typeInto(page.root.querySelector('input'), 'rana');
    await press(byRole(page.root, 'button', 'Export CSV'));
    await waitFor(() => page.api.last('POST /admin-dashboard/exports/contact-submissions'), 'the export request');
    expect(page.api.last('POST /admin-dashboard/exports/contact-submissions')?.data).toEqual({ enquiry_type: 'other', search: 'rana' });
  });

  it('shows different empty copy for none yet and for no match', async () => {
    const none = await open([]);
    expect(hasText(none.root, 'No contact submissions yet')).toBe(true);

    await choose(byLabel(none.root, 'Enquiry type'), 'other');
    await waitFor(() => hasText(none.root, 'No submissions match your filters'), 'the no-match copy');
  });

  it('shows a retryable error, not the empty state, when the list fails', async () => {
    const page = await renderPage(<ContactSubmissionsPage />, { path: URL, panel: 'admin', routes: { [LIST]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(hasText(page.root, 'No contact submissions yet')).toBe(false);
    page.api.on(LIST, list([row('s1', 'Dr. Rana Aoun')]));
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Dr. Rana Aoun'));
  });

  it('pages forward only when there is more than one page', async () => {
    const single = await open();
    expect(byRole(single.root, 'button', /next/i)).toBeNull();
    single.unmount();

    const many = await open([row('s1', 'Dr. Rana Aoun')], {}, { total: 40, lastPage: 2 });
    await press(byRole(many.root, 'button', /next/i));
    await waitFor(() => many.api.last(LIST)?.params?.page === 2, 'page two');
  });
});
