import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { HeartbeatLoader } from '../../components/loading/HeartbeatLoader';
import { CssGate } from '../../components/loading/CssGate';
import { submitLogin, type LoginLockoutBody } from '../../lib/auth/login';
import { spaConfig } from '../../lib/spaConfig';
import { usePageStyles } from '../../lib/styles/usePageStyles';

/**
 * Login — React port of resources/views/auth/login.blade.php + public/js/login.js.
 * Served at /next/login. Posts to the existing Fortify POST /login.
 */

const LOGIN_CSS = [
  'css/login.css',
  'css/filament/page-loader.css',
  'css/filament/loading.css',
  'css/heartbeat-loader.css',
];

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

export function LoginPage() {
  const stylesReady = usePageStyles({ page: LOGIN_CSS });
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

  const dummyKey = /^[123]x00000000000000000000/.test(siteKey);

  return (
    <>
      <CssGate state={stylesReady ? 'hidden' : 'active'} />
      <div className="login-page login-page--fit-viewport">
        <a href={`/${locale}/home`} className="login-page-home-btn">
          <svg className="login-page-home-btn__icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M3 10.5 12 3l9 7.5" />
            <path d="M5 9.5V20a1 1 0 0 0 1 1h4v-5h4v5h4a1 1 0 0 0 1-1V9.5" />
          </svg>
          <span>Back to home</span>
        </a>
        <div className="login-card">
          <header className="login-card__header">
            <div className="login-card__logo-wrap">
              <img src="/Images/Logo-dashboards.webp" alt="TheraLink Logo" className="login-card__logo" width={703} height={497} />
            </div>
            <p className="login-card__tagline">Therapist Management System</p>
            <p className="login-card__context">Secure access for therapists and patients</p>
          </header>

          {bannerError !== '' ? <div className="login-error">{bannerError}</div> : null}
          {bannerStatus !== '' ? <div className="login-success">{bannerStatus}</div> : null}

          <form className="login-form" id="loginForm" data-turnstile-state={turnstileState} onSubmit={onSubmit}>
            <div className="form-group">
              <label className="form-label" htmlFor="email">
                Email or Phone Number
              </label>
              <div className="form-input-wrap form-input-wrap--icon">
                <svg className="form-input-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                  <path d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" />
                </svg>
                <input
                  type="text"
                  id="email"
                  name="email"
                  value={email}
                  className={emailError !== '' ? 'form-input form-input--error' : 'form-input'}
                  placeholder="Email or phone number (+961...)"
                  autoComplete="username"
                  required
                  maxLength={255}
                  onChange={(event) => {
                    setEmail(event.target.value);
                    setEmailError('');
                  }}
                />
              </div>
              <span className="form-error" id="emailError" aria-live="polite">
                {emailError}
              </span>
            </div>

            <div className="form-group">
              <label className="form-label" htmlFor="password">
                Password
              </label>
              <div className="form-input-wrap form-input-wrap--password form-input-wrap--icon">
                <svg className="form-input-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                  <path d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                </svg>
                <input
                  type={passwordVisible ? 'text' : 'password'}
                  id="password"
                  name="password"
                  value={password}
                  className={passwordError !== '' ? 'form-input form-input--error' : 'form-input'}
                  placeholder="••••••••"
                  autoComplete="current-password"
                  required
                  maxLength={255}
                  onChange={(event) => {
                    setPassword(event.target.value);
                    setPasswordError('');
                  }}
                />
                <button
                  type="button"
                  className={passwordVisible ? 'form-input-toggle is-visible' : 'form-input-toggle'}
                  id="passwordToggle"
                  aria-label={passwordVisible ? 'Hide password' : 'Show password'}
                  title={passwordVisible ? 'Hide password' : 'Show password'}
                  onClick={() => setPasswordVisible((visible) => !visible)}
                >
                  <svg className="form-input-toggle__icon form-input-toggle__icon--show" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                    <circle cx="12" cy="12" r="3" />
                  </svg>
                  <svg className="form-input-toggle__icon form-input-toggle__icon--hide" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                    <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24" />
                    <line x1="1" y1="1" x2="23" y2="23" />
                  </svg>
                </button>
              </div>
              <div className="form-row form-row--forgot">
                <span className="form-error" id="passwordError" aria-live="polite">
                  {passwordError}
                </span>
                <Link to="/forgot-password" className="forgot-link">
                  Forgot password?
                </Link>
              </div>
            </div>

            <div className={dummyKey ? 'turnstile-field turnstile-field--dummy-key' : 'turnstile-field'}>
              <div ref={widgetRef} className="cf-turnstile" data-sitekey={siteKey} />
              <span id="turnstile-status" className="turnstile-status-text" aria-live="polite" role="status">
                {turnstileStatus}
              </span>
            </div>

            <button
              type="submit"
              className={submitting ? 'login-button is-loading' : 'login-button'}
              id="loginBtn"
              disabled={buttonDisabled}
              aria-busy={submitting ? 'true' : undefined}
              data-lockout-active={lockoutActive ? 'true' : 'false'}
              data-lockout-blocked={lockoutBlocked ? 'true' : 'false'}
              data-lockout-seconds={String(lockoutSeconds)}
            >
              <span className="login-button__inner">
                <span className="login-button__label" data-submit-label hidden={submitting}>
                  <span className="login-button__text">{buttonLabel()}</span>
                </span>
                <span className="login-button__loader" data-submit-loader hidden={!submitting}>
                  <HeartbeatLoader size="md" variant="on-primary" />
                </span>
              </span>
            </button>
          </form>

          <p className="login-footer">
            Accounts are created by clinic administrators. <a href={`/${locale}/contact`} className="login-footer__link">Contact</a> your administrator for access.
          </p>
        </div>
      </div>
    </>
  );
}
