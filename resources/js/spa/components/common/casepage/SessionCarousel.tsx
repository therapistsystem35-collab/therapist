import { useEffect, useRef, type ReactNode } from 'react';
import { ChevronLeftIcon, ChevronRightIcon, Icon } from '@/components/common/icons';
import { cn } from '@/lib/cn';

/*
 * The case page's session carousel (Filament .pcd-session-carousel, .pcd-session-card): a track of 152-192px cards with a
 * previous / next button on each side (hidden on phones, which swipe). The selected card has the primary border on the soft fill.
 */

export function SessionCarousel({
  label,
  previousLabel,
  nextLabel,
  children,
}: {
  label: string;
  previousLabel: string;
  nextLabel: string;
  children?: ReactNode;
}) {
  const track = useRef<HTMLDivElement>(null);

  /** One card and its gap; the track scrolls toward the start or end of the reading direction. */
  const scrollCards = (direction: 1 | -1) => {
    const element = track.current;
    if (element === null) {
      return;
    }
    const card = element.querySelector<HTMLElement>('[role="tab"]');
    const step = (card?.offsetWidth ?? 160) + 12;
    const rtl = getComputedStyle(element).direction === 'rtl';
    element.scrollBy({ left: direction * step * (rtl ? -1 : 1), behavior: 'smooth' });
  };

  return (
    <div className="flex items-stretch gap-2 px-4 pt-3.5 pb-1 md:px-5 md:pt-4 md:pb-1.5">
      <button
        type="button"
        aria-label={previousLabel}
        onClick={() => scrollCards(-1)}
        className="inline-flex size-9 shrink-0 cursor-pointer items-center justify-center self-center rounded-[0.625rem] border border-border bg-background text-control-foreground transition-colors hover:border-control-border hover:bg-band focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary max-sm:hidden"
      >
        <Icon icon={ChevronLeftIcon} mirrored />
      </button>
      <div
        ref={track}
        role="tablist"
        aria-label={label}
        className="flex min-w-0 flex-1 snap-x snap-mandatory flex-row gap-3 overflow-x-auto scroll-smooth px-0.5 pt-1 pb-2 [scrollbar-width:thin]"
      >
        {children}
      </div>
      <button
        type="button"
        aria-label={nextLabel}
        onClick={() => scrollCards(1)}
        className="inline-flex size-9 shrink-0 cursor-pointer items-center justify-center self-center rounded-[0.625rem] border border-border bg-background text-control-foreground transition-colors hover:border-control-border hover:bg-band focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary max-sm:hidden"
      >
        <Icon icon={ChevronRightIcon} mirrored />
      </button>
    </div>
  );
}

/** One session: "#3", its date and "45 min · Pain 6→3". Clicking the selected card again is the page's to handle. */
export function SessionCard({
  ordinal,
  date,
  meta,
  active,
  onSelect,
}: {
  ordinal: string;
  date: string;
  meta: string;
  active: boolean;
  onSelect: () => void;
}) {
  const ref = useRef<HTMLButtonElement>(null);

  // The deep link or a new session lands on its card: bring it into the track.
  useEffect(() => {
    if (active) {
      ref.current?.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
    }
  }, [active]);

  return (
    <button
      ref={ref}
      type="button"
      role="tab"
      aria-selected={active}
      onClick={onSelect}
      className={cn(
        'flex max-w-48 min-w-[8.5rem] flex-none cursor-pointer snap-start flex-col items-start gap-1 rounded-lg border bg-background px-3.5 py-3 text-start transition-[border-color,box-shadow,background] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary sm:min-w-38',
        active ? 'border-primary bg-primary-soft shadow-[0_0_0_1px_var(--primary)]' : 'border-border hover:border-primary-border hover:shadow-card',
      )}
    >
      <span className={cn('text-[0.6875rem] leading-[1.2] font-semibold tracking-[0.04em] uppercase', active ? 'text-primary' : 'text-muted-foreground')}>{ordinal}</span>
      <span className="text-sm leading-tight font-semibold text-foreground">{date}</span>
      <span className="text-xs leading-[1.3] text-muted-foreground">{meta}</span>
    </button>
  );
}
