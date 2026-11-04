import { TabLinks, type TabLinkItem } from '@/components/common/Tabs';
import { t } from '@/lib/i18n/t';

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
  const id = encodeURIComponent(patientId);
  const tabs: TabLinkItem[] = [
    { id: 'overview', label: 'Overview', to: profileUrl ?? `/physio-dashboard/patients/profile?patient_id=${id}` },
    { id: 'history', label: 'History', to: `/physio-dashboard/patients/medical-history?patient_id=${id}` },
    { id: 'intake', label: 'Intake', to: `/physio-dashboard/patients/subjective-info?patient_id=${id}` },
    { id: 'visits', label: 'Visits', to: appointmentsUrl ?? `/physio-dashboard/patients/appointments?patient_id=${id}` },
  ];

  if (caseUrl) {
    tabs.push({ id: 'case', label: 'Case', to: caseUrl });
  }

  if (documentsUrl) {
    tabs.push({ id: 'files', label: 'Files', to: documentsUrl });
  }

  return <TabLinks tabs={tabs} current={current} label={t('physio.patients_patient_record_nav.patient_record_sections')} />;
}
