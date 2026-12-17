import { DatePicker } from '@/components/common/DatePicker';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { PainScore } from '@/components/common/session/PainScore';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalFieldCell, PhysioModalForm } from '@/components/common/modal/PhysioModalForm';
import { ModalSection } from '@/components/common/SectionLabel';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { t } from '@/lib/i18n/t';
import type { CaseSessionFields } from '../../../../lib/api/physio/cases';
import type { FormModalState } from '../../../../lib/hooks/useFormModal';
import { PROGRESSIONS } from './caseForms';
import { useFieldsDirty } from './useFieldsDirty';

const text = (key: string): string => t(`physio.patients_case_detail_page.${key}`);

/** "Add session" (Filament log-session-modal): date, duration, progression, the two pain scores, notes and feedback. */
export function NewSessionModal({ form }: { form: FormModalState<CaseSessionFields, never> }) {
  const dirty = useFieldsDirty(form.open, form.fields);
  const { fields, errors, set } = form;
  const score = (key: 'sessionForm_pain_before' | 'sessionForm_pain_after', id: string, label: string) => (
    <ModalFieldCell>
      <PainScore
        id={id}
        label={label}
        value={fields[key] === '' ? null : Number(fields[key])}
        error={errors[key]}
        onChange={(value) => set({ [key]: value === null ? '' : String(value) })}
      />
    </ModalFieldCell>
  );

  return (
    <FormModal
      title={text('add_session')}
      dialogId="log-session"
      size="form"
      bodyClassName="[&_section>h3]:text-xs [&_section>h3]:tracking-wide [&_section>h3]:text-primary-ink [&_section+section]:mt-4 [&_section+section]:border-t [&_section+section]:border-border max-sm:[&_section]:px-4"
      footerClassName="max-sm:grid! max-sm:grid-cols-2 max-sm:py-3!"
      frame="physio"
      mobileFullScreen
      submitLabel={text('save_session')}
      busyLabel={text('saving')}
      formId="log-session-form"
      dirty={dirty}
      {...form.modal}
    >
      <PhysioModalForm id="log-session-form" pending={form.pending} onSubmit={form.submit}>
        <ModalSection label={text('session_details_heading')} labelId="log-session-section">
          <div className="grid min-w-0 gap-3 min-[375px]:grid-cols-[1.25fr_1fr] md:grid-cols-[1.15fr_1fr_1.35fr] max-md:[&>div:last-child]:col-span-full">
            <ModalFieldCell>
              <Field id="log-session-date" label={text('session_date')} required error={errors.sessionForm_date}>
                <DatePicker required iconPosition="end" value={fields.sessionForm_date} onChange={(value) => set({ sessionForm_date: value })} />
              </Field>
            </ModalFieldCell>
            <div className="min-w-0">
              <Field id="log-session-duration" label={text('duration_minutes')} error={errors.sessionForm_duration}>
                <Input
                  type="number"
                  min={1}
                  max={480}
                  placeholder={text('duration_placeholder')}
                  value={fields.sessionForm_duration}
                  onChange={(event) => set({ sessionForm_duration: event.target.value })}
                />
              </Field>
            </div>
            <div className="min-w-0">
              <Field id="log-session-progression" label={text('progression_evaluation')} error={errors.sessionForm_progression}>
                <Select value={fields.sessionForm_progression} onChange={(event) => set({ sessionForm_progression: event.target.value })}>
                  <option value="">{text('select_progression')}</option>
                  {PROGRESSIONS.map(([value, key]) => (
                    <option key={value} value={value}>
                      {text(key)}
                    </option>
                  ))}
                </Select>
              </Field>
            </div>
          </div>
        </ModalSection>
        <ModalSection label={t('physio.patients_case_detail_page.score_heading')} labelId="pain-section">
          <div className="grid min-w-0 gap-3">
            {score('sessionForm_pain_before', 'log-session-pain-before', text('pain_level_before'))}
            {score('sessionForm_pain_after', 'log-session-pain-after', text('pain_level_after'))}
          </div>
        </ModalSection>
        <ModalSection label={t('physio.patients_case_detail_page.notes_heading')} labelId="notes-section">
          <div className="grid min-w-0 gap-3 sm:grid-cols-2 [&_textarea]:[field-sizing:content]! [&_textarea]:max-h-56 [&_textarea]:min-h-20!">
            <ModalFieldCell>
              <Field id="log-session-notes" label={text('notes')} error={errors.sessionForm_notes}>
                <Textarea
                  rows={2}
                  maxLength={5000}
                  placeholder={text('session_notes_placeholder')}
                  value={fields.sessionForm_notes}
                  onChange={(event) => set({ sessionForm_notes: event.target.value })}
                />
              </Field>
            </ModalFieldCell>
            <ModalFieldCell>
              <Field id="log-session-feedback" label={text('feedback')} error={errors.sessionForm_feedback}>
                <Textarea
                  rows={2}
                  maxLength={5000}
                  placeholder={text('session_feedback_placeholder')}
                  value={fields.sessionForm_feedback}
                  onChange={(event) => set({ sessionForm_feedback: event.target.value })}
                />
              </Field>
            </ModalFieldCell>
          </div>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}
