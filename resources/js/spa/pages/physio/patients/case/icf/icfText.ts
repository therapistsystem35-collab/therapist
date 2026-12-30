import { t } from '@/lib/i18n/t';
import type { IcfSource } from '../../../../../lib/api/physio/caseIcf';
import { MAX_TEXT, type IcfBox } from './icfModel';

/** physio.case_icf copy. */
export const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.case_icf.${key}`, replace);

export const boxName = (box: IcfBox): string => text(`box_${box}`);
export const boxHint = (box: IcfBox): string => text(`hint_${box}`);
export const qualifierName = (qualifier: number): string => text(`q${qualifier}`);

/** The name of a case field the chart prefills from ("Diagnosis", "Leisure activities"…). */
export const sourceLabel = (key: string): string => text(`source_${key}`);

/** Fields copied as "Label: value", since the value alone says little ("Smoking: No"). The rest are copied as written. */
const LABELLED = new Set([
  'injury_type', 'body_area', 'cause', 'profession', 'workplace', 'insurance_provider',
  'physical_activities_level', 'work_type', 'sleep_quality', 'diet_quality', 'smoking', 'alcohol',
  'stress_level', 'motivation_level', 'compliance_level',
]);

const MARITAL = ['single', 'married', 'divorced', 'widowed'];
const EDUCATION = ['primary', 'secondary', 'university', 'postgraduate'];
const SEVERITY = ['mild', 'moderate', 'severe'];

/** A stored value the page words in the viewer's language; anything else as stored. */
function valueText(source: IcfSource): string {
  const value = source.value;
  const lower = value.toLowerCase();
  switch (source.key) {
    case 'pain_map':
      return text('value_pain_map', { count: source.count ?? 0, severity: SEVERITY.includes(lower) ? text(`severity_${lower}`) : value });
    case 'age':
      return text('value_age', { age: value });
    case 'gender':
      return lower === 'male' || lower === 'female' ? text(`value_${lower}`) : value;
    case 'nb_children':
      return text('value_children', { count: value });
    case 'marital_status':
      return MARITAL.includes(lower) ? t(`physio.patients_subjective_info_page.marital_${lower}`) : value;
    case 'educational_level':
      return EDUCATION.includes(lower) ? t(`physio.patients_subjective_info_page.education_${lower}`) : value;
    default:
      return value;
  }
}

/** How a case field reads in the prefill list and as the text of the item it becomes. */
export function sourceText(source: IcfSource): string {
  const value = valueText(source);
  const line = LABELLED.has(source.key) ? `${sourceLabel(source.key)}: ${value}` : value;
  return line.length > MAX_TEXT ? line.slice(0, MAX_TEXT) : line;
}
