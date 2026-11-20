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
 */
export function InfoTip({ label, children, align = 'center' }: { label: string; children: ReactNode; align?: 'start' | 'center' | 'end' }) {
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
            className="inline-flex size-5 shrink-0 items-center justify-center rounded-full text-muted-foreground transition-colors hover:text-primary-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary max-lg:size-6 [&_svg:not([class*='size-'])]:size-4"
          >
            <InfoIcon aria-hidden="true" />
          </button>
        </TooltipTrigger>
        <TooltipContent side="bottom" align={align} sideOffset={6} className="w-[220px] text-start text-xs leading-snug font-normal normal-case tracking-normal">
          {children}
        </TooltipContent>
      </Tooltip>
    </TooltipProvider>
  );
}
