import { FlagSearchableSelect } from './FlagSearchableSelect';
import { fieldA11y } from './FormFieldError';
import { Input } from './Input';
import { clampLocalDigits, e164For, formatLocalGrouped, localDisplayMaxLength, localOnBlur, type PhoneCountryOption } from '@/lib/phone';
import { usePhoneLocalState } from '@/lib/hooks/usePhoneLocalState';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * PhoneCountryInput — country dial picker plus local number field.
 *
 *   div.phone-country-input
 *     FlagSearchableSelect (renderDial)
 *     div.phone-country-input__local > input#{id}-local[type=tel].{className}[.is-invalid] + p.phone-country-input__error
 *     input#{id}[type=hidden][name]  (E.164 — so native form posts still work)
 *
 * Value in/out is E.164 ("+96170123456"). Behavior:
 * - Local digits are grouped while typing ("70 123 456"), clamped to 8 (LB) or 15 − dial length.
 * - On blur, a 7-digit Lebanese local gets the trunk 0, and the Lebanese 7–8 digit check runs.
 * - `blurSync`: onChange fires only on blur / country change, not on every keystroke.
 */
export interface PhoneCountryInputProps {
  id: string;
  options: PhoneCountryOption[];
  value: string | null | undefined;
  onChange: (e164: string) => void;
  onBlur?: () => void;
  name?: string;
  placeholder?: string;
  disabled?: boolean;
  required?: boolean;
  invalid?: boolean;
  blurSync?: boolean;
  /** Field key for aria-invalid / aria-describedby. */
  errorKey?: string;
  /** Server/validation error for `errorKey`. */
  error?: string | null;
  lebaneseDigitsError?: string;
  /** Marks the number field required for assistive tech (Field passes it for a `required` field). */
  'aria-required'?: boolean;
  /** Keeps the dial code and number left to right in an RTL page (`dir="ltr"` on the pair). Default off. */
  ltr?: boolean;
  /** Accessible name for the dial-code picker, which has no visible label. Opt-in; absent keeps the unnamed picker. */
  countryCodeLabel?: string;
}

export function PhoneCountryInput({
  id,
  options,
  value,
  onChange,
  onBlur,
  name,
  placeholder = '81 234 567',
  disabled = false,
  required = false,
  invalid = false,
  blurSync = false,
  errorKey,
  error,
  lebaneseDigitsError,
  'aria-required': ariaRequired,
  ltr = false,
  countryCodeLabel,
}: PhoneCountryInputProps) {
  const { t } = useT();
  lebaneseDigitsError ??= t('kit.phone_lebanese_digits');
  const { iso, setIso, selected, local, setLocal, localError, setLocalError, toE164 } = usePhoneLocalState(value, options);

  const emit = (nextIso: string, nextLocal: string, force: boolean) => {
    const e164 = toE164(nextIso, nextLocal);
    if (force || !blurSync) {
      onChange(e164);
    }
  };

  const e164 = e164For(selected, local, iso);
  const a11y = errorKey ? fieldA11y(errorKey, error) : undefined;

  return (
    <div className="flex w-full items-start gap-2" dir={ltr ? 'ltr' : undefined}>
      {/* The dial picker keeps a fixed width; the Combobox is full width by default and would crush the number field. */}
      <div data-slot="phone-dial" className="w-32 shrink-0">
        <FlagSearchableSelect
          options={options}
          selectedIso={iso}
          renderDial
          label={countryCodeLabel}
          onSelect={(option) => {
            const digits = clampLocalDigits(local.replace(/\D/g, ''), option.iso, option);
            const formatted = formatLocalGrouped(option.iso, digits);
            setIso(option.iso);
            setLocal(formatted);
            setLocalError('');
            emit(option.iso, formatted, true);
          }}
        />
      </div>
      <div className="min-w-0 flex-1">
        <Input
          id={`${id}-local`}
          type="tel"
          required={required}
          aria-describedby={localError ? `${id}-local-validation` : a11y?.['aria-describedby']}
          aria-invalid={invalid || localError || error ? true : undefined}
          aria-required={ariaRequired || undefined}
          disabled={disabled}
          placeholder={placeholder}
          inputMode="numeric"
          autoComplete="tel-national"
          value={local}
          maxLength={localDisplayMaxLength(iso, selected)}
          onChange={(event) => {
            const digits = clampLocalDigits(event.target.value.replace(/\D/g, ''), iso, selected);
            const formatted = formatLocalGrouped(iso, digits);
            setLocal(formatted);
            setLocalError('');
            emit(iso, formatted, false);
          }}
          onBlur={() => {
            const { formatted, lebaneseIncomplete } = localOnBlur(local, iso, selected);
            setLocal(formatted);
            setLocalError(lebaneseIncomplete ? lebaneseDigitsError : '');
            emit(iso, formatted, true);
            onBlur?.();
          }}
        />
        {localError && <p id={`${id}-local-validation`} role="alert" className="mt-1 text-error text-destructive">{localError}</p>}
      </div>
      <input id={id} name={name} type="hidden" value={e164} readOnly />
    </div>
  );
}
