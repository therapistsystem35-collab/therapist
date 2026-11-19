import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { ModalFieldCell } from '@/components/common/modal/PhysioModalForm';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { EXERCISE_SIDES, type ExerciseDoseFields as Dose } from '@/lib/api/physio/caseSession';
import type { FieldErrors } from '@/lib/api/mutation';
import { panelText, SIDE_KEYS } from './sessionFormat';

/** The dose fields of the add exercise modal (sets, reps, duration, weight, how often, side, equipment, notes). */
export function ExerciseDoseFields({ idPrefix, dose, errors, onChange }: { idPrefix: string; dose: Dose; errors: FieldErrors; onChange: (patch: Partial<Dose>) => void }) {
  const number = (key: 'sets' | 'reps' | 'duration_seconds' | 'weight' | 'times_per_day' | 'days_per_week', label: string, placeholder: string, min: number, max: number, step?: string) => (
    <ModalFieldCell>
      <Field id={`${idPrefix}-${key}`} label={label} error={errors[`exerciseForm_${key}`]}>
        <Input type="number" min={min} max={max} step={step} placeholder={placeholder} value={dose[key]} onChange={(event) => onChange({ [key]: event.target.value })} />
      </Field>
    </ModalFieldCell>
  );

  return (
    <>
      {number('sets', panelText('field_sets'), panelText('ph_sets'), 1, 20)}
      {number('reps', panelText('field_reps'), panelText('ph_reps'), 1, 500)}
      {number('duration_seconds', panelText('field_duration'), panelText('ph_duration'), 1, 86400)}
      {number('weight', panelText('field_weight'), panelText('ph_weight'), 0, 1000, '0.5')}
      {number('times_per_day', panelText('field_times_per_day'), panelText('ph_times'), 1, 10)}
      {number('days_per_week', panelText('field_days_per_week'), panelText('ph_days'), 1, 7)}
      <ModalFieldCell>
        <Field id={`${idPrefix}-side`} label={panelText('field_side')} error={errors.exerciseForm_side}>
          <Select value={dose.side} onChange={(event) => onChange({ side: event.target.value })}>
            <option value="">{panelText('side_not_set')}</option>
            {EXERCISE_SIDES.map((side) => <option key={side} value={side}>{panelText(SIDE_KEYS[side])}</option>)}
          </Select>
        </Field>
      </ModalFieldCell>
      <ModalFieldCell>
        <Field id={`${idPrefix}-equipment`} label={panelText('field_equipment')} error={errors.exerciseForm_equipment}>
          <Input maxLength={255} placeholder={panelText('ph_equipment')} value={dose.equipment} onChange={(event) => onChange({ equipment: event.target.value })} />
        </Field>
      </ModalFieldCell>
      <ModalFieldCell wide>
        <Field id={`${idPrefix}-notes`} label={panelText('field_notes')} error={errors.exerciseForm_notes}>
          <Textarea rows={2} maxLength={1000} placeholder={panelText('ph_exercise_notes')} value={dose.notes} onChange={(event) => onChange({ notes: event.target.value })} />
        </Field>
      </ModalFieldCell>
    </>
  );
}
