import { cn } from '@/lib/cn';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import type { SegmentOption } from '@/components/common/SegmentedControl';
import { useLocale } from '@/lib/i18n/I18nProvider';

export const caseAction = 'min-h-9 rounded-[8px] px-3 py-1.5 text-[13px] font-medium shadow-none max-lg:min-h-11 any-pointer-coarse:min-h-11';
export const caseIconAction = 'size-9 rounded-[8px] p-0 shadow-none max-lg:size-11 any-pointer-coarse:size-11';

/** Single-choice filters use one track. Wrap at the width of the card, including in a split panel. */
export function CaseFilterBar({
  label,
  value,
  options,
  onChange,
  splitOnPhone = false,
}: {
  /** Put the two status choices above the three assessment types on phones. */
  splitOnPhone?: boolean;
  label: string;
  value: string;
  options: SegmentOption[];
  onChange: (value: string) => void;
}) {
  const { dir } = useLocale();
  return (
    <ToggleGroup
      type="single"
      dir={dir}
      aria-label={label}
      value={value}
      onValueChange={(next) => next && onChange(next)}
      spacing={0.5}
      className={cn(
        'max-w-full flex-wrap rounded-[10px] bg-muted p-1',
        splitOnPhone &&
          'max-sm:grid max-sm:w-full max-sm:grid-cols-6 max-sm:[&_button]:col-span-2 max-sm:[&_button:nth-child(-n+2)]:col-span-3 max-sm:[&_button]:px-1',
      )}
    >
      {options.map((option) => (
        <ToggleGroupItem
          key={option.value}
          value={option.value}
          className="h-8 flex-auto gap-1.5 rounded-[7px] px-3 text-[13px] font-medium text-field-label-foreground shadow-none hover:bg-card/60 hover:text-foreground data-[state=on]:bg-card data-[state=on]:text-primary-ink data-[state=on]:ring-1 data-[state=on]:ring-border max-lg:h-11 any-pointer-coarse:h-11"
        >
          {option.label}
        </ToggleGroupItem>
      ))}
    </ToggleGroup>
  );
}
