import type { FormEvent, ReactNode, RefObject } from 'react';
import { Link } from 'react-router-dom';
import { useT } from '@/lib/i18n/I18nProvider';
import type { Direction, Locale } from '@/lib/i18n/translator';
import { LoginLockIcon, LoginMailIcon } from '@/components/common/icons/custom/LoginIcons';
import { AuthField } from './AuthField';
import { AuthBanner, AuthHeader, AuthShell } from './AuthShell';
import { AuthSubmitButton } from './AuthSubmitButton';

/**
 * The login screen as production draws it (public/css/login.css, scoped under .tl-login; the
 * stylesheet is imported by pages/auth/LoginPage). Presentational: LoginPage owns the state and the sign-in flow.
 */
export interface LoginViewProps {
  locale: Locale;
  dir: Direction;
  email: string;
  password: string;
  showPassword: boolean;
  emailError: string;
  passwordError: string;
  /** Server text shown while maintenance mode blocks sign-in; empty when off. */
  maintenanceNotice: string;
  bannerError: string;
  bannerStatus: string;
  submitting: boolean;
  buttonDisabled: boolean;
  buttonLabel: string;
  turnstileState: string;
  /** null when Turnstile is off. `dummy` is a Cloudflare test key (its "for testing only" strip is clipped). */
  turnstile: { siteKey: string; text: string; dummy: boolean } | null;
  /** The element Turnstile renders into (used when `turnstile` is set). */
  widgetRef: RefObject<HTMLDivElement | null>;
  onEmailChange: (value: string) => void;
  onPasswordChange: (value: string) => void;
  onTogglePassword: () => void;
  onSubmit: (event: FormEvent<HTMLFormElement>) => void;
}

export function LoginView(props: LoginViewProps): ReactNode {
  const { t } = useT();
  const { locale, dir, turnstile } = props;
  const passwordToggleLabel = props.showPassword ? t('account.login_page.hide_password') : t('account.login_page.show_password');

  return (
    <AuthShell locale={locale} dir={dir} fit home srHeading={t('account.login_page.sign_in_heading')}>
      <AuthHeader tagline={t('account.login_page.therapist_management_system')} context={t('account.login_page.secure_access_for_therapists_and_patients')} />

      {props.maintenanceNotice !== '' ? <AuthBanner kind="notice">{props.maintenanceNotice}</AuthBanner> : null}
      {props.bannerError !== '' ? <AuthBanner kind="error">{props.bannerError}</AuthBanner> : null}
      {props.bannerStatus !== '' ? <AuthBanner kind="success">{props.bannerStatus}</AuthBanner> : null}

      <form id="loginForm" className="tl-login__form" data-turnstile-state={props.turnstileState} onSubmit={props.onSubmit}>
        <AuthField
          id="email"
          name="email"
          type="text"
          label={t('account.login_page.email_or_phone_number')}
          icon={<LoginMailIcon className="tl-login__icon" />}
          value={props.email}
          dir={props.email === '' ? undefined : 'ltr'}
          placeholder={t('account.login_page.email_or_phone_number_961')}
          autoComplete="username"
          required
          maxLength={255}
          error={props.emailError}
          onChange={(event) => props.onEmailChange(event.target.value)}
        />

        <AuthField
          id="password"
          name="password"
          type={props.showPassword ? 'text' : 'password'}
          label={t('account.login_page.password')}
          icon={<LoginLockIcon className="tl-login__icon" />}
          value={props.password}
          dir="ltr"
          placeholder="••••••••"
          autoComplete="current-password"
          required
          maxLength={255}
          error={props.passwordError}
          toggle={{ visible: props.showPassword, label: passwordToggleLabel, onClick: props.onTogglePassword }}
          errorEnd={
            <Link to="/forgot-password" className="tl-login__forgot">
              {t('account.login_page.forgot_password')}
            </Link>
          }
          onChange={(event) => props.onPasswordChange(event.target.value)}
        />

        {turnstile !== null ? (
          <div className={`tl-login__turnstile${turnstile.dummy ? ' tl-login__turnstile--dummy-key' : ''}`}>
            <div>
              <div ref={props.widgetRef} className="cf-turnstile" data-sitekey={turnstile.siteKey} />
            </div>
            <span id="turnstile-status" className="tl-login__turnstile-status" aria-live="polite" role="status">
              {turnstile.text}
            </span>
          </div>
        ) : null}

        <AuthSubmitButton id="loginBtn" loading={props.submitting} disabled={props.buttonDisabled}>
          {props.buttonLabel}
        </AuthSubmitButton>
      </form>

      <p className="tl-login__footer">
        {t('account.login_page.accounts_are_created_by_clinic')}{' '}
        <a href={`/${locale}/contact`} className="tl-login__footer-link">
          {t('account.login_page.contact')}
        </a>
        {t('account.login_page.your_administrator_for_access')}
      </p>
    </AuthShell>
  );
}
