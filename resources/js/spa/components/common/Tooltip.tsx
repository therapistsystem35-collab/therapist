import type { ReactElement } from 'react';
import { Tooltip as TooltipRoot, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';

type Side = 'top' | 'right' | 'bottom' | 'left';

/** Tooltip. Shown on hover and keyboard focus. The child is the trigger and must accept a ref. */
export function Tooltip({ label, side = 'top', children }: { label: string; side?: Side; children: ReactElement }) {
  return (
    <TooltipProvider>
      <TooltipRoot>
        <TooltipTrigger asChild>{children}</TooltipTrigger>
        <TooltipContent side={side} sideOffset={8} className="bg-primary text-label text-primary-foreground [&_svg]:bg-primary [&_svg]:fill-primary">
          {label}
        </TooltipContent>
      </TooltipRoot>
    </TooltipProvider>
  );
}
