import { useEffect, useRef, useState } from 'react';
import { Field } from '@/components/common/Field';
import { DatePicker } from '@/components/common/DatePicker';
import { FormFieldError } from '@/components/common/FormFieldError';
import { Input } from '@/components/common/Input';
import { Label } from '@/components/common/Label';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalFieldCell, ModalFieldGrid, PhysioModalForm } from '@/components/common/modal/PhysioModalForm';
import { ModalSection } from '@/components/common/SectionLabel';
import { SegmentedChoice } from '@/components/common/SegmentedChoice';
import { Select } from '@/components/common/Select';
import { SoftButton } from '@/components/common/SoftButton';
import { Textarea } from '@/components/common/Textarea';
import { useCaseSuggestions } from '@/lib/api/physio/cases';
import { useCreateCase, type NewCaseFields } from '@/lib/api/physio/patientProfile';
import { useModalDraft } from '@/lib/hooks/useModalDraft';
import { useT } from '@/lib/i18n/I18nProvider';

/*
 * "New case" for one patient (Filament create-case-modal.blade.php + case-form-fields.blade.php). It owns its fields
 * and its save; the status is never sent (the server starts every case as active).
 *
 * Unsaved changes: no "Discard?" prompt. Esc, × and the overlay keep what was typed in a silent in-memory draft
 * (`modal-new-case:{patientId}`); Cancel throws it away; a save clears it; reopening restores it with a note.
 */

const FORM_ID = 'new-case-form';
const SEVERITIES = ['mild', 'moderate', 'severe'] as const;

