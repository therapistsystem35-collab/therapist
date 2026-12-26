// @vitest-environment jsdom
import { act, useEffect } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flush } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { bookingRequest, type BookingAnswer } from './request';
import type { BookingPayload } from './types';
import { useBookingPayload } from './useBookingPayload';

vi.mock('./request', () => ({ bookingRequest: vi.fn() }));

type Hook = ReturnType<typeof useBookingPayload>;

let current: Hook;
let assign: ReturnType<typeof vi.fn>;

function screen(name: string, props: Record<string, unknown> = {}): BookingPayload {
  return { screen: name, locale: 'en', dir: 'ltr', props: { slug: 'demo', ...props } } as unknown as BookingPayload;
}

function answers(...queue: BookingAnswer[]): void {
  vi.mocked(bookingRequest).mockImplementation(async () => queue.shift() ?? { kind: 'failed' });
}

function Probe({ report }: { report: (hook: Hook) => void }) {
  const hook = useBookingPayload();
  useEffect(() => {
    report(hook);
  });
  return null;
}

async function open(path = '/book/demo') {
  const page = await renderPage(
    <Probe
      report={(hook) => {
        current = hook;
      }}
    />,
    { path, route: '/book/*', panel: null },
  );
  await flush();
  return page;
}

async function run(step: () => Promise<void> | void): Promise<void> {
  await act(async () => {
    await step();
  });
  await flush();
}

beforeEach(() => {
  vi.mocked(bookingRequest).mockReset();
  assign = vi.fn();
  vi.stubGlobal('location', { ...window.location, assign });
  window.scrollTo = () => undefined;
});

afterEach(() => vi.unstubAllGlobals());

