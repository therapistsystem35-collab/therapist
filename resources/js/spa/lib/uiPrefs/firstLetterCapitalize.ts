/**
 * Physio-only first-letter capitalization — public/js/filament/physio/first-letter-capitalize.js.
 * One delegated focusout listener: when a text field in the physio panel loses focus and its first
 * character is a lowercase letter, that character is uppercased. Email and password fields are skipped.
 */
const SKIP_TYPES = new Set([
  'email',
  'password',
  'number',
  'tel',
  'url',
  'date',
  'datetime-local',
  'month',
  'week',
  'time',
  'checkbox',
  'radio',
  'file',
  'range',
  'color',
  'hidden',
  'submit',
  'button',
  'reset',
  'image',
]);

function isSensitiveField(el: HTMLInputElement | HTMLTextAreaElement): boolean {
  const type = (el.getAttribute('type') || '').toLowerCase();
  if (type === 'email' || type === 'password') {
    return true;
  }

  const autocomplete = (el.getAttribute('autocomplete') || '').toLowerCase();
  if (autocomplete.includes('password') || autocomplete === 'email') {
    return true;
  }

  const identifiers = `${el.getAttribute('name') || ''} ${el.id || ''} ${typeof el.className === 'string' ? el.className : ''}`.toLowerCase();
  if (identifiers.includes('password') || identifiers.includes('email')) {
    return true;
  }

  const boundType = el.getAttribute('x-bind:type') || el.getAttribute(':type') || '';
  return boundType.includes('password');
}

function firstLetterIsLowercase(value: string): boolean {
  if (!value) {
    return false;
  }
  const first = value.charAt(0);
  return first !== first.toUpperCase() && first === first.toLowerCase();
}

function handleFocusOut(event: FocusEvent): void {
  if (document.documentElement.getAttribute('data-portal') !== 'physio') {
    return;
  }

  const el = event.target;
  if (!(el instanceof HTMLInputElement) && !(el instanceof HTMLTextAreaElement)) {
    return;
  }
  if (el.readOnly || el.disabled) {
    return;
  }
  if (el instanceof HTMLInputElement && SKIP_TYPES.has((el.getAttribute('type') || 'text').toLowerCase())) {
    return;
  }
  if (isSensitiveField(el)) {
    return;
  }

  const value = el.value;
  if (!firstLetterIsLowercase(value)) {
    return;
  }

  el.value = value.charAt(0).toUpperCase() + value.slice(1);
  el.dispatchEvent(new Event('input', { bubbles: true }));
  el.dispatchEvent(new Event('change', { bubbles: true }));
}

/** Bind once for the life of the physio shell. Returns the unbind function. */
export function bindFirstLetterCapitalize(): () => void {
  document.addEventListener('focusout', handleFocusOut);
  return () => document.removeEventListener('focusout', handleFocusOut);
}
