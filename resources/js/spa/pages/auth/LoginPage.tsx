import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { Field } from '../../components/form/Field';
import { Input } from '../../components/form/Input';
import { Button } from '../../components/ui/Button';
import { submitLogin, type LoginLockoutBody } from '../../lib/auth/login';
import { spaConfig } from '../../lib/spaConfig';
import { AuthScreen } from './AuthScreen';

/**
 * Login — React port of resources/views/auth/login.blade.php + public/js/login.js.
 * Served at /login. Posts to the existing Fortify POST /login.
 */

const TURNSTILE_TEXT = {
  checking: 'Checking that you are a person…',
  interactive: 'Please complete the check above to continue.',
  expired: 'The check ran out. Checking again…',
  failed:
    'We could not check that you are a person. Press Try again. If it keeps happening, check your connection and reload the page.',
};

type TurnstileState = 'checking' | 'interactive' | 'ready' | 'failed';

type TurnstileApi = {
  render: (element: HTMLElement, options: Record<string, unknown>) => string;
  remove: (widgetId: string) => void;
};

declare global {
  interface Window {
    turnstile?: TurnstileApi;
  }
}

function publicLocale(): 'en' | 'ar' {
  const match = document.cookie.match(/(?:^|; )tl_locale=([^;]*)/);
  return match?.[1] === 'ar' ? 'ar' : 'en';
}

function formatCountdown(totalSeconds: number): string {
  const seconds = Math.max(0, totalSeconds);
  const minutesPart = Math.floor(seconds / 60);
  const secondsPart = seconds % 60;

  return `${minutesPart}:${String(secondsPart).padStart(2, '0')}`;
}

function deviceTimezone(): string {
  try {
    return Intl.DateTimeFormat().resolvedOptions().timeZone;
  } catch {
    return '';
  }
}

function cspNonce(): string | undefined {
  return document.querySelector<HTMLMetaElement>('#theralink-csp-nonce')?.content || undefined;
}

function sessionGet(key: string): string | null {
  try {
    return sessionStorage.getItem(key);
  } catch {
    return null;
  }
}

function sessionSet(key: string, value: string): void {
  try {
    sessionStorage.setItem(key, value);
  } catch {
    // Private mode can reject storage; the in-memory submitting flag still blocks a double click.
  }
}

function sessionRemove(key: string): void {
  try {
    sessionStorage.removeItem(key);
  } catch {
    // Same as sessionSet.
  }
}

