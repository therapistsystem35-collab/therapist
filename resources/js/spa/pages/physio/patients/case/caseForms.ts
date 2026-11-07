import type { CaseActivitiesFields, CaseInfoFields, CaseReferralFields, CaseSessionFields, PainPoint } from '../../../../lib/api/physio/cases';
import type { FormModalState } from '../../../../lib/hooks/useFormModal';

export const today = () => new Date().toISOString().slice(0, 10);

export const emptyInfo = (): CaseInfoFields => ({
  caseEdit_diagnose: '',
  caseEdit_injury_type: '',
  caseEdit_cause: '',
  caseEdit_status: 'active',
  caseEdit_severity: '',
  caseEdit_body_area: '',
  caseEdit_notes: null,
  caseEdit_discharge_summary: null,
});

export const emptyReferral = (): CaseReferralFields => ({
  caseReferralEdit_reffered_by: '',
  caseReferralEdit_referred_date: '',
  caseReferralEdit_note: '',
  caseReferralEdit_pmh: '',
  caseReferralEdit_family_history: '',
  caseReferralEdit_general_health_status: '',
  caseReferralEdit_referral_medication: '',
  caseReferralEdit_diagnosis: '',
});

export const emptyActivities = (): CaseActivitiesFields => ({
  caseActivitiesEdit_activities_personal: '',
  caseActivitiesEdit_activities_work: '',
  caseActivitiesEdit_activities_leisure: '',
  caseActivitiesEdit_activities_devices: '',
});

export const emptySession = (): CaseSessionFields => ({
  sessionForm_date: today(),
  sessionForm_duration: '45',
  sessionForm_pain_before: '0',
  sessionForm_pain_after: '0',
  sessionForm_notes: '',
});

export type TemplateTarget = 'case' | 'session';

/** The case page's form modals, passed from the page to the tab and modal parts that open or render them. */
export type CaseForms = {
  info: FormModalState<CaseInfoFields, never>;
  notes: FormModalState<{ caseFieldEdit_notes: string }, never>;
  referral: FormModalState<CaseReferralFields, never>;
  activities: FormModalState<CaseActivitiesFields, never>;
  discharge: FormModalState<{ caseFieldEdit_discharge_summary: string }, never>;
  closeCase: FormModalState<{ closeCaseForm_end_date: string }, never>;
  painMap: FormModalState<{ points: PainPoint[] }, never>;
  template: FormModalState<{ template_id: string }, TemplateTarget>;
  addSession: FormModalState<CaseSessionFields, never>;
  treatment: FormModalState<{ sessionTreatmentDraft: string }, never>;
  exercise: FormModalState<{ exerciseForm_exercise_id: string }, never>;
  payment: FormModalState<{ amount: string; transactionDate: string }, never>;
};
