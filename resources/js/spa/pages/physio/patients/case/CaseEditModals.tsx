import { CaseModalEmptyLine } from '@/components/common/casepage/CaseRead';
import { DatePicker } from '@/components/common/DatePicker';
import { Field } from '@/components/common/Field';
import { FormFieldError } from '@/components/common/FormFieldError';
import { Input } from '@/components/common/Input';
import { Label } from '@/components/common/Label';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalFieldCell, ModalFieldGrid, ModalHint, PhysioModalForm } from '@/components/common/modal/PhysioModalForm';
import { ModalSection } from '@/components/common/SectionLabel';
import { SegmentedChoice } from '@/components/common/SegmentedChoice';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { t } from '@/lib/i18n/t';
import type { CaseActivitiesFields, CaseDetail, CaseInfoFields, CaseReferralFields, CaseSuggestions } from '../../../../lib/api/physio/cases';
import type { FormModalState } from '../../../../lib/hooks/useFormModal';
import { today } from './caseForms';
import { useFieldsDirty } from './useFieldsDirty';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

type TextForm<TField extends string> = FormModalState<Record<TField, string>, never>;

/** Which shell the shared case-info form opens: full editor, or clinical summary (diagnosis + cause). */
export type CaseInfoEditTarget = 'full' | 'summary';

export type CaseEditForms = {
  info: FormModalState<CaseInfoFields, CaseInfoEditTarget>;
  notes: TextForm<'caseFieldEdit_notes'>;
  referral: FormModalState<CaseReferralFields, never>;
  activities: FormModalState<CaseActivitiesFields, never>;
  discharge: TextForm<'caseFieldEdit_discharge_summary'>;
  closeCase: FormModalState<{ closeCaseForm_end_date: string }, never>;
};

/**
 * Edit Case, Edit Referral, Edit Activities, Edit Notes, Edit Discharge Summary and Close case (Filament edit-case-*-modal,
 * close-case-modal). `onWriteDischarge` is the Close case form's "Write discharge summary first" link.
 */
export function CaseEditModals({ data, forms, suggestions, onWriteDischarge }: {
  data: CaseDetail;
  forms: CaseEditForms;
  suggestions: CaseSuggestions | undefined;
  onWriteDischarge: () => void;
}) {
  return (
    <>
      <EditCaseModal data={data} form={forms.info} suggestions={suggestions} />
      <EditClinicalSummaryModal form={forms.info} suggestions={suggestions} />
      <TextModal
        form={forms.notes}
        field="caseFieldEdit_notes"
        dialogId="edit-case-notes"
        title={text('edit_notes_title')}
        subtitle={text('edit_notes_subtitle')}
        label={text('notes')}
        placeholder={text('edit_notes_placeholder')}
        submitLabel={text('save_notes')}
      />
      <EditReferralModal form={forms.referral} />
      <EditActivitiesModal form={forms.activities} />
      <TextModal
        form={forms.discharge}
        field="caseFieldEdit_discharge_summary"
        dialogId="edit-case-discharge"
        title={text('edit_discharge_title')}
        subtitle={text('edit_discharge_subtitle')}
        label={text('discharge_summary')}
        placeholder={text('edit_discharge_placeholder')}
        submitLabel={text('save_summary')}
      />
      <CloseCaseModal data={data} form={forms.closeCase} onWriteDischarge={onWriteDischarge} />
    </>
  );
}

/**
 * Clinical summary only: diagnosis and cause. Same `info` form / endpoint as Edit case; other fields stay as opened.
 * Opened from the overview card so therapists are not dropped into the full case editor.
 */
