import { Checkbox } from '@/components/common/Checkbox';
import { Input } from '@/components/common/Input';
import { Button } from '@/components/common/Button';
import { Field } from '@/components/common/Field';
import { Cluster, Grid } from '@/components/common/layout/layout';
import type { FormEvent } from 'react';
import { FormModal } from '@/components/common/modal/FormModal';
import { t } from '@/lib/i18n/t';
import {
  ExerciseDetailFields,
  blankExerciseDetails,
  type ExerciseChoiceOptions,
  type ExerciseDetailValues,
  type ExerciseOption,
} from '../shared/exercises/ExerciseDetailFields';

export type { ExerciseOption };

export type ExerciseFields = ExerciseDetailValues & { is_active: boolean };

export const blankExerciseFields = (): ExerciseFields => ({ ...blankExerciseDetails(), is_active: true });

type Props = {
  idPrefix: string;
  fields: ExerciseFields;
  onChange: (fields: ExerciseFields) => void;
  options: ExerciseChoiceOptions;
  legacy?: Partial<Record<'target_munscle' | 'body_area' | 'difficulety_klevel', string>>;
  errors: Record<string, string>;
  busy: boolean;
  title: string;
  subtitle: string;
  dialogId: string;
  open: boolean;
  onClose: () => void;
  onSubmit: (files: File[]) => void;
  submitLabel: string;
  busyLabel: string;
  withFiles?: boolean;
};

export function ExerciseFormModal({ idPrefix, fields, onChange, options, legacy = {}, errors, busy, title, subtitle, dialogId, open, onClose, onSubmit, submitLabel, busyLabel, withFiles = false }: Props) {
  const set = (patch: Partial<ExerciseFields>) => onChange({ ...fields, ...patch });
  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (busy || !event.currentTarget.reportValidity()) return;
    const input = event.currentTarget.querySelector<HTMLInputElement>('input[type=file]');
    onSubmit(input?.files ? Array.from(input.files) : []);
  };

  return (
    <FormModal title={title} subtitle={subtitle} dialogId={dialogId} open={open} locked={busy} onClose={onClose} size="wide">
      <form onSubmit={submit}>
        <fieldset disabled={busy}>
          <ExerciseDetailFields idPrefix={idPrefix} fields={fields} options={options} legacy={legacy} errors={errors} onChange={onChange} />
          <Grid>
            {withFiles && (
              <Field id={`${idPrefix}-files`} label={t('physio.exercise_form.attachments')} full>
                <Input id={`${idPrefix}-files`} type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" multiple />
              </Field>
            )}
            <Field label={t('physio.exercise_form.status')}>
              <Checkbox id={`${idPrefix}-active`} checked={fields.is_active} onCheckedChange={(checked) => set({ is_active: checked })} label={fields.is_active ? t('physio.exercise_form.active') : t('physio.exercise_form.inactive')} />
            </Field>
          </Grid>
        </fieldset>
        <Cluster>
          <Button variant="secondary" type="button" disabled={busy} onClick={onClose}>{t('physio.exercise_form.cancel')}</Button>
          <Button variant="primary" type="submit" disabled={busy} busy={busy} busyLabel={busyLabel}>{submitLabel}</Button>
        </Cluster>
      </form>
    </FormModal>
  );
}
