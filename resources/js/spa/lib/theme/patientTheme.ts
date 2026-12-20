// Match the patient bottom navigation, including phones in landscape.
export const PATIENT_PHONE_QUERY = '(max-width: 767px), (max-height: 510px) and (max-width: 1024px)';

export function patientVisualTheme(preference: string, phone: boolean, prefersDark: boolean) {
  if (preference === 'system') return prefersDark ? 'dark' : 'white';
  if (preference === 'dark') return 'dark';
  if (preference === 'light' || preference === 'white' || phone) return 'white';
  return 'colored';
}
