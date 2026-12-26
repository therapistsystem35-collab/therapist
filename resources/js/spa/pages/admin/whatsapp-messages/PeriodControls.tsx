import { useState } from 'react';
import { PERIODS } from '../whatsappMessageDisplay';

const ROOT = 'whatsapp-reminders-page';

/**
 * Period pills apply at once; Custom opens From and To, which wait for Apply (main's setPeriod, applyCustomRange and
 * ValidatesCustomDateRangeApply). The date-order message and Clear dates are kept from the earlier React page.
 */
export function PeriodControls({
  period,
  from,
  to,
  onPreset,
  onApply,
  onClear,
}: {
  period: string;
  from: string;
  to: string;
  onPreset: (value: string) => void;
  onApply: (from: string, to: string) => void;
  onClear: () => void;
}) {
  const [customOpen, setCustomOpen] = useState(period === 'custom');
  const [dateFrom, setDateFrom] = useState(from);
  const [dateTo, setDateTo] = useState(to);

  // The URL changed (back button, a preset): show its dates.
  const [applied, setApplied] = useState({ from, to });
  if (applied.from !== from || applied.to !== to) {
    setApplied({ from, to });
    setDateFrom(from);
    setDateTo(to);
  }

  const custom = customOpen || period === 'custom';
  const canApply = dateFrom !== '' && dateTo !== '';
  const misordered = canApply && dateFrom > dateTo;

  return (
    <div className={`${ROOT}__period`}>
      <div className={`${ROOT}__pill-row`} role="group" aria-label="Period">
        {PERIODS.map((preset) => (
          <button
            key={preset.value}
            type="button"
            className={`${ROOT}__pill${!custom && period === preset.value ? ` ${ROOT}__pill--active` : ''}`}
            aria-pressed={!custom && period === preset.value}
            onClick={() => {
              setCustomOpen(false);
              onPreset(preset.value);
            }}
          >
            {preset.label}
          </button>
        ))}
        <button
          type="button"
          className={`${ROOT}__pill${custom ? ` ${ROOT}__pill--active` : ''}`}
          aria-pressed={custom}
          onClick={() => setCustomOpen(true)}
        >
          Custom
        </button>
      </div>

      {custom ? (
        <div className={`${ROOT}__range`}>
          <label className={`${ROOT}__sr-only`} htmlFor="whatsapp-reminders-from">From date</label>
          <input id="whatsapp-reminders-from" type="date" value={dateFrom} onChange={(event) => setDateFrom(event.target.value)} />
          <span aria-hidden="true">to</span>
          <label className={`${ROOT}__sr-only`} htmlFor="whatsapp-reminders-to">To date</label>
          <input id="whatsapp-reminders-to" type="date" value={dateTo} onChange={(event) => setDateTo(event.target.value)} />
          <button
            type="button"
            className={`${ROOT}__button ${ROOT}__button--primary`}
            disabled={!canApply}
            onClick={() => {
              if (!misordered) {
                setCustomOpen(false);
                onApply(dateFrom, dateTo);
              }
            }}
          >
            Apply
          </button>
          {dateFrom !== '' || dateTo !== '' ? (
            <button
              type="button"
              className={`${ROOT}__button`}
              onClick={() => {
                setDateFrom('');
                setDateTo('');
                if (period === 'custom') {
                  onClear();
                }
              }}
            >
              Clear dates
            </button>
          ) : null}
          {misordered ? <p className={`${ROOT}__range-error`} role="alert">From date must be on or before To date.</p> : null}
        </div>
      ) : null}
    </div>
  );
}
