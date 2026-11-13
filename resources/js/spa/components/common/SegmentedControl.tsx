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
}: {
  value: string;
  options: SegmentOption[];
  onChange: (value: string) => void;
  label?: string;
  /** Stretch the control and split width evenly across options (forms). */
  full?: boolean;
}) {
  const { t } = useT();
  label ??= t('kit.view');
  return (
    <ToggleGroup
      type="single"
      size="sm"
      spacing={1}
      aria-label={label}
      value={value}
      onValueChange={(next) => {
        if (next !== '') {
          onChange(next);
        }
      }}
      className={cn(
        'flex-wrap rounded-lg border border-border bg-background p-1',
        full && 'w-full',
      )}
    >
      {options.map((option) => (
        <ToggleGroupItem
          key={option.value}
          value={option.value}
          className={cn(
            'data-[state=on]:bg-primary data-[state=on]:text-primary-foreground',
            full && 'flex-1',
          )}
        >
          {option.label}
        </ToggleGroupItem>
      ))}
    </ToggleGroup>
  );
}
