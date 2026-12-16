import { CheckIcon } from '@/components/common/icons';

export interface CountCard {
  key: string;
  label: string;
  /** The formatted number, or "—" while it loads. */
  value: string;
  /** The spoken name of the card: "42 Total". */
  ariaLabel: string;
  selected: boolean;
}

/**
 * A row of equal cards with a count and a label, each a toggle filter (the caseload counts above the physio patient
 * list). The selected card is tinted and ticked. `label` names the group for a screen reader.
 */
export function CountCards({ label, cards, loading = false, onSelect }: { label: string; cards: CountCard[]; loading?: boolean; onSelect: (key: string) => void }) {
  return (
    <div className="grid grid-cols-3 gap-2" role="group" aria-label={label} aria-busy={loading || undefined}>
      {cards.map((card) => (
        <button
          key={card.key}
          type="button"
          aria-label={card.ariaLabel}
          aria-pressed={card.selected}
          onClick={() => onSelect(card.key)}
          className={`relative flex min-h-14 min-w-0 items-center justify-between gap-2 rounded-lg border px-3 py-2 text-start focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${card.selected ? 'border-primary bg-primary/10 text-foreground' : 'border-border bg-card hover:bg-accent/50'}`}
        >
          <span className="flex min-w-0 flex-col">
            <span className="text-lg leading-tight font-semibold tabular-nums">{card.value}</span>
            <span className="truncate text-xs text-muted-foreground">{card.label}</span>
          </span>
          {card.selected ? <CheckIcon aria-hidden="true" className="size-4 shrink-0 text-primary" /> : null}
        </button>
      ))}
    </div>
  );
}
