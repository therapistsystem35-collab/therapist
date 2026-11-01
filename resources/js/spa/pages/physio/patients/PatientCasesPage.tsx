import { useEffect, type ReactNode } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Page } from '../../../components/ui/Page';
import { PageHeader } from '../../../components/ui/PageHeader';

/**
 * F11. The Filament page does not list cases. It sends the bookmark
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
      <PageHeader title="Cases" />
      <p className="si-title">{patientId === '' ? 'Choose a patient.' : 'Opening cases…'}</p>
  
    </Page>
  );
}
