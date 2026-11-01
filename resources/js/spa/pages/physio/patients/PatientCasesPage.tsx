import { useEffect, type ReactNode } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';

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

    navigate(`/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}#section-cases`, { replace: true });
  }, [navigate, patientId]);

  return <p className="si-title">{patientId === '' ? 'Choose a patient.' : 'Opening cases…'}</p>;
}
