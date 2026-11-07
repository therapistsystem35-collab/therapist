// @vitest-environment jsdom
import { act } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { byLabel, byRole, hasText, press, submit, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { submitLogin } from '../../lib/auth/login';
import type { SpaConfig } from '../../lib/spaConfig';
import { LoginPage } from './LoginPage';

vi.mock('../../lib/auth/login', () => ({ submitLogin: vi.fn() }));

let assign: ReturnType<typeof vi.fn>;

const open = (config: Partial<SpaConfig> = {}) => renderPage(<LoginPage />, { path: '/login', panel: null, config });
const email = (root: HTMLElement) => byLabel(root, /^Email or Phone Number/) as HTMLInputElement;
const password = (root: HTMLElement) => root.querySelector<HTMLInputElement>('input[name="password"]')!;
const signIn = (root: HTMLElement) => root.querySelector<HTMLButtonElement>('#loginBtn')!;

async function fillAndSubmit(root: HTMLElement) {
  await typeInto(email(root), 'maya@example.test');
  await typeInto(password(root), 'secret-pass');
  await submit(root.querySelector('form'));
}

beforeEach(() => {
  vi.mocked(submitLogin).mockReset();
  assign = vi.fn();
  vi.stubGlobal('location', { ...window.location, assign });
});

afterEach(() => {
  vi.unstubAllGlobals();
  window.sessionStorage.clear();
  delete window.turnstile;
});

describe('LoginPage', () => {
  it('signs in with the form and the device details, then follows the redirect', async () => {
    vi.mocked(submitLogin).mockResolvedValue({ ok: true, redirect: '/physio-dashboard' });
    const page = await open();

    await fillAndSubmit(page.root);

    expect(submitLogin).toHaveBeenCalledWith(
      expect.objectContaining({ email: 'maya@example.test', password: 'secret-pass', 'cf-turnstile-response': '', screen_resolution: expect.stringMatching(/^\d+x\d+$/) }),
    );
    await waitFor(() => assign.mock.calls.length > 0);
    expect(assign).toHaveBeenCalledWith('/physio-dashboard');
  });

  it('shows field errors under their fields, and other failures in the banner', async () => {
    vi.mocked(submitLogin).mockResolvedValueOnce({ ok: false, message: 'Invalid.', email: 'These credentials do not match our records.' });
    const page = await open();

    await fillAndSubmit(page.root);
    await waitFor(() => hasText(page.root, 'These credentials do not match our records.'));
    expect(email(page.root).getAttribute('aria-invalid')).toBe('true');
    expect(hasText(page.root, 'Invalid.')).toBe(false);

    vi.mocked(submitLogin).mockResolvedValueOnce({ ok: false, message: 'Unable to sign in. Please try again.' });
    await submit(page.root.querySelector('form'));
    await waitFor(() => byRole(page.root, 'alert'));
    expect(hasText(byRole(page.root, 'alert')!, 'Unable to sign in. Please try again.')).toBe(true);
    expect(signIn(page.root).hasAttribute('disabled')).toBe(false);
  });

  it('starts from the server flash: the email, the status and the error', async () => {
    const page = await open({ login: { email: 'maya@example.test', status: 'Your password has been reset.', error: 'Your session expired.', lockout: null } });

    expect(email(page.root).value).toBe('maya@example.test');
    expect(hasText(page.root, 'Your password has been reset.')).toBe(true);
    expect(hasText(page.root, 'Your session expired.')).toBe(true);
  });

  it('counts a lockout down on the button, and blocks a locked account for good', async () => {
    const timed = await open({ login: { email: '', status: null, error: null, lockout: { blocked: false, seconds_remaining: 2, message: 'Too many attempts.' } } });
    expect(signIn(timed.root).textContent).toBe('Try again in 0:02');
    expect(signIn(timed.root).hasAttribute('disabled')).toBe(true);
    await act(async () => {
      await new Promise((resolve) => setTimeout(resolve, 1100));
    });
    expect(signIn(timed.root).textContent).toBe('Try again in 0:01');
    timed.unmount();

    const blocked = await open({ login: { email: '', status: null, error: null, lockout: { blocked: true, seconds_remaining: 0, message: 'Locked.' } } });
    expect(signIn(blocked.root).textContent).toBe('Contact administrator');
    await submit(blocked.root.querySelector('form'));
    expect(submitLogin).not.toHaveBeenCalled();
  });

  it('locks the form when the answer is a lockout, with its message on the email field', async () => {
    vi.mocked(submitLogin).mockResolvedValue({ ok: false, message: 'Too many attempts.', lockout: { blocked: false, seconds_remaining: 90, message: 'Too many attempts. Try again in 90 seconds.' } });
    const page = await open();

    await fillAndSubmit(page.root);

    await waitFor(() => hasText(page.root, 'Too many attempts. Try again in 90 seconds.'));
    expect(signIn(page.root).textContent).toBe('Try again in 1:30');
  });

  it('clears a stale busy flag on load, so a fresh visit can sign in', async () => {
    window.sessionStorage.setItem('authFormBusy', '1');
    vi.mocked(submitLogin).mockResolvedValue({ ok: true, redirect: '/' });
    const page = await open();

    await fillAndSubmit(page.root);
    expect(submitLogin).toHaveBeenCalledTimes(1);
  });

  it('shows and hides the password', async () => {
    const page = await open();
    expect(password(page.root).type).toBe('password');

    await press(byRole(page.root, 'button', 'Show password'));
    expect(password(page.root).type).toBe('text');
    expect(byRole(page.root, 'button', 'Hide password')).not.toBeNull();
  });

  it('waits for the Turnstile check before it can sign in, and says when the check failed', async () => {
    let options: Record<string, (...args: unknown[]) => void> = {};
    window.turnstile = { render: vi.fn((_element, given) => ((options = given as typeof options), 'w1')), remove: vi.fn() };
    vi.mocked(submitLogin).mockResolvedValue({ ok: true, redirect: '/' });
    const page = await open({ turnstileEnabled: true, turnstileSiteKey: 'site-key' });

    expect(signIn(page.root).hasAttribute('disabled')).toBe(true);
    expect(hasText(page.root, 'Checking that you are a person…')).toBe(true);

    await act(async () => options['timeout-callback']());
    expect(hasText(page.root, 'We could not check that you are a person.')).toBe(true);
    expect(signIn(page.root).hasAttribute('disabled')).toBe(true);

    await act(async () => options.callback('token-123'));
    expect(signIn(page.root).hasAttribute('disabled')).toBe(false);
    await fillAndSubmit(page.root);
    expect(submitLogin).toHaveBeenCalledWith(expect.objectContaining({ 'cf-turnstile-response': 'token-123' }));
  });

  it('links to the password reset', async () => {
    const page = await open();

    await press(byRole(page.root, 'link', 'Forgot password?'));
    expect(page.location().pathname).toBe('/forgot-password');
  });
});
