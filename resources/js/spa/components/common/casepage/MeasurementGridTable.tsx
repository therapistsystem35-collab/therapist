import { Input } from '@/components/common/Input';
import { formatNumber } from '@/lib/format';
import { t } from '@/lib/i18n/t';
import { cellInvalid, cellValue, notableGap, rowGap, type GridCells, type MeasurementGrid } from './assessmentGrid';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/** A value with its unit, kept left to right inside Arabic text. */
function Measure({ value, unit }: { value: number; unit: string }) {
  return (
    <bdi dir="ltr" className="tabular-nums">
      {formatNumber(value)}
      {unit}
    </bdi>
  );
}

/**
 * The ROM or strength grid as a table: a row per joint or muscle, the two sides, and the gap between them (tinted
 * when notable). Read mode shows the values; `onChange` turns the sides into inputs, each with the previous form's
 * value under it ("was 70°").
 */
export function MeasurementGridTable({
  grid,
  cells,
  previous,
  onChange,
}: {
  grid: MeasurementGrid;
  cells: GridCells;
  previous?: Record<string, Record<string, number | null>> | null;
  onChange?: (row: string, column: string, value: string) => void;
}) {
  const [left, right] = grid.columns;
  const unit = grid.unit === '°' ? '°' : '';
  const editing = onChange !== undefined;

  return (
    <section aria-labelledby={`${grid.name}-title`} className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h3 id={`${grid.name}-title`} className="m-0 text-sm font-semibold text-foreground">
          {text(grid.unit === '°' ? 'progress_rom' : 'progress_strength')}
        </h3>
        {grid.min !== null && grid.max !== null ? (
          <span className="rounded-md bg-primary-soft px-2 py-1 text-xs font-medium text-primary-ink">
            {text(grid.unit === '°' ? 'rom_scale' : 'strength_scale', { min: grid.min, max: grid.max })}
          </span>
        ) : null}
      </div>
      <div className="overflow-x-auto rounded-md border">
        <table className="w-full border-collapse text-sm">
          <thead className="bg-band text-xs text-muted-foreground">
            <tr>
              <th scope="col" className="px-3 py-2 text-start font-medium">
                {text(grid.unit === '°' ? 'assess_joint' : 'assess_muscle')}
              </th>
              <th scope="col" className="px-3 py-2 text-start font-medium">
                {left.label}
              </th>
              <th scope="col" className="px-3 py-2 text-start font-medium">
                {right.label}
              </th>
              <th scope="col" className="px-3 py-2 text-end font-medium">
                {text('assess_gap')}
              </th>
            </tr>
          </thead>
          <tbody>
            {grid.rows.map((row) => {
              const gap = rowGap(grid, cells, row.key);
              const cell = (column: { key: string; label: string }) => {
                const value = cells[row.key]?.[column.key] ?? '';
                if (!editing) {
                  const number = cellValue(cells, row.key, column.key);
                  return number === null ? <span className="text-muted-foreground">—</span> : <span className="font-semibold"><Measure value={number} unit={unit} /></span>;
                }
                const before = previous?.[row.key]?.[column.key];
                const invalid = cellInvalid(grid, value);
                const id = `${grid.name}-${row.key}-${column.key}`;
                return (
                  <span className="flex items-center gap-2">
                    <span className="w-20 shrink-0 tabular-nums">
                      <Input
                        id={id}
                        inputMode="decimal"
                        autoComplete="off"
                        aria-label={text('assess_cell', { row: row.label, side: column.label })}
                        invalid={invalid}
                        aria-describedby={before !== undefined && before !== null ? `${id}-was` : undefined}
                        value={value}
                        onChange={(event) => onChange(row.key, column.key, event.target.value)}
                      />
                    </span>
                    {before !== undefined && before !== null ? (
                      <span id={`${id}-was`} className="text-xs whitespace-nowrap text-muted-foreground">
                        {text('assess_was', { value: `${formatNumber(before)}${unit}` })}
                      </span>
                    ) : null}
                  </span>
                );
              };

              return (
                <tr key={row.key} className="border-t">
                  <th scope="row" className="px-3 py-2 text-start font-medium">
                    {row.label}
                  </th>
                  <td className="px-3 py-2">{cell(left)}</td>
                  <td className="px-3 py-2">{cell(right)}</td>
                  <td className="px-3 py-2 text-end">
                    {gap === null ? (
                      <span className="text-muted-foreground">—</span>
                    ) : (
                      <span data-notable={notableGap(grid, gap) || undefined} className={notableGap(grid, gap) ? 'rounded-full bg-soft-warning px-2 py-0.5 font-semibold text-soft-warning-foreground' : 'px-2 py-0.5'}>
                        <Measure value={gap} unit={unit} />
                      </span>
                    )}
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
    </section>
  );
}
