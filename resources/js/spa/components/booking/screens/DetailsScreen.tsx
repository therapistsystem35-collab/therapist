import { toAsciiDigits } from '@/lib/booking/digits';
import { lazy, Suspense, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { CircleAlertIcon } from '@/components/common/icons';
import { BookingCountryButton } from '@/components/common/BookingCountryButton';
import { cn } from '@/lib/cn';
import { bookingAlertClass, bookingButtonClass, bookingChoiceClass, bookingChoiceInputClass, bookingFormClass, bookingInputClass, bookingLabelClass } from '@/lib/booking/classes';
import { useT } from '@/lib/i18n/I18nProvider';
import { useTurnstile } from '@/lib/auth/useTurnstile';
import { clampLocalDigits, e164For, formatLocalGrouped, lebanonLocalIsComplete, padLebanonLocalDisplay, splitPhone, type PhoneCountryOption, internationalE164, looksInternational, splitInternational } from '@/lib/phone';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps, ChosenSlot, Progress } from '@/lib/booking/types';
import { LOCALE_SWITCH_EVENT } from '@/shells/BookingLayout';
import { BookingProgress } from '../../../shells/booking/BookingHeading';
import { BookingCountryPicker } from '../../../shells/booking/BookingCountryPicker';
import { BookingActionBar } from '../../../shells/booking/BookingActionBar';
import { BookingSummaryBar } from '../../../shells/booking/BookingSummaryBar';
import { BookingFieldError, BotTrap, bookingTurnstileLook, ErrorSummary, fieldError, TurnstileBox, TurnstileSubmit, turnstileOn } from './parts';

export interface Country {
  code: string;
  name: string;
  dial: string;
  example: string;
  flag: string;
}

export interface DetailsProps extends BookingProps {
  slug: string;
  progress: Progress;
  /** The day and time picked on the time step, for the summary bar. */
  slot?: ChosenSlot | null;
  returning: boolean;
  newPaused?: boolean;
  countries: Country[];
  phoneNational: string | null;
  fullName: string | null;
  /** The answer to "Who is this appointment for?": a hint for the therapist. */
  bookingFor?: string | null;
  bookerName?: string | null;
  noMatch: boolean;
  locked: boolean;
  otp: boolean;
}

/** The shape of a booking code (HUS-90): the same in both languages. */
const BOOKING_CODE_EXAMPLE = 'A7K4M9QD';

const FOR_WHOM = ['me', 'child', 'parent', 'other'] as const;

interface Answers {
  booking_for: string;
  booker_name: string;
  full_name: string;
  phone: string;
  booking_code: string;
}

/** Where typed answers wait while the page reloads in the other language (never kept longer). */
function persistKey(): string {
  return `booking-lang-switch:${window.location.pathname}`;
}

function takePersisted(): Partial<Answers> {
  try {
    const raw = window.sessionStorage.getItem(persistKey());
    window.sessionStorage.removeItem(persistKey());

    return raw ? (JSON.parse(raw) as Partial<Answers>) : {};
  } catch {
    return {};
  }
}

/** The number to start from: what was typed before, else the national number in the first country. */
function initialPhone(props: DetailsProps, options: PhoneCountryOption[]): string {
  const typed = props.old?.phone ?? props.phoneNational ?? '';
  if (typed.startsWith('+')) {
    return typed;
  }

  const country = options.find((option) => option.iso === props.old?.country) ?? options[0] ?? null;

  return e164For(country, typed, country?.iso ?? '');
}

/** The ISO code of an E.164 number: the longest dial code that starts it. */
function countryOf(e164: string, options: PhoneCountryOption[]): string {
  const digits = e164.replace(/\D/g, '');
  const match = [...options].sort((a, b) => b.dial.length - a.dial.length).find((option) => digits.startsWith(option.dial));

  return match?.iso ?? options[0]?.iso ?? '';
}

/** Room for a pasted "+961 (71) 123-456"; the digits themselves are cut to the country's length. */
const PHONE_TYPED_MAX = 24;

