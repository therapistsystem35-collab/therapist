import { useState, type FormEvent, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { PasswordInput } from '@/components/common/PasswordInput';
import { Alert } from '@/components/common/Alert';
import { Button } from '@/components/common/Button';
import { followAuth, postAuth, type AuthResult } from '../../lib/auth/postAuth';
import { spaConfig } from '../../lib/spaConfig';
import { clearSessionUiPrefs } from '@/lib/uiPrefs/sessionStore';
import { AuthButton, AuthScreen, firstError, useTurnstile } from './AuthScreen';
import { t } from '@/lib/i18n/t';

function useFlash(): { status: string | null; error: string | null; errors: Record<string, string[]> } {
  const auth = spaConfig().auth;

  return {
    status: auth?.status ?? null,
    error: auth?.error ?? null,
    errors: auth?.errors ?? {},
  };
}

export function ForgotPasswordPage(): ReactNode {
  const flash = useFlash();
  const { token, failed } = useTurnstile('forgot-turnstile');
  const [input, setInput] = useState(spaConfig().auth?.old.input ?? '');
  const [pending, setPending] = useState(false);
  const [result, setResult] = useState<AuthResult>({});

  const submit = async (event: FormEvent): Promise<void> => {
    event.preventDefault();
    setPending(true);

    const next = await postAuth('/forgot-password', { input, 'cf-turnstile-response': token });
    setResult(next);
    setPending(false);
    followAuth(next);
  };

  const error = result.error ?? flash.error;
  const fieldError = firstError(result.errors ?? flash.errors, 'input');

  return (
    <AuthScreen title={t('account.auth_pages.forgot_password')} context="Enter your phone number or email address" status={result.status ?? flash.status} error={error}>
      <form className="flex flex-col gap-3" onSubmit={(event) => void submit(event)}>
        <Field id="input" label={t('account.auth_pages.phone_or_email')} required error={fieldError !== '' ? fieldError : null}>
          <Input name="input" value={input} onChange={(event) => setInput(event.target.value)} autoComplete="username" required />
        </Field>
        <div id="forgot-turnstile" />
        {failed ? <Alert tone="danger">{t('account.auth_pages.unable_to_verify_request_please_try_again')}</Alert> : null}
        <AuthButton pending={pending}>{t('account.auth_pages.send_code')}</AuthButton>
        <Link to="/login">{t('account.auth_pages.back_to_login')}</Link>
      </form>
    </AuthScreen>
  );
}

export function VerifyResetOtpPage(): ReactNode {
  const flash = useFlash();
  const [otp, setOtp] = useState('');
  const [pending, setPending] = useState(false);
  const [result, setResult] = useState<AuthResult>({});

  const submit = async (event: FormEvent): Promise<void> => {
    event.preventDefault();
    setPending(true);
    const next = await postAuth('/verify-reset-otp', { otp });
    setResult(next);
    setPending(false);
    followAuth(next);
  };

  const resend = async (): Promise<void> => {
    setPending(true);
    const next = await postAuth('/verify-reset-otp/resend', {});
    setResult(next);
    setPending(false);
    followAuth(next);
  };

  const otpError = firstError(result.errors, 'otp');

  return (
    <AuthScreen title={t('account.auth_pages.enter_the_code')} context="We sent a code if an account exists." status={result.status ?? flash.status} error={result.error ?? flash.error}>
      <form className="flex flex-col gap-3" onSubmit={(event) => void submit(event)}>
        <Field id="otp" label={t('account.auth_pages.code')} required error={otpError !== '' ? otpError : null}>
          <Input name="otp" inputMode="numeric" autoComplete="one-time-code" value={otp} onChange={(event) => setOtp(event.target.value)} required />
        </Field>
        <AuthButton pending={pending}>{t('account.auth_pages.verify')}</AuthButton>
      </form>
      <Button variant="ghost" type="button" disabled={pending} onClick={() => void resend()}>{t('account.auth_pages.resend_code')}</Button>
    </AuthScreen>
  );
}

export function ResetPasswordPage(): ReactNode {
  const auth = spaConfig().auth;
  const [email, setEmail] = useState(auth?.email ?? auth?.old.email ?? '');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [pending, setPending] = useState(false);
  const [result, setResult] = useState<AuthResult>({});

  const submit = async (event: FormEvent): Promise<void> => {
    event.preventDefault();
    setPending(true);
    const next = await postAuth('/reset-password', {
      token: auth?.token ?? '',
      email,
      password,
      password_confirmation: confirmation,
    });
    setResult(next);
    setPending(false);
    followAuth(next);
  };

  const emailError = firstError(result.errors, 'email');
  const passwordError = firstError(result.errors, 'password');

  return (
    <AuthScreen title={t('account.auth_pages.choose_a_new_password')} error={result.error} status={result.status}>
      <form className="flex flex-col gap-3" onSubmit={(event) => void submit(event)}>
        <Field id="email" label={t('account.auth_pages.email')} required error={emailError !== '' ? emailError : null}>
          <Input type="email" value={email} onChange={(event) => setEmail(event.target.value)} required />
        </Field>
        <Field id="password" label={t('account.auth_pages.new_password')} required error={passwordError !== '' ? passwordError : null}>
          <PasswordInput value={password} onChange={(event) => setPassword(event.target.value)} autoComplete="new-password" required />
        </Field>
        <Field id="password_confirmation" label={t('account.auth_pages.confirm_password')} required>
          <PasswordInput value={confirmation} onChange={(event) => setConfirmation(event.target.value)} autoComplete="new-password" required />
        </Field>
        <AuthButton pending={pending}>{t('account.auth_pages.save_password')}</AuthButton>
      </form>
    </AuthScreen>
  );
}

export function TwoFactorChallengePage(): ReactNode {
  const [code, setCode] = useState('');
  const [recovery, setRecovery] = useState(false);
  const [pending, setPending] = useState(false);
  const [result, setResult] = useState<AuthResult>({});

  const submit = async (event: FormEvent): Promise<void> => {
    event.preventDefault();
    setPending(true);
    const next = await postAuth('/two-factor-challenge', recovery ? { recovery_code: code } : { code });
    setResult(next);
    setPending(false);
    followAuth(next);
  };

  const field = recovery ? 'recovery_code' : 'code';
  const fieldError = firstError(result.errors, field);

  return (
    <AuthScreen title={t('account.auth_pages.two_factor_authentication')} context={recovery ? 'Enter a recovery code' : 'Enter the code from your authenticator app'} error={result.error ?? fieldError}>
      <form className="flex flex-col gap-3" onSubmit={(event) => void submit(event)}>
        <Field id="code" label={recovery ? t('account.auth_pages.recovery_code') : t('account.auth_pages.code')} required error={fieldError !== '' ? fieldError : null}>
          <Input value={code} onChange={(event) => setCode(event.target.value)} autoComplete="one-time-code" required />
        </Field>
        <AuthButton pending={pending}>{t('account.auth_pages.continue')}</AuthButton>
      </form>
      <Button
        variant="ghost"
        type="button"
        onClick={() => {
          setRecovery((value) => !value);
          setCode('');
        }}
      >
        {recovery ? t('account.auth_pages.use_an_authentication_code') : t('account.auth_pages.use_a_recovery_code')}
      </Button>
    </AuthScreen>
  );
}

export function ConfirmPasswordPage(): ReactNode {
  const [password, setPassword] = useState('');
  const [pending, setPending] = useState(false);
  const [result, setResult] = useState<AuthResult>({});

  const submit = async (event: FormEvent): Promise<void> => {
    event.preventDefault();
    setPending(true);
    const next = await postAuth('/user/confirm-password', { password });
    setResult(next);
    setPending(false);

    if (next.errors === undefined || Object.keys(next.errors).length === 0) {
      window.history.back();
    }
  };

  const passwordError = firstError(result.errors, 'password');

  return (
    <AuthScreen title={t('account.auth_pages.confirm_password')} context="Please confirm your password to continue." error={passwordError !== '' ? passwordError : null}>
      <form className="flex flex-col gap-3" onSubmit={(event) => void submit(event)}>
        <Field id="password" label={t('account.auth_pages.password')} required error={passwordError !== '' ? passwordError : null}>
          <PasswordInput value={password} onChange={(event) => setPassword(event.target.value)} autoComplete="current-password" required />
        </Field>
        <AuthButton pending={pending}>{t('account.auth_pages.confirm')}</AuthButton>
      </form>
    </AuthScreen>
  );
}

export function VerifyEmailPage(): ReactNode {
  const flash = useFlash();
  const [pending, setPending] = useState(false);
  const [result, setResult] = useState<AuthResult>({});

  const resend = async (event: FormEvent): Promise<void> => {
    event.preventDefault();
    setPending(true);
    const next = await postAuth('/email/verification-notification', {});
    setResult(next);
    setPending(false);
  };

  const logout = async (): Promise<void> => {
    clearSessionUiPrefs();
    await postAuth('/logout', {});
    window.location.assign('/login');
  };

  return (
    <AuthScreen title={t('account.auth_pages.verify_your_email')} context="Check your inbox for the verification link." status={result.status ?? result.message ?? flash.status}>
      <form className="flex flex-col gap-3" onSubmit={(event) => void resend(event)}>
        <AuthButton pending={pending}>{t('account.auth_pages.resend_email')}</AuthButton>
      </form>
      <Button variant="ghost" type="button" onClick={() => void logout()}>{t('account.auth_pages.log_out')}</Button>
    </AuthScreen>
  );
}

export function ActivatePage(): ReactNode {
  const auth = spaConfig().auth;
  const state = resultState(auth?.activate);
  const { token, failed } = useTurnstile('activate-turnstile');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [pending, setPending] = useState(false);
  const [result, setResult] = useState<AuthResult>({});

  if (state === 'expired' || result.activate === 'expired') {
    return <AuthScreen title={t('account.auth_pages.this_link_has_expired')} context="Ask your therapist to send a new activation link." />;
  }

  if (state === 'consumed' || result.activate === 'consumed') {
    return (
      <AuthScreen title={t('account.auth_pages.this_link_was_already_used')} context="Your account is already set up.">
        <Link to="/login">{t('account.auth_pages.log_in')}</Link>
      </AuthScreen>
    );
  }

  const submit = async (event: FormEvent): Promise<void> => {
    event.preventDefault();
    setPending(true);
    const next = await postAuth(`/activate/${auth?.token ?? ''}`, {
      password,
      password_confirmation: confirmation,
      'cf-turnstile-response': token,
    });
    setResult(next);
    setPending(false);
    followAuth(next);
  };

  const passwordError = firstError(result.errors, 'password');

  return (
    <AuthScreen title={t('account.auth_pages.set_up_your_account')} context="Choose a password to finish activating your account." error={passwordError !== '' ? passwordError : null}>
      <form className="flex flex-col gap-3" onSubmit={(event) => void submit(event)}>
        <Field id="password" label={t('account.auth_pages.password')} required error={passwordError !== '' ? passwordError : null}>
          <PasswordInput value={password} onChange={(event) => setPassword(event.target.value)} autoComplete="new-password" required />
        </Field>
        <Field id="password_confirmation" label={t('account.auth_pages.confirm_password')} required>
          <PasswordInput value={confirmation} onChange={(event) => setConfirmation(event.target.value)} autoComplete="new-password" required />
        </Field>
        <div id="activate-turnstile" />
        {failed ? <Alert tone="danger">{t('account.auth_pages.unable_to_verify_request_please_try_again')}</Alert> : null}
        <AuthButton pending={pending}>{t('account.auth_pages.activate_account')}</AuthButton>
      </form>
    </AuthScreen>
  );
}

function resultState(value: string | undefined): 'valid' | 'expired' | 'consumed' {
  return value === 'expired' || value === 'consumed' ? value : 'valid';
}
