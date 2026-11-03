import type { ReactNode } from 'react';
import { useParams } from 'react-router-dom';
import { useTranslationGroups } from '@/lib/i18n/I18nProvider';
import { ERROR_CODES, type ErrorCode } from '@site/errors/schema';
import { ErrorPage as SiteErrorPage } from '@site/pages/ErrorPage';
import { spaConfig } from '../../lib/spaConfig';

function csrf(): string | null {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? null;
}

function retryHref(): string {
  const url = new URL(window.location.href);
  url.searchParams.set('retry', String(Math.floor(Date.now() / 1000)));

  return url.toString();
}

/**
 * The SPA's /errors/{code} route: the site error page (resources/js/site/pages/ErrorPage.tsx)
 * with the session facts SpaController puts in spaConfig().error.
 */
export function ErrorPage({ code }: { code?: string }): ReactNode {
  const params = useParams();
  const ready = useTranslationGroups(['errors']);
  const requested = code ?? params.code ?? '404';
  const status: ErrorCode = (ERROR_CODES as readonly string[]).includes(requested) ? (requested as ErrorCode) : '404';
  const session = spaConfig().error;

  if (!ready) {
    return null;
  }

  return (
    <SiteErrorPage
      code={status}
      appName={spaConfig().appName ?? 'TheraLink'}
      signedIn={session?.authenticated === true}
      homePath={session?.homePath ?? null}
      logoutUrl={session?.logoutUrl ?? null}
      csrfToken={csrf()}
      loginUrl="/login"
      currentUrl={window.location.href}
      retryUrl={retryHref()}
    />
  );
}
