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

const open = (config: Partial<SpaConfig> = {}, locale: 'en' | 'ar' = 'en') => renderPage(<LoginPage />, { path: '/login', panel: null, config, locale });
const email = (root: HTMLElement) => byLabel(root, /^Email or phone number/) as HTMLInputElement;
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
  document.cookie = 'tl_locale=; Max-Age=0; path=/';
  vi.unstubAllGlobals();
  window.sessionStorage.clear();
  delete window.turnstile;
});

describe('LoginPage', () => {
  it('shows an example for the identifier and leaves the password visibly empty', async () => {
    const page = await open();
    const identifier = email(page.root);
    expect(identifier.placeholder).toBe('name@example.com');
    expect(identifier.autocomplete).toBe('username');
    expect(document.getElementById(identifier.getAttribute('aria-describedby')!)?.textContent).toContain('+961');
    expect(password(page.root).placeholder).toBe('');
    expect(password(page.root).autocomplete).toBe('current-password');
    expect(byRole(page.root, 'button', 'Sign in')).toBe(signIn(page.root));
  });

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
    const descriptions = email(page.root).getAttribute('aria-describedby')!.split(' ').map((id) => document.getElementById(id)?.textContent);
    expect(descriptions).toEqual([expect.stringContaining('+961'), 'These credentials do not match our records.']);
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

  it('shows the maintenance notice from the server, after the header and before the banners', async () => {
    const page = await open({ maintenanceNotice: 'The system is currently under maintenance. Please try again later.', login: { email: '', status: null, error: 'Your session expired.', lockout: null } });
    const notice = page.root.querySelector('.tl-login__notice')!;

    expect(notice.textContent).toBe('The system is currently under maintenance. Please try again later.');
    expect(notice.getAttribute('role')).toBe('status');
    expect(notice.closest('.tl-login')).not.toBeNull();
    expect(notice.previousElementSibling?.tagName).toBe('HEADER');
    expect(notice.nextElementSibling?.getAttribute('role')).toBe('alert');
  });

  it('shows no maintenance notice when the server sends none', async () => {
    expect((await open()).root.querySelector('.tl-login__notice')).toBeNull();
    expect((await open({ maintenanceNotice: null })).root.querySelector('.tl-login__notice')).toBeNull();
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
    expect(options.language).toBe('en');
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

  it('has one visible main heading and separates clinic access from the public contact link', async () => {
    const page = await open();

    const heading = byRole(page.root, 'heading', 'Sign in to TheraLink');
    expect(heading?.tagName).toBe('H1');
    expect(heading?.className).not.toContain('sr-only');
    expect(page.root.querySelectorAll('h1')).toHaveLength(1);
    expect(hasText(page.root, 'Need an account? Ask your clinic administrator.')).toBe(true);
    expect(byRole(page.root, 'link', 'Back to home')?.getAttribute('href')).toBe('/en/home');
    expect(byRole(page.root, 'link', 'Contact TheraLink')?.getAttribute('href')).toBe('/en/contact');
    expect(byRole(page.root, 'link', 'Back to home')?.tagName).toBe('A');
  });

  it('ties the labels to the inputs and marks a failed field for assistive tech', async () => {
    vi.mocked(submitLogin).mockResolvedValue({ ok: false, message: 'Invalid.', password: 'The password is wrong.' });
    const page = await open();

    expect(byLabel(page.root, 'Password')).toBe(password(page.root));
    await fillAndSubmit(page.root);
    await waitFor(() => hasText(page.root, 'The password is wrong.'));
    expect(password(page.root).getAttribute('aria-invalid')).toBe('true');
    expect(password(page.root).getAttribute('aria-describedby')).toBe('passwordError');
    expect(page.root.querySelector('#passwordError')?.textContent).toBe('The password is wrong.');

    await typeInto(password(page.root), 'x');
    expect(password(page.root).hasAttribute('aria-invalid')).toBe(false);
    expect(page.root.querySelector('#passwordError')?.textContent).toBe('');
  });

  it('swaps the password toggle label and icon, and keeps the typed value', async () => {
    const page = await open();
    await typeInto(password(page.root), 'secret-pass');
    const toggle = byRole(page.root, 'button', 'Show password')!;
    const showIcon = toggle.innerHTML;

    await press(toggle);

    const hide = byRole(page.root, 'button', 'Hide password')!;
    expect(hide.getAttribute('title')).toBe('Hide password');
    expect(hide.innerHTML).not.toBe(showIcon);
    expect(password(page.root).value).toBe('secret-pass');
  });

  it('shows the heartbeat loader on the Sign in button while it signs in, with no busy text', async () => {
    let finish: (value: { ok: false; message: string }) => void = () => undefined;
    vi.mocked(submitLogin).mockReturnValue(new Promise((resolve) => (finish = resolve)));
    const page = await open();

    await fillAndSubmit(page.root);

    const button = signIn(page.root);
    expect(button.getAttribute('aria-busy')).toBe('true');
    expect(button.hasAttribute('disabled')).toBe(true);
    expect(button.classList.contains('is-loading')).toBe(true);
    expect(button.querySelector('.tl-login__heartbeat svg')).not.toBeNull();
    expect(byRole(button, 'status', 'Loading')).not.toBeNull();
    expect(hasText(button, 'Signing in')).toBe(false);
    expect(button.querySelector('.tl-login__button-label')?.textContent).toBe('Sign in');

    await act(async () => finish({ ok: false, message: 'Nope.' }));
    await waitFor(() => !signIn(page.root).hasAttribute('aria-busy'));
    expect(button.querySelector('.tl-login__heartbeat')).toBeNull();
  });

  it('draws the login background on the body only while the page is mounted', async () => {
    const styleTags = document.querySelectorAll('style').length;
    const before = { html: document.documentElement.outerHTML.slice(0, 120), body: document.body.getAttribute('class') };
    const page = await open();

    expect(document.body.classList.contains('auth-theme-gradient')).toBe(true);
    expect(document.body.classList.contains('tl-fit-viewport')).toBe(true);
    expect(document.documentElement.classList.contains('tl-fit-viewport')).toBe(true);

    page.unmount();

    expect(document.body.classList.contains('auth-theme-gradient')).toBe(false);
    expect(document.body.classList.contains('tl-fit-viewport')).toBe(false);
    expect(document.documentElement.classList.contains('tl-fit-viewport')).toBe(false);
    expect(document.body.getAttribute('class')).toBe(before.body);
    expect(document.documentElement.outerHTML.slice(0, 120)).toBe(before.html);
    expect(document.body.getAttribute('style')).toBeNull();
    expect(document.documentElement.getAttribute('style')).toBeNull();
    expect(document.querySelectorAll('style').length).toBe(styleTags);
    expect(document.querySelector('.tl-login')).toBeNull();
  });

  describe('in Arabic', () => {
    it('mirrors the page, sets the document language and direction, and puts them back on unmount', async () => {
      document.documentElement.setAttribute('lang', 'en');
      const page = await open({}, 'ar');
      const root = page.root.querySelector('.tl-login')!;

      expect(root.getAttribute('dir')).toBe('rtl');
      expect(root.getAttribute('lang')).toBe('ar');
      expect(document.documentElement.getAttribute('dir')).toBe('rtl');
      expect(document.documentElement.getAttribute('lang')).toBe('ar');
      expect(byRole(page.root, 'heading', 'تسجيل الدخول إلى TheraLink')).not.toBeNull();
      expect(byLabel(page.root, 'البريد الإلكتروني أو رقم الهاتف')).not.toBeNull();
      expect(byLabel(page.root, 'كلمة المرور')).not.toBeNull();
      expect(hasText(page.root, 'تسجيل الدخول إلى TheraLink')).toBe(true);
      expect(hasText(page.root, 'دخول آمن للمعالجين والمرضى')).toBe(true);
      expect(signIn(page.root).textContent).toBe('تسجيل الدخول');
      expect(byRole(page.root, 'link', 'العودة إلى الرئيسية')?.getAttribute('href')).toBe('/ar/home');
      expect(byRole(page.root, 'button', 'إظهار كلمة المرور')).not.toBeNull();

      page.unmount();
      expect(document.documentElement.getAttribute('lang')).toBe('en');
      expect(document.documentElement.hasAttribute('dir')).toBe(false);
    });

    it('keeps typed email and password values left-to-right', async () => {
      const page = await open({}, 'ar');
      const identity = byLabel(page.root, 'البريد الإلكتروني أو رقم الهاتف') as HTMLInputElement;

      expect(identity.hasAttribute('dir')).toBe(false);
      expect(identity.placeholder).toBe('\u2066name@example.com\u2069');
      expect(password(page.root).getAttribute('dir')).toBe('ltr');
      await typeInto(identity, 'maya@example.test');
      expect(identity.getAttribute('dir')).toBe('ltr');
    });

    it('distinguishes clinic access from the public Arabic contact page', async () => {
      const page = await open({}, 'ar');
      expect(hasText(page.root, 'تحتاج إلى حساب؟ تواصل مع مسؤول العيادة.')).toBe(true);
      expect(byRole(page.root, 'link', 'تواصل مع TheraLink')?.getAttribute('href')).toBe('/ar/contact');
    });

    it('keeps the country code example readable in the persistent Arabic hint', async () => {
      const page = await open({}, 'ar');
      const field = page.root.querySelector<HTMLInputElement>('input[name="email"]')!;
      const hint = document.getElementById(field.getAttribute('aria-describedby')!);
      expect(hint?.textContent).toContain('\u2066+961\u2069');
    });

    it('translates the lockout button and the Turnstile text, and asks Turnstile for Arabic', async () => {
      let given: Record<string, unknown> = {};
      window.turnstile = { render: vi.fn((_element, options) => ((given = options as typeof given), 'w1')), remove: vi.fn() };
      const page = await open({ turnstileEnabled: true, turnstileSiteKey: 'site-key', login: { email: '', status: null, error: null, lockout: { blocked: false, seconds_remaining: 65, message: 'x' } } }, 'ar');

      expect(given.language).toBe('ar-eg');
      expect(hasText(page.root, 'جارٍ التحقق من أنك شخص حقيقي…')).toBe(true);
      expect(signIn(page.root).textContent).toBe('حاول مرة أخرى بعد 1:05');
      page.unmount();

      const blocked = await open({ login: { email: '', status: null, error: null, lockout: { blocked: true, seconds_remaining: 0, message: 'x' } } }, 'ar');
      expect(signIn(blocked.root).textContent).toBe('تواصل مع المسؤول');
    });

    it('ignores a tl_locale cookie in the browser: the server document decides', async () => {
      document.cookie = 'tl_locale=ar; path=/';
      const page = await open();

      await waitFor(() => byLabel(page.root, 'Password'));
      expect(hasText(page.root, 'كلمة المرور')).toBe(false);
      expect(byRole(page.root, 'link', /home/i)?.getAttribute('href')).toBe('/en/home');
    });
  });
});
