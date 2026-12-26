/**
 * `base/segment/…` with every segment URL-encoded: EncryptedIds carry `=`, `/` and `+`. Fixed words
 * (`documents`, `url`) pass through unchanged.
 */
export function apiUrl(base: string, ...segments: string[]): string {
  return [base, ...segments.map((segment) => encodeURIComponent(segment))].join('/');
}

/** The root of every per-patient physio endpoint (/api/physio/patients/{patient}/…). */
export function physioPatientUrl(patientId: string): string {
  return apiUrl('/physio/patients', patientId);
}
