// @vitest-environment jsdom
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { byLabel, byRole, hasText, press, submit, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { followAuth, postAuth } from '../../lib/auth/postAuth';
import type { SpaConfig } from '../../lib/spaConfig';
import { ActivatePage, ConfirmPasswordPage, ForgotPasswordPage, ResetPasswordPage, TwoFactorChallengePage, VerifyEmailPage, VerifyResetOtpPage } from './AuthPages';

vi.mock('../../lib/auth/postAuth', () => ({ postAuth: vi.fn(), followAuth: vi.fn() }));

type AuthFlash = NonNullable<SpaConfig['auth']>;

const flash = (extra: Partial<AuthFlash> = {}): AuthFlash => ({ status: null, error: null, errors: {}, old: {}, ...extra });
const open = (element: ReactNode, auth?: AuthFlash) => renderPage(element, { path: '/auth', panel: null, config: auth ? { auth } : {} });
const form = (root: HTMLElement) => root.querySelector('form');

beforeEach(() => {
  vi.mocked(postAuth).mockReset().mockResolvedValue({});
  vi.mocked(followAuth).mockReset();
});

afterEach(() => vi.unstubAllGlobals());

describe('ForgotPasswordPage', () => {
  it('starts from the old input and the flash, and posts the phone or email', async () => {
    const page = await open(<ForgotPasswordPage />, flash({ old: { input: '+96170123456' }, errors: { input: ['We could not find that account.'] } }));
    expect((byLabel(page.root, /^Phone or Email/) as HTMLInputElement).value).toBe('+96170123456');
    expect(hasText(page.root, 'We could not find that account.')).toBe(true);

    vi.mocked(postAuth).mockResolvedValue({ status: 'We sent a code if an account exists.', redirect: '/verify-reset-otp' });
    await submit(form(page.root));

    expect(postAuth).toHaveBeenCalledWith('/forgot-password', { input: '+96170123456', 'cf-turnstile-response': '' });
    await waitFor(() => hasText(page.root, 'We sent a code if an account exists.'));
    expect(followAuth).toHaveBeenCalledWith({ status: 'We sent a code if an account exists.', redirect: '/verify-reset-otp' });
  });
});

describe('VerifyResetOtpPage', () => {
  it('verifies the code, shows its error, and resends', async () => {
    vi.mocked(postAuth).mockResolvedValueOnce({ errors: { otp: ['The code is wrong.'] } });
    const page = await open(<VerifyResetOtpPage />);

    await typeInto(byLabel(page.root, /^Verification Code/), '123456');
    await submit(form(page.root));
    expect(postAuth).toHaveBeenCalledWith('/verify-reset-otp', { otp: '123456' });
    await waitFor(() => hasText(page.root, 'The code is wrong.'));

    vi.mocked(postAuth).mockResolvedValueOnce({ status: 'A new code is on its way.' });
    await submit(page.root.querySelector('.tl-login__resend'));
    expect(postAuth).toHaveBeenLastCalledWith('/verify-reset-otp/resend', {});
    await waitFor(() => hasText(page.root, 'A new code is on its way.'));
  });
});

describe('ResetPasswordPage', () => {
  it('posts the token and address from the link with the new password, and shows the field errors', async () => {
    vi.mocked(postAuth).mockResolvedValue({ errors: { password: ['The password must be at least 8 characters.'], password_confirmation: ['The confirmation does not match.'] } });
    const page = await open(<ResetPasswordPage />, flash({ email: 'maya@example.test', token: 'reset-token' }));
    expect(byLabel(page.root, /^Email/)).toBeNull();

    await typeInto(byLabel(page.root, /^New Password/), 'short');
    await typeInto(byLabel(page.root, /^Confirm Password/), 'short');
    await submit(form(page.root));

    expect(postAuth).toHaveBeenCalledWith('/reset-password', { token: 'reset-token', email: 'maya@example.test', password: 'short', password_confirmation: 'short' });
    await waitFor(() => hasText(page.root, 'The password must be at least 8 characters.'));
    expect(hasText(page.root, 'The confirmation does not match.')).toBe(true);
    expect((byLabel(page.root, /^New Password/) as HTMLInputElement).getAttribute('aria-invalid')).toBe('true');
    expect((byLabel(page.root, /^New Password/) as HTMLInputElement).getAttribute('aria-describedby')).toBe('passwordError');
  });

  it('shows an error no field owns (a bad link or address) as the banner', async () => {
    vi.mocked(postAuth).mockResolvedValue({ errors: { email: ['This password reset token is invalid.'] } });
    const page = await open(<ResetPasswordPage />, flash({ email: 'maya@example.test', token: 'reset-token' }));

    await typeInto(byLabel(page.root, /^New Password/), 'a-good-password');
    await typeInto(byLabel(page.root, /^Confirm Password/), 'a-good-password');
    await submit(form(page.root));

    await waitFor(() => page.root.querySelector('.tl-login__banner--error')?.textContent === 'This password reset token is invalid.');
  });

  it('shows and hides each password field with its own eye button', async () => {
    const page = await open(<ResetPasswordPage />, flash({ email: 'maya@example.test', token: 'reset-token' }));
    const field = () => byLabel(page.root, /^New Password/) as HTMLInputElement;
    const other = () => byLabel(page.root, /^Confirm Password/) as HTMLInputElement;
    expect(field().type).toBe('password');

    await press(page.root.querySelector('button[aria-label="Show password"]') as HTMLElement);
    expect(field().type).toBe('text');
    expect(other().type).toBe('password');

    await press(page.root.querySelector('button[aria-label="Hide password"]') as HTMLElement);
    expect(field().type).toBe('password');
  });
});

describe('recovery screens document', () => {
  it('put the gradient body and no-scroll classes on while mounted, and take them all off after', async () => {
    document.documentElement.removeAttribute('class');
    document.body.removeAttribute('class');
    const forgot = await open(<ForgotPasswordPage />);
    expect(document.body.classList.contains('auth-theme-gradient')).toBe(true);
    expect(document.body.classList.contains('tl-fit-viewport')).toBe(true);
    expect(document.documentElement.classList.contains('tl-fit-viewport')).toBe(true);
    forgot.unmount();
    expect(document.body.getAttribute('class')).toBeNull();
    expect(document.documentElement.classList.contains('tl-fit-viewport')).toBe(false);

    for (const element of [<VerifyResetOtpPage key="otp" />, <ResetPasswordPage key="reset" />]) {
      const page = await open(element, flash({ token: 't', email: 'a@b.test' }));
      expect(document.body.classList.contains('auth-theme-gradient')).toBe(true);
      page.unmount();
      expect(document.body.getAttribute('class')).toBeNull();
      expect(document.documentElement.classList.contains('tl-fit-viewport')).toBe(false);
    }
  });
});

describe('TwoFactorChallengePage', () => {
  it('sends the app code, or a recovery code once switched', async () => {
    const page = await open(<TwoFactorChallengePage />);

    await typeInto(byLabel(page.root, /^Code/), '123456');
    await submit(form(page.root));
    expect(postAuth).toHaveBeenLastCalledWith('/two-factor-challenge', { code: '123456' });

    await press(byRole(page.root, 'button', 'Use a recovery code'));
    expect((byLabel(page.root, /^Recovery code/) as HTMLInputElement).value).toBe('');
    await typeInto(byLabel(page.root, /^Recovery code/), 'abcd-efgh');
    await submit(form(page.root));
    expect(postAuth).toHaveBeenLastCalledWith('/two-factor-challenge', { recovery_code: 'abcd-efgh' });
    expect(byRole(page.root, 'button', 'Use an authentication code')).not.toBeNull();
  });
});

describe('ConfirmPasswordPage', () => {
  it('goes back once confirmed, and stays with the error when not', async () => {
    const back = vi.spyOn(window.history, 'back').mockImplementation(() => undefined);
    vi.mocked(postAuth).mockResolvedValueOnce({ errors: { password: ['The password is incorrect.'] } });
    const page = await open(<ConfirmPasswordPage />);

    await typeInto(byLabel(page.root, /^Password/), 'wrong');
    await submit(form(page.root));
    await waitFor(() => hasText(page.root, 'The password is incorrect.'));
    expect(back).not.toHaveBeenCalled();

    vi.mocked(postAuth).mockResolvedValueOnce({ status: 'OK' });
    await submit(form(page.root));
    expect(postAuth).toHaveBeenLastCalledWith('/user/confirm-password', { password: 'wrong' });
    await waitFor(() => back.mock.calls.length > 0);
    back.mockRestore();
  });
});

describe('VerifyEmailPage', () => {
  it('resends the link and shows the answer, and logs out to the login page', async () => {
    const assign = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign });
    vi.mocked(postAuth).mockResolvedValueOnce({ message: 'A new verification link has been sent.' });
    const page = await open(<VerifyEmailPage />);

    await submit(form(page.root));
    expect(postAuth).toHaveBeenCalledWith('/email/verification-notification', {});
    await waitFor(() => hasText(page.root, 'A new verification link has been sent.'));

    await press(byRole(page.root, 'button', 'Log out'));
    await waitFor(() => assign.mock.calls.length > 0);
    expect(postAuth).toHaveBeenLastCalledWith('/logout', {});
    expect(assign).toHaveBeenCalledWith('/login');
  });
});

