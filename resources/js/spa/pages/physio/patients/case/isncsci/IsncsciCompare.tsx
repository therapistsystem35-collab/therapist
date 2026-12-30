import { useState } from 'react';
import { Card } from '@/components/common/Card';
import { IsncsciTable } from '@/components/common/casepage/IsncsciParts';
import { Field } from '@/components/common/Field';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { IsncsciExamRecord } from '../../../../../lib/api/physio/caseIsncsci';
import { totalChange } from './isncsciModel';
import { resultText, totalText } from './IsncsciResults';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.case_isncsci.${key}`, replace);

const TOTALS = [
  ['upper_extremity', 'upperExtremity', 50],
  ['lower_extremity', 'lowerExtremity', 50],
  ['light_touch', 'lightTouch', 112],
  ['pin_prick', 'pinPrick', 112],
] as const;

/** "+22", "−4", "0"; no difference when either total is not a number (ND, or several values). */
function changeText(from: string | undefined, to: string | undefined): string {
  const change = totalChange(from, to);
  if (change === null) return text('no_change');
  if (change > 0) return `+${change}`;
  return change < 0 ? `−${Math.abs(change)}` : '0';
}

/**
 * Two completed exams side by side: grade, level and each total with its change. The earlier exam defaults to the
 * second newest, the later one to the newest. `exams` is newest first.
 */
export function IsncsciCompare({ exams }: { exams: IsncsciExamRecord[] }) {
  const { locale } = useLocale();
  const completed = exams.filter((exam) => exam.status === 'completed' && exam.results !== null);
  const [fromIndex, setFromIndex] = useState(1);
  const [toIndex, setToIndex] = useState(0);

  if (completed.length < 2) {
    return (
      <Card spacing="relaxed" divided={false} title={text('compare')}>
        <Text size="sm" tone="muted">{text('compare_need_two')}</Text>
      </Card>
    );
  }

  const from = completed[Math.min(fromIndex, completed.length - 1)];
  const to = completed[Math.min(toIndex, completed.length - 1)];
  const label = (exam: IsncsciExamRecord) => `${formatServerDay(exam.exam_date, locale)} · ${resultText(exam.results?.classification.ASIAImpairmentScale, 'grade')}`;
  const picker = (id: string, title: string, value: number, onChange: (index: number) => void) => (
    <Field id={id} label={title}>
      <Select value={String(value)} onChange={(event) => onChange(Number(event.target.value))}>
        {completed.map((exam, index) => <option key={exam.id} value={String(index)}>{label(exam)}</option>)}
      </Select>
    </Field>
  );

  return (
    <Card spacing="relaxed" divided={false} title={text('compare')}>
      <div className="grid gap-4">
        <div className="grid gap-4 md:grid-cols-2">
          {picker('isncsci-compare-from', text('compare_from'), fromIndex, setFromIndex)}
          {picker('isncsci-compare-to', text('compare_to'), toIndex, setToIndex)}
        </div>
        <IsncsciTable
          scroll
          columns={[from ? formatServerDay(from.exam_date, locale) : '', to ? formatServerDay(to.exam_date, locale) : '', text('change')]}
          rows={[
            { key: 'ais', label: text('ais'), cells: [resultText(from?.results?.classification.ASIAImpairmentScale, 'grade'), resultText(to?.results?.classification.ASIAImpairmentScale, 'grade'), ''] },
            { key: 'nli', label: text('nli'), cells: [resultText(from?.results?.classification.neurologicalLevelOfInjury), resultText(to?.results?.classification.neurologicalLevelOfInjury), ''] },
            ...TOTALS.map(([key, field, max]) => ({
              key,
              label: text(key),
              cells: [totalText(from?.results?.totals[field], max), totalText(to?.results?.totals[field], max), changeText(from?.results?.totals[field], to?.results?.totals[field])],
            })),
          ]}
        />
      </div>
    </Card>
  );
}
