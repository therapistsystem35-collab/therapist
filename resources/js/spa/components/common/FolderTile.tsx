import type { ReactNode } from 'react';
import type { IconComponent } from './icons';
import { cn } from '@/lib/cn';
import { PanelLink } from '@/lib/navigation/PanelLink';

/**
 * A compact record folder link (the physio patient profile's "Subjective Info" / "Health Profile" tiles,
 * Filament .pp-folder--compact on the profile page): a small folder with a tab and an icon, the folder title and a
 * count. `filled` draws the count in the accent; otherwise it is muted ("Not filled"). `tooltip` is the hover text.
 * `variant="medical"` keeps a long title on one line, as the profile does for "Health Profile".
 */
export interface FolderTileProps {
  to: string;
  title: ReactNode;
  count: ReactNode;
  filled?: boolean;
  icon: IconComponent;
  variant?: 'subjective' | 'medical';
  tooltip?: string;
}

export function FolderTile({ to, title, count, filled = false, icon: Glyph, variant = 'subjective', tooltip }: FolderTileProps) {
  return (
    <PanelLink
      to={to}
      title={tooltip}
      data-slot="folder-tile"
      data-variant={variant}
      className="group/folder flex h-full min-h-[49px] w-full min-w-0 cursor-pointer flex-row items-center gap-[0.55rem] rounded-[10px] border bg-band py-[0.35rem] ps-[0.4rem] pe-[0.65rem] text-start text-inherit no-underline outline-none transition-[background-color,border-color,transform,box-shadow] duration-[180ms] ease-[ease] hover:-translate-y-px hover:bg-subtle hover:shadow-lift focus-visible:-translate-y-px focus-visible:border-primary focus-visible:bg-subtle focus-visible:shadow-lift dark:hover:bg-band dark:hover:shadow-none dark:focus-visible:bg-band dark:focus-visible:shadow-none"
    >
      <span
        aria-hidden="true"
        className="relative h-[1.8rem] w-[2.35rem] shrink-0 drop-shadow-folder transition-[filter,transform] duration-[180ms] ease-[ease] group-hover/folder:scale-[1.03] group-hover/folder:drop-shadow-folder-hover group-focus-visible/folder:scale-[1.03] group-focus-visible/folder:drop-shadow-folder-hover"
      >
        <span className="absolute start-[0.1rem] top-0 h-[0.38rem] w-[0.95rem] rounded-ss-[0.22rem] rounded-se-[0.28rem] bg-linear-to-b from-primary-ink to-primary [clip-path:polygon(0_0,72%_0,100%_100%,0_100%)] rtl:-scale-x-100" />
        <span className="absolute inset-x-0 top-[0.28rem] bottom-0 overflow-hidden rounded-ss-[0.08rem] rounded-se-[0.3rem] rounded-ee-[0.28rem] rounded-es-[0.28rem] bg-primary-soft inset-ring inset-ring-primary/28">
          <Glyph className="absolute top-[52%] left-1/2 z-[1] block size-[0.7rem] -translate-1/2 text-primary-ink" />
        </span>
      </span>
      <span className="flex w-auto min-w-0 flex-col items-start gap-[0.05rem]">
        <span
          className={cn(
            'leading-[1.2] font-semibold tracking-[-0.01em] text-foreground',
            variant === 'medical' ? 'text-[0.625rem] whitespace-nowrap' : 'text-[0.6875rem] whitespace-normal',
          )}
        >
          {title}
        </span>{' '}
        <span className={cn('text-[0.625rem] leading-[1.3] font-semibold whitespace-nowrap', filled ? 'text-primary-ink' : 'text-muted-foreground dark:text-empty-foreground')}>{count}</span>
      </span>
    </PanelLink>
  );
}
