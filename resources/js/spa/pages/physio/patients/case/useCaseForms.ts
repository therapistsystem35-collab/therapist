import {
  useAddCaseSession,
  useAssignCaseTemplate,
  useCaseSuggestions,
  useCloseCase,
  useSaveCasePainMap,
  useUpdateCaseActivities,
  useUpdateCaseDischarge,
  useUpdateCaseInfo,
  useUpdateCaseNotes,
  useUpdateCaseReferral,
  type CaseDetail,
  type CaseInfoFields,
  type PainPoint,
} from '../../../../lib/api/physio/cases';
import { useFormModal } from '../../../../lib/hooks/useFormModal';
import type { Updated } from '../../../../lib/api/types';
import { emptyActivities, emptyInfo, emptyReferral, emptySession, today } from './caseForms';
import type { CaseInfoEditTarget } from './CaseEditModals';

/**
 * Every form of the case page, each a `useFormModal` over its existing write (same endpoint, same payload), plus the
 * type-ahead lists of the Edit case form. `onAssigned` raises the "Template assigned" confirm; `onSessionAdded`
 * opens the new session.
 */
export function useCaseForms(
  patientId: string,
  caseId: string,
  { onAssigned, onSessionAdded }: { onAssigned: () => void; onSessionAdded: (id: string) => void },
) {
  const info = useFormModal<CaseInfoFields, CaseInfoFields, Updated, CaseInfoEditTarget>(
    useUpdateCaseInfo(patientId, caseId),
    { empty: emptyInfo, variables: (fields) => fields },
  );
  const notes = useFormModal(useUpdateCaseNotes(patientId, caseId), { empty: () => ({ caseFieldEdit_notes: '' }), variables: (fields) => fields });
  const referral = useFormModal(useUpdateCaseReferral(patientId, caseId), { empty: emptyReferral, variables: (fields) => fields });
  const activities = useFormModal(useUpdateCaseActivities(patientId, caseId), { empty: emptyActivities, variables: (fields) => fields });
  const discharge = useFormModal(useUpdateCaseDischarge(patientId, caseId), { empty: () => ({ caseFieldEdit_discharge_summary: '' }), variables: (fields) => fields });
  const closeCase = useFormModal(useCloseCase(patientId, caseId), { empty: () => ({ closeCaseForm_end_date: today() }), variables: (fields) => fields });
  const painMap = useFormModal(useSaveCasePainMap(patientId, caseId), { empty: () => ({ points: [] as PainPoint[] }), variables: (fields) => fields });
  const template = useFormModal(useAssignCaseTemplate(patientId, caseId), {
    empty: () => ({ template_id: '' }),
    variables: (fields) => fields,
    onSaved: onAssigned,
  });
  const addSession = useFormModal(useAddCaseSession(patientId, caseId), {
    empty: emptySession,
    variables: (fields) => fields,
    onSaved: (created) => onSessionAdded(created.data.id),
  });
  const suggestions = useCaseSuggestions(info.open);

  const infoFields = (data: CaseDetail): CaseInfoFields => ({
    caseEdit_diagnose: data.diagnose ?? '',
    caseEdit_injury_type: data.injury_type ?? '',
    caseEdit_cause: data.cause ?? '',
    caseEdit_status: data.status === 'on_hold' ? 'on_hold' : 'active',
    caseEdit_severity: data.severity ?? '',
    caseEdit_body_area: data.body_area ?? '',
    caseEdit_notes: data.notes ?? '',
    caseEdit_discharge_summary: data.discharge_summary ?? '',
  });

  /** Each form opened on the case's current values. */
  const openers = (data: CaseDetail) => ({
    editCase: () => info.openWith(infoFields(data), 'full'),
    editSummary: () => info.openWith(infoFields(data), 'summary'),
    editNotes: () => notes.openWith({ caseFieldEdit_notes: data.notes ?? '' }),
    editDischarge: () => discharge.openWith({ caseFieldEdit_discharge_summary: data.discharge_summary ?? '' }),
    editReferral: () => referral.openWith({
      caseReferralEdit_reffered_by: data.referral_form.reffered_by ?? '',
      caseReferralEdit_referred_date: data.referral_form.referred_date ?? '',
      caseReferralEdit_note: data.referral_form.note ?? '',
      caseReferralEdit_pmh: data.referral_form.pmh ?? '',
      caseReferralEdit_family_history: data.referral_form.family_history ?? '',
      caseReferralEdit_general_health_status: data.referral_form.general_health_status ?? '',
      caseReferralEdit_referral_medication: data.referral_form.referral_medication ?? '',
      caseReferralEdit_diagnosis: data.referral_form.diagnosis ?? '',
    }),
    editActivities: () => activities.openWith({
      caseActivitiesEdit_activities_personal: data.activities_form.personal ?? '',
      caseActivitiesEdit_activities_work: data.activities_form.work ?? '',
      caseActivitiesEdit_activities_leisure: data.activities_form.leisure ?? '',
      caseActivitiesEdit_activities_devices: data.activities_form.devices ?? '',
    }),
    painMap: () => painMap.openWith({ points: data.pain_points }),
  });

  return { info, notes, referral, activities, discharge, closeCase, painMap, template, addSession, suggestions, openers };
}
