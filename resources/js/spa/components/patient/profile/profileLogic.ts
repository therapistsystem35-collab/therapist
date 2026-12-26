const LEBANON_PHONE = /^\+961[0-9]{6,10}$/;

/** "mary-jane o'neil" becomes "Mary-Jane O'Neil"; a name with no Latin letter (Arabic) is left alone. */
export function capitalizeName(value: string): string {
  if (!/[A-Za-z]/.test(value)) {
    return value;
  }
  return value.replace(/(^|[\s-'])([a-z])/g, (_match, boundary: string, letter: string) => boundary + letter.toUpperCase());
}

/** A guardian can hand the portal login over only with a complete Lebanese number for the patient. */
export function canEndGuardianAccess(isGuardian: boolean, guardianLink: boolean, phone: string): boolean {
  return isGuardian && guardianLink && LEBANON_PHONE.test(phone.trim());
}

/** The marker a translated sentence carries where `withNodes` puts a React node. */
export const mark = (key: string): string => `\u0001${key}\u0001`;
