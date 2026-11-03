import type { ReactNode } from 'react';
import { Outlet } from 'react-router-dom';
import { Card } from '@/components/common/Card';
import { useT } from '@/lib/i18n/I18nProvider';

/** Booking host shell. Route outlet for /book and /booking. */
export function BookingLayout() {
  return <Outlet />;
}

/**
 * Shared booking chrome: logo header, locale links, brand rule, padded main column.
 */
export function BookingShell({
  locale,
  nav,
  children,
  head,
}: {
  locale: string;
  nav?: Record<string, string>;
  children: ReactNode;
  head?: ReactNode;
}): ReactNode {
  const { t } = useT();

  return (
    <div className="flex min-h-screen w-full flex-col bg-background text-foreground">
      <header className="border-b border-border bg-background" data-booking-header>
        <div className="mx-auto flex w-full max-w-xl items-center justify-between gap-3 px-4 py-3">
          <a href={`/${locale}`} className="inline-flex items-center overflow-hidden">
            <span className="flex h-9 w-40 items-center overflow-hidden">
              <img
                src="/Images/Logo-dashboards.webp"
                alt={nav?.logo_alt ?? t('kit.brand')}
                className="block h-8 w-auto max-w-none origin-left scale-[2.1]"
              />
            </span>
          </a>
          <nav className="flex gap-2" aria-label={nav?.locale_menu ?? t('kit.locale_menu')}>
            <a href="?lang=en" className="text-control text-primary">
              {nav?.locale_en ?? t('kit.locale_en')}
            </a>
            <a href="?lang=ar" className="text-control text-primary">
              {nav?.locale_ar ?? t('kit.locale_ar')}
            </a>
          </nav>
        </div>
        <div className="h-1 w-full bg-gradient-to-r from-primary to-success" aria-hidden="true" />
      </header>
      <main className="mx-auto flex w-full max-w-xl flex-1 flex-col gap-4 px-4 py-6" id="main-content">
        {head}
        <Card>{children}</Card>
      </main>
    </div>
  );
}
