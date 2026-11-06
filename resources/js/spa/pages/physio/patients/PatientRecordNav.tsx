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
    { id: 'overview', label: t('physio.patients_patient_record_nav.overview'), to: profileUrl ?? `/physio-dashboard/patients/profile?patient_id=${id}` },
    { id: 'history', label: t('physio.patients_patient_record_nav.history'), to: `/physio-dashboard/patients/medical-history?patient_id=${id}` },
    { id: 'intake', label: t('physio.patients_patient_record_nav.intake'), to: `/physio-dashboard/patients/subjective-info?patient_id=${id}` },
    { id: 'visits', label: t('physio.patients_patient_record_nav.visits'), to: appointmentsUrl ?? `/physio-dashboard/patients/appointments?patient_id=${id}` },
  ];

  if (caseUrl) {
    tabs.push({ id: 'case', label: t('physio.patients_patient_record_nav.case'), to: caseUrl });
  }

  if (documentsUrl) {
    tabs.push({ id: 'files', label: t('physio.patients_patient_record_nav.files'), to: documentsUrl });
  }

  return <TabLinks tabs={tabs} current={current} label={t('physio.patients_patient_record_nav.patient_record_sections')} />;
}
