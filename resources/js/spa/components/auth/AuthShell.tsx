import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import type { Direction, Locale } from '@/lib/i18n/translator';
import { LoginHomeIcon } from '@/components/common/icons/custom/LoginIcons';
import { cn } from '@/lib/cn';
import {
  authBackLayerClass,
  authCardClass,
  authContextClass,
  authFrontLayerClass,
  authHomeClass,
  authLayerClass,
  authLogoClass,
  authLogoWrapClass,
  authMidLayerClass,
  authRootClass,
  authTitleClass,
} from './authClasses';

/**
 * The public auth flow's page as production draws it (public/css/login.css): gradient, motif layers, optional
 * back-to-home pill, the card. The .tl-login root carries the tokens (pages/auth/login.css, imported by the pages).
 * `fit` is production's login-page--fit-viewport (the height compaction, tl-login--fit); the recovery pages do not use it.
 */
export function AuthShell({
  locale,
  dir,
  fit = false,
  home = false,
  children,
}: {
  locale: Locale;
  dir: Direction;
  fit?: boolean;
  home?: boolean;
  children: ReactNode;
}): ReactNode {
  const { t } = useT();

  return (
    <div className={cn('tl-login', fit && 'tl-login--fit', authRootClass)} lang={locale} dir={dir}>
      <div className={cn(authLayerClass, 'inset-0 bg-(image:--login-glow)')} aria-hidden="true" />
      <div className={cn(authLayerClass, authBackLayerClass)} aria-hidden="true" />
      <div className={cn(authLayerClass, authMidLayerClass)} aria-hidden="true" />
      <div className={cn(authLayerClass, authFrontLayerClass)} aria-hidden="true" />

      <div className="tl-login__body relative z-1 flex items-center justify-center min-h-full p-4">
        {home ? (
          <a href={`/${locale}/home`} className={authHomeClass}>
            <LoginHomeIcon className="shrink-0" />
            <span>{t('account.login_page.back_to_home')}</span>
          </a>
        ) : null}

        <div className={authCardClass}>
          {children}
        </div>
      </div>
    </div>
  );
}

export function AuthHeader({ title, context }: { title: string; context: string }): ReactNode {
  const { t } = useT();

  return (
    <header className="text-center mb-3 in-[.tl-login--fit]:mb-5 in-[.tl-login--fit]:upto-h-720:mb-4">
      <div className={authLogoWrapClass}>
        <img
          src="/Images/Logo-dashboards.webp"
          alt={t('account.shell_auth_layout.theralink_logo')}
          className={cn('tl-login__logo', authLogoClass)}
          width={703}
          height={497}
          loading="eager"
          decoding="async"
        />
      </div>
      <h1 className={authTitleClass}>{title}</h1>
      <p className={authContextClass}>{context}</p>
    </header>
  );
}

/** Production's .login-banner / .login-notice: a tinted line with a 4px edge on the start side. */
const authBannerClass = 'text-[0.9rem] py-[0.7rem] px-4 mb-2 border-s-4';

const bannerToneClass = {
  error: 'text-login-danger bg-login-danger-soft border-s-login-danger',
  success: 'text-login-success bg-login-success-soft border-s-login-success',
} as const;

export function AuthBanner({ kind, children }: { kind: 'error' | 'success' | 'notice'; children: ReactNode }): ReactNode {
  if (kind === 'notice') {
    return (
      <div className={cn('tl-login__notice', authBannerClass, 'rounded-[8px] text-login-notice bg-login-notice-soft border-s-login-notice-edge')} role="status">
        {children}
      </div>
    );
  }

  return (
    <div className={cn(kind === 'error' && 'tl-login__banner--error', authBannerClass, 'rounded-login-input', bannerToneClass[kind])} role={kind === 'error' ? 'alert' : 'status'}>
      {children}
    </div>
  );
}
