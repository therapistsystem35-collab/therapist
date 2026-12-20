import { TabLinks, type TabLinkItem } from '@/components/common/Tabs';
import { t } from '@/lib/i18n/t';
import { useMediaQuery } from '@/lib/hooks/useMediaQuery';

type Section = 'overview' | 'history' | 'intake' | 'visits' | 'case' | 'files';

/** Production's phone and tablet record nav stops here (Filament mobile-flow.css: hidden from 1024px). */
const WIDE = '(min-width: 1024px)';

/**
 * Shared record tabs for Physio patient nested pages.
 * `compactOnly` draws them only below 1024px, as the Filament profile did; other pages keep them at every width.
 */
export function PatientRecordNav({
  patientId,
  current,
  profileUrl,
  appointmentsUrl,
  caseUrl,
  documentsUrl,
  patientName,
  compactOnly = false,
}: {
  patientId: string;
  current: Section;
  profileUrl?: string;
  appointmentsUrl?: string;
  caseUrl?: string;
  documentsUrl?: string;
  /** The name shown above the nav on the sub-pages (Filament .patient-mobile-context__name); not on the overview. */
  patientName?: string;
  compactOnly?: boolean;
}) {
  const wide = useMediaQuery(WIDE);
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

  if (compactOnly && wide) {
    return null;
  }

  return (
    <TabLinks
      tabs={tabs}
      current={current}
      label={t('physio.patients_patient_record_nav.patient_record_sections')}
      heading={current === 'overview' ? undefined : patientName}
    />
  );
}
