import { Link } from 'react-router-dom';
import { ChevronRightIcon, LockIcon } from '@/components/common/icons';
import { Page } from '@/components/common/layout/Page';
import { ltrText } from '@/components/common/Ltr';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';
import { RemindersHeader } from './RemindersHeader';
import {
  lockBadgeClass,
  lockBodyClass,
  lockButtonClass,
  lockButtonIconClass,
  lockCardClass,
  lockClass,
  lockIconClass,
  lockIconWrapClass,
  lockTitleClass,
  pageClass,
} from './remindersClasses';

const SUBSCRIPTION = '/physio-dashboard/subscription';

/** A plan without WhatsApp reminders: the plan lock screen (Filament feature-lock-screen) instead of data. */
export function RemindersLocked({ plan }: { plan: string | null }) {
  const { t } = useT();

  return (
    <Page>
      <div className={cn(pageClass, 'gap-0')}>
        <RemindersHeader subtitle={t('physio.reminders_page.locked_subtitle')} />

        <section className={lockClass} aria-labelledby="tl-feature-lock-title">
          <div className={lockCardClass}>
            <span className={lockIconWrapClass} aria-hidden="true">
              <LockIcon className={lockIconClass} strokeWidth={1.5} />
            </span>
            {plan !== null ? <p className={lockBadgeClass}>{t('physio.reminders_page.locked_plan_badge', { plan: ltrText(plan) })}</p> : null}
            <h2 id="tl-feature-lock-title" className={lockTitleClass}>
              {plan !== null ? t('physio.reminders_page.locked_title_plan', { plan: ltrText(plan) }) : t('physio.reminders_page.locked_title_none')}
            </h2>
            <p className={lockBodyClass}>{t('physio.reminders_page.locked_body')}</p>
            <Link to={SUBSCRIPTION} className={lockButtonClass}>
              <span>{t('physio.reminders_page.upgrade')}</span>
              <ChevronRightIcon className={lockButtonIconClass} strokeWidth={1.5} aria-hidden="true" />
            </Link>
          </div>
        </section>
      </div>
    </Page>
  );
}
