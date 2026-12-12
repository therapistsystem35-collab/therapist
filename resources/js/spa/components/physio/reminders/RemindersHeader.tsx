import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { headerClass, subtitleClass, titleClass } from './remindersClasses';

/** The page title and its lead; `children` sits at the header's end (the Past / Upcoming tabs). */
export function RemindersHeader({ subtitle, children }: { subtitle: string; children?: ReactNode }) {
  const { t } = useT();

  return (
    <header className={headerClass}>
      <div className="min-w-0">
        <h1 className={titleClass}>{t('physio.reminders_page.title')}</h1>
        <p className={subtitleClass}>{subtitle}</p>
      </div>
      {children}
    </header>
  );
}
