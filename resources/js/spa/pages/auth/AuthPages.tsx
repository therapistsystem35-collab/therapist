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
import { useT } from '@/lib/i18n/I18nProvider';
import { directionOf, type Locale } from '@/lib/i18n/translator';
import { AuthLocale } from '@/components/auth/AuthLocale';
import { ForgotPasswordView, ResetPasswordView, VerifyResetOtpView } from '@/components/auth/RecoveryViews';
import { useAuthDocument } from '@/components/auth/useAuthDocument';
import './login.css';

function useFlash(): { status: string | null; error: string | null; errors: Record<string, string[]> } {
  const auth = spaConfig().auth;

  return {
    status: auth?.status ?? null,
    error: auth?.error ?? null,
    errors: auth?.errors ?? {},
  };
}

/** A server error that no field of the form owns shows as the banner, like the Blade views' `$errors->first()`. */
function strayError(errors: Record<string, string[]>, owned: string[]): string {
  const key = Object.keys(errors).find((name) => !owned.includes(name) && (errors[name]?.length ?? 0) > 0);

  return key === undefined ? '' : (errors[key]?.[0] ?? '');
}

export function ForgotPasswordPage(): ReactNode {
  return <AuthLocale render={(locale) => <ForgotPasswordScreen locale={locale} />} />;
}

function ForgotPasswordScreen({ locale }: { locale: Locale }): ReactNode {
  const { t: translate } = useT();
  const dir = directionOf(locale);
  useAuthDocument(locale, dir);
  const flash = useFlash();
  const { token, failed } = useTurnstile('forgot-turnstile');
  const [input, setInput] = useState(spaConfig().auth?.old.input ?? '');
  const [pending, setPending] = useState(false);
  const [result, setResult] = useState<AuthResult>({});
  const siteKey = spaConfig().turnstileSiteKey ?? '';
  const turnstileOn = spaConfig().turnstileEnabled !== false && siteKey !== '';

  const submit = async (event: FormEvent): Promise<void> => {
    event.preventDefault();
    setPending(true);

    const next = await postAuth('/forgot-password', { input, 'cf-turnstile-response': token });
    setResult(next);
    setPending(false);
    followAuth(next);
  };

  const errors = result.errors ?? flash.errors;

  return (
    <ForgotPasswordView
      locale={locale}
      dir={dir}
      bannerStatus={result.status ?? flash.status ?? ''}
      bannerError={result.error ?? flash.error ?? strayError(errors, ['input'])}
      input={input}
      inputError={firstError(errors, 'input')}
      pending={pending}
      turnstile={turnstileOn ? { elementId: 'forgot-turnstile', text: failed ? translate('account.auth_pages.unable_to_verify_request_please_try_again') : '', dummy: /^[123]x00000000000000000000/.test(siteKey) } : null}
      onInputChange={setInput}
      onSubmit={(event) => void submit(event)}
    />
  );
}

export function VerifyResetOtpPage(): ReactNode {
  return <AuthLocale render={(locale) => <VerifyResetOtpScreen locale={locale} />} />;
}

function VerifyResetOtpScreen({ locale }: { locale: Locale }): ReactNode {
  const dir = directionOf(locale);
  useAuthDocument(locale, dir);
  const flash = useFlash();
  const [otp, setOtp] = useState('');
  const [pending, setPending] = useState<'verify' | 'resend' | null>(null);
  const [result, setResult] = useState<AuthResult>({});

  const submit = async (event: FormEvent): Promise<void> => {
    event.preventDefault();
    setPending('verify');
    const next = await postAuth('/verify-reset-otp', { otp });
    setResult(next);
    setPending(null);
    followAuth(next);
  };

  const resend = async (event: FormEvent): Promise<void> => {
    event.preventDefault();
    setPending('resend');
    const next = await postAuth('/verify-reset-otp/resend', {});
    setResult(next);
    setPending(null);
    followAuth(next);
  };

  const errors = result.errors ?? flash.errors;

  return (
    <VerifyResetOtpView
      locale={locale}
      dir={dir}
      bannerStatus={result.status ?? flash.status ?? ''}
      bannerError={result.error ?? flash.error ?? strayError(errors, ['otp'])}
      otp={otp}
      otpError={firstError(errors, 'otp')}
      pending={pending}
      onOtpChange={setOtp}
      onSubmit={(event) => void submit(event)}
      onResend={(event) => void resend(event)}
    />
  );
}

export function ResetPasswordPage(): ReactNode {
  return <AuthLocale render={(locale) => <ResetPasswordScreen locale={locale} />} />;
}

function ResetPasswordScreen({ locale }: { locale: Locale }): ReactNode {
  const dir = directionOf(locale);
  useAuthDocument(locale, dir);
  const flash = useFlash();
  const auth = spaConfig().auth;
  // The address travels with the link; production keeps it in a hidden field.
  const email = auth?.email ?? auth?.old.email ?? '';
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [showConfirmation, setShowConfirmation] = useState(false);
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

  const errors = result.errors ?? flash.errors;

  return (
    <ResetPasswordView
      locale={locale}
      dir={dir}
      bannerStatus={result.status ?? flash.status ?? ''}
      bannerError={result.error ?? strayError(errors, ['password', 'password_confirmation'])}
      password={password}
      confirmation={confirmation}
      showPassword={showPassword}
      showConfirmation={showConfirmation}
      passwordError={firstError(errors, 'password')}
      confirmationError={firstError(errors, 'password_confirmation')}
      pending={pending}
      onPasswordChange={setPassword}
      onConfirmationChange={setConfirmation}
      onTogglePassword={() => setShowPassword((value) => !value)}
      onToggleConfirmation={() => setShowConfirmation((value) => !value)}
      onSubmit={(event) => void submit(event)}
    />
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
