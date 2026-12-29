import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { caseAction } from './CaseControls';
import { Checkbox } from '@/components/common/Checkbox';
import { ClipboardListIcon, Icon, PlusIcon } from '@/components/common/icons';
import { useId } from 'react';
import { formatServerLabel } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { TemplateEntryRow } from './TemplateEntryTable';

export type AssessmentRailCompare<Row> = {
  /** Picking two forms is on: each row is a checkbox. */
  selecting: boolean;
  picked: string[];
  /** Some template has two forms with answers; without it there is no Compare button. */
  available: boolean;
  /** The row can be picked now (it has answers and, once one is picked, is of the same template). */
  pickable: (row: Row) => boolean;
  onStart: () => void;
  onToggle: (row: Row, checked: boolean) => void;
  onConfirm: () => void;
  onCancel: () => void;
};

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/** The date part of a "Dec 28, 2026 8:58 PM" label. */
const dayOf = (label: string): string => label.match(/^(.+?)\s+\d{1,2}:\d{2}/u)?.[1] ?? label;

/**
 * The Assessments tab's list: Assign template on top (open case), "N filled · N pending", then one row per assigned
 * template in the API's order (newest assignment first): name, when it was assigned or filled, one status badge. The
 * open row is tinted with a bar on its start edge (`aria-current`); it reads Unsaved while its form holds edits.
 * `compare` works like the Sessions list's: Compare turns each row into a checkbox, with a bar holding the count,
 * Compare and Cancel. Once one form is picked, only forms of the same template stay pickable (the others are locked
 * and dimmed), and two at most.
 */
export function AssessmentRail<Row extends TemplateEntryRow>({
  rows,
  selectedIds,
  dirty,
  closed,
  onSelect,
  onAssign,
  compare,
}: {
  rows: Row[];
  /** The open row, or both rows of the open comparison. */
  selectedIds: string[];
  dirty: boolean;
  closed: boolean;
  onSelect: (entry: Row) => void;
  onAssign: () => void;
  compare?: AssessmentRailCompare<Row>;
}) {
  const idBase = useId();
  const { locale } = useLocale();
  const day = (value: string) => dayOf(formatServerLabel(value, locale));
  const filled = rows.filter((row) => row.filled).length;
  const pending = rows.length - filled;
  const selecting = compare?.selecting === true;
  const picked = compare?.picked ?? [];
  const firstPick = rows.find((row) => row.id === picked[0]);

  return (
    <Card spacing="relaxed">
      <div className="flex flex-col gap-3">
        {selecting || closed ? null : (
          <Button writes variant="tinted" size="record" faceClassName={`${caseAction} w-full justify-center`} type="button" icon={<Icon icon={PlusIcon} />} onClick={onAssign}>
            {text('assign_template')}
          </Button>
        )}
        {compare === undefined || !compare.available ? null : selecting ? (
          <div role="group" aria-label={text('compare')} className="flex flex-col gap-2 rounded-md border border-border bg-band px-3 py-2">
            <output className="text-sm text-muted-foreground">
              {picked.length === 2
                ? text('compare_selected', { count: 2 })
                : firstPick
                  ? text('assess_compare_locked', { name: firstPick.name })
                  : text('assess_compare_pick')}
            </output>
            <span className="flex flex-wrap items-center gap-2">
              <Button variant="primary" size="record" faceClassName={caseAction} type="button" disabled={picked.length !== 2} onClick={compare.onConfirm}>
                {text('compare')}
              </Button>
              <Button variant="outlined" size="record" faceClassName={caseAction} type="button" onClick={compare.onCancel}>
                {t('kit.cancel')}
              </Button>
            </span>
          </div>
        ) : (
          <Button variant="outlined" size="record" faceClassName={`${caseAction} w-full justify-center`} type="button" icon={<Icon icon={ClipboardListIcon} />} onClick={compare.onStart}>
            {text('compare')}
          </Button>
        )}
        <p className="m-0 flex items-center justify-between gap-2 text-xs text-muted-foreground">
          <span>
            {text('assess_filled_count', { count: filled })} ·{' '}
            <span className={pending > 0 ? 'text-soft-danger-foreground' : undefined}>{text('pending_short', { count: pending })}</span>
          </span>
          <span>{text('assess_newest_first')}</span>
        </p>
        <ul aria-label={text('assess_list')} className="m-0 flex list-none flex-col gap-1 p-0">
          {rows.map((row) => {
            const selected = selectedIds.includes(row.id);
            const partial = !row.filled && row.filled_at_label !== null;
            const when = row.filled_at_label !== null && row.filled
              ? text('assess_filled_on', { date: day(row.filled_at_label) })
              : row.assigned_at_label !== null
                ? text('assess_assigned_on', { date: day(row.assigned_at_label) })
                : '';
            const badge = selected && dirty
              ? <Badge tone="info">{text('assess_unsaved')}</Badge>
              : <Badge tone={row.filled ? 'success' : 'warning'}>{row.filled ? text('filled') : partial ? text('partial') : text('assess_pending')}</Badge>;

            const info = (
              <>
                <span className="flex min-w-0 flex-1 flex-col">
                  <span className="text-sm font-medium [overflow-wrap:anywhere]">{row.name}</span>
                  {when !== '' ? <span className="text-xs text-muted-foreground tabular-nums">{when}</span> : null}
                </span>
                <span className="shrink-0">{badge}</span>
              </>
            );

            if (selecting && compare) {
              const checked = picked.includes(row.id);
              const locked = !checked && (picked.length >= 2 || !compare.pickable(row));
              const id = `${idBase}-${row.id}`;
              return (
                <li key={row.id} className="min-w-0">
                  <div data-locked={locked || undefined} className={`flex items-center gap-2 rounded-md px-3 py-2 transition-[background-color] duration-150 has-[[data-state=checked]]:bg-primary-soft ${locked ? 'opacity-50' : 'hover:bg-band'}`}>
                    <Checkbox
                      id={id}
                      size="md"
                      aria-label={text('assess_compare_select', { name: row.name, date: when })}
                      checked={checked}
                      disabled={locked}
                      onCheckedChange={(value) => compare.onToggle(row, value)}
                    />
                    <label htmlFor={id} aria-hidden="true" className={`flex min-w-0 flex-1 items-center gap-2 text-foreground ${locked ? 'cursor-not-allowed' : 'cursor-pointer'}`}>
                      {info}
                    </label>
                  </div>
                </li>
              );
            }

            return (
              <li key={row.id} className="min-w-0">
                <button
                  type="button"
                  aria-current={selected ? 'true' : undefined}
                  onClick={() => onSelect(row)}
                  className="flex min-h-11 w-full cursor-pointer items-center gap-2 rounded-md border-0 bg-transparent px-3 py-2 text-start text-foreground transition-[background-color] duration-150 hover:bg-band focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary aria-[current=true]:bg-primary-soft aria-[current=true]:shadow-[inset_3px_0_0_var(--primary)] rtl:aria-[current=true]:shadow-[inset_-3px_0_0_var(--primary)]"
                >
                  {info}
                </button>
              </li>
            );
          })}
        </ul>
      </div>
    </Card>
  );
}
