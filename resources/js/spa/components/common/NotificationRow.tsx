import { spaConfig } from '@/lib/spaConfig';
import type { KeyboardEvent, ReactNode } from 'react';
import { ChevronRightIcon, Icon } from '@/components/common/icons';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/cn';
import { formatServerLabel } from '@/lib/dates/format';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';

export type NotificationRowTone = 'export-ready' | 'export-failed';

type NotificationRowProps = {
  /** The row's checkbox. A click on it never opens the row. */
  checkbox: ReactNode;
  from: string;
  subject: string;
  preview?: string;
  /** Leading icon of the subject (export rows). */
  subjectIcon?: ReactNode;
  /** Short date label ("9:00 AM", "Nov 7", "Nov 7, 2025"), as the server formats it. */
  dateLabel: string;
  dateTime: string;
  /** The full date, shown as the date's title. */
  dateTitle: string;
  unread?: boolean;
  selected?: boolean;
  tone?: NotificationRowTone;
  /** Names the row for a screen reader ("Unread notification: Session booked"). */
  label: string;
  /** Screen-reader-only note, for the row whose detail is open. */
  note?: string;
  onOpen: () => void;
};

// Every start bar (unread or export tone) is the same 3px inset overlay, so bars never stack or shift the row's
// content. The tone colour is important so it wins over the physio unread bar's primary.
const BAR = "before:absolute before:inset-y-0 before:start-0 before:w-[3px] before:content-['']";
const TONE = {
  'export-ready': `${BAR} before:bg-primary!`,
  'export-failed': `${BAR} before:bg-destructive!`,
} as const;

/**
 * One inbox row, as on production: checkbox | from | subject — preview | date | chevron. The whole row is a
 * button-like element (click or Enter opens it). Unread rows get an inset start bar and bold text, no dot.
 */
