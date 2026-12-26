import type { FormEvent, ReactNode, RefObject } from 'react';
import { Link } from 'react-router-dom';
import { useT } from '@/lib/i18n/I18nProvider';
import { cn } from '@/lib/cn';
import type { Direction, Locale } from '@/lib/i18n/translator';
import { Icon, UserRoundIcon } from '@/components/common/icons';
import { LoginLockIcon } from '@/components/common/icons/custom/LoginIcons';
import { authFieldIconClass, authFormClass, authTextLinkClass } from './authClasses';
import { AuthField } from './AuthField';
import { AuthBanner, AuthHeader, AuthShell } from './AuthShell';
import { AuthSubmitButton } from './AuthSubmitButton';
import { AuthTurnstile } from './AuthTurnstile';

/** LoginPage owns the form state and the sign-in flow. */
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
    <AuthShell locale={locale} dir={dir} fit home>
      <AuthHeader title={t('account.login_page.sign_in_heading')} context={t('account.login_page.secure_access_for_therapists_and_patients')} />

      {props.maintenanceNotice !== '' ? <AuthBanner kind="notice">{props.maintenanceNotice}</AuthBanner> : null}
      {props.bannerError !== '' ? <AuthBanner kind="error">{props.bannerError}</AuthBanner> : null}
      {props.bannerStatus !== '' ? <AuthBanner kind="success">{props.bannerStatus}</AuthBanner> : null}

      <form id="loginForm" className={authFormClass} data-turnstile-state={props.turnstileState} onSubmit={props.onSubmit}>
        <AuthField
          hint={t('account.mobile.phone')}
          id="email"
          name="email"
          type="text"
          label={t('account.login_page.email_or_phone_number')}
          icon={<span className={authFieldIconClass}><Icon icon={UserRoundIcon} size="md" /></span>}
          value={props.email}
          dir={props.email === '' ? undefined : 'ltr'}
          placeholder={t('account.login_page.identifier_example')}
          autoCapitalize="none"
          spellCheck={false}
          autoComplete="username"
          required
          maxLength={255}
          error={props.emailError}
          onChange={(event) => props.onEmailChange(event.target.value)}
        />

        <div className="flex flex-col">
          <AuthField
            id="password"
            name="password"
            type={props.showPassword ? 'text' : 'password'}
            label={t('account.login_page.password')}
            icon={<LoginLockIcon className={authFieldIconClass} />}
            value={props.password}
            dir="ltr"
            autoComplete="current-password"
            required
            maxLength={255}
            error={props.passwordError}
            toggle={{ visible: props.showPassword, label: passwordToggleLabel, onClick: props.onTogglePassword }}
            onChange={(event) => props.onPasswordChange(event.target.value)}
          />
          <Link to="/forgot-password" className={cn(authTextLinkClass, 'self-end -mb-2 font-medium')}>
            {t('account.login_page.forgot_password')}
          </Link>
        </div>

        {turnstile !== null ? (
          <AuthTurnstile dummy={turnstile.dummy} text={turnstile.text} widgetRef={props.widgetRef} siteKey={turnstile.siteKey} statusId="turnstile-status" />
        ) : null}

        <AuthSubmitButton id="loginBtn" loading={props.submitting} disabled={props.buttonDisabled}>
          {props.buttonLabel}
        </AuthSubmitButton>
      </form>

      <footer className="tl-login__footer mt-5 border-t border-login-border/30 pt-4 text-center text-[0.8125rem] leading-snug text-login-text-muted upto-h-720:mt-4 upto-h-720:pt-3">
        <p className="text-balance">{t('account.login_page.account_access')}</p>
        <a href={`/${locale}/contact`} className={cn(authTextLinkClass, '-mb-2 font-medium')}>
          {t('account.login_page.contact_theralink')}
        </a>
      </footer>
    </AuthShell>
  );
}
