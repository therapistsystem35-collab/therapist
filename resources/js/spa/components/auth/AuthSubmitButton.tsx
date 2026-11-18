import type { ButtonHTMLAttributes, ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { LoginHeartbeatIcon } from '@/components/common/icons/custom/LoginIcons';

/**
 * Production's .login-button (label, and the heartbeat loader laid over it while `loading`).
 * `text` is its login-button--text variant (the OTP "Resend" link-button, small loader).
 */
export function AuthSubmitButton({
  loading,
  text = false,
  children,
  ...rest
}: {
  loading: boolean;
  text?: boolean;
  children: ReactNode;
} & Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'children'>): ReactNode {
  const { t } = useT();

  return (
    <button
      type="submit"
      className={`tl-login__button${text ? ' tl-login__button--text' : ''}${loading ? ' is-loading' : ''}`}
      aria-busy={loading ? true : undefined}
      {...rest}
    >
      <span className="tl-login__button-inner">
        <span className="tl-login__button-label">
          <span>{children}</span>
        </span>
        {loading ? (
          <span className="tl-login__button-loader">
            <span className={`tl-login__heartbeat${text ? ' tl-login__heartbeat--sm' : ''}`} role="status">
              <span className="tl-login__sr-only">{t('kit.loading')}</span>
              <LoginHeartbeatIcon className="tl-login__heartbeat-svg" />
            </span>
          </span>
        ) : null}
      </span>
    </button>
  );
}
