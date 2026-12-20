import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { submitLogin, type LoginLockoutBody } from '../../lib/auth/login';
import { turnstileRenderOptions } from '../../lib/auth/turnstileOptions';
import { spaConfig } from '../../lib/spaConfig';
import { clearSessionUiPrefs } from '@/lib/uiPrefs/sessionStore';
import { useT } from '@/lib/i18n/I18nProvider';
import { directionOf, type Locale } from '@/lib/i18n/translator';
import { AuthLocale } from '@/components/auth/AuthLocale';
import { LoginView } from '@/components/auth/LoginView';
import { useAuthDocument } from '@/components/auth/useAuthDocument';
import './login.css';

/**
 * Login. Served at /login. Posts to Fortify POST /login.
 * Looks like production's login page (public/css/login.css); the look is Tailwind in components/auth, the .tl-login tokens and keyframes are in login.css.
 */

type TurnstileState = 'checking' | 'interactive' | 'ready' | 'failed';

type TurnstileStatus = '' | 'checking' | 'interactive' | 'expired' | 'failed';

type TurnstileApi = {
  render: (element: HTMLElement, options: Record<string, unknown>) => string;
  remove: (widgetId: string) => void;
};

declare global {
  interface Window {
    turnstile?: TurnstileApi;
  }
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

/** Cloudflare's widget language for the page language (it lists Arabic as ar-eg). */
function turnstileLanguage(locale: Locale): string {
  return locale === 'ar' ? 'ar-eg' : 'en';
}

/** Login follows the document locale the server set from the tl_locale cookie (see AuthLocale). */
export function LoginPage(): ReactNode {
  return <AuthLocale render={(locale) => <LoginScreen locale={locale} />} />;
}

function LoginScreen({ locale }: { locale: Locale }): ReactNode {
  const { t } = useT();
  const dir = directionOf(locale);
  const boot = spaConfig().login;
  // Off when the flag is false, or when there is no site key (disabled clears the key).
  // An empty key must not lock the form as "failed".
  const siteKeyRaw = spaConfig().turnstileSiteKey ?? '';
  const turnstileEnabled = spaConfig().turnstileEnabled !== false && siteKeyRaw !== '';
  const siteKey = turnstileEnabled ? siteKeyRaw : '';
  const widgetRef = useRef<HTMLDivElement>(null);

  const [email, setEmail] = useState(boot?.email ?? '');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [emailError, setEmailError] = useState('');
  const [passwordError, setPasswordError] = useState('');
  const [bannerError, setBannerError] = useState(boot?.error ?? '');
  const bannerStatus = boot?.status ?? '';
  const [submitting, setSubmitting] = useState(false);
  const [turnstileState, setTurnstileState] = useState<TurnstileState>(turnstileEnabled ? 'checking' : 'ready');
  const [turnstileStatus, setTurnstileStatus] = useState<TurnstileStatus>(turnstileEnabled ? 'checking' : '');
  const [turnstileToken, setTurnstileToken] = useState('');
  const [lockout, setLockout] = useState<LoginLockoutBody | null>(boot?.lockout && (boot.lockout.blocked || boot.lockout.seconds_remaining > 0) ? boot.lockout : null);

  const lockoutBlocked = lockout?.blocked === true;
  const lockoutSeconds = lockoutBlocked ? 0 : Math.max(0, lockout?.seconds_remaining ?? 0);
  const lockoutActive = lockoutBlocked || lockoutSeconds > 0;
  const buttonDisabled = submitting || turnstileState !== 'ready' || lockoutActive;

  useAuthDocument(locale, dir);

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

    // Any path to the login screen means the session is gone: drop short-lived UI prefs.
    clearSessionUiPrefs();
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

      widgetId = window.turnstile.render(element, {
        ...turnstileRenderOptions(siteKey, {
          onToken: (token) => {
            setTurnstileToken(token);
            setTurnstileState('ready');
            setTurnstileStatus('');
          },
          onInteractive: () => {
            setTurnstileState('interactive');
            setTurnstileStatus('interactive');
          },
          onChecking: () => {
            setTurnstileState('checking');
            setTurnstileStatus('checking');
          },
          onExpired: () => {
            setTurnstileToken('');
            setTurnstileState('checking');
            setTurnstileStatus('expired');
          },
          onFailed: () => {
            setTurnstileToken('');
            setTurnstileState('failed');
            setTurnstileStatus('failed');
          },
        }),
        language: turnstileLanguage(locale),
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
  }, [siteKey, locale]);

  function buttonLabel(): string {
    if (lockoutBlocked) {
      return t('account.login_page.contact_administrator');
    }

    if (lockoutSeconds > 0) {
      const time = formatCountdown(lockoutSeconds);

      return t('account.login_page.try_again_in', { time });
    }

    return t('account.login_page.sign_in');
  }

  function turnstileText(): string {
    switch (turnstileStatus) {
      case 'checking':
        return t('account.login_page.turnstile_checking');
      case 'interactive':
        return t('account.login_page.turnstile_interactive');
      case 'expired':
        return t('account.login_page.turnstile_expired');
      case 'failed':
        return t('account.login_page.turnstile_failed');
      default:
        return '';
    }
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
    <LoginView
      locale={locale}
      dir={dir}
      email={email}
      password={password}
      showPassword={showPassword}
      emailError={emailError}
      passwordError={passwordError}
      maintenanceNotice={spaConfig().maintenanceNotice ?? ''}
      bannerError={bannerError}
      bannerStatus={bannerStatus}
      submitting={submitting}
      buttonDisabled={buttonDisabled}
      buttonLabel={buttonLabel()}
      turnstileState={turnstileState}
      turnstile={turnstileEnabled ? { siteKey, text: turnstileText(), dummy: /^[123]x00000000000000000000/.test(siteKey) } : null}
      widgetRef={widgetRef}
      onEmailChange={(value) => {
        setEmail(value);
        setEmailError('');
      }}
      onPasswordChange={(value) => {
        setPassword(value);
        setPasswordError('');
      }}
      onTogglePassword={() => setShowPassword((current) => !current)}
      onSubmit={(event) => void onSubmit(event)}
    />
  );
}
