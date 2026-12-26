import { useId, useState } from 'react';
import { Button } from '@/components/common/Button';
import { DatePicker } from '@/components/common/DatePicker';
import { Field } from '@/components/common/Field';
import { FilterMenuButton } from '@/components/common/FilterMenuButton';
import { Stack } from '@/components/common/layout/layout';
import { Popover } from '@/components/common/Popover';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Select } from '@/components/common/Select';
import { SoftButton } from '@/components/common/SoftButton';
import { Text } from '@/components/common/Text';
import { t } from '@/lib/i18n/t';

export type StatementRange = { from: string; to: string };

type Props = {
  /** The applied preset: weekly, monthly or yearly. */
  period: string;
  /** A custom date range is applied. */
  custom: boolean;
  range: StatementRange;
  currency: string;
  onPeriod: (period: string) => void;
  onRange: (range: StatementRange) => void;
  onClear: () => void;
  onCurrency: (currency: 'USD' | 'LBP') => void;
};

const PERIOD_LABEL = {
  weekly: 'period_weekly',
  monthly: 'period_monthly',
  yearly: 'period_yearly',
} as const;

/**
 * The view bar's filter: a trigger that names the period ("Weekly", "This year", "Custom range"; tinted on a custom range)
 * and a popover with the Period select, the date range with Apply and Clear, and the currency. A period and a currency
 * apply at once; a date range waits for Apply.
 */
export function IncomeFilterMenu({ period, custom, range, currency, onPeriod, onRange, onClear, onCurrency }: Props) {
  const base = useId();
  const [open, setOpen] = useState(false);
  const [draft, setDraft] = useState(range);
  const [seen, setSeen] = useState(range);

  // The applied range changed from outside (Clear, a period pick): the inputs follow it.
  if (range.from !== seen.from || range.to !== seen.to) {
    setSeen(range);
    setDraft(range);
  }

  const complete = draft.from !== '' && draft.to !== '';
  const ordered = complete && draft.from <= draft.to;
  const key = PERIOD_LABEL[period as keyof typeof PERIOD_LABEL] ?? PERIOD_LABEL.monthly;
  const summary = custom ? t('physio.income_statement_page.period_custom') : t(`physio.income_statement_page.${key}`);
  const title = t('physio.income_statement_page.filter_title');

  return (
    <Popover
      align="end"
      width="md"
      open={open}
      onOpenChange={setOpen}
      label={t('physio.income_statement_page.statement_filters')}
      trigger={<FilterMenuButton active={custom} title={title} aria-label={title}>{summary}</FilterMenuButton>}
    >
      <Stack gap="3">
        <Field id={`${base}-period`} label={t('physio.income_statement_page.period_label')}>
          <Select
            id={`${base}-period`}
            aria-label={t('physio.income_statement_page.filter_by_period')}
            value={custom ? '' : period}
            onChange={(event) => onPeriod(event.target.value)}
          >
            {custom ? <option value="" hidden /> : null}
            <option value="weekly">{t('physio.income_statement_page.period_weekly')}</option>
            <option value="monthly">{t('physio.income_statement_page.period_monthly')}</option>
            <option value="yearly">{t('physio.income_statement_page.period_yearly')}</option>
          </Select>
        </Field>

        <Field id={`${base}-range`} label={t('physio.income_statement_page.date_range')} error={complete && !ordered ? t('kit.date_range.order') : null}>
          <div className="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2">
            <div className="min-w-0">
              <DatePicker
                id={`${base}-from`}
                aria-label={t('physio.income_statement_page.from_date')}
                value={draft.from}
                max={draft.to || undefined}
                onChange={(from) => setDraft({ ...draft, from })}
              />
            </div>
            <Text as="span" tone="muted" size="caption">{t('physio.income_statement_page.date_range_to')}</Text>
            <div className="min-w-0">
              <DatePicker
                id={`${base}-to`}
                aria-label={t('physio.income_statement_page.to_date')}
                value={draft.to}
                min={draft.from || undefined}
                onChange={(to) => setDraft({ ...draft, to })}
              />
            </div>
          </div>
        </Field>

        <Field label={t('physio.income_statement_page.currency')}>
          <SegmentedControl
            variant="track"
            full
            label={t('physio.income_statement_page.currency')}
            value={currency}
            options={[
              { value: 'USD', label: t('physio.income_statement_page.usd') },
              { value: 'LBP', label: t('physio.income_statement_page.lbp_l_l') },
            ]}
            onChange={(value) => onCurrency(value === 'LBP' ? 'LBP' : 'USD')}
          />
        </Field>

        <div className="flex items-center gap-2">
          <SoftButton
            tone="primary"
            size="compact"
            disabled={!ordered}
            onClick={() => {
              onRange(draft);
              setOpen(false);
            }}
          >
            {t('physio.income_statement_page.apply')}
          </SoftButton>
          {custom ? (
            <Button
              variant="ghost"
              size="sm"
              aria-label={t('physio.income_statement_page.clear_date_range')}
              onClick={() => {
                onClear();
                setOpen(false);
              }}
            >
              {t('physio.income_statement_page.clear')}
            </Button>
          ) : null}
        </div>
      </Stack>
    </Popover>
  );
}
