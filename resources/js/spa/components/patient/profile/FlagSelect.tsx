import { useEffect, useId, useMemo, useRef, useState } from 'react';
import {
  clampLocalDigits,
  e164For,
  formatLocalGrouped,
  lebanonLocalIsComplete,
  localDisplayMaxLength,
  onFlagError,
  optionMatchesQuery,
  padLebanonLocalDisplay,
  splitPhone,
  type PhoneCountryOption,
} from '@/lib/phone';
import { t } from '@/lib/i18n/t';
import { cn } from '@/lib/cn';
import { profileInputClass, profileInputErrorClass } from './profileClasses';
import {
  nationalityFlagClass,
  nationalityTriggerClass,
  nationalityValueClass,
  phoneFieldErrorClass,
  phoneFlagClass,
  phoneTriggerClass,
  pickerClasses,
} from './profilePickerClasses';

/**
 * The profile page's phone and nationality pickers, in the production markup
 * (resources/views/components/{flag-searchable-select,phone-country-input,nationality-select}.blade.php). The button, flag and
 * number field and the open panel are Tailwind classes (profilePickerClasses.ts); the flag-select__* names stay as hooks.
 */

function FlagSelect({
  options,
  selectedIso,
  renderDial,
  invalid = false,
  placeholder,
  onSelect,
  triggerId,
}: {
  options: PhoneCountryOption[];
  selectedIso: string;
  renderDial: boolean;
  invalid?: boolean;
  placeholder: string;
  onSelect: (option: PhoneCountryOption) => void;
  triggerId?: string;
}) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const root = useRef<HTMLDivElement>(null);
  const search = useRef<HTMLInputElement>(null);
  const selected = options.find((option) => option.iso === selectedIso) ?? null;
  const needle = query.trim().toLowerCase();
  const filtered = useMemo(() => (needle ? options.filter((option) => optionMatchesQuery(option, needle)) : options), [options, needle]);

  // Closing the list clears its search (adjusted during render, not in an effect).
  const [wasOpen, setWasOpen] = useState(open);
  if (wasOpen !== open) {
    setWasOpen(open);
    if (!open) setQuery('');
  }

  // Opening the list moves focus to its search box.
  useEffect(() => {
    if (open) search.current?.focus();
  }, [open]);

  useEffect(() => {
    if (!open) {
      return;
    }
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setOpen(false);
        root.current?.querySelector('button')?.focus();
      }
    };
    const onPointer = (event: MouseEvent) => {
      if (root.current && !root.current.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    document.addEventListener('keydown', onKey);
    document.addEventListener('mousedown', onPointer);
    return () => {
      document.removeEventListener('keydown', onKey);
      document.removeEventListener('mousedown', onPointer);
    };
  }, [open]);

  const classes = pickerClasses(renderDial);
  const flag = (option: PhoneCountryOption) => option.flag ? (
    <img className={renderDial ? phoneFlagClass : nationalityFlagClass} src={option.flag} alt={option.name} loading="lazy" decoding="async" onError={onFlagError} />
  ) : renderDial ? <span className="text-sm font-bold">{option.iso}</span> : null;

  return (
    <div className={renderDial ? 'relative flex-none upto-430:w-full' : 'relative w-full'} ref={root}>
      <button
        type="button"
        id={triggerId}
        aria-invalid={invalid || undefined}
        aria-describedby={invalid && triggerId ? triggerId + '-error' : undefined}
        className={renderDial ? phoneTriggerClass : cn(nationalityTriggerClass, invalid && profileInputErrorClass)}
        aria-expanded={open}
        onClick={() => setOpen((value) => !value)}
      >
        {selected ? (
          <span className={cn('flex items-center gap-2', !renderDial && 'min-w-0 w-full')}>
            {flag(selected)}
            {renderDial ? <bdi className="whitespace-nowrap">{`+${selected.dial}`}</bdi> : <span className={cn(nationalityValueClass, 'text-pt-prof-input-text')}>{selected.name}</span>}
          </span>
        ) : (
          <span className={renderDial ? 'whitespace-nowrap text-pt-prof-text-muted' : cn(nationalityValueClass, 'text-pt-prof-text-faint')}>{placeholder}</span>
        )}
      </button>
      {open ? (
        <div className={classes.panel}>
          <input aria-label={t('patient.profile_page.search')} type="search" className={classes.search} value={query} placeholder={t('patient.profile_page.search')} onChange={(event) => setQuery(event.target.value)} ref={search} />
          <div className={classes.options}>
            {!filtered.length && <p role="status" className="p-3">{t('patient.mobile.no_match')}</p>}
            {filtered.map((option) => (
              <button
                key={option.iso}
                type="button"
                className={classes.option(!needle && option.pinned === true)}
                aria-pressed={option.iso === selectedIso}
                onClick={() => {
                  onSelect(option);
                  setOpen(false);
                  setQuery('');
                  root.current?.querySelector('button')?.focus();
                }}
              >
                {flag(option)}
                <span className={classes.main}>{option.name}</span>
                {renderDial ? <bdi className={classes.meta}>{`+${option.dial}`}</bdi> : null}
              </button>
            ))}
          </div>
        </div>
      ) : null}
    </div>
  );
}

