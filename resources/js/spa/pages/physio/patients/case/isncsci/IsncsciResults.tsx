import { IsncsciStat, IsncsciTable } from '@/components/common/casepage/IsncsciParts';
import { Text } from '@/components/common/Text';
import { t } from '@/lib/i18n/t';
import { levelLabel, possibleValues, type Calculation, type IsncsciResults as Results } from './isncsciModel';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.case_isncsci.${key}`, replace);

/** How a result reads: a grade stays a letter (A-E), completeness spells C and I, a level spells INT, NA and ND. */
export type ResultKind = 'grade' | 'completeness' | 'level';

const WORDS: Record<ResultKind, Record<string, string>> = {
  grade: {},
  completeness: { C: 'complete', I: 'incomplete' },
  level: { INT: 'intact', NA: 'not_applicable', ND: 'not_determinable' },
};

/** One value as read; a package `*` stays on the value. */
function word(value: string, kind: ResultKind): string {
  const star = value.match(/\*+$/)?.[0] ?? '';
  const base = value.slice(0, value.length - star.length);
  const key = WORDS[kind][base];
  return (key ? text(key) : levelLabel(base)) + star;
}

/** A result as read. Several values (from NT scores) are listed as possible: none is picked. */
export function resultText(value: string | undefined, kind: ResultKind = 'level'): string {
  const values = possibleValues(value ?? '');
  if (values.length === 0) return '—';
  if (values.length === 1) return word(values[0] ?? '', kind);
  return text('possible', { values: values.map((one) => word(one, kind)).join(', ') });
}

/** A total with its maximum ("68 / 112"); ND and other non-numbers read as words. */
export function totalText(value: string | undefined, max: number): string {
  const read = resultText(value);
  return /^\d+$/.test((value ?? '').trim()) ? text('out_of', { value: read, max }) : read;
}

type SideValues = { sensoryRight: string; sensoryLeft: string; motorRight: string; motorLeft: string };

const sidesRows = (values: SideValues) => [
  { key: 'sensory', label: text('sensory'), cells: [resultText(values.sensoryRight), resultText(values.sensoryLeft)] },
  { key: 'motor', label: text('motor'), cells: [resultText(values.motorRight), resultText(values.motorLeft)] },
];

const SIDE_TOTALS = [
  ['upper_extremity', 'upperExtremity', 25],
  ['lower_extremity', 'lowerExtremity', 25],
  ['motor', 'motor', 50],
  ['light_touch', 'lightTouch', 56],
  ['pin_prick', 'pinPrick', 56],
] as const;

export function IsncsciResultsView({ results }: { results: Results }) {
  const { classification, totals } = results;
  const sides = [text('right'), text('left')];
  return (
    <div className="grid gap-6">
      <div className="grid gap-3 md:grid-cols-3">
        <IsncsciStat label={text('ais')} value={resultText(classification.ASIAImpairmentScale, 'grade')} />
        <IsncsciStat label={text('nli')} value={resultText(classification.neurologicalLevelOfInjury)} />
        <IsncsciStat label={text('completeness')} value={resultText(classification.injuryComplete, 'completeness')} />
      </div>
      <div className="grid gap-6 md:grid-cols-2">
        <IsncsciTable title={text('neuro_levels')} columns={sides} rows={sidesRows(classification.neurologicalLevels)} />
        <IsncsciTable title={text('zpp')} columns={sides} rows={sidesRows(classification.zoneOfPartialPreservations)} />
      </div>
      <div className="grid gap-6 md:grid-cols-2">
        <IsncsciTable
          title={text('totals')}
          columns={['']}
          rows={[
            { key: 'uems', label: text('upper_extremity'), cells: [totalText(totals.upperExtremity, 50)] },
            { key: 'lems', label: text('lower_extremity'), cells: [totalText(totals.lowerExtremity, 50)] },
            { key: 'lt', label: text('light_touch'), cells: [totalText(totals.lightTouch, 112)] },
            { key: 'pp', label: text('pin_prick'), cells: [totalText(totals.pinPrick, 112)] },
          ]}
        />
        <IsncsciTable
          title={text('side_totals')}
          columns={sides}
          rows={SIDE_TOTALS.map(([label, key, max]) => ({ key, label: text(label), cells: [totalText(totals.right[key], max), totalText(totals.left[key], max)] }))}
        />
      </div>
    </div>
  );
}

/** The live result while editing: what is still missing, or the classification. */
export function IsncsciCalculationView({ calculation }: { calculation: Calculation }) {
  if (calculation.state === 'incomplete') {
    return (
      <Text size="sm" tone="muted" role="status">
        {calculation.remaining === 1 ? text('remaining_one') : text('remaining_many', { count: calculation.remaining })}
      </Text>
    );
  }
  if (calculation.state === 'error') {
    return <Text size="sm" tone="danger" role="status">{text('calc_error')}</Text>;
  }
  return <IsncsciResultsView results={calculation.results} />;
}