export function NotificationRow({ checkbox, from, subject, preview = '', subjectIcon, dateLabel, dateTime, dateTitle, unread = false, selected = false, tone, label, note, onOpen }: NotificationRowProps) {
  const { locale } = useLocale();
  if (spaConfig().panel === 'patient') {
    return <div role="listitem" className="pt-message" data-pt={unread ? 'unread-row' : undefined} data-picked={selected || undefined}>
      <label>{checkbox}</label>
      <button type="button" data-pt="row" onClick={onOpen} aria-label={[label,from,dateLabel].filter(Boolean).join(' · ')}>
        <span className="pt-sender"><bdi>{from}</bdi><time dateTime={dateTime}>{formatServerLabel(dateLabel, locale)}</time></span>
        <strong dir="auto">{subjectIcon}{subject}</strong>
        {preview && <span dir="auto">{preview}</span>}
        {note && <span className="sr-only">{note}</span>}
      </button>
    </div>
  }
  const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
    if (event.key === 'Enter' && event.target === event.currentTarget) {
      event.preventDefault();
      onOpen();
    }
  };

  return (
    <div role="listitem" data-pt={unread ? 'unread-row' : undefined} className="border-b border-[#f3f4f6] last:border-b-0 dark:border-[rgba(148,163,184,0.12)]">
      <div
        role="button"
        data-pt="row"
        tabIndex={0}
        aria-label={label}
        data-unread={unread ? 'true' : undefined}
        data-selected={selected ? 'true' : undefined}
        data-tone={tone}
        onClick={onOpen}
        onKeyDown={onKeyDown}
        className={cn(
          'relative grid min-h-12 cursor-pointer grid-cols-[auto_minmax(0,1fr)_auto_auto] items-center gap-x-2.5 px-3 transition-colors hover:bg-[#f8fafc] dark:hover:bg-muted focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring motion-reduce:transition-none sm:grid-cols-[auto_minmax(7rem,11rem)_minmax(0,1fr)_auto_auto] max-[1100px]:min-h-[68px] max-[1100px]:py-2.5',
          // Main: patient/admin unread rows are a 4% red tint; only physio has white rows with a 3px inset primary bar.
          unread && "bg-[color-mix(in_srgb,#dc2626_4%,white)] hover:bg-[color-mix(in_srgb,#dc2626_8%,white)] dark:bg-primary-soft dark:hover:bg-primary-soft [[data-portal=physio]_&]:bg-card [[data-portal=physio]_&]:hover:bg-[#f8fafc] dark:[[data-portal=physio]_&]:bg-card dark:[[data-portal=physio]_&]:hover:bg-muted [[data-portal=physio]_&]:before:absolute [[data-portal=physio]_&]:before:inset-y-0 [[data-portal=physio]_&]:before:start-0 [[data-portal=physio]_&]:before:w-[3px] [[data-portal=physio]_&]:before:bg-primary [[data-portal=physio]_&]:before:content-['']",
          selected && 'bg-primary-soft! hover:bg-primary-soft!',
          tone !== undefined && TONE[tone],
        )}
      >
        {note !== undefined ? <span className="sr-only">{note}</span> : null}
        <div className="flex items-center justify-center max-[1100px]:size-11" onClick={(event) => event.stopPropagation()} onKeyDown={(event) => event.stopPropagation()}>
          {checkbox}
        </div>
        <span title={from} dir="auto" data-pt="row-from" className={cn('hidden min-w-0 truncate text-sm sm:block text-[#202124] dark:text-foreground', unread && 'font-bold dark:[[data-portal=physio]_&]:text-[#f8fafc]')}>{from}</span>
        <div className="flex min-w-0 flex-col text-sm leading-snug text-[#5f6368] dark:text-foreground min-[1101px]:flex-row min-[1101px]:items-baseline min-[1101px]:gap-1.5">
          <span data-pt="row-title" dir="auto" className={cn('flex min-w-0 items-center gap-1.5 truncate text-[#202124] dark:text-foreground min-[1101px]:max-w-[45%] min-[1101px]:shrink-0', unread && 'font-bold dark:[[data-portal=physio]_&]:text-[#f8fafc]')}>
            {subjectIcon !== undefined ? <span aria-hidden="true" className={cn('inline-flex size-4 shrink-0 items-center justify-center', tone === 'export-ready' && 'text-primary-ink dark:text-primary', tone === 'export-failed' && 'text-[#b91c1c] dark:text-destructive')}>{subjectIcon}</span> : null}
            <span className="truncate">{subject}</span>
          </span>
          {preview !== '' ? (
            <>
              <span aria-hidden="true" className="hidden shrink-0 text-[#9aa0a6] dark:text-muted-foreground min-[1101px]:inline">—</span>
              <span dir="auto" className={cn('min-w-0 truncate', unread && 'text-[#3c4043] dark:[[data-portal=physio]_&]:text-[#dbeafe]')}>{preview}</span>
            </>
          ) : null}
        </div>
        <time data-pt="row-time" dateTime={dateTime} title={formatServerLabel(dateTitle, locale)} className={cn('min-w-[4.5rem] whitespace-nowrap ps-2 text-end text-xs text-[#5f6368] dark:text-muted-foreground max-[1100px]:inline-flex max-[1100px]:min-h-11 max-[1100px]:items-center max-[1100px]:justify-end', unread && 'font-bold text-[#202124] dark:[[data-portal=physio]_&]:text-[#f8fafc]')}>{formatServerLabel(dateLabel, locale)}</time>
        <span aria-hidden="true" className="inline-flex w-5 shrink-0 items-center justify-center text-[#9ca3af] dark:text-foreground max-[1100px]:min-h-11">
          <Icon icon={ChevronRightIcon} size="sm" mirrored />
        </span>
      </div>
    </div>
  );
}

/** Placeholder rows in the shape of the inbox, shown while the first load runs. */
export function NotificationRowSkeleton({ rows = 6 }: { rows?: number }) {
  const { t } = useT();

  return (
    <div aria-busy="true" className="overflow-hidden rounded-lg border bg-card">
      <span className="sr-only">{t('kit.loading')}</span>
      {Array.from({ length: rows }, (_, index) => (
        <div key={index} className="flex min-h-12 items-center gap-2.5 border-b px-3 last:border-b-0 max-[1100px]:min-h-[68px]">
          <Skeleton className="size-5 shrink-0 rounded-[5px]" />
          <Skeleton className="hidden h-4 w-28 shrink-0 sm:block" />
          <Skeleton className="h-4 min-w-0 flex-1" />
          <Skeleton className="h-3 w-12 shrink-0" />
        </div>
      ))}
    </div>
  );
}
