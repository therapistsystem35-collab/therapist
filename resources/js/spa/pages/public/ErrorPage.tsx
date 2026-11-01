import { useEffect, type ReactNode } from 'react';
import { useParams } from 'react-router-dom';
import { Input } from '../../components/form/Input';
import { Button } from '../../components/ui/Button';
import { spaConfig } from '../../lib/spaConfig';

type ErrorCopy = {
  title: string;
  tone: string;
  heading: string;
  message: string;
  icon: ReactNode;
};

const ICON = (path: string): ReactNode => (
  <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d={path} />
  </svg>
);

const PAGES: Record<string, ErrorCopy> = {
  '401': {
    title: '401 - Unauthorized',
    tone: 'error-card__icon-wrap--danger',
    heading: 'Unauthorized',
    message: 'You need to be authenticated to access this resource.',
    icon: ICON('M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z'),
  },
  '402': {
    title: '402 - Payment Required',
    tone: 'error-card__icon-wrap--warning',
    heading: 'Payment Required',
    message: 'This resource requires payment or subscription to access.',
    icon: ICON('M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'),
  },
  '403': {
    title: '403 - Forbidden',
    tone: 'error-card__icon-wrap--forbidden',
    heading: 'Forbidden',
    message: "You don't have permission to access this resource.",
    icon: ICON('M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636'),
  },
  '404': {
    title: '404 - Page Not Found',
    tone: 'error-card__icon-wrap--info',
    heading: 'Page Not Found',
    message: "The page you're looking for doesn't exist or has been moved.",
    icon: ICON('M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z'),
  },
  '419': {
    title: '419 - Page Expired',
    tone: 'error-card__icon-wrap--warning',
    heading: 'Page Expired',
    message: 'This page’s security token expired. Refresh to continue — you are usually still signed in.',
    icon: ICON('M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'),
  },
  '429': {
    title: '429 - Too Many Requests',
    tone: 'error-card__icon-wrap--muted',
    heading: 'Too Many Requests',
    message: "You've made too many requests. Please wait a moment before trying again.",
    icon: ICON('M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z'),
  },
  '500': {
    title: '500 - Server Error',
    tone: 'error-card__icon-wrap--danger',
    heading: 'Server Error',
    message: "Something went wrong on our end. We're working to fix it. Please try again later.",
    icon: ICON('M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z'),
  },
  '503': {
    title: '503 - Service Unavailable',
    tone: 'error-card__icon-wrap--forbidden',
    heading: 'Service Unavailable',
    message: "We're temporarily down for maintenance. We'll be back shortly.",
    icon: (
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
      </svg>
    ),
  },
};

function csrf(): string {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

function retryHref(): string {
  const url = new URL(window.location.href);
  url.searchParams.set('retry', String(Math.floor(Date.now() / 1000)));
  return url.toString();
}

export function ErrorPage({ code }: { code?: string }): ReactNode {
  const params = useParams();
  const status = code ?? params.code ?? '404';
  const page = PAGES[status] ?? PAGES['404'];
  const session = spaConfig().error;
  const appName = spaConfig().appName ?? 'TheraLink';
  const signedIn = session?.authenticated === true;
  const home = session?.homePath ?? null;

  useEffect(() => {
    document.title = `${page.title} | ${appName}`;
  }, [page.title, appName]);

  return (
    <div className="error-page" role="main">
      <div className="error-card">
        <div className={`error-card__icon-wrap ${page.tone}`}>{page.icon}</div>
        <div className="error-card__body">
          <p className="error-card__code">{PAGES[status] ? status : '404'}</p>
          <h1 className="error-card__title">{page.heading}</h1>
          <p className="error-card__message">{page.message}</p>
        </div>
        <div className="error-card__actions">
          {status === '403' && signedIn ? (
            <>
              {home && <a href={home} className="error-btn error-btn--primary">Go to your dashboard</a>}
              <form method="POST" action={session?.logoutUrl ?? '/logout'} className="error-card__form">
                <Input type="hidden" name="_token" value={csrf()} />
                <Button variant="secondary" type="submit">Sign out</Button>
              </form>
            </>
          ) : status === '419' ? (
            <>
              <a href={window.location.href} className="error-btn error-btn--primary">Refresh Page</a>
              {signedIn && home
                ? <a href={home} className="error-btn error-btn--secondary">Go to your dashboard</a>
                : <a href="/login" className="error-btn error-btn--secondary">Go to Login</a>}
            </>
          ) : status === '429' ? (
            <>
              <a href={window.location.href} className="error-btn error-btn--primary">Wait and Retry</a>
              <a href="/login" className="error-btn error-btn--secondary">Return to Login</a>
            </>
          ) : status === '500' ? (
            <>
              {signedIn ? (
                <form method="POST" action={session?.logoutUrl ?? '/logout'} className="error-card__form">
                  <Input type="hidden" name="_token" value={csrf()} />
                  <Button variant="primary" type="submit">Go Back to Login</Button>
                </form>
              ) : (
                <a href="/login" className="error-btn error-btn--primary">Go Back to Login</a>
              )}
              <a href={retryHref()} className="error-btn error-btn--secondary">Try Again</a>
            </>
          ) : status === '503' ? (
            <>
              <a href={window.location.href} className="error-btn error-btn--primary">Refresh Page</a>
              <a href="/login" className="error-btn error-btn--secondary">Return to Login</a>
            </>
          ) : (
            <a href="/login" className="error-btn error-btn--primary">Go to Login</a>
          )}
        </div>
      </div>
    </div>
  );
}
