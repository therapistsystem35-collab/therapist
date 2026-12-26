import { useId, type ReactNode } from 'react';
import { RadioGroup } from '@/components/ui/radio-group';
import { RadioCard } from '@/components/ui/radio-card';
import { CheckIcon, Icon, type IconComponent } from '@/components/common/icons';

export interface ChoiceCardOption {
  value: string;
  title: ReactNode;
  /** A quiet line under the title. */
  description?: ReactNode;
  icon?: IconComponent;
}

export interface ChoiceCardsProps {
  /** Names the group for a screen reader. */
  label: string;
  value: string;
  onChange: (value: string) => void;
  options: ChoiceCardOption[];
}

/**
 * One choice out of two or three, as large cards: an icon well, a bold title, a quiet description, and a check
 * mark on the chosen card (the Filament export modal's scope cards, public/css/filament/form-modal.css).
 * A radio group: arrow keys move the choice. Two columns from 768px, one below.
 */
export function ChoiceCards({ label, value, onChange, options }: ChoiceCardsProps) {
  const base = useId();

  return (
    <RadioGroup aria-label={label} value={value} onValueChange={onChange} className="grid grid-cols-1 gap-[0.65rem] md:grid-cols-2">
      {options.map((option, index) => {
        const id = `${base}-${index}`;
        const hasDescription = option.description !== undefined && option.description !== null && option.description !== '';

        return (
          <RadioCard
            key={option.value}
            value={option.value}
            aria-labelledby={`${id}-title`}
            aria-describedby={hasDescription ? `${id}-description` : undefined}
            className="group/choice relative flex cursor-pointer flex-col items-start gap-[0.35rem] rounded-[0.75rem] border-2 border-border bg-band px-[0.9rem] py-[0.85rem] text-start transition-[border-color,background-color,box-shadow] duration-150 ease-in-out data-[state=checked]:border-primary data-[state=checked]:bg-background data-[state=checked]:bg-linear-135 data-[state=checked]:from-primary/10 data-[state=checked]:to-primary/5 data-[state=checked]:ring-3 data-[state=checked]:ring-primary/14"
          >
            {option.icon ? (
              <span aria-hidden="true" className="inline-flex size-[1.85rem] items-center justify-center rounded-[0.5rem] bg-border text-muted-foreground transition-colors duration-150 ease-in-out group-data-[state=checked]/choice:bg-primary group-data-[state=checked]/choice:text-primary-foreground">
                <Icon icon={option.icon} />
              </span>
            ) : null}
            <span id={`${id}-title`} className="text-[0.82rem] leading-[1.2] font-bold text-control-foreground group-data-[state=checked]/choice:text-primary-ink">{option.title}</span>
            {hasDescription ? <span id={`${id}-description`} className="text-[0.68rem] leading-[1.35] text-faint-foreground">{option.description}</span> : null}
            <span aria-hidden="true" className="absolute end-[0.55rem] top-[0.55rem] hidden size-[1.1rem] items-center justify-center rounded-full bg-primary text-primary-foreground group-data-[state=checked]/choice:flex [&_svg]:size-[0.8125rem]">
              <Icon icon={CheckIcon} />
            </span>
          </RadioCard>
        );
      })}
    </RadioGroup>
  );
}
