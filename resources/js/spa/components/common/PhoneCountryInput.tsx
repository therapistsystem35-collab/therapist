import { useEffect, useMemo, useRef, useState } from 'react';
import { FlagSearchableSelect } from './FlagSearchableSelect';
import { fieldA11y } from './FormFieldError';
import { Input } from './Input';
import {
  clampLocalDigits,
  e164For,
  formatLocalGrouped,
  lebanonLocalIsComplete,
  localDisplayMaxLength,
  padLebanonLocalDisplay,
  splitPhone,
  type PhoneCountryOption,
} from '@/lib/phone';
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
  // Initial split only (later external changes are handled by the effect below).
  const [initial] = useState(() => splitPhone(value, options));
  const [iso, setIso] = useState(initial.iso);
  const selected = useMemo(() => options.find((option) => option.iso === iso) ?? options[0] ?? null, [options, iso]);
  const [local, setLocal] = useState(() => {
    // phoneCountryInput.init(): clamp, pad a 7-digit Lebanese local with 0, then group.
    const initialOption = options.find((option) => option.iso === initial.iso) ?? null;
    let digits = clampLocalDigits(initial.local.replace(/\D/g, ''), initial.iso, initialOption);
    if (initial.iso === 'LB') {
      digits = clampLocalDigits(padLebanonLocalDisplay(digits), initial.iso, initialOption);
    }
    return formatLocalGrouped(initial.iso, digits);
  });
  const [localError, setLocalError] = useState('');
  const lastEmitted = useRef<string>(e164For(selected, local, iso));

  // External resets (e.g. form.reset()) — re-split when the parent value differs from ours.
  useEffect(() => {
    const incoming = String(value ?? '');
    if (incoming === lastEmitted.current) {
      return;
    }
    const split = splitPhone(incoming, options);
    setIso(split.iso);
    setLocal(formatLocalGrouped(split.iso, split.local.replace(/\D/g, '')));
    setLocalError('');
    lastEmitted.current = incoming;
  }, [value, options]);

  const emit = (nextIso: string, nextLocal: string, force: boolean) => {
    const option = options.find((item) => item.iso === nextIso) ?? options[0] ?? null;
    const e164 = e164For(option, nextLocal, nextIso);
    lastEmitted.current = e164;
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
            let digits = local.replace(/\D/g, '');
            if (iso === 'LB') {
              digits = clampLocalDigits(padLebanonLocalDisplay(digits), iso, selected);
            }
            const formatted = formatLocalGrouped(iso, digits);
            setLocal(formatted);
            setLocalError(iso === 'LB' && digits.length > 0 && !lebanonLocalIsComplete(digits) ? lebaneseDigitsError : '');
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
