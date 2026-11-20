import { DatePicker } from '@/components/common/DatePicker';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalFieldCell, ModalFieldGrid, PhysioModalForm } from '@/components/common/modal/PhysioModalForm';
import { PainSlider } from '@/components/common/session/PainSlider';
import { ModalSection } from '@/components/common/SectionLabel';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { useUpdateSession, type SessionEditFields, type SessionPanelData } from '@/lib/api/physio/caseSession';
import { useCaseUnsaved } from '../caseUnsaved';
import { panelText, progressionOptions } from './sessionFormat';
import { useOpenFields } from './useOpenFields';

const FORM_ID = 'session-edit-form';

const startFields = (session: SessionPanelData): SessionEditFields => ({
  sessionEdit_date: session.date,
  sessionEdit_duration: session.duration === null ? '' : String(session.duration),
  sessionEdit_progression: session.progression ?? '',
  sessionEdit_pain_before: session.pain_before ?? 0,
  sessionEdit_pain_after: session.pain_after ?? 0,
  sessionEdit_notes: session.notes ?? '',
  sessionEdit_feedback: session.feedback ?? '',
  sessionEdit_treatment: session.treatment ?? '',
});

/** Edit Session (Filament edit-session-modal.blade.php): the date, duration, progression, pain levels and the three texts. */
export function EditSessionModal({
  patientId,
  caseId,
  session,
  open,
  onClose,
  onSaved,
}: {
  patientId: string;
  caseId: string;
  session: SessionPanelData;
  open: boolean;
  onClose: () => void;
  onSaved: () => void;
}) {
  const save = useUpdateSession(patientId, caseId, session.id);
  const { fields, set, dirty } = useOpenFields(open, () => startFields(session));
  const errors = save.fieldErrors;
  useCaseUnsaved('session-edit', dirty);

  const close = () => {
    save.reset();
    onClose();
  };
  const submit = () => save.mutate(fields, { onSuccess: () => { onClose(); onSaved(); } });

  return (
    <FormModal
      title={panelText('edit_session_title')}
      subtitle={panelText('edit_session_subtitle')}
      dialogId="session-edit"
      size="form"
      frame="physio"
      mobileFullScreen
      open={open}
      onClose={close}
      busy={save.isPending}
      dirty={dirty}
      formId={FORM_ID}
      submitLabel={panelText('save_changes')}
      busyLabel={panelText('saving')}
    >
      <PhysioModalForm id={FORM_ID} pending={save.isPending} onSubmit={submit}>
        <ModalSection label={panelText('section_session_details')} labelId="session-edit-section">
          <ModalFieldGrid layout="two-md">
            <ModalFieldCell wide>
              <Field id="session-edit-date" label={panelText('field_date')} required error={errors.sessionEdit_date}>
                <DatePicker required iconPosition="end" value={fields.sessionEdit_date} onChange={(sessionEdit_date) => set({ sessionEdit_date })} />
              </Field>
            </ModalFieldCell>
            <ModalFieldCell>
              <Field id="session-edit-duration" label={panelText('duration_minutes')} error={errors.sessionEdit_duration}>
                <Input type="number" min={1} max={480} placeholder={panelText('duration_placeholder')} value={fields.sessionEdit_duration} onChange={(event) => set({ sessionEdit_duration: event.target.value })} />
              </Field>
            </ModalFieldCell>
            <ModalFieldCell>
              <Field id="session-edit-progression" label={panelText('progression')} error={errors.sessionEdit_progression}>
                <Select value={fields.sessionEdit_progression} onChange={(event) => set({ sessionEdit_progression: event.target.value })}>
                  <option value="">{panelText('select_progression')}</option>
                  {progressionOptions(session.progression ?? '').map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                </Select>
              </Field>
            </ModalFieldCell>
            <ModalFieldCell wide>
              <PainSlider id="session-edit-pain-before" label={panelText('pain_before')} value={fields.sessionEdit_pain_before} onChange={(sessionEdit_pain_before) => set({ sessionEdit_pain_before })} error={errors.sessionEdit_pain_before} />
            </ModalFieldCell>
            <ModalFieldCell wide>
              <PainSlider id="session-edit-pain-after" label={panelText('pain_after')} value={fields.sessionEdit_pain_after} onChange={(sessionEdit_pain_after) => set({ sessionEdit_pain_after })} error={errors.sessionEdit_pain_after} />
            </ModalFieldCell>
            <ModalFieldCell wide>
              <Field id="session-edit-notes" label={panelText('field_notes')} error={errors.sessionEdit_notes}>
                <Textarea rows={5} maxLength={5000} placeholder={panelText('notes_placeholder')} value={fields.sessionEdit_notes} onChange={(event) => set({ sessionEdit_notes: event.target.value })} />
              </Field>
            </ModalFieldCell>
            <ModalFieldCell wide>
              <Field id="session-edit-feedback" label={panelText('field_feedback')} error={errors.sessionEdit_feedback}>
                <Textarea rows={5} maxLength={5000} placeholder={panelText('feedback_placeholder')} value={fields.sessionEdit_feedback} onChange={(event) => set({ sessionEdit_feedback: event.target.value })} />
              </Field>
            </ModalFieldCell>
            <ModalFieldCell wide>
              <Field id="session-edit-treatment" label={panelText('field_treatment')} error={errors.sessionEdit_treatment}>
                <Textarea rows={5} maxLength={5000} placeholder={panelText('treatment_edit_placeholder')} value={fields.sessionEdit_treatment} onChange={(event) => set({ sessionEdit_treatment: event.target.value })} />
              </Field>
            </ModalFieldCell>
          </ModalFieldGrid>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}