/** Today as YYYY-MM-DD in the browser's own time zone (toISOString would give the UTC day). */
function localToday(): string {
  const now = new Date();
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

function blankCase(): NewCaseFields {
  return { title: '', body_area: '', severity: '', injury_type: '', cause: '', injury_date: localToday(), diagnose: '', notes: '' };
}

export interface NewCaseModalProps {
  patientId: string;
  areas: string[];
  open: boolean;
  onClose: () => void;
}

export function NewCaseModal({ patientId, areas, open, onClose }: NewCaseModalProps) {
  const { t } = useT();
  const mutation = useCreateCase(patientId);
  const draft = useModalDraft<NewCaseFields>(`modal-new-case:${patientId}`);
  const suggestions = useCaseSuggestions(open);
  const inFlight = useRef(false);

  const [fields, setFields] = useState<NewCaseFields>(blankCase);
  const [restored, setRestored] = useState(false);
  const [wasOpen, setWasOpen] = useState(false);
  const set = (patch: Partial<NewCaseFields>) => setFields((current) => ({ ...current, ...patch }));
  const errors = mutation.fieldErrors;
  const { reset } = mutation;
  const pending = mutation.isPending;

  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      const stored = draft.read();
      setFields(stored ?? blankCase());
      setRestored(stored !== null);
    }
  }

  useEffect(() => {
    if (open) {
      inFlight.current = false;
      reset();
    }
  }, [open, reset]);

  const close = () => {
    reset();
    onClose();
  };

  /** Esc, × and the overlay: keep the draft (an untouched form keeps none). */
  const keepDraft = () => {
    if (JSON.stringify(fields) === JSON.stringify(blankCase())) {
      draft.clear();
    } else {
      draft.save(fields);
    }
    close();
  };

  /** Cancel: throw the draft away. */
  const discard = () => {
    draft.clear();
    close();
  };

  const submit = () => {
    if (pending || inFlight.current) {
      return;
    }
    inFlight.current = true;
    mutation.mutate(fields, {
      onSuccess: () => {
        inFlight.current = false;
        draft.clear();
        close();
      },
      onError: () => {
        inFlight.current = false;
      },
    });
  };

  const text = (key: string): string => t(`physio.new_case_modal.${key}`);
  /** Section headings shared with both Edit case forms, so all three read the same. */
  const sectionText = (key: string): string => t(`physio.patients_case_detail_page.${key}`);
  const error = (key: keyof NewCaseFields) => errors[key];

  return (
    <FormModal
      title={text('title')}
      subtitle={text('subtitle')}
      dialogId="create-patient-case"
      size="lg"
      frame="physio"
      mobileFullScreen
      open={open}
      onClose={keepDraft}
      confirmDiscard={false}
      busy={pending}
      footer={(
        <>
          <SoftButton tone="neutral" size="modal" disabled={pending} onClick={discard}>
            {t('kit.cancel')}
          </SoftButton>
          <SoftButton writes tone="primary" size="modal" type="submit" form={FORM_ID} busy={pending} busyLabel={text('creating')}>
            {text('create_case')}
          </SoftButton>
        </>
      )}
    >
      <PhysioModalForm id={FORM_ID} pending={pending} restoredNote={restored ? text('draft_restored') : undefined} onSubmit={submit} textarea="short">
        <ModalSection label={sectionText('section_classification')} labelId="new-case-section-classification">
          <ModalFieldGrid>
            <ModalFieldCell wide>
              <Field id="new-case-title" label={text('case_title')} required error={error('title')}>
                <Input type="text" required autoComplete="off" placeholder={text('case_title_placeholder')} value={fields.title} suggestions={suggestions?.titles} onChange={(event) => set({ title: event.target.value })} />
              </Field>
            </ModalFieldCell>

            <div className="min-w-0">
              <Field id="new-case-body-area" label={text('body_area')} required error={error('body_area')}>
                <Select required value={fields.body_area} onChange={(event) => set({ body_area: event.target.value })}>
                  <option value="">{text('select_body_area')}</option>
                  {areas.map((area) => <option key={area} value={area}>{area}</option>)}
                </Select>
              </Field>
            </div>

            <div className="min-w-0">
              <Field id="new-case-injury-date" label={text('start_date')} required error={error('injury_date')}>
                <DatePicker required iconPosition="end" max={localToday()} value={fields.injury_date} onChange={(injury_date) => set({ injury_date })} />
              </Field>
            </div>

            <ModalFieldCell wide>
              <Label id="new-case-severity-label">{text('severity')}</Label>
              <SegmentedChoice
                label={text('severity')}
                layout="severity"
                allowDeselect
                invalid={Boolean(error('severity'))}
                value={fields.severity === '' ? null : fields.severity}
                onChange={(value) => set({ severity: value ?? '' })}
                options={SEVERITIES.map((value) => ({ value, tone: value, label: text(value) }))}
              />
              <FormFieldError field="new-case-severity" error={error('severity')} />
            </ModalFieldCell>
          </ModalFieldGrid>
        </ModalSection>

        <ModalSection label={sectionText('section_clinical')} labelId="new-case-section-clinical">
          <ModalFieldGrid>
            <div className="min-w-0">
              <Field id="new-case-injury-type" label={text('injury_type')} error={error('injury_type')}>
                <Input type="text" autoComplete="off" placeholder={text('injury_type_placeholder')} value={fields.injury_type} suggestions={suggestions?.injury_types} onChange={(event) => set({ injury_type: event.target.value })} />
              </Field>
            </div>

            <div className="min-w-0">
              <Field id="new-case-cause" label={text('cause')} error={error('cause')}>
                <Input type="text" autoComplete="off" placeholder={text('cause_placeholder')} value={fields.cause} suggestions={suggestions?.causes} onChange={(event) => set({ cause: event.target.value })} />
              </Field>
            </div>
          </ModalFieldGrid>
        </ModalSection>

        <ModalSection label={sectionText('section_clinical_notes')} labelId="new-case-section-notes">
          <ModalFieldGrid>
            <ModalFieldCell wide>
              <Field id="new-case-diagnose" label={text('diagnosis')} error={error('diagnose')}>
                <Textarea rows={2} maxLength={5000} placeholder={text('diagnosis_placeholder')} value={fields.diagnose} onChange={(event) => set({ diagnose: event.target.value })} />
              </Field>
            </ModalFieldCell>

            <ModalFieldCell wide>
              <Field id="new-case-notes" label={text('notes')} error={error('notes')}>
                <Textarea rows={2} maxLength={5000} placeholder={text('notes_placeholder')} value={fields.notes} onChange={(event) => set({ notes: event.target.value })} />
              </Field>
            </ModalFieldCell>
          </ModalFieldGrid>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}