function EditClinicalSummaryModal({ form, suggestions }: { form: CaseEditForms['info']; suggestions: CaseSuggestions | undefined }) {
  const dirty = useFieldsDirty(form.open, form.fields);
  const { fields, errors, set } = form;

  return (
    <FormModal
      title={text('edit_clinical_summary_title')}
      subtitle={text('edit_clinical_summary_subtitle')}
      dialogId="edit-case-clinical-summary"
      size="form"
      frame="physio"
      mobileFullScreen
      submitLabel={text('save_changes')}
      busyLabel={text('saving')}
      formId="edit-case-clinical-summary-form"
      dirty={dirty}
      {...form.modal}
      open={form.open && form.target === 'summary'}
    >
      <PhysioModalForm id="edit-case-clinical-summary-form" pending={form.pending} onSubmit={form.submit}>
        <ModalSection>
          <ModalFieldGrid>
            <ModalFieldCell wide>
              <Field id="edit-summary-diagnose" label={text('diagnosis')} error={errors.caseEdit_diagnose}>
                <Textarea rows={3} maxLength={5000} placeholder={text('edit_diagnosis_placeholder')} value={fields.caseEdit_diagnose} onChange={(event) => set({ caseEdit_diagnose: event.target.value })} />
              </Field>
            </ModalFieldCell>
            <div className="min-w-0">
              <Field id="edit-summary-cause" label={text('cause')} error={errors.caseEdit_cause}>
                <Input type="text" maxLength={255} autoComplete="off" placeholder={text('edit_cause_placeholder')} value={fields.caseEdit_cause} suggestions={suggestions?.causes} onChange={(event) => set({ caseEdit_cause: event.target.value })} />
              </Field>
            </div>
          </ModalFieldGrid>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}

const SEVERITIES = ['mild', 'moderate', 'severe'] as const;

function EditCaseModal({ data, form, suggestions }: { data: CaseDetail; form: CaseEditForms['info']; suggestions: CaseSuggestions | undefined }) {
  const dirty = useFieldsDirty(form.open, form.fields);
  const { fields, errors, set } = form;

  return (
    <FormModal
      title={text('edit_case')}
      subtitle={text('edit_case_subtitle')}
      dialogId="edit-case-info"
      size="form"
      frame="physio"
      mobileFullScreen
      submitLabel={text('save_changes')}
      busyLabel={text('saving')}
      formId="edit-case-info-form"
      dirty={dirty}
      {...form.modal}
      open={form.open && form.target !== 'summary'}
    >
      <PhysioModalForm id="edit-case-info-form" pending={form.pending} onSubmit={form.submit}>
        <ModalSection label={text('section_classification')} labelId="edit-case-section-classification">
          <ModalFieldGrid>
            <div className="min-w-0">
              <Field id="edit-case-status" label={text('status')} required error={errors.caseEdit_status} hint={text('edit_case_status_hint')}>
                <Select required value={fields.caseEdit_status} onChange={(event) => set({ caseEdit_status: event.target.value })}>
                  <option value="active">{text('active')}</option>
                  <option value="on_hold">{text('on_hold')}</option>
                </Select>
              </Field>
            </div>
            <div className="min-w-0">
              <Field id="edit-case-body-area" label={text('body_area')} required error={errors.caseEdit_body_area}>
                <Select required value={fields.caseEdit_body_area} onChange={(event) => set({ caseEdit_body_area: event.target.value })}>
                  <option value="">{text('select_body_area')}</option>
                  {data.body_areas.map((area) => <option key={area} value={area}>{area}</option>)}
                </Select>
              </Field>
            </div>
            <ModalFieldCell wide>
              <Label id="edit-case-severity-label">{text('severity')}</Label>
              <SegmentedChoice
                label={text('severity')}
                layout="severity"
                allowDeselect
                invalid={Boolean(errors.caseEdit_severity)}
                value={fields.caseEdit_severity === '' ? null : fields.caseEdit_severity}
                onChange={(value) => set({ caseEdit_severity: value ?? '' })}
                options={SEVERITIES.map((value) => ({ value, tone: value, label: text(value) }))}
              />
              <FormFieldError field="edit-case-severity" error={errors.caseEdit_severity} />
            </ModalFieldCell>
          </ModalFieldGrid>
        </ModalSection>

        <ModalSection label={text('section_clinical')} labelId="edit-case-section-clinical">
          <ModalFieldGrid>
            <div className="min-w-0">
              <Field id="edit-case-injury-type" label={text('case_type')} error={errors.caseEdit_injury_type}>
                <Input type="text" maxLength={255} autoComplete="off" placeholder={text('edit_case_type_placeholder')} value={fields.caseEdit_injury_type} suggestions={suggestions?.injury_types} onChange={(event) => set({ caseEdit_injury_type: event.target.value })} />
              </Field>
            </div>
            <div className="min-w-0">
              <Field id="edit-case-cause" label={text('cause')} error={errors.caseEdit_cause}>
                <Input type="text" maxLength={255} autoComplete="off" placeholder={text('edit_cause_placeholder')} value={fields.caseEdit_cause} suggestions={suggestions?.causes} onChange={(event) => set({ caseEdit_cause: event.target.value })} />
              </Field>
            </div>
          </ModalFieldGrid>
        </ModalSection>

        <ModalSection label={text('section_clinical_notes')} labelId="edit-case-section-notes">
          <ModalFieldGrid>
            <ModalFieldCell wide>
              <Field id="edit-case-diagnose" label={text('diagnosis')} error={errors.caseEdit_diagnose}>
                <Textarea rows={3} maxLength={5000} placeholder={text('edit_diagnosis_placeholder')} value={fields.caseEdit_diagnose} onChange={(event) => set({ caseEdit_diagnose: event.target.value })} />
              </Field>
            </ModalFieldCell>
            <ModalFieldCell wide>
              <Field id="edit-case-notes" label={text('notes')} error={errors.caseEdit_notes}>
                <Textarea rows={3} maxLength={5000} value={fields.caseEdit_notes ?? ''} onChange={(event) => set({ caseEdit_notes: event.target.value })} />
              </Field>
            </ModalFieldCell>
            <ModalFieldCell wide>
              <Field id="edit-case-discharge-summary" label={text('discharge_summary')} error={errors.caseEdit_discharge_summary}>
                <Textarea rows={3} maxLength={5000} value={fields.caseEdit_discharge_summary ?? ''} onChange={(event) => set({ caseEdit_discharge_summary: event.target.value })} />
              </Field>
            </ModalFieldCell>
          </ModalFieldGrid>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}

function EditReferralModal({ form }: { form: CaseEditForms['referral'] }) {
  const dirty = useFieldsDirty(form.open, form.fields);
  const { fields, errors, set } = form;
  const area = (id: string, key: keyof CaseReferralFields, label: string) => (
    <ModalFieldCell wide>
      <Field id={id} label={label} error={errors[key]}>
        <Textarea rows={3} maxLength={5000} value={fields[key]} onChange={(event) => set({ [key]: event.target.value })} />
      </Field>
    </ModalFieldCell>
  );

  return (
    <FormModal
      title={text('edit_referral_title')}
      subtitle={text('edit_referral_subtitle')}
      dialogId="edit-case-referral"
      size="form"
      frame="physio"
      mobileFullScreen
      submitLabel={text('save_changes')}
      busyLabel={text('saving')}
      formId="edit-case-referral-form"
      dirty={dirty}
      {...form.modal}
    >
      <PhysioModalForm id="edit-case-referral-form" pending={form.pending} onSubmit={form.submit}>
        <ModalSection label={text('reason_for_referral')} labelId="edit-case-referral-section">
          <ModalFieldGrid>
            <div className="min-w-0">
              <Field id="edit-case-referred-by" label={text('referral_referred_by_dr')} error={errors.caseReferralEdit_reffered_by}>
                <Input type="text" maxLength={255} autoComplete="off" value={fields.caseReferralEdit_reffered_by} onChange={(event) => set({ caseReferralEdit_reffered_by: event.target.value })} />
              </Field>
            </div>
            <div className="min-w-0">
              <Field id="edit-case-referred-date" label={text('date_of_referral')} error={errors.caseReferralEdit_referred_date}>
                <DatePicker iconPosition="end" max={today()} value={fields.caseReferralEdit_referred_date} onChange={(value) => set({ caseReferralEdit_referred_date: value })} />
              </Field>
            </div>
            {area('edit-case-referral-diagnosis', 'caseReferralEdit_diagnosis', text('referral_diagnosis'))}
            {area('edit-case-chief-complaint', 'caseReferralEdit_note', text('referral_chief_complaint'))}
            {area('edit-case-pmh', 'caseReferralEdit_pmh', text('referral_pmh'))}
            {area('edit-case-family-history', 'caseReferralEdit_family_history', text('referral_fh'))}
            {area('edit-case-ghs', 'caseReferralEdit_general_health_status', text('referral_general_health'))}
            {area('edit-case-referral-medication', 'caseReferralEdit_referral_medication', text('referral_medication'))}
          </ModalFieldGrid>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}

function EditActivitiesModal({ form }: { form: CaseEditForms['activities'] }) {
  const dirty = useFieldsDirty(form.open, form.fields);
  const { fields, errors, set } = form;
  const area = (id: string, key: keyof CaseActivitiesFields, label: string) => (
    <ModalFieldCell wide>
      <Field id={id} label={label} error={errors[key]}>
        <Textarea rows={3} maxLength={5000} value={fields[key]} onChange={(event) => set({ [key]: event.target.value })} />
      </Field>
    </ModalFieldCell>
  );

  return (
    <FormModal
      title={text('edit_activities_title')}
      subtitle={text('edit_activities_subtitle')}
      dialogId="edit-case-activities"
      size="form"
      frame="physio"
      mobileFullScreen
      submitLabel={text('save_changes')}
      busyLabel={text('saving')}
      formId="edit-case-activities-form"
      dirty={dirty}
      {...form.modal}
    >
      <PhysioModalForm id="edit-case-activities-form" pending={form.pending} onSubmit={form.submit}>
        <ModalSection label={text('activities')} labelId="edit-case-activities-section">
          <ModalFieldGrid>
            {area('edit-case-activities-personal', 'caseActivitiesEdit_activities_personal', text('activities_personal'))}
            {area('edit-case-activities-work', 'caseActivitiesEdit_activities_work', text('activities_work'))}
            {area('edit-case-activities-leisure', 'caseActivitiesEdit_activities_leisure', text('activities_leisure'))}
            {area('edit-case-activities-devices', 'caseActivitiesEdit_activities_devices', text('activities_devices'))}
          </ModalFieldGrid>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}

/** One long text field of the case (notes, discharge summary) in its own modal: 6 rows. */
function TextModal<TField extends string>({
  form,
  field,
  dialogId,
  title,
  subtitle,
  label,
  placeholder,
  submitLabel,
}: {
  form: TextForm<TField>;
  field: TField;
  dialogId: string;
  title: string;
  subtitle: string;
  label: string;
  placeholder: string;
  submitLabel: string;
}) {
  const dirty = useFieldsDirty(form.open, form.fields);
  const formId = `${dialogId}-form`;

  return (
    <FormModal
      title={title}
      subtitle={subtitle}
      dialogId={dialogId}
      size="form"
      frame="physio"
      mobileFullScreen
      submitLabel={submitLabel}
      busyLabel={text('saving')}
      formId={formId}
      dirty={dirty}
      {...form.modal}
    >
      <PhysioModalForm id={formId} pending={form.pending} onSubmit={form.submit}>
        <ModalSection>
          <Field id={`${dialogId}-text`} label={label} error={form.errors[field]}>
            <Textarea rows={6} maxLength={5000} placeholder={placeholder} value={form.fields[field]} onChange={(event) => form.set({ [field]: event.target.value } as Partial<Record<TField, string>>)} />
          </Field>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}

/** Close case: the end date only (one request). With no discharge summary yet, one line offers to write it first. */
function CloseCaseModal({ data, form, onWriteDischarge }: { data: CaseDetail; form: CaseEditForms['closeCase']; onWriteDischarge: () => void }) {
  const dirty = useFieldsDirty(form.open, form.fields);

  return (
    <FormModal
      title={text('close_case_title')}
      subtitle={text('close_case_subtitle')}
      dialogId="close-patient-case"
      size="form"
      frame="physio"
      mobileFullScreen
      submitLabel={text('close_case_submit')}
      busyLabel={text('closing')}
      formId="close-patient-case-form"
      dirty={dirty}
      {...form.modal}
    >
      <PhysioModalForm id="close-patient-case-form" pending={form.pending} onSubmit={form.submit}>
        <ModalSection label={text('section_closure_details')} labelId="close-case-section">
          <ModalHint>{text('close_case_copy')}</ModalHint>
          {data.discharge_summary ? null : (
            <CaseModalEmptyLine action={text('write_discharge_first')} onAction={onWriteDischarge}>
              {text('no_discharge_yet')}
            </CaseModalEmptyLine>
          )}
          <ModalFieldGrid>
            <div className="min-w-0">
              <Field id="close-case-end-date" label={text('end_date')} required error={form.errors.closeCaseForm_end_date}>
                <DatePicker required iconPosition="end" min={data.injury_date ?? undefined} value={form.fields.closeCaseForm_end_date} onChange={(value) => form.set({ closeCaseForm_end_date: value })} />
              </Field>
            </div>
          </ModalFieldGrid>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}
