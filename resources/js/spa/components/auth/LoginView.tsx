import type { FormEvent, ReactNode, RefObject } from 'react';
import { Link } from 'react-router-dom';
import { useT } from '@/lib/i18n/I18nProvider';
import { cn } from '@/lib/cn';
import type { Direction, Locale } from '@/lib/i18n/translator';
import { LoginLockIcon, LoginMailIcon } from '@/components/common/icons/custom/LoginIcons';
import { authFieldIconClass, authFooterClass, authFooterLinkClass, authFormClass, authTextLinkClass } from './authClasses';
import { AuthField } from './AuthField';
import { AuthBanner, AuthHeader, AuthShell } from './AuthShell';
import { AuthSubmitButton } from './AuthSubmitButton';
import { AuthTurnstile } from './AuthTurnstile';

/**
 * The login screen as production draws it (public/css/login.css, ported to Tailwind; the .tl-login tokens are in
 * pages/auth/login.css, imported by pages/auth/LoginPage). Presentational: LoginPage owns the state and the sign-in flow.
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
      <AuthHeader tagline={t('account.login_page.sign_in_heading')} context={t('account.login_page.secure_access_for_therapists_and_patients')} />

      {props.maintenanceNotice !== '' ? <AuthBanner kind="notice">{props.maintenanceNotice}</AuthBanner> : null}
      {props.bannerError !== '' ? <AuthBanner kind="error">{props.bannerError}</AuthBanner> : null}
      {props.bannerStatus !== '' ? <AuthBanner kind="success">{props.bannerStatus}</AuthBanner> : null}

      <form id="loginForm" className={authFormClass} data-turnstile-state={props.turnstileState} onSubmit={props.onSubmit}>
        <AuthField
          aria-describedby="auth-identifier"
          id="email"
          name="email"
          type="text"
          label={t('account.login_page.email_or_phone_number')}
          icon={<LoginMailIcon className={authFieldIconClass} />}
          value={props.email}
          dir={props.email === '' ? undefined : 'ltr'}
          placeholder={t('account.login_page.email_or_phone_number')}
          autoComplete="username"
          required
          maxLength={255}
          error={props.emailError}
          onChange={(event) => props.onEmailChange(event.target.value)}
        />

        <p id="auth-identifier" className="text-sm text-slate-600">{t('account.mobile.phone')}</p>
        <AuthField
          id="password"
          name="password"
          type={props.showPassword ? 'text' : 'password'}
          label={t('account.login_page.password')}
          icon={<LoginLockIcon className={authFieldIconClass} />}
          value={props.password}
          dir="ltr"
          placeholder="••••••••"
          autoComplete="current-password"
          required
          maxLength={255}
          error={props.passwordError}
          toggle={{ visible: props.showPassword, label: passwordToggleLabel, onClick: props.onTogglePassword }}
          errorEnd={
            <Link to="/forgot-password" className={authTextLinkClass}>
              {t('account.login_page.forgot_password')}
            </Link>
          }
          onChange={(event) => props.onPasswordChange(event.target.value)}
        />

        {turnstile !== null ? (
          <AuthTurnstile dummy={turnstile.dummy} text={turnstile.text} widgetRef={props.widgetRef} siteKey={turnstile.siteKey} statusId="turnstile-status" />
        ) : null}

        <AuthSubmitButton id="loginBtn" loading={props.submitting} disabled={props.buttonDisabled}>
          {props.buttonLabel}
        </AuthSubmitButton>
      </form>

      <p className={cn('tl-login__footer', authFooterClass)}>
        {t('account.login_page.accounts_are_created_by_clinic')}{' '}
        <a href={`/${locale}/contact`} className={authFooterLinkClass}>
          {t('account.login_page.contact')}
        </a>
        {t('account.login_page.your_administrator_for_access')}
      </p>
    </AuthShell>
  );
}
