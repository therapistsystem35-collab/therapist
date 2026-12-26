import type { ReactNode } from 'react';
import { ChevronRightIcon, Icon } from '@/components/common/icons';
import { cn } from '@/lib/cn';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { formatServerLabel } from '@/lib/dates/format';

type AdminNotificationRowProps = {
  /** The row's checkbox. It sits beside the open button, never inside it. */
  checkbox: ReactNode;
  from: string;
  subject: string;
  preview?: string;
  subjectIcon?: ReactNode;
  dateLabel: string;
  dateTime: string;
  dateTitle: string;
  unread?: boolean;
  selected?: boolean;
  /** A failed or expired export: the only row that gets a danger tint. */
  failed?: boolean;
  /** An export that is ready to download. */
  ready?: boolean;
  /** Names the row for a screen reader ("Unread notification: Session booked"). */
  label: string;
  /** Screen-reader-only note, for the row whose detail is open. */
  note?: string;
  onOpen: () => void;
};

/**
 * One inbox row of the admin page: checkbox | from | subject and preview | date | chevron. The checkbox and the open
 * button are siblings, so a button is never inside another button. Unread is bold with a primary bar; only a failed
 * or expired export is tinted red.
 */
export function AdminNotificationRow({ checkbox, from, subject, preview = '', subjectIcon, dateLabel, dateTime, dateTitle, unread = false, selected = false, failed = false, ready = false, label, note, onOpen }: AdminNotificationRowProps) {
  const { locale } = useLocale();

  return (
    <div
      role="listitem"
      data-unread={unread ? 'true' : undefined}
      data-selected={selected ? 'true' : undefined}
      className={cn(
        'relative flex min-h-12 items-stretch border-b border-border last:border-b-0 hover:bg-muted/60',
        // One 3px inset start bar for unread, ready and failed alike, so bars never stack or shift the content.
        (unread || ready || failed) && "before:absolute before:inset-y-0 before:start-0 before:w-[3px] before:bg-primary before:content-['']",
        unread && 'bg-primary/5',
        failed && 'before:bg-destructive bg-destructive/5 hover:bg-destructive/10',
        selected && 'bg-primary-soft!',
      )}
    >
      <div className="flex shrink-0 items-center justify-center ps-3">{checkbox}</div>
      <button
        type="button"
        aria-label={label}
        onClick={onOpen}
        className="grid min-h-12 min-w-0 flex-1 cursor-pointer grid-cols-[minmax(0,1fr)_auto_auto] items-center gap-x-2.5 px-3 py-2 text-start focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring sm:grid-cols-[minmax(7rem,11rem)_minmax(0,1fr)_auto_auto] max-lg:min-h-14"
      >
        {note !== undefined ? <span className="sr-only">{note}</span> : null}
        <span title={from} dir="auto" className={cn('hidden min-w-0 truncate text-sm text-foreground sm:block', unread && 'font-semibold')}>{from}</span>
        <span className="flex min-w-0 flex-col text-sm leading-snug text-muted-foreground min-[1101px]:flex-row min-[1101px]:items-baseline min-[1101px]:gap-1.5">
          <span dir="auto" className={cn('flex min-w-0 items-center gap-1.5 truncate text-foreground min-[1101px]:max-w-[45%] min-[1101px]:shrink-0', unread && 'font-semibold', failed && 'text-destructive-soft-foreground')}>
            {subjectIcon !== undefined ? <span aria-hidden="true" className="inline-flex size-4 shrink-0 items-center justify-center">{subjectIcon}</span> : null}
            <span className="truncate">{subject}</span>
          </span>
          {preview !== '' ? (
            <>
              <span aria-hidden="true" className="hidden shrink-0 min-[1101px]:inline">—</span>
              <span dir="auto" className="min-w-0 truncate">{preview}</span>
            </>
          ) : null}
        </span>
        <time dateTime={dateTime} title={formatServerLabel(dateTitle, locale)} className={cn('min-w-[4.5rem] whitespace-nowrap ps-2 text-end text-xs text-muted-foreground', unread && 'font-semibold text-foreground')}>{formatServerLabel(dateLabel, locale)}</time>
        <span aria-hidden="true" className="inline-flex w-5 shrink-0 items-center justify-center text-muted-foreground">
          <Icon icon={ChevronRightIcon} size="sm" mirrored />
        </span>
      </button>
    </div>
  );
}