export function LoginPage(): ReactNode {
  const boot = spaConfig().login;
  const siteKey = spaConfig().turnstileSiteKey ?? '';
  const locale = publicLocale();
  const widgetRef = useRef<HTMLDivElement>(null);

  const [email, setEmail] = useState(boot?.email ?? '');
  const [password, setPassword] = useState('');
  const [passwordVisible, setPasswordVisible] = useState(false);
  const [emailError, setEmailError] = useState('');
  const [passwordError, setPasswordError] = useState('');
  const [bannerError, setBannerError] = useState(boot?.error ?? '');
  const bannerStatus = boot?.status ?? '';
  const [submitting, setSubmitting] = useState(false);
  const [turnstileState, setTurnstileState] = useState<TurnstileState>(siteKey === '' ? 'failed' : 'checking');
  const [turnstileStatus, setTurnstileStatus] = useState(siteKey === '' ? TURNSTILE_TEXT.failed : TURNSTILE_TEXT.checking);
  const [turnstileToken, setTurnstileToken] = useState('');
  const [lockout, setLockout] = useState<LoginLockoutBody | null>(boot?.lockout && (boot.lockout.blocked || boot.lockout.seconds_remaining > 0) ? boot.lockout : null);

  const lockoutBlocked = lockout?.blocked === true;
  const lockoutSeconds = lockoutBlocked ? 0 : Math.max(0, lockout?.seconds_remaining ?? 0);
  const lockoutActive = lockoutBlocked || lockoutSeconds > 0;
  const buttonDisabled = submitting || turnstileState !== 'ready' || lockoutActive;

  useEffect(() => {
    if (!lockoutActive || lockoutBlocked) {
      return;
    }

    const timer = window.setInterval(() => {
      setLockout((current) => {
        if (current === null || current.blocked) {
          return current;
        }

        const next = current.seconds_remaining - 1;

        if (next <= 0) {
          return null;
        }

        return { ...current, seconds_remaining: next };
      });
    }, 1000);

    return () => window.clearInterval(timer);
  }, [lockoutActive, lockoutBlocked]);

  useEffect(() => {
    const onPageShow = () => {
      sessionRemove('loginSubmitting');
      sessionRemove('tl-login-pending');
      setSubmitting(false);
    };

    window.addEventListener('pageshow', onPageShow);

    return () => window.removeEventListener('pageshow', onPageShow);
  }, []);

  useEffect(() => {
    const element = widgetRef.current;

    if (!element || siteKey === '') {
      return;
    }

    let cancelled = false;
    let widgetId: string | undefined;

    const render = () => {
      if (cancelled || !window.turnstile || widgetId) {
        return;
      }

      widgetId = window.turnstile.render(element, {
        sitekey: siteKey,
        callback: (token: string) => {
          setTurnstileToken(token);
          setTurnstileState('ready');
          setTurnstileStatus('');
        },
        'before-interactive-callback': () => {
          setTurnstileState('interactive');
          setTurnstileStatus(TURNSTILE_TEXT.interactive);
        },
        'after-interactive-callback': () => {
          setTurnstileState('checking');
          setTurnstileStatus(TURNSTILE_TEXT.checking);
        },
        'expired-callback': () => {
          setTurnstileToken('');
          setTurnstileState('checking');
          setTurnstileStatus(TURNSTILE_TEXT.expired);
        },
        'error-callback': () => {
          setTurnstileToken('');
          setTurnstileState('failed');
          setTurnstileStatus(TURNSTILE_TEXT.failed);
        },
        'timeout-callback': () => {
          setTurnstileToken('');
          setTurnstileState('failed');
          setTurnstileStatus(TURNSTILE_TEXT.failed);
        },
      });
    };

    if (window.turnstile) {
      render();
    } else {
      const existing = document.getElementById('tl-turnstile-api');

      if (existing instanceof HTMLScriptElement) {
        existing.addEventListener('load', render);
      } else {
        const script = document.createElement('script');
        script.id = 'tl-turnstile-api';
        script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
        script.async = true;
        const nonce = cspNonce();

        if (nonce) {
          script.nonce = nonce;
        }

        script.addEventListener('load', render);
        document.head.appendChild(script);
      }
    }

    return () => {
      cancelled = true;

      if (widgetId && window.turnstile) {
        window.turnstile.remove(widgetId);
      }
    };
  }, [siteKey]);

  function buttonLabel(): string {
    if (lockoutBlocked) {
      return 'Contact administrator';
    }

    if (lockoutSeconds > 0) {
      return `Try again in ${formatCountdown(lockoutSeconds)}`;
    }

    return 'Sign In';
  }

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (buttonDisabled || sessionGet('loginSubmitting') === '1') {
      return;
    }

    sessionSet('loginSubmitting', '1');
    sessionSet('tl-login-pending', '1');
    setSubmitting(true);
    setBannerError('');

    const result = await submitLogin({
      email,
      password,
      timezone: deviceTimezone(),
      screen_resolution: `${window.screen.width}x${window.screen.height}`,
      'cf-turnstile-response': turnstileToken,
    });

    if (result.ok) {
      window.location.assign(result.redirect);

      return;
    }

    sessionRemove('loginSubmitting');
    sessionRemove('tl-login-pending');
    setSubmitting(false);
    setEmailError(result.email ?? '');
    setPasswordError(result.password ?? '');

    if (!result.email && !result.password) {
      setBannerError(result.message);
    }

    if (result.lockout && (result.lockout.blocked || result.lockout.seconds_remaining > 0)) {
      setLockout(result.lockout);

      if (result.lockout.message) {
        setEmailError(result.lockout.message);
      }
    }
  }

  return (
    <AuthScreen
      title="Therapist Management System"
      context="Secure access for therapists and patients"
      status={bannerStatus !== '' ? bannerStatus : null}
      error={bannerError !== '' ? bannerError : null}
      beforeCard={
        <div className="flex w-full justify-start">
          <Button variant="ghost" type="button" size="sm" onClick={() => { window.location.assign(`/${locale}/home`); }}>
            Back to home
          </Button>
        </div>
      }
      footer={
        <>
          Accounts are created by clinic administrators.{' '}
          <a href={`/${locale}/contact`}>Contact</a> your administrator for access.
        </>
      }
    >
      <form id="loginForm" className="flex flex-col gap-3" data-turnstile-state={turnstileState} onSubmit={(event) => void onSubmit(event)}>
        <Field id="email" label="Email or Phone Number" required error={emailError !== '' ? emailError : null}>
          <Input
            type="text"
            name="email"
            value={email}
            placeholder="Email or phone number (+961...)"
            autoComplete="username"
            required
            maxLength={255}
            onChange={(event) => {
              setEmail(event.target.value);
              setEmailError('');
            }}
          />
        </Field>

        <Field id="password" label="Password" required error={passwordError !== '' ? passwordError : null}>
          <div className="flex w-full items-center gap-2">
            <Input
              type={passwordVisible ? 'text' : 'password'}
              name="password"
              value={password}
              placeholder="••••••••"
              autoComplete="current-password"
              required
              maxLength={255}
              onChange={(event) => {
                setPassword(event.target.value);
                setPasswordError('');
              }}
            />
            <Button
              variant="ghost"
              type="button"
              iconOnly
              size="sm"
              id="passwordToggle"
              aria-label={passwordVisible ? 'Hide password' : 'Show password'}
              title={passwordVisible ? 'Hide password' : 'Show password'}
              onClick={() => setPasswordVisible((visible) => !visible)}
            >
              {passwordVisible ? 'Hide' : 'Show'}
            </Button>
          </div>
        </Field>

        <div className="flex w-full justify-end">
          <Link to="/forgot-password">Forgot password?</Link>
        </div>

        <div className="flex w-full flex-col gap-2">
          <div ref={widgetRef} data-sitekey={siteKey} />
          {turnstileStatus !== '' ? (
            <p id="turnstile-status" role="status" aria-live="polite">
              {turnstileStatus}
            </p>
          ) : null}
        </div>

        <Button variant="primary" type="submit" id="loginBtn" disabled={buttonDisabled} busy={submitting} busyLabel="Signing in…">
          {buttonLabel()}
        </Button>
      </form>
    </AuthScreen>
  );
}