describe('ActivatePage', () => {
  it('sets the password through the activation link', async () => {
    vi.mocked(postAuth).mockResolvedValue({ redirect: '/patient-dashboard' });
    const page = await open(<ActivatePage />, flash({ token: 'act-token', activate: 'valid' }));

    await typeInto(byLabel(page.root, /^Password/), 'a-good-password');
    await typeInto(byLabel(page.root, /^Confirm password/), 'a-good-password');
    await submit(form(page.root));

    expect(postAuth).toHaveBeenCalledWith('/activate/act-token', { password: 'a-good-password', password_confirmation: 'a-good-password', 'cf-turnstile-response': '' });
    await waitFor(() => vi.mocked(followAuth).mock.calls.length > 0);
    expect(followAuth).toHaveBeenCalledWith({ redirect: '/patient-dashboard' });
  });

  it('explains an expired or used link instead of the form', async () => {
    const expired = await open(<ActivatePage />, flash({ activate: 'expired' }));
    expect(hasText(expired.root, 'This link has expired')).toBe(true);
    expect(form(expired.root)).toBeNull();
    expired.unmount();

    const used = await open(<ActivatePage />, flash({ activate: 'consumed' }));
    expect(hasText(used.root, 'This link was already used')).toBe(true);
    expect(byRole(used.root, 'link', 'Log in')).not.toBeNull();
  });

  it('switches to the expired screen when the server says so on submit', async () => {
    vi.mocked(postAuth).mockResolvedValue({ activate: 'expired' });
    const page = await open(<ActivatePage />, flash({ token: 'act-token', activate: 'valid' }));

    await typeInto(byLabel(page.root, /^Password/), 'a-good-password');
    await typeInto(byLabel(page.root, /^Confirm password/), 'a-good-password');
    await submit(form(page.root));
    await waitFor(() => hasText(page.root, 'This link has expired'));
  });
});