export function NationalityField({
  id,
  options,
  value,
  invalid,
  onChange,
}: {
  id: string;
  options: PhoneCountryOption[];
  value: string | null;
  invalid: boolean;
  onChange: (name: string) => void;
}) {
  const selectedIso = useMemo(() => {
    const needle = String(value ?? '').trim().toLowerCase();
    return needle ? (options.find((option) => option.name.toLowerCase() === needle || option.iso.toLowerCase() === needle)?.iso ?? '') : '';
  }, [options, value]);
  return (
    <div className="nationality-select relative">
      <FlagSelect triggerId={id}
        options={options}
        selectedIso={selectedIso}
        renderDial={false}
        invalid={invalid}
        placeholder={t('patient.profile_page.select_nationality')}
        onSelect={(option) => onChange(option.name)}
      />
    </div>
  );
}

/** Dial-code picker plus the national number; value in and out is E.164, as the production Alpine component. */
export function PhoneField({
  required, id,
  options,
  value,
  invalid,
  describedBy,
  onChange,
}: {
  id: string;
  required?: boolean;
  options: PhoneCountryOption[];
  value: string;
  invalid: boolean;
  describedBy?: string;
  onChange: (e164: string) => void;
}) {
  const [initial] = useState(() => splitPhone(value, options));
  const [iso, setIso] = useState(initial.iso);
  const selected = options.find((option) => option.iso === iso) ?? options[0] ?? null;
  const [local, setLocal] = useState(() => {
    const option = options.find((item) => item.iso === initial.iso) ?? null;
    let digits = clampLocalDigits(initial.local.replace(/\D/g, ''), initial.iso, option);
    if (initial.iso === 'LB') {
      digits = clampLocalDigits(padLebanonLocalDisplay(digits), initial.iso, option);
    }
    return formatLocalGrouped(initial.iso, digits);
  });
  const [localError, setLocalError] = useState('');
  const lastEmitted = useRef<string>(e164For(selected, local, iso));
  const errorId = useId();

  // The parent replaces the value (a saved form, another identity): split it again.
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

  const emit = (nextIso: string, nextLocal: string) => {
    const option = options.find((item) => item.iso === nextIso) ?? options[0] ?? null;
    const e164 = e164For(option, nextLocal, nextIso);
    lastEmitted.current = e164;
    onChange(e164);
  };

  return (
    <div className="phone-country-input flex w-full min-w-0 items-stretch gap-2 upto-430:flex-col" dir="ltr">
      <FlagSelect
        options={options}
        selectedIso={iso}
        renderDial
        placeholder={t('patient.profile_page.select')}
        onSelect={(option) => {
          const formatted = formatLocalGrouped(option.iso, clampLocalDigits(local.replace(/\D/g, ''), option.iso, option));
          setIso(option.iso);
          setLocal(formatted);
          setLocalError('');
          emit(option.iso, formatted);
        }}
      />
      <div className="grid min-w-0 flex-auto gap-1">
        <input
          id={`${id}-local`}
          aria-required={required}
          type="tel"
          className={cn(profileInputClass, (invalid || localError) && profileInputErrorClass)}
          placeholder="81 234 567"
          inputMode="numeric"
          data-pt="input"
          autoComplete="tel-national"
          value={local}
          maxLength={localDisplayMaxLength(iso, selected)}
          aria-invalid={invalid || localError ? true : undefined}
          aria-describedby={invalid && describedBy ? describedBy : localError ? errorId : undefined}
          onChange={(event) => {
            const digits = clampLocalDigits(event.target.value.replace(/\D/g, ''), iso, selected);
            const formatted = formatLocalGrouped(iso, digits);
            setLocal(formatted);
            emit(iso, formatted);
            setLocalError('');
          }}
          onBlur={() => {
            let digits = local.replace(/\D/g, '');
            if (iso === 'LB') {
              digits = clampLocalDigits(padLebanonLocalDisplay(digits), iso, selected);
            }
            const formatted = formatLocalGrouped(iso, digits);
            setLocal(formatted);
            setLocalError(iso === 'LB' && digits.length > 0 && !lebanonLocalIsComplete(digits) ? t('kit.phone_lebanese_digits') : '');
            emit(iso, formatted);
          }}
        />
        {localError ? (
          <p id={errorId} className={phoneFieldErrorClass}>
            {localError}
          </p>
        ) : null}
      </div>
      <input id={id} type="hidden" value={e164For(selected, local, iso)} readOnly />
    </div>
  );
}