/** The searchable list (flags, search, Lebanon pinned) is fetched only when the patient opens it. */
// The phone picker: options carry their dial code.
const FlagSearchableSelect = lazy(() => import('@/components/common/FlagSearchableSelect').then((module) => ({ default: module.FlagSearchableSelect<PhoneCountryOption> })));

/**
 * Country picker and national number (details.blade.php): a light button shows the flag and dial code and opens
 * the searchable list on demand. Value in and out is E.164; a hidden #phone carries it. Same state rules as
 * PhoneCountryInput: grouped digits while typing, 8 digits at most for Lebanon, trunk 0 added on blur.
 */
function BookingPhoneField({
  options,
  value,
  onChange,
  placeholder,
  describedBy,
  invalid,
  enterKeyHint,
  lebaneseDigitsError,
}: {
  options: PhoneCountryOption[];
  value: string;
  onChange: (e164: string) => void;
  placeholder?: string;
  describedBy: string;
  invalid: boolean;
  enterKeyHint: 'next' | 'done';
  lebaneseDigitsError: string;
}): ReactNode {
  const { t } = useT();
  const [initial] = useState(() => splitPhone(value, options));
  const [iso, setIso] = useState(initial.iso);
  const [picking, setPicking] = useState(false);
  const selected = useMemo(() => options.find((option) => option.iso === iso) ?? options[0] ?? null, [options, iso]);
  const [local, setLocal] = useState(() => {
    const initialOption = options.find((option) => option.iso === initial.iso) ?? null;
    let digits = clampLocalDigits(initial.local.replace(/\D/g, ''), initial.iso, initialOption);
    if (initial.iso === 'LB') {
      digits = clampLocalDigits(padLebanonLocalDisplay(digits), initial.iso, initialOption);
    }

    return formatLocalGrouped(initial.iso, digits);
  });
  const [localError, setLocalError] = useState('');
  const lastEmitted = useRef<string>(e164For(selected, local, iso));

  // External changes (the typed answers come back after a language switch): split again when the value is not ours.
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

  const e164 = looksInternational(local) ? internationalE164(local) : e164For(selected, local, iso);
  const describe = [describedBy, localError ? 'phone-local-error' : ''].filter(Boolean).join(' ');

  return (
    <>
      <div className="flex gap-2" dir="ltr">
        <BookingCountryPicker picking={picking}>
          {picking ? (
            <Suspense fallback={<BookingCountryButton option={selected} label={t('booking.details.country')} loading />}>
              <FlagSearchableSelect
                defaultOpen
                renderDial
                options={options}
                selectedIso={iso}
                label={t('booking.details.country')}
                onSelect={(option) => {
                  const digits = clampLocalDigits(local.replace(/\D/g, ''), option.iso, option);
                  const formatted = formatLocalGrouped(option.iso, digits);
                  setIso(option.iso);
                  setLocal(formatted);
                  setLocalError('');
                  emit(option.iso, formatted);
                  setPicking(false);
                  window.requestAnimationFrame(() => document.getElementById('country')?.focus());
                }}
              />
            </Suspense>
          ) : (
            <BookingCountryButton option={selected} label={t('booking.details.country')} onOpen={() => setPicking(true)} />
          )}
        </BookingCountryPicker>
        <input
          className={cn(bookingInputClass, 'min-w-0 flex-1')}
          id="phone-local"
          type="tel"
          inputMode="tel"
          autoComplete="tel-national"
          enterKeyHint={enterKeyHint}
          placeholder={placeholder}
          dir="ltr"
          value={local}
          maxLength={PHONE_TYPED_MAX}
          aria-describedby={describe || undefined}
          aria-invalid={invalid || localError ? 'true' : undefined}
          aria-required="true"
          onChange={(event) => {
            const typed = toAsciiDigits(event.target.value);
            const international = splitInternational(typed, options, iso);
            if (international) {
              const formatted = formatLocalGrouped(international.iso, international.local);
              setIso(international.iso);
              setLocal(formatted);
              setLocalError('');
              emit(international.iso, formatted);

              return;
            }
            if (looksInternational(typed)) {
              // Still being typed, or a country that is not offered: kept as written so the server can answer.
              const raw = internationalE164(typed);
              setLocal(typed);
              setLocalError('');
              lastEmitted.current = raw;
              onChange(raw);

              return;
            }
            const digits = clampLocalDigits(typed.replace(/\D/g, ''), iso, selected);
            const formatted = formatLocalGrouped(iso, digits);
            setLocal(formatted);
            setLocalError('');
            emit(iso, formatted);
          }}
          onBlur={() => {
            if (looksInternational(local)) {
              return;
            }
            let digits = local.replace(/\D/g, '');
            if (iso === 'LB') {
              digits = clampLocalDigits(padLebanonLocalDisplay(digits), iso, selected);
            }
            const formatted = formatLocalGrouped(iso, digits);
            setLocal(formatted);
            setLocalError(iso === 'LB' && digits.length > 0 && !lebanonLocalIsComplete(digits) ? lebaneseDigitsError : '');
            emit(iso, formatted);
          }}
        />
        <input id="phone" name="phone" type="hidden" value={e164} readOnly />
      </div>
      {localError ? (
        <p className="mt-2 mb-0 flex items-start gap-1.5 text-sm font-semibold text-tl-danger" id="phone-local-error" data-field-error>
          <CircleAlertIcon className="mt-0.5 size-4 flex-none" aria-hidden="true" />
          <span>{localError}</span>
        </p>
      ) : null}
    </>
  );
}

