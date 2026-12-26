import type { CaseActivitiesFields, CaseInfoFields, CaseReferralFields, CaseSessionFields } from '../../../../lib/api/physio/cases';

/** Today as YYYY-MM-DD in the browser's own time zone (toISOString would give the UTC day). */
export function today(): string {
  const now = new Date();
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

export const emptyInfo = (): CaseInfoFields => ({
  title: '',
  injury_date: '',
  diagnose: '',
  injury_type: '',
  cause: '',
  status: 'active',
  severity: '',
  body_area: '',
  notes: '',
  discharge_summary: '',
});

export const emptyReferral = (): CaseReferralFields => ({
  reffered_by: '',
  referred_date: '',
  note: '',
  pmh: '',
  family_history: '',
  general_health_status: '',
  referral_medication: '',
  diagnosis: '',
});

export const emptyActivities = (): CaseActivitiesFields => ({
  activities_personal: '',
  activities_work: '',
  activities_leisure: '',
  activities_devices: '',
});

/** Filament's New Session defaults: today, 45 minutes, no progression, unrecorded pain scores. */
export const emptySession = (): CaseSessionFields => ({
  date: today(),
  duration: '45',
  progression: '',
  pain_before: '',
  pain_after: '',
  notes: '',
  feedback: '',
});

/** SessionProgressionEvaluations::values(): the server stores the English word, so the value stays English and only the label is translated. */
export const PROGRESSIONS: Array<[value: string, key: string]> = [
  ['Improving', 'progression_improving'],
  ['Stable', 'progression_stable'],
  ['Worsening', 'progression_worsening'],
  ['Fluctuating', 'progression_fluctuating'],
  ['Plateaued', 'progression_plateaued'],
  ['Excellent progress', 'progression_excellent'],
  ['Slow progress', 'progression_slow'],
  ['No change', 'progression_no_change'],
  ['Not assessed', 'progression_not_assessed'],
];

/** The upload categories the server stores in English; only the label is translated (patients_case_documents_page keys). */
export const DOCUMENT_CATEGORIES: Array<[value: string, key: string]> = [
  ['X-ray', 'category_x_ray'],
  ['MRI / CT scan', 'category_mri_ct'],
  ['Lab result', 'category_lab_result'],
  ['Referral letter', 'category_referral_letter'],
  ['Insurance document', 'category_insurance_document'],
  ['Consent form', 'category_consent_form'],
  ['Progress report', 'category_progress_report'],
  ['Other', 'category_other'],
];
