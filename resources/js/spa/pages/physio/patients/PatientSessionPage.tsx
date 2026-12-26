import { useEffect } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { t } from '@/lib/i18n/t';

/** F19 bookmark. The old panel page redirected into case detail with the session selected. */
export function PatientSessionPage() {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const patientId = params.get('patient_id') ?? '';
  const caseId = params.get('case_id') ?? '';
  const sessionId = params.get('session_id') ?? '';

  useEffect(() => {
    const query = new URLSearchParams();
    if (patientId !== '') {
      query.set('patient_id', patientId);
    }
    if (caseId !== '') {
      query.set('case_id', caseId);
    }
    if (sessionId !== '') {
      query.set('session_id', sessionId);
    }
    navigate(`/physio-dashboard/patients/case?${query.toString()}`, { replace: true });
  }, [patientId, caseId, sessionId, navigate]);

  return (
    <Page>
      <PageHeader title={t('physio.patients_patient_session_page.session')} subtitle={t('physio.patients_patient_session_page.opening_the_session')} />
    </Page>
  );
}
