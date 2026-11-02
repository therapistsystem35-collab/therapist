import { useEffect, type ReactNode } from 'react';
import { useParams } from 'react-router-dom';
import {
  ExclamationTriangleIcon,
  NoSymbolIcon,
  QuestionMarkCircleIcon,
  ServerStackIcon,
  WrenchScrewdriverIcon,
} from '@heroicons/react/24/outline';
import { Input } from '../../components/form/Input';
import { Button } from '../../components/ui/Button';
import { EmptyState } from '../../components/ui/EmptyState';
import { spaConfig } from '../../lib/spaConfig';
import { PublicShell } from '../../shells/PublicLayout';

type ErrorCopy = {
  title: string;
  heading: string;
  message: string;
  icon: typeof ExclamationTriangleIcon;
};

const PAGES: Record<string, ErrorCopy> = {
  '401': {
    title: '401 - Unauthorized',
    heading: 'Unauthorized',
    message: 'You need to be authenticated to access this resource.',
    icon: ExclamationTriangleIcon,
  },
  '402': {
    title: '402 - Payment Required',
    heading: 'Payment Required',
    message: 'This resource requires payment or subscription to access.',
    icon: ExclamationTriangleIcon,
  },
  '403': {
    title: '403 - Forbidden',
    heading: 'Forbidden',
    message: "You don't have permission to access this resource.",
    icon: NoSymbolIcon,
  },
  '404': {
    title: '404 - Page Not Found',
    heading: 'Page Not Found',
    message: "The page you're looking for doesn't exist or has been moved.",
    icon: QuestionMarkCircleIcon,
  },
  '419': {
    title: '419 - Page Expired',
    heading: 'Page Expired',
    message: 'This page’s security token expired. Refresh to continue — you are usually still signed in.',
    icon: ExclamationTriangleIcon,
  },
  '429': {
    title: '429 - Too Many Requests',
    heading: 'Too Many Requests',
    message: "You've made too many requests. Please wait a moment before trying again.",
    icon: ExclamationTriangleIcon,
  },
  '500': {
    title: '500 - Server Error',
    heading: 'Server Error',
    message: "Something went wrong on our end. We're working to fix it. Please try again later.",
    icon: ServerStackIcon,
  },
  '503': {
    title: '503 - Service Unavailable',
    heading: 'Service Unavailable',
    message: "We're temporarily down for maintenance. We'll be back shortly.",
    icon: WrenchScrewdriverIcon,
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

  const actions = (
    <div className="flex flex-wrap items-center justify-center gap-2">
      {status === '403' && signedIn ? (
        <>
          {home ? (
            <Button variant="primary" type="button" onClick={() => { window.location.assign(home); }}>
              Go to your dashboard
            </Button>
          ) : null}
          <form method="POST" action={session?.logoutUrl ?? '/logout'}>
            <Input type="hidden" name="_token" value={csrf()} />
            <Button variant="secondary" type="submit">
              Sign out
            </Button>
          </form>
        </>
      ) : status === '419' ? (
        <>
          <Button variant="primary" type="button" onClick={() => { window.location.reload(); }}>
            Refresh Page
          </Button>
          <Button
            variant="secondary"
            type="button"
            onClick={() => { window.location.assign(signedIn && home ? home : '/login'); }}
          >
            {signedIn && home ? 'Go to your dashboard' : 'Go to Login'}
          </Button>
        </>
      ) : status === '429' ? (
        <>
          <Button variant="primary" type="button" onClick={() => { window.location.reload(); }}>
            Wait and Retry
          </Button>
          <Button variant="secondary" type="button" onClick={() => { window.location.assign('/login'); }}>
            Return to Login
          </Button>
        </>
      ) : status === '500' ? (
        <>
          {signedIn ? (
            <form method="POST" action={session?.logoutUrl ?? '/logout'}>
              <Input type="hidden" name="_token" value={csrf()} />
              <Button variant="primary" type="submit">
                Go Back to Login
              </Button>
            </form>
          ) : (
            <Button variant="primary" type="button" onClick={() => { window.location.assign('/login'); }}>
              Go Back to Login
            </Button>
          )}
          <Button variant="secondary" type="button" onClick={() => { window.location.assign(retryHref()); }}>
            Try Again
          </Button>
        </>
      ) : status === '503' ? (
        <>
          <Button variant="primary" type="button" onClick={() => { window.location.reload(); }}>
            Refresh Page
          </Button>
          <Button variant="secondary" type="button" onClick={() => { window.location.assign('/login'); }}>
            Return to Login
          </Button>
        </>
      ) : (
        <Button variant="primary" type="button" onClick={() => { window.location.assign('/login'); }}>
          Go to Login
        </Button>
      )}
    </div>
  );

  return (
    <PublicShell>
      <EmptyState title={page.heading} description={page.message} icon={page.icon} action={actions} />
    </PublicShell>
  );
}
