import { Navigate, useSearchParams } from 'react-router-dom';
import type { ReactNode } from 'react';

/**
 * Old case-documents URL. Files now live on the case detail page Files tab.
 */
export function CaseDocumentsPage(): ReactNode {
  const [params] = useSearchParams();
  const patientId = params.get('patient_id') ?? '';
  const caseId = params.get('case_id') ?? '';
  const action = params.get('action');

  if (patientId === '' || caseId === '') {
    return <Navigate to="/physio-dashboard/patients" replace />;
  }

  const next = new URLSearchParams({
    patient_id: patientId,
    case_id: caseId,
    section: 'files',
  });
  if (action !== null && action !== '') {
    next.set('action', action);
  }

  return <Navigate to={`/physio-dashboard/patients/case?${next.toString()}`} replace />;
}
