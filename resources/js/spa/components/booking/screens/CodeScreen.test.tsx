// @vitest-environment jsdom
import { act } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mountBookingScreen, press, recorded, typeInto, unmountAll } from '@/lib/booking/testing';

afterEach(() => {
  unmountAll();
});

const verify = (root: HTMLElement) => root.querySelector('button[type="submit"]');

describe('CodeScreen submit', () => {
  it('auto-submits once on the sixth digit', async () => {
    const submit = vi.fn(async () => undefined);
    const { root } = await mountBookingScreen(recorded('code'), { submit });

    await typeInto(root.querySelector('#code'), '12345');
    expect(submit).not.toHaveBeenCalled();

    await typeInto(root.querySelector('#code'), '123456');
    expect(submit).toHaveBeenCalledTimes(1);
    expect(submit).toHaveBeenCalledWith('/book/{slug}/code', { code: '123456' });
  });

  it('does not submit the same code again when Verify is pressed after the auto-submit', async () => {
    const submit = vi.fn(async () => undefined);
    const { root } = await mountBookingScreen(recorded('code'), { submit });

    await typeInto(root.querySelector('#code'), '123456');
    await press(verify(root));

    expect(submit).toHaveBeenCalledTimes(1);
  });

  it('submits again after a digit is edited and the code completed', async () => {
    const submit = vi.fn(async () => undefined);
    const { root } = await mountBookingScreen(recorded('code'), { submit });

    await typeInto(root.querySelector('#code'), '123456');
    await typeInto(root.querySelector('#code'), '12345');
    await typeInto(root.querySelector('#code'), '123457');

    expect(submit).toHaveBeenCalledTimes(2);
    expect(submit).toHaveBeenLastCalledWith('/book/{slug}/code', { code: '123457' });
  });

  it('Verify on a short code submits it once, and not again until it changes', async () => {
    const submit = vi.fn(async () => undefined);
    const { root } = await mountBookingScreen(recorded('code'), { submit });

    await typeInto(root.querySelector('#code'), '123');
    await press(verify(root));
    await press(verify(root));

    expect(submit).toHaveBeenCalledTimes(1);
    expect(submit).toHaveBeenCalledWith('/book/{slug}/code', { code: '123' });
  });

  it('with a slow submit, auto-submit and an immediate Verify press post once', async () => {
    let release: () => void = () => undefined;
    const submit = vi.fn(() => new Promise<void>((resolve) => (release = resolve)));
    const { root } = await mountBookingScreen(recorded('code'), { submit, pending: true });

    await typeInto(root.querySelector('#code'), '123456');
    await press(verify(root));
    await press(verify(root));

    expect(submit).toHaveBeenCalledTimes(1);
    await act(async () => release());
  });
});
