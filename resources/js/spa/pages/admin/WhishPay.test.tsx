// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { reply, type Handler, type RecordedRequest } from '@/test/api';
import { byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { WhishIntentDetail, WhishPayPage } from '../../lib/api/admin/billing';
import { WhishPayPage as Page } from './WhishPay';

const detail = (id: string, extra: Partial<WhishIntentDetail> = {}): WhishIntentDetail => ({
  external_id: id,
  status: 'failed',
  purpose: 'test',
  amount_label: '$1.00',
  collect_url: '',
  last_error: 'Callback rejected',
  payer_phone: '',
  linked_records: '—',
  events: [{ at: 'Nov 7 10:00', type: 'callback.failure', payload_json: '{"code":42}' }],
  provider_response_json: '{"status":false}',
  needs_review: false,
  can_apply: false,
  amount_verified: null,
  ...extra,
});

function page(extra: Partial<WhishPayPage> = {}): { data: WhishPayPage } {
  return {
    data: {
      config: { enabled: true, configured: true, base_url: 'https://api.whish.test', website_url: 'https://theralink.test', public_base_url: 'https://tunnel.test', currency: 'USD', success_callback_example: 'https://tunnel.test/whish/success' },
      flash: null,
      intents: [{ external_id: 'wx1', summary: 'failed · $1.00', last_error: 'Callback rejected' }, { external_id: 'wx2', summary: 'paid · $1.00', last_error: '' }],
      selected: detail('wx1'),
      review: [],
      ...extra,
    },
  };
}

const byIntent = (request: RecordedRequest) => (request.params?.external_id === 'wx2' ? page({ selected: detail('wx2', { status: 'paid', last_error: '', events: [] }) }) : page());

const open = (routes: Record<string, Handler> = {}, search = '') =>
  renderPage(<Page />, { path: `/admin-dashboard/whish-pay${search}`, panel: 'admin', routes: { 'GET /admin/whish-pay': byIntent, ...routes } });

async function loaded(routes: Record<string, Handler> = {}) {
  const view = await open(routes);
  await waitFor(() => hasText(view.root, 'Callback rejected'), 'the intents');
  return view;
}

afterEach(() => vi.unstubAllGlobals());

describe('WhishPayPage', () => {
  it('shows the configuration and the newest intent with its event log', async () => {
    const view = await loaded();

    expect(hasText(view.root, 'Credentials readyYes')).toBe(true);
    expect(hasText(view.root, 'https://tunnel.test/whish/success')).toBe(true);
    expect(hasText(view.root, 'callback.failure')).toBe(true);
    expect(hasText(view.root, '{"status":false}')).toBe(true);
  });

  it('opens another intent through the URL', async () => {
    const view = await loaded();

    await press(byRole(view.root, 'button', /wx2/));

    expect(view.location().search).toBe('?external_id=wx2');
    await waitFor(() => hasText(view.root, 'No events recorded.'));
  });

  it('starts the $1 test checkout and goes to Whish', async () => {
    const assign = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign });
    const view = await loaded({ 'POST /admin/whish-pay/test-checkout': { data: { external_id: 'wx3', collect_url: 'https://pay.whish.test/abc' } } });

    await press(byRole(view.root, 'button', 'Pay $1 (test)'));
    const confirm = await waitFor(() => byRole(view.root, 'alertdialog', 'Start a live $1 charge?'), 'the live charge confirmation');
    expect(hasText(confirm, 'A real $1.00 USD charge through Whish.')).toBe(true);
    expect(view.api.calls('POST /admin/whish-pay/test-checkout')).toHaveLength(0);
    await press(byRole(confirm, 'button', 'Charge $1 now'));

    await waitFor(() => assign.mock.calls.length === 1);
    expect(assign).toHaveBeenCalledWith('https://pay.whish.test/abc');
  });

  it('shows why a checkout failed, and refreshes the status of the selected intent', async () => {
    const view = await loaded({
      'POST /admin/whish-pay/test-checkout': reply(422, { message: 'Whish rejected the request.' }),
      'POST /admin/whish-pay/intents/wx1/refresh': { data: { external_id: 'wx1', status: 'paid' } },
    });

    await press(byRole(view.root, 'button', 'Pay $1 (test)'));
    await press(byRole(await waitFor(() => byRole(view.root, 'alertdialog', 'Start a live $1 charge?')), 'button', 'Charge $1 now'));
    await waitFor(() => hasText(view.root, 'Whish rejected the request.'));

    await press(byRole(view.root, 'button', 'Check status'));
    await waitFor(() => view.api.calls('POST /admin/whish-pay/intents/wx1/refresh').length === 1);
    await waitFor(() => hasText(view.root, 'Status refresh OK — collect status processed. See event log below.'), 'the refresh message');
  });

  it('shows a busy skeleton, not dashes, while the page loads', async () => {
    let release: (value: unknown) => void = () => undefined;
    const view = await open({ 'GET /admin/whish-pay': () => new Promise((resolve) => { release = resolve; }) });

    expect(view.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    expect(hasText(view.root, 'Credentials ready')).toBe(false);
    expect(byRole(view.root, 'button', 'Pay $1 (test)')).not.toBeNull();
    release(page());
    await waitFor(() => hasText(view.root, 'Callback rejected'));
    expect(view.root.querySelector('[aria-busy="true"]')).toBeNull();
  });

  it('keeps the header and the test checkout when the page fails to load', async () => {
    const view = await open({ 'GET /admin/whish-pay': reply(500, {}) });

    await waitFor(() => byRole(view.root, 'button', 'Try again'));
    expect(byRole(view.root, 'heading', 'Whish Pay')).not.toBeNull();
    expect(byRole(view.root, 'button', 'Pay $1 (test)')).not.toBeNull();
  });

  it('says when there are no intents yet, and turns off the status check', async () => {
    const view = await open({ 'GET /admin/whish-pay': page({ intents: [], selected: null, flash: { type: 'error', message: 'Payment was cancelled.' } }) });

    await waitFor(() => hasText(view.root, 'No Whish intents yet'));
    expect(hasText(view.root, 'Payment was cancelled.')).toBe(true);
    expect(byRole(view.root, 'button', 'Check status')?.hasAttribute('disabled')).toBe(true);
  });
});

describe('WhishPayPage: payments that need a person', () => {
  const APPLY = 'POST /admin/whish-pay/intents/wx1/apply';
  const flagged = () => page({ review: [{ external_id: 'wx1', summary: 'subscription · $25 · error', last_error: 'Plan is inactive' }], selected: detail('wx1', { needs_review: true, can_apply: true, amount_verified: false }) });

  it('lists them, says the amount is not verified and applies only after confirming', async () => {
    const view = await renderPage(<Page />, { path: '/admin-dashboard/whish-pay', panel: 'admin', routes: { 'GET /admin/whish-pay': flagged, [APPLY]: { data: { external_id: 'wx1', status: 'success' } } } });
    await waitFor(() => hasText(view.root, 'Needs review'), 'the review list');

    expect(hasText(view.root, 'Amount not verified')).toBe(true);
    await press(byRole(view.root, 'button', 'Apply now'));
    const dialog = await waitFor(() => byRole(view.root, 'alertdialog', /Apply this payment/), 'the confirmation');
    expect(view.api.calls(APPLY)).toHaveLength(0);
    await press(byRole(dialog, 'button', 'Apply now'));
    await waitFor(() => view.api.calls(APPLY).length === 1, 'the apply call');
  });

  it('offers no Apply now on an ordinary intent', async () => {
    const view = await loaded();

    expect(byRole(view.root, 'button', 'Apply now')).toBeNull();
  });
});
