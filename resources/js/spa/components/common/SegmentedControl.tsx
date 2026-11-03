import type { ReactNode } from 'react';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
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
}: {
  value: string;
  options: SegmentOption[];
  onChange: (value: string) => void;
  label?: string;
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
      className="flex-wrap rounded-lg border border-border bg-background p-1"
    >
      {options.map((option) => (
        <ToggleGroupItem
          key={option.value}
          value={option.value}
          className="data-[state=on]:bg-primary data-[state=on]:text-primary-foreground"
        >
          {option.label}
        </ToggleGroupItem>
      ))}
    </ToggleGroup>
  );
}
