import { useEffect, type ReactNode } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { t } from '@/lib/i18n/t';

/**
 * F11. The old panel page did not list cases. It sends the bookmark
 * /physio-dashboard/patients/cases to the profile cases section.
 */
export function PatientCasesPage(): ReactNode {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const patientId = params.get('patient_id') ?? '';

  useEffect(() => {
    if (patientId === '') {
      return;
    }

    navigate({
      pathname: '/physio-dashboard/patients/profile',
      search: `?patient_id=${encodeURIComponent(patientId)}`,
      hash: '#section-cases',
    }, { replace: true });
  }, [navigate, patientId]);

  return (
    <Page>
      <PageHeader title={t('physio.patients_patient_cases_page.cases')} />
      <p>{patientId === '' ? t('physio.patients_patient_cases_page.choose_a_patient') : t('physio.patients_patient_cases_page.opening_cases')}</p>
    </Page>
  );
}
