import type { ReactNode } from 'react';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { cn } from '@/lib/cn';
import { ChevronDownIcon } from './icons';
import { useCollapsiblePersist } from './useCollapsiblePersist';
import { useAdminKit } from '@/lib/kit/adminKit';
import { ADMIN_COLLAPSIBLE_HEAD } from '@/components/ui/adminLooks';

/**
 * A record section that folds (Filament .pcd-section, patientCaseDetail.css): a subtle head with the title, a subtitle
 * (or `collapsedSubtitle` while closed, "Tap to expand"), the header `actions`, and a rounded chevron.
 * The body has 16px padding all round. The actions sit outside the toggle, so a click on them does not fold the card. Radix wires aria-expanded and aria-controls.
 */
export function CollapsibleCard({
  title,
  subtitle,
  collapsedSubtitle,
  actions,
  defaultOpen = false,
  persistKey,
  forceOpen = false,
  id,
  titleCase = 'upper',
  children,
}: {
  title: ReactNode;
  subtitle?: ReactNode;
  collapsedSubtitle?: ReactNode;
  actions?: ReactNode;
  defaultOpen?: boolean;
  persistKey?: string | null;
  forceOpen?: boolean;
  id?: string;
  /** `sentence` draws the title as written, in a normal tracking (the admin cards). Default `upper`: uppercase with wide tracking (unchanged). */
  titleCase?: 'upper' | 'sentence';
  children?: ReactNode;
}) {
  const admin = useAdminKit();
  const [open, setOpen] = useCollapsiblePersist({ defaultOpen, persistKey, forceOpen });
  const shownSubtitle = !open && collapsedSubtitle !== undefined && collapsedSubtitle !== null ? collapsedSubtitle : subtitle;
  const hasSubtitle = shownSubtitle !== undefined && shownSubtitle !== null && shownSubtitle !== '';

  return (
    <Collapsible
      id={id}
      open={open}
      onOpenChange={setOpen}
      data-slot="collapsible-card"
      className="overflow-hidden rounded-lg border border-border bg-card"
    >
      <div className="flex items-center gap-3 bg-subtle px-4 py-3">
        <CollapsibleTrigger
          className={cn('group flex min-h-10 flex-1 items-center gap-3 text-start focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary', admin && ADMIN_COLLAPSIBLE_HEAD)}
        >
          <span className="flex min-w-0 flex-col gap-0.5">
            <span className={cn(admin ? 'text-sm' : 'text-[15px]', 'font-semibold text-foreground', titleCase === 'upper' ? 'tracking-[0.04em] uppercase' : 'tracking-normal normal-case')}>{title}</span>
            {hasSubtitle ? <span className="text-xs leading-[1.35] font-medium text-muted-foreground">{shownSubtitle}</span> : null}
          </span>
          <span
            aria-hidden="true"
            className={cn(
              'ms-auto inline-flex size-[30px] shrink-0 items-center justify-center rounded-[9px] border border-control-quiet-border bg-background text-control-quiet-foreground shadow-chevron transition-[transform,background,border-color,color] duration-[280ms] group-hover:text-primary',
              open && 'rotate-180 border-control-quiet-open-border bg-control-quiet-open text-primary',
            )}
          >
            <ChevronDownIcon className="size-4" />
          </span>
        </CollapsibleTrigger>
        {actions !== undefined && actions !== null ? <div className="flex shrink-0 flex-wrap items-center justify-end gap-2">{actions}</div> : null}
      </div>
      <CollapsibleContent className="overflow-hidden data-[state=closed]:animate-collapsible-up data-[state=open]:animate-collapsible-down">
        <div className="p-4">{children}</div>
      </CollapsibleContent>
    </Collapsible>
  );
}
