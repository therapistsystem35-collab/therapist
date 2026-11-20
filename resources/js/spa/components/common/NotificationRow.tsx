import type { KeyboardEvent, ReactNode } from 'react';
import { ChevronRightIcon, Icon } from '@/components/common/icons';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';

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

const TONE = {
  'export-ready': 'border-s-[3px] border-s-primary',
  'export-failed': 'border-s-[3px] border-s-destructive',
} as const;

/**
 * One inbox row, as on production: checkbox | from | subject — preview | date | chevron. The whole row is a
 * button-like element (click or Enter opens it). Unread rows get an inset start bar and bold text, no dot.
 */
export function NotificationRow({ checkbox, from, subject, preview = '', subjectIcon, dateLabel, dateTime, dateTitle, unread = false, selected = false, tone, label, note, onOpen }: NotificationRowProps) {
  const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
    if (event.key === 'Enter' && event.target === event.currentTarget) {
      event.preventDefault();
      onOpen();
    }
  };

  return (
    <div role="listitem" className="border-b border-[#f3f4f6] last:border-b-0 dark:border-[rgba(148,163,184,0.12)] dark:[[data-portal=patient]_&]:border-[rgba(255,255,255,0.28)]">
      <div
        role="button"
        tabIndex={0}
        aria-label={label}
        data-unread={unread ? 'true' : undefined}
        data-selected={selected ? 'true' : undefined}
        data-tone={tone}
        onClick={onOpen}
        onKeyDown={onKeyDown}
        className={cn(
          'relative grid min-h-12 cursor-pointer grid-cols-[auto_minmax(0,1fr)_auto_auto] items-center gap-x-2.5 px-3 transition-colors hover:bg-[#f8fafc] dark:hover:bg-muted dark:[[data-portal=patient]_&]:hover:bg-[#182744] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring motion-reduce:transition-none sm:grid-cols-[auto_minmax(7rem,11rem)_minmax(0,1fr)_auto_auto] max-[1100px]:min-h-[68px] max-[1100px]:py-2.5',
          // Main: patient/admin unread rows are a 4% red tint; only physio has white rows with a 3px inset primary bar.
          unread && "bg-[color-mix(in_srgb,#dc2626_4%,white)] hover:bg-[color-mix(in_srgb,#dc2626_8%,white)] dark:bg-primary-soft dark:hover:bg-primary-soft [[data-portal=physio]_&]:bg-card [[data-portal=physio]_&]:hover:bg-[#f8fafc] dark:[[data-portal=physio]_&]:bg-card dark:[[data-portal=physio]_&]:hover:bg-muted [[data-portal=physio]_&]:before:absolute [[data-portal=physio]_&]:before:inset-y-0 [[data-portal=physio]_&]:before:start-0 [[data-portal=physio]_&]:before:w-[3px] [[data-portal=physio]_&]:before:bg-primary [[data-portal=physio]_&]:before:content-[''] dark:[[data-portal=patient]_&]:bg-[#1f3354] dark:[[data-portal=patient]_&]:hover:bg-[#284268]",
          selected && 'bg-primary-soft! hover:bg-primary-soft!',
          tone !== undefined && TONE[tone],
        )}
      >
        {note !== undefined ? <span className="sr-only">{note}</span> : null}
        <div className="flex items-center justify-center max-[1100px]:size-11" onClick={(event) => event.stopPropagation()} onKeyDown={(event) => event.stopPropagation()}>
          {checkbox}
        </div>
        <span title={from} className={cn('hidden min-w-0 truncate text-sm sm:block text-[#202124] dark:text-foreground dark:[[data-portal=patient]_&]:text-white', unread && 'font-bold dark:[[data-portal=physio]_&]:text-[#f8fafc]')}>{from}</span>
        <div className="flex min-w-0 flex-col text-sm leading-snug text-[#5f6368] dark:text-foreground dark:[[data-portal=patient]_&]:text-white min-[1101px]:flex-row min-[1101px]:items-baseline min-[1101px]:gap-1.5">
          <span className={cn('flex min-w-0 items-center gap-1.5 truncate text-[#202124] dark:text-foreground dark:[[data-portal=patient]_&]:text-white min-[1101px]:max-w-[45%] min-[1101px]:shrink-0', unread && 'font-bold dark:[[data-portal=physio]_&]:text-[#f8fafc]')}>
            {subjectIcon !== undefined ? <span aria-hidden="true" className={cn('inline-flex size-4 shrink-0 items-center justify-center', tone === 'export-ready' && 'text-primary-ink dark:text-primary', tone === 'export-failed' && 'text-[#b91c1c] dark:text-destructive')}>{subjectIcon}</span> : null}
            <span className="truncate">{subject}</span>
          </span>
          {preview !== '' ? (
            <>
              <span aria-hidden="true" className="hidden shrink-0 text-[#9aa0a6] dark:text-muted-foreground dark:[[data-portal=patient]_&]:text-white min-[1101px]:inline">—</span>
              <span className={cn('min-w-0 truncate', unread && 'text-[#3c4043] dark:[[data-portal=physio]_&]:text-[#dbeafe] dark:[[data-portal=patient]_&]:text-white')}>{preview}</span>
            </>
          ) : null}
        </div>
        <time dateTime={dateTime} title={dateTitle} className={cn('min-w-[4.5rem] whitespace-nowrap ps-2 text-end text-xs text-[#5f6368] dark:text-muted-foreground dark:[[data-portal=patient]_&]:text-white max-[1100px]:inline-flex max-[1100px]:min-h-11 max-[1100px]:items-center max-[1100px]:justify-end', unread && 'font-bold text-[#202124] dark:[[data-portal=physio]_&]:text-[#f8fafc] dark:[[data-portal=patient]_&]:text-white')}>{dateLabel}</time>
        <span aria-hidden="true" className="inline-flex w-5 shrink-0 items-center justify-center text-[#9ca3af] dark:text-foreground dark:[[data-portal=patient]_&]:text-white max-[1100px]:min-h-11">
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
