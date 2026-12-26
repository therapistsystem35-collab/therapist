import { useId } from 'react';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { CheckIcon, Icon } from '@/components/common/icons';
import type { ProposalTimes } from '@/lib/api/physio/appointments';

/** Keep long days scrollable without pushing the selected day and submit action out of view. */
export function BookingTimeOptions({ label, slots, value, onChange, disabled }: {
  label: string;
  slots: ProposalTimes['slots'];
  value: string;
  onChange: (value: string) => void;
  disabled: boolean;
}) {
  const id = useId();

  return (
    <div className="grid min-w-0 shrink-0 gap-1.5">
      <div id={id} className="text-label font-medium text-foreground">{label}</div>
      <RadioGroup
        aria-labelledby={id}
        value={value}
        onValueChange={onChange}
        disabled={disabled}
        className="-m-1 max-h-44 grid-cols-[repeat(auto-fill,minmax(min(100%,6.5rem),1fr))] gap-2 overflow-y-auto p-1"
      >
        {slots.map((slot, index) => (
          <label
            key={slot.value}
            htmlFor={`${id}-${index}`}
            className="relative flex min-h-11 cursor-pointer items-center justify-center gap-1 rounded-lg border border-input bg-background px-1 py-2 text-sm font-medium tabular-nums transition-colors hover:border-primary/60 hover:bg-primary/5 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring has-[:focus-visible]:ring-offset-1 has-[[data-state=checked]]:border-primary has-[[data-state=checked]]:bg-primary/10 has-[[data-state=checked]]:font-semibold has-[[data-state=checked]]:text-primary-ink has-[:disabled]:cursor-wait"
          >
            <RadioGroupItem id={`${id}-${index}`} className="sr-only" value={slot.value} aria-label={slot.label} />
            {slot.value === value && <Icon icon={CheckIcon} />}
            <bdi>{slot.label}</bdi>
          </label>
        ))}
      </RadioGroup>
    </div>
  );
}
