import { PanelLink } from '../../../lib/navigation/PanelLink';

type Section = 'overview' | 'history' | 'intake' | 'visits' | 'case' | 'files';

/** Shared record tabs for Physio patient nested pages. */
export function PatientRecordNav({
  patientId,
  current,
  profileUrl,
  appointmentsUrl,
  caseUrl,
  documentsUrl,
}: {
  patientId: string;
  current: Section;
  profileUrl?: string;
  appointmentsUrl?: string;
  caseUrl?: string;
  documentsUrl?: string;
}) {
  const profile = profileUrl ?? `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`;
  const history = `/physio-dashboard/patients/medical-history?patient_id=${encodeURIComponent(patientId)}`;
  const intake = `/physio-dashboard/patients/subjective-info?patient_id=${encodeURIComponent(patientId)}`;
  const visits = appointmentsUrl ?? `/physio-dashboard/patients/appointments?patient_id=${encodeURIComponent(patientId)}`;

  const tab = (active: boolean) =>
    `-mb-px shrink-0 border-b-2 px-3 py-2 text-control ${active ? 'border-primary font-semibold text-primary' : 'border-transparent text-muted hover:text-foreground'}`;

  return (
    <nav className="flex gap-1 overflow-x-auto border-b border-border" aria-label="Patient record sections">
      <PanelLink to={profile} className={tab(current === 'overview')} {...(current === 'overview' ? { 'aria-current': 'page' as const } : {})}>
        Overview
      </PanelLink>
      <PanelLink to={history} className={tab(current === 'history')} {...(current === 'history' ? { 'aria-current': 'page' as const } : {})}>
        History
      </PanelLink>
      <PanelLink to={intake} className={tab(current === 'intake')} {...(current === 'intake' ? { 'aria-current': 'page' as const } : {})}>
        Intake
      </PanelLink>
      <PanelLink to={visits} className={tab(current === 'visits')} {...(current === 'visits' ? { 'aria-current': 'page' as const } : {})}>
        Visits
      </PanelLink>
      {caseUrl ? (
        <PanelLink to={caseUrl} className={tab(current === 'case')} {...(current === 'case' ? { 'aria-current': 'page' as const } : {})}>
          Case
        </PanelLink>
      ) : null}
      {documentsUrl ? (
        <PanelLink to={documentsUrl} className={tab(current === 'files')} {...(current === 'files' ? { 'aria-current': 'page' as const } : {})}>
          Files
        </PanelLink>
      ) : null}
    </nav>
  );
}
