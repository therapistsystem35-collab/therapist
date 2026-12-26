import type { ReactNode } from 'react';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';

export interface SegmentOption {
  value: string;
  label: ReactNode;
}

/**
 * Small view switch. Arrow keys move between segments. Props: value, options, onChange.
 * `variant="tint"`: a grey bordered track whose active option is the soft primary tint with a 28% primary border
 * (Filament's `is-view-tabs`); `size="md"` makes its options 14px / 600.
 * `size="compact"` (track only): an 8px track with 6px options, and the active option's outline is a ring, so it does not grow by 2px.
 */
export function SegmentedControl({
  value,
  options,
  onChange,
  label,
  full = false,
  variant = 'default',
  size = 'sm',
  fillBelow = false,
  touchBelowInsight = false,
  bare = false,
}: {
  value: string;
  options: SegmentOption[];
  onChange: (value: string) => void;
  label?: string;
  /** Stretch the control and split width evenly across options (forms). */
  full?: boolean;
  /** `track`: a grey track with a white raised pill on the active option (the calendar's Month / Week / Day switch). */
  variant?: 'default' | 'track' | 'tint';
  /** `md`: 14px / 600 options with 8px 16px padding (the income statement's view tabs). Only the `tint` variant reads it. */
  size?: 'sm' | 'md' | 'compact';
  /** The `tint` variant fills the width below 1024px and shares it equally between options below 768px (the income view tabs). */
  fillBelow?: boolean;
  /** Below a 52rem `insight` container the options are 44px tall / 16px and share the track width; coarse pointers get the 44px / 16px only (the Analytics period pills). */
  touchBelowInsight?: boolean;
  /** Default variant only: no frame (border, background, padding) around the options, for a control already inside a card. */
  bare?: boolean;
}) {
  const { t } = useT();
  label ??= t('kit.view');
  const track = variant === 'track';
  const tint = variant === 'tint';
  const compact = track && size === 'compact';
  return (
    <ToggleGroup
      type="single"
      size="sm"
      spacing={track ? 0.5 : 1}
      aria-label={label}
      value={value}
      onValueChange={(next) => {
        if (next !== '') {
          onChange(next);
        }
      }}
      className={cn(
        track
          ? (compact ? 'rounded-sm bg-muted p-[3px]' : 'rounded-lg bg-muted p-[3px]')
          : tint
            ? 'rounded-lg border border-border bg-band p-1'
            : bare
              ? 'flex-wrap'
              : 'flex-wrap rounded-lg border border-border bg-background p-1',
        full && 'w-full',
        fillBelow && 'max-lg:w-full',
        touchBelowInsight && '@max-[51.9375rem]/insight:w-full',
      )}
    >
      {options.map((option) => (
        <ToggleGroupItem
          key={option.value}
          value={option.value}
          className={cn(
            track
              ? compact
                ? 'h-auto rounded-[6px] px-3.5 py-[5px] text-[13px] font-normal text-muted-foreground hover:bg-transparent data-[state=on]:bg-card data-[state=on]:font-medium data-[state=on]:text-foreground data-[state=on]:ring-1 data-[state=on]:ring-border max-lg:min-h-11'
                : 'h-auto rounded-md border border-transparent px-3.5 py-[5px] text-[13px] font-normal text-muted-foreground hover:bg-transparent data-[state=on]:border-border data-[state=on]:bg-card data-[state=on]:font-medium data-[state=on]:text-foreground max-lg:min-h-11'
              : tint
                ? cn(
                    'h-auto rounded-sm border border-transparent text-muted-foreground hover:bg-transparent data-[state=on]:border-primary/28 data-[state=on]:bg-primary-soft data-[state=on]:text-primary-ink max-lg:min-h-11',
                    size === 'md' ? 'px-4 py-2 text-sm font-semibold max-md:px-2 max-md:text-[13px]' : 'px-3.5 py-[5px] text-[13px] font-medium',
                  )
                : 'data-[state=on]:bg-primary data-[state=on]:text-primary-foreground',
            full && 'flex-1',
            fillBelow && 'max-md:flex-1',
            touchBelowInsight &&
              '@max-[51.9375rem]/insight:min-h-11 @max-[51.9375rem]/insight:flex-1 @max-[51.9375rem]/insight:text-base any-pointer-coarse:min-h-11 any-pointer-coarse:text-base',
          )}
        >
          {option.label}
        </ToggleGroupItem>
      ))}
    </ToggleGroup>
  );
}
