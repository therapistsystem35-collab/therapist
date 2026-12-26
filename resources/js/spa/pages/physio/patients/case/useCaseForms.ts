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
 * type-ahead lists of the Edit case form. `onSessionAdded`
 * opens the new session.
 */
export function useCaseForms(
  patientId: string,
  caseId: string,
  { onSessionAdded }: { onSessionAdded: (id: string) => void },
) {
  const info = useFormModal<CaseInfoFields, CaseInfoFields, Updated, CaseInfoEditTarget>(
    useUpdateCaseInfo(patientId, caseId),
    { empty: emptyInfo, variables: (fields) => fields },
  );
  const notes = useFormModal(useUpdateCaseNotes(patientId, caseId), { empty: () => ({ notes: '' }), variables: (fields) => fields });
  const referral = useFormModal(useUpdateCaseReferral(patientId, caseId), { empty: emptyReferral, variables: (fields) => fields });
  const activities = useFormModal(useUpdateCaseActivities(patientId, caseId), { empty: emptyActivities, variables: (fields) => fields });
  const discharge = useFormModal(useUpdateCaseDischarge(patientId, caseId), { empty: () => ({ discharge_summary: '' }), variables: (fields) => fields });
  const closeCase = useFormModal(useCloseCase(patientId, caseId), { empty: () => ({ end_date: today() }), variables: (fields) => fields });
  const painMap = useFormModal(useSaveCasePainMap(patientId, caseId), { empty: () => ({ points: [] as PainPoint[] }), variables: (fields) => fields });
  const template = useFormModal(useAssignCaseTemplate(patientId, caseId), {
    empty: () => ({ template_id: '' }),
    variables: (fields) => fields,
  });
  const addSession = useFormModal(useAddCaseSession(patientId, caseId), {
    empty: emptySession,
    variables: (fields) => fields,
    onSaved: (created) => onSessionAdded(created.data.id),
  });
  const suggestions = useCaseSuggestions(info.open);

  const infoFields = (data: CaseDetail): CaseInfoFields => ({
    title: data.title,
    injury_date: data.injury_date ?? '',
    diagnose: data.diagnose ?? '',
    injury_type: data.injury_type ?? '',
    cause: data.cause ?? '',
    status: data.status === 'on_hold' ? 'on_hold' : 'active',
    severity: data.severity ?? '',
    body_area: data.body_area ?? '',
    notes: data.notes ?? '',
    discharge_summary: data.discharge_summary ?? '',
  });

  /** Each form opened on the case's current values. */
  const openers = (data: CaseDetail) => ({
    editCase: () => info.openWith(infoFields(data), 'full'),
    editSummary: () => info.openWith(infoFields(data), 'summary'),
    editNotes: () => notes.openWith({ notes: data.notes ?? '' }),
    editDischarge: () => discharge.openWith({ discharge_summary: data.discharge_summary ?? '' }),
    editReferral: () => referral.openWith({
      reffered_by: data.referral_form.reffered_by ?? '',
      referred_date: data.referral_form.referred_date ?? '',
      note: data.referral_form.note ?? '',
      pmh: data.referral_form.pmh ?? '',
      family_history: data.referral_form.family_history ?? '',
      general_health_status: data.referral_form.general_health_status ?? '',
      referral_medication: data.referral_form.referral_medication ?? '',
      diagnosis: data.referral_form.diagnosis ?? '',
    }),
    editActivities: () => activities.openWith({
      activities_personal: data.activities_form.personal ?? '',
      activities_work: data.activities_form.work ?? '',
      activities_leisure: data.activities_form.leisure ?? '',
      activities_devices: data.activities_form.devices ?? '',
    }),
    painMap: () => painMap.openWith({ points: data.pain_points }),
  });

  return { info, notes, referral, activities, discharge, closeCase, painMap, template, addSession, suggestions, openers };
}
