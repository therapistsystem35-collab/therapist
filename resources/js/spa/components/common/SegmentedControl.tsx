import type { ReactNode } from 'react';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';

export interface SegmentOption {
  value: string;
  label: ReactNode;
}

/** Small view switch. Arrow keys move between segments. Props: value, options, onChange. */
export function SegmentedControl({
  value,
  options,
  onChange,
  label,
  full = false,
  variant = 'default',
}: {
  value: string;
  options: SegmentOption[];
  onChange: (value: string) => void;
  label?: string;
  /** Stretch the control and split width evenly across options (forms). */
  full?: boolean;
  /** `track`: a grey track with a white raised pill on the active option (the calendar's Month / Week / Day switch). */
  variant?: 'default' | 'track';
}) {
  const { t } = useT();
  label ??= t('kit.view');
  const track = variant === 'track';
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
        track ? 'rounded-lg bg-muted p-[3px]' : 'flex-wrap rounded-lg border border-border bg-background p-1',
        full && 'w-full',
      )}
    >
      {options.map((option) => (
        <ToggleGroupItem
          key={option.value}
          value={option.value}
          className={cn(
            track
              ? 'h-auto rounded-md border border-transparent px-3.5 py-[5px] text-[13px] font-normal text-muted-foreground hover:bg-transparent data-[state=on]:border-border data-[state=on]:bg-card data-[state=on]:font-medium data-[state=on]:text-foreground max-lg:min-h-11'
              : 'data-[state=on]:bg-primary data-[state=on]:text-primary-foreground',
            full && 'flex-1',
          )}
        >
          {option.label}
        </ToggleGroupItem>
      ))}
    </ToggleGroup>
  );
}
