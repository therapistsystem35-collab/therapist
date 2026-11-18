import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import type { Direction, Locale } from '@/lib/i18n/translator';
import { LoginHomeIcon } from '@/components/common/icons/custom/LoginIcons';

/**
 * The public auth flow's page as production draws it (public/css/login.css, scoped under .tl-login;
 * pages import pages/auth/login.css): gradient, motif layers, optional back-to-home pill, the card.
 * `fit` is production's login-page--fit-viewport (the height compaction); the recovery pages do not use it.
 */
export function AuthShell({
  locale,
  dir,
  fit = false,
  home = false,
  srHeading,
  children,
}: {
  locale: Locale;
  dir: Direction;
  fit?: boolean;
  home?: boolean;
  /** Visually hidden h1, for a screen whose card shows no title. */
  srHeading?: string;
  children: ReactNode;
}): ReactNode {
  const { t } = useT();

  return (
    <div className={`tl-login${fit ? ' tl-login--fit' : ''}`} lang={locale} dir={dir}>
      <div className="tl-login__glow" aria-hidden="true" />
      <div className="tl-login__back" aria-hidden="true" />
      <div className="tl-login__mid" aria-hidden="true" />
      <div className="tl-login__front" aria-hidden="true" />

      <div className="tl-login__page">
        {home ? (
          <a href={`/${locale}/home`} className="tl-login__home">
            <LoginHomeIcon className="tl-login__home-icon" />
            <span>{t('account.login_page.back_to_home')}</span>
          </a>
        ) : null}

        <div className="tl-login__card">
          {srHeading !== undefined ? <h1 className="tl-login__sr-only">{srHeading}</h1> : null}
          {children}
        </div>
      </div>
    </div>
  );
}

/** Logo plus the lines under it. `title` is production's visible h1 (the recovery pages); login has a tagline instead. */
export function AuthHeader({ title, tagline, context }: { title?: string; tagline?: string; context: string }): ReactNode {
  const { t } = useT();

  return (
    <header className="tl-login__header">
      <div className="tl-login__logo-wrap">
        <img
          src="/Images/Logo-dashboards.webp"
          alt={t('account.shell_auth_layout.theralink_logo')}
          className="tl-login__logo"
          width={703}
          height={497}
          loading="eager"
          decoding="async"
        />
      </div>
      {title !== undefined ? <h1 className="tl-login__title">{title}</h1> : null}
      {tagline !== undefined ? <p className="tl-login__tagline">{tagline}</p> : null}
      <p className="tl-login__context">{context}</p>
    </header>
  );
}

export function AuthBanner({ kind, children }: { kind: 'error' | 'success' | 'notice'; children: ReactNode }): ReactNode {
  if (kind === 'notice') {
    return (
      <div className="tl-login__notice" role="status">
        {children}
      </div>
    );
  }

  return (
    <div className={`tl-login__banner tl-login__banner--${kind}`} role={kind === 'error' ? 'alert' : 'status'}>
      {children}
    </div>
  );
}
