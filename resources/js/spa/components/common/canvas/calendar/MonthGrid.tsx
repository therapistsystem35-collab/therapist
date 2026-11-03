import type { ReactNode } from 'react';
import { ChevronLeftIcon, ChevronRightIcon, Icon } from '@/components/common/icons';
import { Button } from '@/components/common/Button';
import { useT } from '@/lib/i18n/I18nProvider';

export interface MonthGridCell {
  key: string;
  day: number;
  inMonth: boolean;
  count: number;
  isToday: boolean;
  isSelected: boolean;
}

const WEEKDAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];

/** A small month of day buttons with per-day counts, for picking one date. */
export function MonthGrid({
  title,
  cells,
  cellLabel,
  onPrevious,
  onNext,
  onPick,
  hint,
}: {
  title: ReactNode;
  cells: MonthGridCell[];
  cellLabel: (cell: MonthGridCell) => string;
  onPrevious: () => void;
  onNext: () => void;
  onPick: (key: string) => void;
  hint?: ReactNode;
}) {
  const { t } = useT();
  return (
    <div className="flex flex-col gap-3">
      <div className="flex items-center justify-between gap-2">
        <Button variant="secondary" type="button" aria-label={t('kit.calendar.previous_month')} onClick={onPrevious}>
          <Icon icon={ChevronLeftIcon} />
        </Button>
        <p className="text-control font-semibold text-foreground">{title}</p>
        <Button variant="secondary" type="button" aria-label={t('kit.calendar.next_month')} onClick={onNext}>
          <Icon icon={ChevronRightIcon} />
        </Button>
      </div>
      <div className="grid grid-cols-7 gap-1" aria-hidden="true">
        {WEEKDAYS.map((label) => <span key={label} className="text-center text-label text-muted-foreground">{label}</span>)}
      </div>
      <div className="grid grid-cols-7 gap-1" role="grid" aria-label={t('kit.calendar.month_days')}>
        {cells.map((cell) => (
          <button
            key={`${cell.key}-${cell.inMonth ? 'in' : 'out'}`}
            type="button"
            role="gridcell"
            className={`flex min-h-10 flex-col items-center justify-center rounded-md text-label ${cell.inMonth ? 'text-foreground' : 'text-muted-foreground'} ${cell.isSelected ? 'bg-primary text-primary-foreground' : cell.isToday ? 'border border-primary' : 'hover:bg-accent'}`}
            aria-pressed={cell.isSelected}
            aria-label={cellLabel(cell)}
            onClick={() => onPick(cell.key)}
          >
            <span>{cell.day}</span>
            {cell.count > 0 ? <span className="text-[0.65rem] opacity-80">{cell.count}</span> : null}
          </button>
        ))}
      </div>
      {hint !== undefined ? <p className="text-label text-muted-foreground">{hint}</p> : null}
    </div>
  );
}
