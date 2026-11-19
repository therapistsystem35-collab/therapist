import { DatePicker } from '@/components/common/DatePicker';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { PainSlider } from '@/components/common/session/PainSlider';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalFieldCell, ModalFieldGrid, PhysioModalForm } from '@/components/common/modal/PhysioModalForm';
import { ModalSection } from '@/components/common/SectionLabel';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { t } from '@/lib/i18n/t';
import type { CaseSessionFields } from '../../../../lib/api/physio/cases';
import type { FormModalState } from '../../../../lib/hooks/useFormModal';
import { PROGRESSIONS } from './caseForms';
import { useFieldsDirty } from './useFieldsDirty';

const text = (key: string): string => t(`physio.patients_case_detail_page.${key}`);

/** "Log Session" / "New Session" (Filament log-session-modal): date, duration, progression, the two pain sliders, notes and feedback. */
export function NewSessionModal({ form }: { form: FormModalState<CaseSessionFields, never> }) {
  const dirty = useFieldsDirty(form.open, form.fields);
  const { fields, errors, set } = form;
  const slider = (key: 'sessionForm_pain_before' | 'sessionForm_pain_after', id: string, label: string) => (
    <ModalFieldCell wide>
      <PainSlider id={id} label={label} value={Number(fields[key])} error={errors[key]} onChange={(value) => set({ [key]: String(value) })} />
    </ModalFieldCell>
  );

  return (
    <FormModal
      title={text('log_session')}
      subtitle={text('new_session_subtitle')}
      dialogId="log-session"
      size="form"
      frame="physio"
      mobileFullScreen
      submitLabel={text('save_session')}
      busyLabel={text('saving')}
      formId="log-session-form"
      dirty={dirty}
      {...form.modal}
    >
      <PhysioModalForm id="log-session-form" pending={form.pending} onSubmit={form.submit}>
        <ModalSection>
          <ModalFieldGrid>
            <ModalFieldCell wide>
              <Field id="log-session-date" label={text('session_date')} required error={errors.sessionForm_date}>
                <DatePicker required iconPosition="end" value={fields.sessionForm_date} onChange={(value) => set({ sessionForm_date: value })} />
              </Field>
            </ModalFieldCell>
            <div className="min-w-0">
              <Field id="log-session-duration" label={text('duration_minutes')} error={errors.sessionForm_duration}>
                <Input type="number" min={1} max={480} placeholder={text('duration_placeholder')} value={fields.sessionForm_duration} onChange={(event) => set({ sessionForm_duration: event.target.value })} />
              </Field>
            </div>
            <div className="min-w-0">
              <Field id="log-session-progression" label={text('progression_evaluation')} error={errors.sessionForm_progression}>
                <Select value={fields.sessionForm_progression} onChange={(event) => set({ sessionForm_progression: event.target.value })}>
                  <option value="">{text('select_progression')}</option>
                  {PROGRESSIONS.map(([value, key]) => <option key={value} value={value}>{text(key)}</option>)}
                </Select>
              </Field>
            </div>
            {slider('sessionForm_pain_before', 'log-session-pain-before', text('pain_level_before'))}
            {slider('sessionForm_pain_after', 'log-session-pain-after', text('pain_level_after'))}
            <ModalFieldCell wide>
              <Field id="log-session-notes" label={text('notes')} error={errors.sessionForm_notes}>
                <Textarea rows={5} maxLength={5000} placeholder={text('session_notes_placeholder')} value={fields.sessionForm_notes} onChange={(event) => set({ sessionForm_notes: event.target.value })} />
              </Field>
            </ModalFieldCell>
            <ModalFieldCell wide>
              <Field id="log-session-feedback" label={text('feedback')} error={errors.sessionForm_feedback}>
                <Textarea rows={5} maxLength={5000} placeholder={text('session_feedback_placeholder')} value={fields.sessionForm_feedback} onChange={(event) => set({ sessionForm_feedback: event.target.value })} />
              </Field>
            </ModalFieldCell>
          </ModalFieldGrid>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}
