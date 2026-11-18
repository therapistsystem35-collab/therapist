import type { FormEvent, ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { useT } from '@/lib/i18n/I18nProvider';
import type { Direction, Locale } from '@/lib/i18n/translator';
import { LoginMailIcon } from '@/components/common/icons/custom/LoginIcons';
import { AuthField } from './AuthField';
import { AuthBanner, AuthHeader, AuthShell } from './AuthShell';
import { AuthSubmitButton } from './AuthSubmitButton';

/**
 * The password-recovery screens as production draws them (resources/views/auth/forgot-password,
 * verify-reset-otp and reset-password, styled by public/css/login.css). Presentational:
 * pages/auth/AuthPages owns the state and the requests.
 */
interface ScreenProps {
  locale: Locale;
  dir: Direction;
  bannerStatus: string;
  bannerError: string;
}

function Banners({ bannerStatus, bannerError }: Pick<ScreenProps, 'bannerStatus' | 'bannerError'>): ReactNode {
  return (
    <>
      {bannerStatus !== '' ? <AuthBanner kind="success">{bannerStatus}</AuthBanner> : null}
      {bannerError !== '' ? <AuthBanner kind="error">{bannerError}</AuthBanner> : null}
    </>
  );
}

export interface ForgotPasswordViewProps extends ScreenProps {
  input: string;
  inputError: string;
  pending: boolean;
  /** null when Turnstile is off. */
  turnstile: { elementId: string; text: string; dummy: boolean } | null;
  onInputChange: (value: string) => void;
  onSubmit: (event: FormEvent<HTMLFormElement>) => void;
}

export function ForgotPasswordView(props: ForgotPasswordViewProps): ReactNode {
  const { t } = useT();
  const { turnstile } = props;

  return (
    <AuthShell locale={props.locale} dir={props.dir}>
      <AuthHeader title={t('account.recovery_pages.forgot_title')} context={t('account.recovery_pages.forgot_context')} />
      <Banners bannerStatus={props.bannerStatus} bannerError={props.bannerError} />

      <form className="tl-login__form" onSubmit={props.onSubmit}>
        <AuthField
          id="input"
          name="input"
          type="text"
          label={t('account.recovery_pages.phone_or_email')}
          icon={<LoginMailIcon className="tl-login__icon" />}
          value={props.input}
          dir={props.input === '' ? undefined : 'ltr'}
          placeholder={t('account.recovery_pages.phone_or_email_placeholder')}
          autoComplete="username"
          required
          focusOnMount
          maxLength={80}
          error={props.inputError}
          onChange={(event) => props.onInputChange(event.target.value)}
        />

        {turnstile !== null ? (
          <div className={`tl-login__turnstile${turnstile.dummy ? ' tl-login__turnstile--dummy-key' : ''}`}>
            <div>
              <div id={turnstile.elementId} className="cf-turnstile" />
            </div>
            <span className="tl-login__turnstile-status" aria-live="polite" role="status">
              {turnstile.text}
            </span>
          </div>
        ) : null}

        <AuthSubmitButton loading={props.pending} disabled={props.pending}>
          {t('account.recovery_pages.send_code')}
        </AuthSubmitButton>
      </form>

      <p className="tl-login__footer">
        <Link to="/login" className="tl-login__link">
          {t('account.recovery_pages.back_to_login')}
        </Link>
      </p>
    </AuthShell>
  );
}

export interface VerifyResetOtpViewProps extends ScreenProps {
  otp: string;
  otpError: string;
  /** Which request is in flight; both buttons stay disabled meanwhile. */
  pending: 'verify' | 'resend' | null;
  onOtpChange: (value: string) => void;
  onSubmit: (event: FormEvent<HTMLFormElement>) => void;
  onResend: (event: FormEvent<HTMLFormElement>) => void;
}

export function VerifyResetOtpView(props: VerifyResetOtpViewProps): ReactNode {
  const { t } = useT();

  return (
    <AuthShell locale={props.locale} dir={props.dir}>
      <AuthHeader title={t('account.recovery_pages.otp_title')} context={t('account.recovery_pages.otp_context')} />
      <Banners bannerStatus={props.bannerStatus} bannerError={props.bannerError} />

      <form className="tl-login__form" onSubmit={props.onSubmit}>
        <AuthField
          id="otp"
          name="otp"
          type="text"
          label={t('account.recovery_pages.otp_label')}
          value={props.otp}
          dir="ltr"
          inputClassName="tl-login__input--otp"
          inputMode="numeric"
          maxLength={6}
          autoComplete="one-time-code"
          placeholder="000000"
          required
          focusOnMount
          error={props.otpError}
          onChange={(event) => props.onOtpChange(event.target.value)}
        />

        <AuthSubmitButton loading={props.pending === 'verify'} disabled={props.pending !== null}>
          {t('account.recovery_pages.verify_code')}
        </AuthSubmitButton>
      </form>

      <div className="tl-login__footer tl-login__footer--stacked">
        <Link to="/forgot-password" className="tl-login__link">
          {t('account.recovery_pages.back_to_forgot_password')}
        </Link>
        <span>{t('account.recovery_pages.no_code')}</span>
        <form className="tl-login__resend" onSubmit={props.onResend}>
          <AuthSubmitButton text loading={props.pending === 'resend'} disabled={props.pending !== null}>
            {t('account.recovery_pages.resend')}
          </AuthSubmitButton>
        </form>
      </div>
    </AuthShell>
  );
}

export interface ResetPasswordViewProps extends ScreenProps {
  password: string;
  confirmation: string;
  showPassword: boolean;
  showConfirmation: boolean;
  passwordError: string;
  confirmationError: string;
  pending: boolean;
  onPasswordChange: (value: string) => void;
  onConfirmationChange: (value: string) => void;
  onTogglePassword: () => void;
  onToggleConfirmation: () => void;
  onSubmit: (event: FormEvent<HTMLFormElement>) => void;
}

export function ResetPasswordView(props: ResetPasswordViewProps): ReactNode {
  const { t } = useT();
  const toggleLabel = (visible: boolean): string => (visible ? t('account.login_page.hide_password') : t('account.login_page.show_password'));

  return (
    <AuthShell locale={props.locale} dir={props.dir}>
      <AuthHeader title={t('account.recovery_pages.reset_title')} context={t('account.recovery_pages.reset_context')} />
      <Banners bannerStatus={props.bannerStatus} bannerError={props.bannerError} />

      <form className="tl-login__form" onSubmit={props.onSubmit}>
        <AuthField
          id="password"
          name="password"
          type={props.showPassword ? 'text' : 'password'}
          label={t('account.recovery_pages.new_password')}
          value={props.password}
          dir="ltr"
          placeholder="••••••••"
          autoComplete="new-password"
          required
          focusOnMount
          maxLength={255}
          error={props.passwordError}
          toggle={{ visible: props.showPassword, label: toggleLabel(props.showPassword), onClick: props.onTogglePassword }}
          onChange={(event) => props.onPasswordChange(event.target.value)}
        />

        <AuthField
          id="password_confirmation"
          name="password_confirmation"
          type={props.showConfirmation ? 'text' : 'password'}
          label={t('account.recovery_pages.confirm_password')}
          value={props.confirmation}
          dir="ltr"
          placeholder="••••••••"
          autoComplete="new-password"
          required
          maxLength={255}
          error={props.confirmationError}
          toggle={{ visible: props.showConfirmation, label: toggleLabel(props.showConfirmation), onClick: props.onToggleConfirmation }}
          onChange={(event) => props.onConfirmationChange(event.target.value)}
        />

        <AuthSubmitButton loading={props.pending} disabled={props.pending}>
          {t('account.recovery_pages.reset_password')}
        </AuthSubmitButton>
      </form>

      <p className="tl-login__footer">
        <Link to="/login" className="tl-login__link">
          {t('account.recovery_pages.back_to_login')}
        </Link>
      </p>
    </AuthShell>
  );
}
