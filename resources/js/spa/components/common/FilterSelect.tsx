import { useCompactAdmin } from '@/lib/kit/adminKit';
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
 * `defaultValue` is the "All" option: any other value marks the select `data-active` and gives it the active look.
 * `valuePrefix` ("Case") shows as "Case:" before the chosen value on the closed select only; the options stay plain.
 */
export function FilterSelect({
  value,
  options,
  onChange,
  label,
  compact = false,
  grow = false,
  valuePrefix,
  defaultValue,
  touch = false,
}: {
  value: string;
  options: FilterOption[];
  onChange: (value: string) => void;
  label?: string;
  compact?: boolean;
  grow?: boolean;
  valuePrefix?: string;
  defaultValue?: string;
  /** 44px tall below lg (the default is unchanged). */
  touch?: boolean;
}) {
  const dense = useCompactAdmin();
  grow ||= dense;
  const id = useId();
  const { t } = useT();
  const accessibleName = label ?? t('kit.filter');

  defaultValue ??= dense && (options[0]?.value === 'all' || options[0]?.value === '') ? options[0].value : undefined;
  const active = defaultValue !== undefined && value !== defaultValue;
  const select = (
    <NativeSelect
      id={id}
      value={value}
      data-active={active ? '' : undefined}
      aria-label={label === undefined ? accessibleName : undefined}
      onChange={(event) => onChange(event.target.value)}
      className={
        valuePrefix === undefined
          ? `${compact ? 'min-w-32' : 'min-w-44'} data-[active]:border-primary data-[active]:bg-primary/12${touch ? ' max-lg:h-11' : ''}`
          : `border-0 bg-transparent ps-1 shadow-none focus-visible:ring-0 dark:bg-transparent${touch ? ' max-lg:h-11' : ''}`
      }
    >
      {options.map((option) => (
        <NativeSelectOption key={option.value} value={option.value}>
          {option.label}
        </NativeSelectOption>
      ))}
    </NativeSelect>
  );

  return (
    <div className={grow ? 'grid gap-1 md:grow' : 'grid gap-1'}>
      {label !== undefined ? (
        <label htmlFor={id} className={compact ? 'sr-only' : dense ? 'text-label font-medium text-muted-foreground' : 'text-label text-muted-foreground'}>
          {label}
        </label>
      ) : null}
      {valuePrefix === undefined ? (
        select
      ) : (
        <div data-active={active ? '' : undefined} className={`flex items-center rounded-md border border-input data-[active]:border-primary data-[active]:bg-primary/12 focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50 ${compact ? 'min-w-32' : 'min-w-44'}`}>
          <span aria-hidden="true" data-slot="filter-select-prefix" className="ps-3 text-sm whitespace-nowrap text-muted-foreground">{valuePrefix}:</span>
          {select}
        </div>
      )}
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
