import { useState, type FormEvent, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { Field } from '../../components/form/Field';
import { Input } from '../../components/form/Input';
import { Alert } from '../../components/ui/Alert';
import { Button } from '../../components/ui/Button';
import { followAuth, postAuth, type AuthResult } from '../../lib/auth/postAuth';
import { spaConfig } from '../../lib/spaConfig';
import { AuthButton, AuthScreen, firstError, useTurnstile } from './AuthScreen';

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
    <AuthScreen title="Forgot Password" context="Enter your phone number or email address" status={result.status ?? flash.status} error={error}>
      <form className="flex flex-col gap-3" onSubmit={(event) => void submit(event)}>
        <Field id="input" label="Phone or email" required error={fieldError !== '' ? fieldError : null}>
          <Input name="input" value={input} onChange={(event) => setInput(event.target.value)} autoComplete="username" required />
        </Field>
        <div id="forgot-turnstile" />
        {failed ? <Alert tone="danger">Unable to verify request. Please try again.</Alert> : null}
        <AuthButton pending={pending}>Send Code</AuthButton>
        <Link to="/login">Back to login</Link>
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
    <AuthScreen title="Enter the code" context="We sent a code if an account exists." status={result.status ?? flash.status} error={result.error ?? flash.error}>
      <form className="flex flex-col gap-3" onSubmit={(event) => void submit(event)}>
        <Field id="otp" label="Code" required error={otpError !== '' ? otpError : null}>
          <Input name="otp" inputMode="numeric" autoComplete="one-time-code" value={otp} onChange={(event) => setOtp(event.target.value)} required />
        </Field>
        <AuthButton pending={pending}>Verify</AuthButton>
      </form>
      <Button variant="ghost" type="button" disabled={pending} onClick={() => void resend()}>
        Resend code
      </Button>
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
    <AuthScreen title="Choose a new password" error={result.error} status={result.status}>
      <form className="flex flex-col gap-3" onSubmit={(event) => void submit(event)}>
        <Field id="email" label="Email" required error={emailError !== '' ? emailError : null}>
          <Input type="email" value={email} onChange={(event) => setEmail(event.target.value)} required />
        </Field>
        <Field id="password" label="New password" required error={passwordError !== '' ? passwordError : null}>
          <Input type="password" value={password} onChange={(event) => setPassword(event.target.value)} autoComplete="new-password" required />
        </Field>
        <Field id="password_confirmation" label="Confirm password" required>
          <Input type="password" value={confirmation} onChange={(event) => setConfirmation(event.target.value)} autoComplete="new-password" required />
        </Field>
        <AuthButton pending={pending}>Save password</AuthButton>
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
    <AuthScreen title="Two-factor authentication" context={recovery ? 'Enter a recovery code' : 'Enter the code from your authenticator app'} error={result.error ?? fieldError}>
      <form className="flex flex-col gap-3" onSubmit={(event) => void submit(event)}>
        <Field id="code" label={recovery ? 'Recovery code' : 'Code'} required error={fieldError !== '' ? fieldError : null}>
          <Input value={code} onChange={(event) => setCode(event.target.value)} autoComplete="one-time-code" required />
        </Field>
        <AuthButton pending={pending}>Continue</AuthButton>
      </form>
      <Button
        variant="ghost"
        type="button"
        onClick={() => {
          setRecovery((value) => !value);
          setCode('');
        }}
      >
        {recovery ? 'Use an authentication code' : 'Use a recovery code'}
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
    <AuthScreen title="Confirm password" context="Please confirm your password to continue." error={passwordError !== '' ? passwordError : null}>
      <form className="flex flex-col gap-3" onSubmit={(event) => void submit(event)}>
        <Field id="password" label="Password" required error={passwordError !== '' ? passwordError : null}>
          <Input type="password" value={password} onChange={(event) => setPassword(event.target.value)} autoComplete="current-password" required />
        </Field>
        <AuthButton pending={pending}>Confirm</AuthButton>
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
    await postAuth('/logout', {});
    window.location.assign('/login');
  };

  return (
    <AuthScreen title="Verify your email" context="Check your inbox for the verification link." status={result.status ?? result.message ?? flash.status}>
      <form className="flex flex-col gap-3" onSubmit={(event) => void resend(event)}>
        <AuthButton pending={pending}>Resend email</AuthButton>
      </form>
      <Button variant="ghost" type="button" onClick={() => void logout()}>
        Log out
      </Button>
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
    return <AuthScreen title="This link has expired" context="Ask your therapist to send a new activation link." />;
  }

  if (state === 'consumed' || result.activate === 'consumed') {
    return (
      <AuthScreen title="This link was already used" context="Your account is already set up.">
        <Link to="/login">Log in</Link>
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
    <AuthScreen title="Set up your account" context="Choose a password to finish activating your account." error={passwordError !== '' ? passwordError : null}>
      <form className="flex flex-col gap-3" onSubmit={(event) => void submit(event)}>
        <Field id="password" label="Password" required error={passwordError !== '' ? passwordError : null}>
          <Input type="password" value={password} onChange={(event) => setPassword(event.target.value)} autoComplete="new-password" required />
        </Field>
        <Field id="password_confirmation" label="Confirm password" required>
          <Input type="password" value={confirmation} onChange={(event) => setConfirmation(event.target.value)} autoComplete="new-password" required />
        </Field>
        <div id="activate-turnstile" />
        {failed ? <Alert tone="danger">Unable to verify request. Please try again.</Alert> : null}
        <AuthButton pending={pending}>Activate account</AuthButton>
      </form>
    </AuthScreen>
  );
}

function resultState(value: string | undefined): 'valid' | 'expired' | 'consumed' {
  return value === 'expired' || value === 'consumed' ? value : 'valid';
}
