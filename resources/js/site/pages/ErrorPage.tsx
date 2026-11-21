import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { StatusLayout, type StatusTone } from '@site/components/layout/StatusLayout';
import { BanIcon, BanknoteIcon, CircleHelpIcon, ClockIcon, LockIcon, ServerIcon, TriangleAlertIcon, WrenchIcon, type StatusIcon } from '@site/errors/StatusIcons';
import { ERROR_KEYS, type ErrorCode, type ErrorPageProps } from '@site/errors/schema';
import { BUTTON } from '@site/ui/buttons';
import { SiteButton, SiteInput } from '@site/ui/controls';

/** An action link in production's .tl-btn look (primary, or the secondary outline). */
function ButtonAnchor({ href, variant = 'primary', children }: { href: string; variant?: 'primary' | 'secondary'; children: ReactNode }) {
  return <a href={href} className={BUTTON[variant]}>{children}</a>;
}

const PAGES: Record<ErrorCode, { icon: StatusIcon; tone: StatusTone }> = {
  '400': { icon: TriangleAlertIcon, tone: 'warning' },
  '401': { icon: LockIcon, tone: 'danger' },
  '402': { icon: BanknoteIcon, tone: 'warning' },
  '403': { icon: BanIcon, tone: 'danger' },
  '405': { icon: BanIcon, tone: 'warning' },
  '410': { icon: CircleHelpIcon, tone: 'info' },
  '413': { icon: TriangleAlertIcon, tone: 'warning' },
  '419': { icon: ClockIcon, tone: 'warning' },
  '429': { icon: TriangleAlertIcon, tone: 'warning' },
  '500': { icon: ServerIcon, tone: 'danger' },
  '502': { icon: ServerIcon, tone: 'danger' },
  '503': { icon: WrenchIcon, tone: 'warning' },
};

/**
 * Every HTTP error page and the maintenance page.
 * Every action is a link or a form, so the page works before (and without) JavaScript:
 * the 500/502/503 pages are prerendered with no script at all.
 */
export function ErrorPage(props: ErrorPageProps) {
  const { t } = useT();
  const page = PAGES[props.code];
  const key = ERROR_KEYS[props.code];
  const heading = t(`errors.pages.${key}.heading`);

  return (
    <StatusLayout
      icon={page.icon}
      tone={page.tone}
      code={props.code}
      title={heading}
      message={t(`errors.pages.${key}.message`)}
      actions={<ErrorActions {...props} />}
    />
  );
}

function ErrorActions(props: ErrorPageProps): ReactNode {
  switch (props.code) {
    case '400':
    case '405':
    case '410':
    case '413':
      return <RequestErrorActions {...props} />;
    case '403':
      return <ForbiddenActions {...props} />;
    case '419':
      return <PageExpiredActions {...props} />;
    case '429':
      return <TooManyRequestsActions {...props} />;
    case '500':
    case '502':
      return <ServerErrorActions {...props} />;
    case '503':
      return <MaintenanceActions {...props} />;
    default:
      return <ClientErrorActions {...props} />;
  }
}

/** 401, 402. */
function ClientErrorActions({ loginUrl }: ErrorPageProps) {
  const { t } = useT();

  return <ButtonAnchor href={loginUrl}>{t('errors.actions.go_to_login')}</ButtonAnchor>;
}

/** 400, 405, 410, 413: a request the app turned down; a signed-in user goes back to their dashboard. */
function RequestErrorActions({ signedIn, homePath, loginUrl }: ErrorPageProps) {
  const { t } = useT();

  return signedIn && homePath !== null
    ? <ButtonAnchor href={homePath}>{t('errors.actions.go_to_dashboard')}</ButtonAnchor>
    : <ButtonAnchor href={loginUrl}>{t('errors.actions.go_to_login')}</ButtonAnchor>;
}

function ForbiddenActions({ signedIn, homePath, loginUrl, logoutUrl, csrfToken }: ErrorPageProps) {
  const { t } = useT();

  if (!signedIn) {
    return <ButtonAnchor href={loginUrl}>{t('errors.actions.go_to_login')}</ButtonAnchor>;
  }

  return (
    <>
      {homePath !== null ? <ButtonAnchor href={homePath}>{t('errors.actions.go_to_dashboard')}</ButtonAnchor> : null}
      <SignOutForm logoutUrl={logoutUrl} csrfToken={csrfToken} variant="secondary" label={t('errors.actions.sign_out')} />
    </>
  );
}

function PageExpiredActions({ signedIn, homePath, loginUrl, currentUrl }: ErrorPageProps) {
  const { t } = useT();

  return (
    <>
      <ButtonAnchor href={currentUrl}>{t('errors.actions.refresh')}</ButtonAnchor>
      {signedIn ? (
        homePath !== null ? <ButtonAnchor href={homePath} variant="secondary">{t('errors.actions.go_to_dashboard')}</ButtonAnchor> : null
      ) : (
        <ButtonAnchor href={loginUrl} variant="secondary">{t('errors.actions.go_to_login')}</ButtonAnchor>
      )}
    </>
  );
}

function TooManyRequestsActions({ loginUrl, currentUrl }: ErrorPageProps) {
  const { t } = useT();

  return (
    <>
      <ButtonAnchor href={currentUrl}>{t('errors.actions.wait_and_retry')}</ButtonAnchor>
      <ButtonAnchor href={loginUrl} variant="secondary">{t('errors.actions.return_to_login')}</ButtonAnchor>
    </>
  );
}

/** 500 and 502: a signed-in user signs out on the way back to login. */
function ServerErrorActions({ signedIn, loginUrl, logoutUrl, csrfToken, retryUrl }: ErrorPageProps) {
  const { t } = useT();

  return (
    <>
      {signedIn ? (
        <SignOutForm logoutUrl={logoutUrl} csrfToken={csrfToken} variant="primary" label={t('errors.actions.back_to_login')} />
      ) : (
        <ButtonAnchor href={loginUrl}>{t('errors.actions.back_to_login')}</ButtonAnchor>
      )}
      <ButtonAnchor href={retryUrl} variant="secondary">{t('errors.actions.try_again')}</ButtonAnchor>
    </>
  );
}

function MaintenanceActions({ loginUrl, currentUrl }: ErrorPageProps) {
  const { t } = useT();

  return (
    <>
      <ButtonAnchor href={currentUrl}>{t('errors.actions.refresh')}</ButtonAnchor>
      <ButtonAnchor href={loginUrl} variant="secondary">{t('errors.actions.return_to_login')}</ButtonAnchor>
    </>
  );
}

function SignOutForm({ logoutUrl, csrfToken, variant, label }: { logoutUrl: string | null; csrfToken: string | null; variant: 'primary' | 'secondary'; label: string }) {
  return (
    <form method="POST" action={logoutUrl ?? '/logout'}>
      <SiteInput type="hidden" name="_token" value={csrfToken ?? ''} readOnly />
      <SiteButton type="submit" className={BUTTON[variant]}>{label}</SiteButton>
    </form>
  );
}
