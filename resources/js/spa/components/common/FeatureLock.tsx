import type { ReactNode } from 'react';
import { LockIcon } from '@/components/common/icons';
import { SoftButton } from '@/components/common/SoftButton';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { useT } from '@/lib/i18n/I18nProvider';
import { useTipState } from './useTipState';

export type FeatureLockHeight = 120 | 180 | 200 | 220 | 250;

const MIN_HEIGHT: Record<FeatureLockHeight, string> = {
  120: 'min-h-[120px]',
  180: 'min-h-[180px]',
  200: 'min-h-[200px]',
  220: 'min-h-[220px]',
  250: 'min-h-[250px]',
};

/**
 * A panel the plan does not include (Filament's `analytics-feature-lock`): a dashed box with a lock pill and a hint.
 * `plan` is the cheapest plan that grants the panel, or null when none does ("Not included in your plan").
 * `height` is the reserved minimum height. `overlay` stretches it over the nearest relative parent with a frosted
 * surface instead of reserving height (the blurred stat cards).
 */
export function FeatureLock({ plan, height = 220, overlay = false }: { plan: string | null; height?: FeatureLockHeight; overlay?: boolean }) {
  const { t } = useT();
  const named = plan !== null && plan !== '';
  const label = named ? t('physio.analysis_page.available_on_plan_plan', { plan }) : t('physio.analysis_page.not_included_in_your_plan');

  return (
    <div
      role="status"
      aria-label={label}
      className={
        overlay
          ? 'absolute inset-0 z-10 flex flex-col items-center justify-center gap-2 rounded-lg bg-card/70 px-4 py-6 text-center backdrop-blur-[2px]'
          : `flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-border bg-band px-4 py-6 text-center ${MIN_HEIGHT[height]}`
      }
    >
      <span className="inline-flex items-center gap-2 rounded-full bg-primary/8 px-3 py-2 text-[13px] font-semibold text-primary-ink">
        <LockIcon className="size-4 shrink-0" aria-hidden="true" />
        <span>{label}</span>
      </span>
      <p className="m-0 max-w-72 text-xs leading-normal text-muted-foreground">
        {named ? t('physio.analysis_page.upgrade_your_subscription_to_unlock_this_insight') : t('physio.analysis_page.contact_support_if_you_need_this_insight')}
      </p>
    </div>
  );
}

/**
 * An action the plan does not grant (the locked Export buttons). A real button with `aria-disabled`, so it stays in
 * the tab order and explains itself on hover, focus and tap; it performs no action.
 * `label` is the button text, `reason` the bubble below it ("Exports are available on the Pro plan."), `compact`
 * is the small card-header size.
 */
export function LockedActionButton({ label, reason, compact = false }: { label: ReactNode; reason: string; compact?: boolean }) {
  const { open, setOpen, trigger, onClick } = useTipState<HTMLButtonElement>();

  return (
    <TooltipProvider>
      <Tooltip open={open} onOpenChange={setOpen}>
        <TooltipTrigger asChild>
          <SoftButton ref={trigger} tone="info" size={compact ? 'compact' : 'section'} icon={<LockIcon className="size-3.5" aria-hidden="true" />} aria-disabled="true" onClick={onClick}>
            {label}
          </SoftButton>
        </TooltipTrigger>
        <TooltipContent side="bottom" align="end" sideOffset={6} className="w-[220px] text-start text-xs leading-snug font-normal">
          {reason}
        </TooltipContent>
      </Tooltip>
    </TooltipProvider>
  );
}
