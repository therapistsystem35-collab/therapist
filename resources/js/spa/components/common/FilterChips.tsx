import { Button } from '@/components/common/Button';
import { XIcon } from '@/components/common/icons';

export interface FilterChip {
  key: string;
  label: string;
  /** The remove button's name: "Remove filter Case: Open". */
  removeLabel: string;
  onRemove: () => void;
}

/** The applied filters under a filter bar, one rounded chip each with an × that removes it. `label` names the group. */
export function FilterChips({ label, chips }: { label: string; chips: FilterChip[] }) {
  return (
    <div className="flex min-w-0 flex-wrap items-center gap-2" role="group" aria-label={label}>
      {chips.map((chip) => (
        <span key={chip.key} className="inline-flex max-w-full items-center gap-1 rounded-full border border-border bg-muted/60 py-1 ps-3 pe-1 text-xs">
          <span className="truncate">{chip.label}</span>
          <Button variant="ghost" size="md" iconOnly hitArea="md" aria-label={chip.removeLabel} onClick={chip.onRemove} icon={<XIcon aria-hidden="true" />}>
            {chip.removeLabel}
          </Button>
        </span>
      ))}
    </div>
  );
}