/** Your details: name and phone, or booking code and phone for a returning patient. */
export function DetailsScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const { submit, pending } = useBookingActions();
  const props = payload.props as DetailsProps;
  const { returning, locked, noMatch, otp } = props;
  // Lebanon first and pinned above the rest while the search is empty; the allowlist is whatever the server sent.
  const options = useMemo<PhoneCountryOption[]>(() => {
    const list = props.countries.map((country) => ({ iso: country.code, name: country.name, dial: country.dial, flag: country.flag, example: country.example, pinned: country.code === 'LB' }));

    return [...list.filter((option) => option.pinned), ...list.filter((option) => !option.pinned)];
  }, [props.countries]);
  const [answers, setAnswers] = useState<Answers>(() => {
    const persisted = typeof window === 'undefined' ? {} : takePersisted();

    return {
      booking_for: persisted.booking_for ?? props.old?.booking_for ?? props.bookingFor ?? 'me',
      booker_name: persisted.booker_name ?? props.old?.booker_name ?? props.bookerName ?? '',
      full_name: persisted.full_name ?? props.old?.full_name ?? props.fullName ?? '',
      phone: persisted.phone ?? initialPhone(props, options),
      booking_code: persisted.booking_code ?? '',
    };
  });
  const answersRef = useRef(answers);
  answersRef.current = answers;
  const bookingCode = useRef<HTMLInputElement>(null);
  const { token, failed } = useTurnstile('details-turnstile', bookingTurnstileLook());
  const trap = useRef<HTMLInputElement>(null);
  const set = (key: keyof Answers) => (value: string) => setAnswers((current) => ({ ...current, [key]: value }));
  const country = options.find((option) => option.iso === countryOf(answers.phone, options));

  useEffect(() => {
    const keep = () => {
      try {
        window.sessionStorage.setItem(persistKey(), JSON.stringify(answersRef.current));
      } catch {
        // Storage can be blocked (private mode, in-app browsers): the switch works the same without it.
      }
    };
    window.addEventListener(LOCALE_SWITCH_EVENT, keep);

    return () => window.removeEventListener(LOCALE_SWITCH_EVENT, keep);
  }, []);

  useEffect(() => {
    const first = Object.keys(props.errors ?? {})[0];
    const field = first ? (document.getElementById(first) ?? document.getElementById(`${first}-local`)) : null;
    if (field instanceof HTMLInputElement && field.type !== 'hidden') {
      field.focus();
    }
  }, [props.errors]);

  const send = () => {
    void submit(`/book/${props.slug}/details`, {
      ...(returning
        ? { booking_code: answers.booking_code }
        : { full_name: answers.full_name, booking_for: answers.booking_for, booker_name: answers.booking_for === 'me' ? '' : answers.booker_name }),
      phone: answers.phone,
      country: countryOf(answers.phone, options),
      'cf-turnstile-response': token,
      website: trap.current?.value ?? '',
    });
  };

  const nameError = fieldError(props, 'full_name');
  const phoneError = fieldError(props, 'phone');
  const codeError = fieldError(props, 'booking_code');
  const bookerError = fieldError(props, 'booker_name');
  const forSomeoneElse = answers.booking_for !== 'me';
  const describe = (name: string, hint: string | null, error: string | null) => [hint, error ? `${name}-error` : null].filter(Boolean).join(' ') || undefined;

  const continueNew = props.newPaused ? (
    <p role="status" className="text-sm text-tl-muted">{t('booking.notice.link_paused_title')}</p>
  ) : (
    <button
      type="button"
      className={noMatch || locked ? bookingButtonClass('secondary', 'w-full sm:w-auto') : 'inline-flex min-h-11 items-center text-start text-sm font-semibold text-tl-primary underline underline-offset-4'}
      disabled={pending}
      onClick={() => void submit(`/book/${props.slug}/details/new`, {})}
      data-continue-new
    >
      {t(noMatch || locked ? 'booking.details.continue_new' : 'booking.details.no_code')}
    </button>
  );
  // Keys drawn under their field; the summary lists the rest.
  const formShown = !(returning && (noMatch || locked));
  const detailsInline = formShown ? [returning ? 'booking_code' : 'full_name', 'phone', ...(!returning && forSomeoneElse ? ['booker_name'] : []), ...(turnstileOn() ? ['turnstile'] : [])] : [];

  return (
    <div className="w-full" data-screen="details">
      <BookingProgress
        progress={props.progress}
        above={<BookingSummaryBar slot={props.slot} />}
        title={t(returning ? 'booking.details.title_returning' : 'booking.details.title_new')}
        lead={!returning && otp ? <span id="phone-hint">{t('booking.details.code_note')}</span> : t(returning ? 'booking.details.lead_returning' : 'booking.details.lead_new')}
      />
      <ErrorSummary props={props} inline={detailsInline} />

      {returning && (noMatch || locked) ? (
        <>
          <div className={bookingAlertClass('warn', 'mt-0')} role="alert" data-file-no-match>
            <p className="m-0 font-semibold">{t('booking.details.no_match')}</p>
            <p className="mt-1 mb-0">{t(locked ? 'booking.details.locked' : 'booking.details.no_match_next')}</p>
          </div>
          <div className="mb-6 flex flex-wrap gap-3">
            {!locked ? (
              <a
                className={bookingButtonClass('secondary', 'w-full sm:w-auto')}
                href="#booking_code"
                onClick={(event) => {
                  event.preventDefault();
                  set('booking_code')('');
                  bookingCode.current?.focus();
                }}
                data-try-again
              >
                {t('booking.details.try_again')}
              </a>
            ) : null}
            {continueNew}
          </div>
        </>
      ) : null}

      {!(returning && locked) ? (
        <form
          className={bookingFormClass}
          noValidate
          onSubmit={(event) => {
            event.preventDefault();
            send();
          }}
        >
          {!returning ? (
            <>
              <fieldset className="m-0 min-w-0 border-0 p-0" data-booking-for>
                <legend className={cn(bookingLabelClass, 'mt-0 p-0')}>{t('booking.details.for_label')}</legend>
                <div className="grid grid-cols-2 gap-2">
                  {FOR_WHOM.map((value) => (
                    <label key={value} className={bookingChoiceClass('rounded-brand-control mt-0 items-center gap-2 p-3')}>
                      <input
                        className={bookingChoiceInputClass}
                        type="radio"
                        name="booking_for"
                        value={value}
                        checked={answers.booking_for === value}
                        onChange={() => set('booking_for')(value)}
                      />
                      <span>{t(`booking.for_whom.${value}`)}</span>
                    </label>
                  ))}
                </div>
              </fieldset>
              <label className={bookingLabelClass} htmlFor="full_name">
                {t(forSomeoneElse ? 'booking.details.patient_name_label' : 'booking.details.name_label')}
              </label>
              <input
                className={bookingInputClass}
                id="full_name"
                name="full_name"
                type="text"
                autoComplete={forSomeoneElse ? 'off' : 'name'}
                autoCapitalize="words"
                enterKeyHint="next"
                maxLength={100}
                value={answers.full_name}
                onChange={(event) => set('full_name')(event.target.value)}
                aria-describedby={describe('full_name', answers.booking_for === 'child' ? 'full_name-hint' : null, nameError)}
                aria-invalid={nameError ? 'true' : undefined}
                required
              />
              {answers.booking_for === 'child' ? (
                <p className="mt-2 mb-0 text-[0.8125rem] text-tl-muted" id="full_name-hint">{t('booking.details.name_hint')}</p>
              ) : null}
              <BookingFieldError name="full_name" error={nameError} />
              {forSomeoneElse ? (
                <>
                  <label className={bookingLabelClass} htmlFor="booker_name">
                    {t('booking.details.booker_label')}
                  </label>
                  <input
                    className={bookingInputClass}
                    id="booker_name"
                    name="booker_name"
                    type="text"
                    autoComplete="name"
                    autoCapitalize="words"
                    enterKeyHint="next"
                    maxLength={100}
                    value={answers.booker_name}
                    onChange={(event) => set('booker_name')(event.target.value)}
                    aria-describedby={describe('booker_name', null, bookerError)}
                    aria-invalid={bookerError ? 'true' : undefined}
                    required
                  />
                  <BookingFieldError name="booker_name" error={bookerError} />
                </>
              ) : null}
            </>
          ) : null}

          <label className={cn(bookingLabelClass, returning && 'mt-0')} htmlFor="phone-local">
            {t('booking.details.phone_label')}
          </label>
          <BookingPhoneField
            options={options}
            value={answers.phone}
            onChange={set('phone')}
            placeholder={country?.example}
            describedBy={describe('phone', !returning && otp ? 'phone-hint' : null, phoneError) ?? ''}
            invalid={phoneError !== null}
            enterKeyHint={returning ? 'next' : 'done'}
            lebaneseDigitsError={t('kit.phone_lebanese_digits')}
          />
          <BookingFieldError name="phone" error={phoneError} />

          {returning ? (
            <>
              <label className={bookingLabelClass} htmlFor="booking_code">
                {t('booking.details.booking_code_label')}
              </label>
              <input
                ref={bookingCode}
                className={bookingInputClass}
                id="booking_code"
                name="booking_code"
                type="text"
                inputMode="text"
                autoComplete="off"
                autoCapitalize="characters"
                autoCorrect="off"
                spellCheck={false}
                enterKeyHint="done"
                maxLength={40}
                dir="ltr"
                placeholder={BOOKING_CODE_EXAMPLE}
                value={answers.booking_code}
                onChange={(event) => set('booking_code')(event.target.value)}
                aria-describedby={describe('booking_code', 'booking_code-hint', codeError)}
                aria-invalid={codeError ? 'true' : undefined}
                required
              />
              <p className="mt-2 mb-0 text-[0.8125rem] text-tl-muted" id="booking_code-hint">
                {t('booking.details.booking_code_hint')}{' '}
                <a className="inline-flex min-h-11 items-center font-semibold underline" href="/patient-dashboard/profile#booking-code" target="_blank" rel="noopener noreferrer">{t('booking.mobile.find')}</a>
              </p>
              <BookingFieldError name="booking_code" error={codeError} />
              {!noMatch && !locked ? continueNew : null}
            </>
          ) : null}

          <BotTrap inputRef={trap} />
          <div className="mt-4">
            <TurnstileBox id="details-turnstile" failed={failed} error={fieldError(props, 'turnstile')} />
          </div>
          <BookingActionBar sticky={false}>
            <TurnstileSubmit label={otp && !returning ? t('booking.details.send_code') : t('booking.continue')} token={token} onSubmit={send} />
          </BookingActionBar>
        </form>
      ) : null}

    </div>
  );
}
