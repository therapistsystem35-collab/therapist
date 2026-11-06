import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { Button } from '@/components/common/Button';
import { submitLogin, type LoginLockoutBody } from '../../lib/auth/login';
import { turnstileRenderOptions } from '../../lib/auth/turnstileOptions';
import { spaConfig } from '../../lib/spaConfig';
import { AuthScreen } from './AuthScreen';
import { t } from '@/lib/i18n/t';

/**
 * Login. Served at /login. Posts to Fortify POST /login.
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
  // Off when the flag is false, or when there is no site key (disabled clears the key).
  // An empty key must not lock the form as "failed".
  const siteKeyRaw = spaConfig().turnstileSiteKey ?? '';
  const turnstileEnabled = spaConfig().turnstileEnabled !== false && siteKeyRaw !== '';
  const siteKey = turnstileEnabled ? siteKeyRaw : '';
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
  const [turnstileState, setTurnstileState] = useState<TurnstileState>(turnstileEnabled ? 'checking' : 'ready');
  const [turnstileStatus, setTurnstileStatus] = useState(turnstileEnabled ? TURNSTILE_TEXT.checking : '');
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
    // Successful login sets these then navigates away without clearing. Same-tab
    // logout → /login remounts this page without a pageshow, so the flags would
    // otherwise block every submit until a new tab (fresh sessionStorage).
    const clearBusy = () => {
      sessionRemove('authFormBusy');
      sessionRemove('tl-auth-form-pending');
      sessionRemove('tl-auth-pending');
      setSubmitting(false);
    };

    clearBusy();
    window.addEventListener('pageshow', clearBusy);

    return () => window.removeEventListener('pageshow', clearBusy);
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

      widgetId = window.turnstile.render(
        element,
        turnstileRenderOptions(siteKey, {
          onToken: (token) => {
            setTurnstileToken(token);
            setTurnstileState('ready');
            setTurnstileStatus('');
          },
          onInteractive: () => {
            setTurnstileState('interactive');
            setTurnstileStatus(TURNSTILE_TEXT.interactive);
          },
          onChecking: () => {
            setTurnstileState('checking');
            setTurnstileStatus(TURNSTILE_TEXT.checking);
          },
          onExpired: () => {
            setTurnstileToken('');
            setTurnstileState('checking');
            setTurnstileStatus(TURNSTILE_TEXT.expired);
          },
          onFailed: () => {
            setTurnstileToken('');
            setTurnstileState('failed');
            setTurnstileStatus(TURNSTILE_TEXT.failed);
          },
        }),
      );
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

    if (buttonDisabled || sessionGet('authFormBusy') === '1') {
      return;
    }

    sessionSet('authFormBusy', '1');
    sessionSet('tl-auth-form-pending', '1');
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

    sessionRemove('authFormBusy');
    sessionRemove('tl-auth-form-pending');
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
      title={t('account.login_page.therapist_management_system')}
      context="Secure access for therapists and patients"
      status={bannerStatus !== '' ? bannerStatus : null}
      error={bannerError !== '' ? bannerError : null}
      beforeCard={
        <div className="flex w-full justify-start">
          <Button variant="ghost" type="button" size="sm" onClick={() => { window.location.assign(`/${locale}/home`); }}>{t('account.login_page.back_to_home')}</Button>
        </div>
      }
      footer={
        <>{t('account.login_page.accounts_are_created_by_clinic')}{' '}
          <a href={`/${locale}/contact`}>{t('account.login_page.contact')}</a>{t('account.login_page.your_administrator_for_access')}</>
      }
    >
      <form id="loginForm" className="flex flex-col gap-3" data-turnstile-state={turnstileState} onSubmit={(event) => void onSubmit(event)}>
        <Field id="email" label={t('account.login_page.email_or_phone_number')} required error={emailError !== '' ? emailError : null}>
          <Input
            type="text"
            name="email"
            value={email}
            placeholder={t('account.login_page.email_or_phone_number_961')}
            autoComplete="username"
            required
            maxLength={255}
            onChange={(event) => {
              setEmail(event.target.value);
              setEmailError('');
            }}
          />
        </Field>

        <Field id="password" label={t('account.login_page.password')} required error={passwordError !== '' ? passwordError : null}>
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
              aria-label={passwordVisible ? t('account.login_page.hide_password') : t('account.login_page.show_password')}
              title={passwordVisible ? t('account.login_page.hide_password') : t('account.login_page.show_password')}
              onClick={() => setPasswordVisible((visible) => !visible)}
            >
              {passwordVisible ? t('account.login_page.hide') : t('account.login_page.show')}
            </Button>
          </div>
        </Field>

        <div className="flex w-full justify-end">
          <Link to="/forgot-password">{t('account.login_page.forgot_password')}</Link>
        </div>

        {turnstileEnabled ? (
          <div className="flex w-full flex-col gap-2">
            <div ref={widgetRef} data-sitekey={siteKey} />
            {turnstileStatus !== '' ? (
              <p id="turnstile-status" role="status" aria-live="polite">
                {turnstileStatus}
              </p>
            ) : null}
          </div>
        ) : null}

        <Button variant="primary" type="submit" id="loginBtn" disabled={buttonDisabled} busy={submitting} busyLabel={t('account.login_page.signing_in')}>
          {buttonLabel()}
        </Button>
      </form>
    </AuthScreen>
  );
}
