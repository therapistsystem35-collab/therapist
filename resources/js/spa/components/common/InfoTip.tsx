import type { ReactNode } from 'react';
import { InfoIcon } from '@/components/common/icons';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { useTipState } from './useTipState';

/**
 * The small "i" next to a card or stat title with a 220px help bubble (Filament's `analytics-info-tip`).
 * `label` is the button's accessible name ("About sessions completed"); `children` is the bubble text;
 * `align` sets which edge of the button the bubble lines up with (`end` on the last card of a row).
 * Opens on hover and keyboard focus, and also on click or tap, so a phone can reach it. Esc, or a tap
 * outside, closes it.
 * `appearance="card"` is the Settings page's tip (Filament's `ui-info-tip`): a 24px button and a white 18rem card with no arrow, left-aligned under it.
 */
export function InfoTip({ label, children, align = 'center', side = 'bottom', appearance = 'dark' }: { label: string; children: ReactNode; align?: 'start' | 'center' | 'end'; side?: 'top' | 'bottom'; appearance?: 'dark' | 'card' }) {
  const card = appearance === 'card';
  const { open, setOpen, trigger, onClick } = useTipState<HTMLButtonElement>();

  return (
    <TooltipProvider>
      <Tooltip open={open} onOpenChange={setOpen}>
        <TooltipTrigger asChild>
          <button
            ref={trigger}
            type="button"
            aria-label={label}
            onClick={onClick}
            className={`inline-flex shrink-0 items-center justify-center rounded-full text-muted-foreground transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary [&_svg:not([class*='size-'])]:size-4 ${card ? 'size-6 hover:bg-[#eef5fa] hover:text-[#1a6b9e] aria-expanded:bg-[#eef5fa] aria-expanded:text-[#1a6b9e] dark:hover:bg-primary-soft dark:hover:text-primary-ink' : 'size-5 hover:text-primary-ink max-lg:size-6'}`}
          >
            <InfoIcon aria-hidden="true" />
          </button>
        </TooltipTrigger>
        <TooltipContent
          side={side}
          collisionPadding={side === 'top' ? 12 : undefined}
          align={card ? 'start' : align}
          sideOffset={card ? 4 : 6}
          className={card ? 'w-72 max-w-[min(18rem,calc(100vw-3rem))] rounded-[0.625rem] border border-border bg-card px-3 py-[0.6rem] text-start text-[0.8125rem] leading-[1.45] font-normal tracking-normal text-foreground normal-case shadow-[0_8px_24px_rgba(15,23,42,0.12)] [&>svg]:hidden' : 'w-[220px] text-start text-xs leading-snug font-normal normal-case tracking-normal'}
        >
          {children}
        </TooltipContent>
      </Tooltip>
    </TooltipProvider>
  );
}
