import { useEffect, useMemo, useRef, useState } from 'react';
import { e164For, formatLocalGrouped, initialLocalDisplay, splitPhone, type PhoneCountryOption } from '@/lib/phone';

function optionFor(options: PhoneCountryOption[], iso: string): PhoneCountryOption | null {
  return options.find((option) => option.iso === iso) ?? options[0] ?? null;
}

/**
 * State of a country + local number phone field: the dial country, the grouped local number and its
 * error. When the parent passes a value this field did not emit (a reset, a saved form, answers coming
 * back after a language switch), it is split again. toE164() builds the value to emit and remembers it
 * as this field's own; markEmitted() remembers a value built another way.
 */
export function usePhoneLocalState(value: string | null | undefined, options: PhoneCountryOption[]) {
  // Initial split only; later external changes are handled by the effect below.
  const [initial] = useState(() => splitPhone(value, options));
  const [iso, setIso] = useState(initial.iso);
  const selected = useMemo(() => optionFor(options, iso), [options, iso]);
  const [local, setLocal] = useState(() => initialLocalDisplay(initial, options));
  const [localError, setLocalError] = useState('');
  const lastEmitted = useRef<string>(e164For(selected, local, iso));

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

  const markEmitted = (emitted: string): void => {
    lastEmitted.current = emitted;
  };

  const toE164 = (nextIso: string, nextLocal: string): string => {
    const e164 = e164For(optionFor(options, nextIso), nextLocal, nextIso);
    markEmitted(e164);

    return e164;
  };

  return { iso, setIso, selected, local, setLocal, localError, setLocalError, toE164, markEmitted };
}