describe('useBookingPayload', () => {
  it('loads the screen of the current URL', async () => {
    answers({ kind: 'screen', payload: screen('landing') });
    await open('/book/demo?ref=site');

    expect(bookingRequest).toHaveBeenCalledWith('get', '/book/demo?ref=site');
    expect(current.payload?.screen).toBe('landing');
  });

  it('follows a booking redirect in place and loads that screen', async () => {
    answers({ kind: 'screen', payload: screen('landing') }, { kind: 'redirect', to: '/book/demo/time', external: false }, { kind: 'screen', payload: screen('time') });
    const page = await open();

    await run(() => current.actions.submit('/book/demo/location', { location_id: 2 }));

    expect(bookingRequest).toHaveBeenNthCalledWith(2, 'post', '/book/demo/location', { location_id: 2 });
    expect(page.location().pathname).toBe('/book/demo/time');
    expect(bookingRequest).toHaveBeenNthCalledWith(3, 'get', '/book/demo/time');
    expect(current.payload?.screen).toBe('time');
  });

  it('shows the next step a post answered at its address, without asking again', async () => {
    answers({ kind: 'screen', payload: screen('landing') }, { kind: 'screen', payload: screen('time'), url: '/book/demo/time' }, { kind: 'screen', payload: screen('time', { fresh: true }) });
    const page = await open();

    await run(() => current.actions.submit('/book/demo/type', { patient_type: 'new' }));

    expect(page.location().pathname).toBe('/book/demo/time');
    expect(current.payload?.screen).toBe('time');
    expect(bookingRequest).toHaveBeenCalledTimes(2);

    // Only that once: opening the address again (back, a link) asks the server.
    await run(() => page.visit('/book/demo/time'));
    expect(bookingRequest).toHaveBeenNthCalledWith(3, 'get', '/book/demo/time');
    expect(current.payload?.props.fresh).toBe(true);
  });

  it('keeps the address when a post answers the screen it came from', async () => {
    answers({ kind: 'screen', payload: screen('details') }, { kind: 'screen', payload: screen('details', { errors: { full_name: ['Required'] } }), url: '/book/demo/details' });
    const page = await open('/book/demo/details');

    await run(() => current.actions.submit('/book/demo/details', { full_name: '' }));

    expect(page.location().pathname).toBe('/book/demo/details');
    expect(current.payload?.props.errors).toEqual({ full_name: ['Required'] });
    expect(bookingRequest).toHaveBeenCalledTimes(2);
  });

  it('loads an external or non-booking redirect as a page', async () => {
    answers({ kind: 'screen', payload: screen('landing') }, { kind: 'redirect', to: '/book/demo/done', external: true }, { kind: 'redirect', to: '/login', external: false });
    await open();

    await run(() => current.actions.submit('/book/demo/review', {}));
    await run(() => current.actions.submit('/book/demo/review', {}));

    expect(assign.mock.calls).toEqual([['/book/demo/done'], ['/login']]);
  });

  it('adds 422 errors to the screen, and reloads the page when the request failed', async () => {
    answers({ kind: 'screen', payload: screen('details', { name: 'Rana' }) }, { kind: 'invalid', errors: { phone: ['The phone is invalid.'] } }, { kind: 'failed' });
    await open('/book/demo/details');

    await run(() => current.actions.submit('/book/demo/details', { phone: '1' }));
    expect(current.payload?.screen).toBe('details');
    expect(current.payload?.props).toMatchObject({ name: 'Rana', errors: { phone: ['The phone is invalid.'] } });

    await run(() => current.actions.submit('/book/demo/details', { phone: '1' }));
    expect(assign).toHaveBeenCalledWith('/book/demo/details');
  });

  it('ignores a second submit while the first is on its way', async () => {
    let release: (answer: BookingAnswer) => void = () => undefined;
    vi.mocked(bookingRequest)
      .mockResolvedValueOnce({ kind: 'screen', payload: screen('review') })
      .mockImplementationOnce(() => new Promise<BookingAnswer>((resolve) => (release = resolve)));
    await open('/book/demo/review');

    void current.actions.submit('/book/demo/review', {});
    await flush();
    expect(current.actions.pending).toBe(true);

    await run(() => current.actions.submit('/book/demo/review', {}));
    expect(bookingRequest).toHaveBeenCalledTimes(2);

    await run(() => release({ kind: 'screen', payload: screen('done') }));
    expect(current.actions.pending).toBe(false);
    expect(current.payload?.screen).toBe('done');
  });

  it('posts once when two submits overlap in the same tick', async () => {
    let release: (answer: BookingAnswer) => void = () => undefined;
    vi.mocked(bookingRequest)
      .mockResolvedValueOnce({ kind: 'screen', payload: screen('code') })
      .mockImplementationOnce(() => new Promise<BookingAnswer>((resolve) => (release = resolve)));
    await open('/book/demo/code');

    await run(() => {
      void current.actions.submit('/book/demo/code', { code: '123456' });
      void current.actions.submit('/book/demo/code', { code: '123456' });
    });

    expect(vi.mocked(bookingRequest).mock.calls.filter(([method]) => method === 'post')).toHaveLength(1);

    await run(() => release({ kind: 'screen', payload: screen('review') }));
    expect(current.payload?.screen).toBe('review');
  });

  it("loads one day's times in place and puts the day in the URL", async () => {
    answers({ kind: 'screen', payload: screen('time', { times: [] }) }, { kind: 'screen', payload: screen('times', { times: ['10:00'] }) });
    const replaceState = vi.spyOn(window.history, 'replaceState');
    await open('/book/demo/time');

    await run(() => current.actions.loadTimes('2026-11-09', '2026-11'));

    expect(bookingRequest).toHaveBeenLastCalledWith('get', '/book/demo/times?date=2026-11-09');
    expect(current.payload?.screen).toBe('time');
    expect(current.payload?.props).toMatchObject({ times: ['10:00'] });
    expect(replaceState).toHaveBeenLastCalledWith(window.history.state, '', '/book/demo/time?date=2026-11-09&month=2026-11');
    replaceState.mockRestore();
  });

  it('ignores an older day when its times arrive after a newer choice', async () => {
    answers({ kind: 'screen', payload: screen('time') });
    await open('/book/demo/time');
    let release!: (answer: BookingAnswer) => void;
    vi.mocked(bookingRequest).mockImplementationOnce(() => new Promise((resolve) => { release = resolve; }))
      .mockResolvedValueOnce({ kind: 'screen', payload: screen('times', { date: '2026-11-10' }) });
    await run(() => { void current.actions.loadTimes('2026-11-09', '2026-11'); });
    await run(() => current.actions.loadTimes('2026-11-10', '2026-11'));
    await run(() => release({ kind: 'screen', payload: screen('times', { date: '2026-11-09' }) }));
    expect(current.payload?.props.date).toBe('2026-11-10');
  });

  it('loads the time page when the times could not be loaded in place', async () => {
    answers({ kind: 'screen', payload: screen('time') }, { kind: 'failed' });
    await open('/book/demo/time');

    await run(() => current.actions.loadTimes('2026-11-09', '2026-11'));

    expect(assign).toHaveBeenCalledWith('/book/demo/time?date=2026-11-09&month=2026-11');
  });

  it('goes to booking URLs in place and loads anything else', async () => {
    answers({ kind: 'screen', payload: screen('done') }, { kind: 'screen', payload: screen('manage') });
    const page = await open('/book/demo/done');

    await run(() => current.actions.go('/booking/manage/abc'));
    expect(page.location().pathname).toBe('/booking/manage/abc');

    await run(() => current.actions.go('https://maps.google.com/?q=clinic'));
    expect(assign).toHaveBeenCalledWith('https://maps.google.com/?q=clinic');
  });

  it('offline: a submit offers a retry instead of reloading, and the retry sends it again', async () => {
    answers({ kind: 'screen', payload: screen('review') }, { kind: 'offline' }, { kind: 'screen', payload: screen('done') });
    await open('/book/demo/review');

    await run(() => current.actions.submit('/book/demo/review', { consent: '1' }));

    expect(assign).not.toHaveBeenCalled();
    expect(current.offline).not.toBeNull();
    expect(current.payload?.screen).toBe('review');

    await run(() => current.offline?.retry());

    expect(bookingRequest).toHaveBeenNthCalledWith(3, 'post', '/book/demo/review', { consent: '1' });
    expect(current.offline).toBeNull();
    expect(current.payload?.screen).toBe('done');
  });

  it('server error: a submit keeps the screen and offers a retry instead of reloading', async () => {
    answers({ kind: 'screen', payload: screen('review') }, { kind: 'server_error' });
    await open('/book/demo/review');

    await run(() => current.actions.submit('/book/demo/review', { consent: '1' }));

    expect(assign).not.toHaveBeenCalled();
    expect(current.offline?.server).toBe(true);
    expect(current.payload?.screen).toBe('review');
  });

  it('offline: a page that cannot load offers a retry, and the times of a day keep the page', async () => {
    answers({ kind: 'screen', payload: screen('time') }, { kind: 'offline' }, { kind: 'screen', payload: screen('times', { times: ['10:00'] }) });
    await open('/book/demo/time');

    await run(() => current.actions.loadTimes('2026-11-09', '2026-11'));
    expect(assign).not.toHaveBeenCalled();
    expect(current.offline).not.toBeNull();

    await run(() => current.offline?.retry());
    expect(current.offline).toBeNull();
    expect(current.payload?.props).toMatchObject({ times: ['10:00'] });
  });
});
