import { useWriteLock } from '@/components/common/readOnly';
import type { ReactNode } from 'react';
import { ChevronRightIcon, Icon } from '@/components/common/icons';
import { cn } from '@/lib/cn';
import { PanelLink } from '@/lib/navigation/PanelLink';

/** A short list of separate bordered rows (exercises, templates, assessments). */
export function BoxList({ children, label }: { children?: ReactNode; label?: string }) {
  return (
    <ul className="flex flex-col gap-2" aria-label={label}>
      {children}
    </ul>
  );
}

/**
 * `default`: the plain bordered row. `muted`: a roomier row on the muted surface (dashboard cards).
 * `rail`: no box, a 2px accent rule on the start side (a timeline entry, today's schedule).
 */
export type BoxRowVariant = 'default' | 'muted' | 'rail';

/** Only for a link row (`to`): `accent` tints the whole tile with the portal accent (the one primary task). */
export type BoxRowTone = 'neutral' | 'accent';

const VARIANT_CLASS: Record<BoxRowVariant, string> = {
  default: 'items-center gap-2 rounded-md border border-border px-3 py-2',
  muted: 'items-center gap-3 rounded-md border border-border bg-muted/50 p-3',
  rail: 'items-start gap-3 rounded-e-md border-s-2 border-s-primary/28 bg-muted/50 py-3 pe-3 ps-4',
};

const LINK_TONE_CLASS: Record<BoxRowTone, string> = {
  neutral: 'hover:border-primary/28 hover:bg-primary/12',
  accent: 'border-primary/28 bg-primary/12 text-primary-ink hover:border-primary/40 hover:bg-primary/18',
};

/**
 * One bordered row. A trailing node (badge, action) sits on the right; `leading` (an avatar, an icon chip) on the left.
 * With `to` the whole row is one panel link (a quick action tile), and `chevron` adds the faint "go" arrow at the end.
 */
export function BoxRow({
  children,
  trailing,
  leading,
  variant = 'default',
  to,
  tone = 'neutral',
  chevron = false,
  writes = false,
}: {
  writes?: boolean;
  children?: ReactNode;
  trailing?: ReactNode;
  leading?: ReactNode;
  variant?: BoxRowVariant;
  to?: string;
  tone?: BoxRowTone;
  chevron?: boolean;
}) {
  const lock = useWriteLock(writes);
  const body = (
    <>
      {leading !== undefined && leading !== null ? <span className="flex shrink-0">{leading}</span> : null}
      <span className={cn('min-w-0', variant !== 'default' && 'flex-1')}>{children}</span>
      {trailing}
      {chevron ? (
        <span className="ms-auto inline-flex shrink-0 opacity-45">
          <Icon icon={ChevronRightIcon} mirrored />
        </span>
      ) : null}
    </>
  );
  const rowClass = cn('flex justify-between text-sm text-foreground', VARIANT_CLASS[variant]);

  // A shortcut to a create screen reads as a plain, dimmed row with the reason once read only.
  if (lock.disabled) {
    return <li className={cn(rowClass, 'min-h-11 cursor-not-allowed font-semibold opacity-55')} title={lock.title} aria-disabled="true">{body}</li>;
  }

  if (to !== undefined) {
    return (
      <li className="flex">
        <PanelLink
          to={to}
          className={cn(
            rowClass,
            'min-h-11 w-full font-semibold leading-tight no-underline transition-[background-color,border-color,box-shadow,transform] duration-150 hover:shadow-sm focus-visible:shadow-focus focus-visible:outline-none active:scale-[0.99] motion-reduce:transition-none motion-reduce:active:scale-100',
            LINK_TONE_CLASS[tone],
          )}
        >
          {body}
        </PanelLink>
      </li>
    );
  }

  return <li className={rowClass}>{body}</li>;
}
