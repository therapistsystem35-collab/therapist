import { DatePicker } from '@/components/common/DatePicker';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { Grid } from '@/components/common/layout/layout';
import { FormModal } from '@/components/common/modal/FormModal';
import type { CaseDetail, CaseSuggestions } from '../../../../lib/api/physio/cases';
import type { FormModalState } from '../../../../lib/hooks/useFormModal';
import { t } from '@/lib/i18n/t';
import type { CaseForms } from './caseForms';

/** Add session and the case's own edit dialogs: info, notes, referral, activities, discharge summary. */
export function CaseEditModals({ data, forms, suggestions }: {
  data: CaseDetail;
  forms: Pick<CaseForms, 'addSession' | 'info' | 'notes' | 'referral' | 'activities' | 'discharge'>;
  suggestions: CaseSuggestions | undefined;
}) {
  const { addSession, info, notes, referral, activities, discharge } = forms;

  return (
    <>
      <FormModal title={t('physio.patients_case_detail_page.add_session')} dialogId="add-session" submitLabel={t('physio.patients_case_detail_page.save_session')} busyLabel={t('physio.patients_case_detail_page.saving')} {...addSession.modal}>
        <Grid>
          <Field id="session-date" label={t('physio.patients_case_detail_page.date')} error={addSession.errors.sessionForm_date}>
            <DatePicker id="session-date" value={addSession.fields.sessionForm_date} onChange={(value) => addSession.set({ sessionForm_date: value })} />
          </Field>
          <Field id="session-duration" label={t('physio.patients_case_detail_page.duration_minutes')} error={addSession.errors.sessionForm_duration}>
            <Input id="session-duration" placeholder={t('physio.patients_case_detail_page.duration_placeholder')} value={addSession.fields.sessionForm_duration} onChange={(event) => addSession.set({ sessionForm_duration: event.target.value })} />
          </Field>
        </Grid>
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.case_info')} dialogId="edit-case" size="wide" submitLabel={t('physio.patients_case_detail_page.save_changes')} busyLabel={t('physio.patients_case_detail_page.saving')} {...info.modal}>
        <Grid>
          <Field id="case-diagnose" label={t('physio.patients_case_detail_page.diagnosis')} error={info.errors.caseEdit_diagnose} full>
            <Input id="case-diagnose" placeholder={t('physio.patients_case_detail_page.diagnosis_placeholder')} value={info.fields.caseEdit_diagnose} onChange={(event) => info.set({ caseEdit_diagnose: event.target.value })} />
          </Field>
          <Field id="case-type" label={t('physio.patients_case_detail_page.case_type')} error={info.errors.caseEdit_injury_type}>
            <Input id="case-type" placeholder={t('physio.patients_case_detail_page.injury_type_placeholder')} value={info.fields.caseEdit_injury_type} suggestions={suggestions?.injury_types} onChange={(event) => info.set({ caseEdit_injury_type: event.target.value })} />
          </Field>
          <Field id="case-cause" label={t('physio.patients_case_detail_page.cause')} error={info.errors.caseEdit_cause}>
            <Input id="case-cause" placeholder={t('physio.patients_case_detail_page.cause_placeholder')} value={info.fields.caseEdit_cause} suggestions={suggestions?.causes} onChange={(event) => info.set({ caseEdit_cause: event.target.value })} />
          </Field>
          <Field id="case-status" label={t('physio.patients_case_detail_page.status')} error={info.errors.caseEdit_status}>
            <Select id="case-status" value={info.fields.caseEdit_status} onChange={(event) => info.set({ caseEdit_status: event.target.value })}>
              <option value="active">{t('physio.patients_case_detail_page.active')}</option>
              <option value="on_hold">{t('physio.patients_case_detail_page.on_hold')}</option>
            </Select>
          </Field>
          <Field id="case-severity" label={t('physio.patients_case_detail_page.severity')} error={info.errors.caseEdit_severity}>
            <Select id="case-severity" value={info.fields.caseEdit_severity} onChange={(event) => info.set({ caseEdit_severity: event.target.value })}>
              <option value="">—</option>
              <option value="mild">{t('physio.patients_case_detail_page.mild')}</option>
              <option value="moderate">{t('physio.patients_case_detail_page.moderate')}</option>
              <option value="severe">{t('physio.patients_case_detail_page.severe')}</option>
            </Select>
          </Field>
          <Field id="case-body-area" label={t('physio.patients_case_detail_page.body_area')} error={info.errors.caseEdit_body_area} full>
            <Select id="case-body-area" value={info.fields.caseEdit_body_area} onChange={(event) => info.set({ caseEdit_body_area: event.target.value })}>
              {data.body_areas.map((area) => <option key={area} value={area}>{area}</option>)}
            </Select>
          </Field>
        </Grid>
      </FormModal>

      <TextModal title={t('physio.patients_case_detail_page.notes')} dialogId="case-notes" form={notes} field="caseFieldEdit_notes" placeholder={t('physio.patients_case_detail_page.case_notes_placeholder')} />
      <FormModal title={t('physio.patients_case_detail_page.referral')} dialogId="referral" size="md" submitLabel={t('physio.patients_case_detail_page.save_changes')} busyLabel={t('physio.patients_case_detail_page.saving')} {...referral.modal}>
        <Grid>
          <Field id="referral-by" label={t('physio.patients_case_detail_page.referred_by')} error={referral.errors.caseReferralEdit_reffered_by}>
            <Input id="referral-by" placeholder={t('physio.patients_case_detail_page.referred_by_placeholder')} value={referral.fields.caseReferralEdit_reffered_by} onChange={(event) => referral.set({ caseReferralEdit_reffered_by: event.target.value })} />
          </Field>
          <Field id="referral-date" label={t('physio.patients_case_detail_page.date_of_referral')} error={referral.errors.caseReferralEdit_referred_date}>
            <DatePicker id="referral-date" value={referral.fields.caseReferralEdit_referred_date} onChange={(value) => referral.set({ caseReferralEdit_referred_date: value })} />
          </Field>
          <Field id="referral-note" label={t('physio.patients_case_detail_page.chief_complaint')} error={referral.errors.caseReferralEdit_note} full>
            <Textarea id="referral-note" rows={6} placeholder={t('physio.patients_case_detail_page.chief_complaint_placeholder')} value={referral.fields.caseReferralEdit_note} onChange={(event) => referral.set({ caseReferralEdit_note: event.target.value })} />
          </Field>
        </Grid>
      </FormModal>
      <FormModal title={t('physio.patients_case_detail_page.activities')} dialogId="activities" size="md" submitLabel={t('physio.patients_case_detail_page.save_changes')} busyLabel={t('physio.patients_case_detail_page.saving')} {...activities.modal}>
        <Grid>
          <Field id="act-personal" label={t('physio.patients_case_detail_page.personal_activities')} error={activities.errors.caseActivitiesEdit_activities_personal} full>
            <Textarea id="act-personal" rows={6} placeholder={t('physio.patients_case_detail_page.personal_activities_placeholder')} value={activities.fields.caseActivitiesEdit_activities_personal} onChange={(event) => activities.set({ caseActivitiesEdit_activities_personal: event.target.value })} />
          </Field>
          <Field id="act-work" label={t('physio.patients_case_detail_page.work_activities')} error={activities.errors.caseActivitiesEdit_activities_work} full>
            <Textarea id="act-work" rows={6} placeholder={t('physio.patients_case_detail_page.work_activities_placeholder')} value={activities.fields.caseActivitiesEdit_activities_work} onChange={(event) => activities.set({ caseActivitiesEdit_activities_work: event.target.value })} />
          </Field>
          <Field id="act-leisure" label={t('physio.patients_case_detail_page.leisure_activities')} error={activities.errors.caseActivitiesEdit_activities_leisure} full>
            <Textarea id="act-leisure" rows={6} placeholder={t('physio.patients_case_detail_page.leisure_activities_placeholder')} value={activities.fields.caseActivitiesEdit_activities_leisure} onChange={(event) => activities.set({ caseActivitiesEdit_activities_leisure: event.target.value })} />
          </Field>
          <Field id="act-devices" label={t('physio.patients_case_detail_page.devices')} error={activities.errors.caseActivitiesEdit_activities_devices} full>
            <Textarea id="act-devices" rows={6} placeholder={t('physio.patients_case_detail_page.devices_placeholder')} value={activities.fields.caseActivitiesEdit_activities_devices} onChange={(event) => activities.set({ caseActivitiesEdit_activities_devices: event.target.value })} />
          </Field>
        </Grid>
      </FormModal>
      <TextModal title={t('physio.patients_case_detail_page.discharge_summary')} dialogId="case-discharge" form={discharge} field="caseFieldEdit_discharge_summary" placeholder={t('physio.patients_case_detail_page.discharge_summary_placeholder')} />
    </>
  );
}

/** One long text field of the case (notes, discharge summary) in its own modal. */
function TextModal<TField extends string>({
  title,
  dialogId,
  form,
  field,
  placeholder,
}: {
  title: string;
  dialogId: string;
  placeholder: string;
  form: FormModalState<Record<TField, string>, never>;
  field: TField;
}) {
  return (
    <FormModal title={title} dialogId={dialogId} size="narrow" submitLabel={t('physio.patients_case_detail_page.save_changes')} busyLabel={t('physio.patients_case_detail_page.saving')} {...form.modal}>
      <Field id={`${dialogId}-text`} label={title} error={form.errors[field]}>
        <Textarea id={`${dialogId}-text`} rows={10} placeholder={placeholder} value={form.fields[field]} onChange={(event) => form.set({ [field]: event.target.value } as Partial<Record<TField, string>>)} />
      </Field>
    </FormModal>
  );
}
