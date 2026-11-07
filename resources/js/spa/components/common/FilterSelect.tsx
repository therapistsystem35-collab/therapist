import { useId } from 'react';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useT } from '@/lib/i18n/I18nProvider';

/** One option in a status, period, or type filter. */
export interface FilterOption {
  value: string;
  label: string;
}

/**
 * Native select. Props: value, options, onChange, compact. `label` names the control.
 * `compact` keeps the label for screen readers only and narrows the select, for a dense toolbar.
 */
export function FilterSelect({
  value,
  options,
  onChange,
  label,
  compact = false,
}: {
  value: string;
  options: FilterOption[];
  onChange: (value: string) => void;
  label?: string;
  compact?: boolean;
}) {
  const id = useId();
  const { t } = useT();
  const accessibleName = label ?? t('kit.filter');

  return (
    <div className="grid gap-1">
      {label !== undefined ? (
        <label htmlFor={id} className={compact ? 'sr-only' : 'text-label text-muted-foreground'}>
          {label}
        </label>
      ) : null}
      <NativeSelect
        id={id}
        value={value}
        aria-label={label === undefined ? accessibleName : undefined}
        onChange={(event) => onChange(event.target.value)}
        className={compact ? 'min-w-32' : 'min-w-44'}
      >
        {options.map((option) => (
          <NativeSelectOption key={option.value} value={option.value}>
            {option.label}
          </NativeSelectOption>
        ))}
      </NativeSelect>
    </div>
  );
}

/** The same choice as chips. Arrow keys move between chips. Props: value, options, onChange. */
export function FilterChips({
  value,
  options,
  onChange,
  label,
}: {
  value: string;
  options: FilterOption[];
  onChange: (value: string) => void;
  label?: string;
}) {
  const { t } = useT();
  label ??= t('kit.filter');

  return (
    <ToggleGroup
      type="single"
      variant="outline"
      spacing={2}
      aria-label={label}
      value={value}
      onValueChange={(next) => {
        if (next !== '') {
          onChange(next);
        }
      }}
      className="flex-wrap"
    >
      {options.map((option) => (
        <ToggleGroupItem
          key={option.value}
          value={option.value}
          className="rounded-full bg-background data-[state=on]:border-primary data-[state=on]:bg-primary data-[state=on]:text-primary-foreground"
        >
          {option.label}
        </ToggleGroupItem>
      ))}
    </ToggleGroup>
  );
}
