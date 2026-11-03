import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Alert } from '@/components/common/Alert';
import { Button } from '@/components/common/Button';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { Text } from '@/components/common/Text';
import { MessagesSquareIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { useTurnstile } from '@/lib/auth/useTurnstile';
import { e164For, type PhoneCountryOption } from '@/lib/phone';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps, Progress } from '@/lib/booking/types';
import { LOCALE_SWITCH_EVENT } from '../../../shells/BookingLayout';
import { BookingProgress } from '../../../shells/booking/BookingHeading';
import { BookingActionBar } from '../../../shells/booking/BookingActionBar';
import { bookingTurnstileLook, ClinicNumberLine, ErrorSummary, fieldError, TurnstileBox, TurnstileSubmit } from './parts';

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
  returning: boolean;
  countries: Country[];
  phoneNational: string | null;
  fullName: string | null;
  noMatch: boolean;
  locked: boolean;
  otp: boolean;
}

/** The form a file number takes on the clinic's cards: the same in both languages. */
const FILE_NUMBER_EXAMPLE = 'P-0042';

interface Answers {
  full_name: string;
  phone: string;
  file_number: string;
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

/** Your details (booking/details.blade.php): name and phone, or file number and phone for a returning patient. */
export function DetailsScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const { submit, pending } = useBookingActions();
  const props = payload.props as DetailsProps;
  const { returning, locked, noMatch, otp } = props;
  const options = useMemo<PhoneCountryOption[]>(
    () => props.countries.map((country) => ({ iso: country.code, name: country.name, dial: country.dial, flag: country.flag, example: country.example })),
    [props.countries],
  );
  const [answers, setAnswers] = useState<Answers>(() => {
    const persisted = typeof window === 'undefined' ? {} : takePersisted();

    return {
      full_name: persisted.full_name ?? props.old?.full_name ?? props.fullName ?? '',
      phone: persisted.phone ?? initialPhone(props, options),
      file_number: persisted.file_number ?? '',
    };
  });
  const answersRef = useRef(answers);
  answersRef.current = answers;
  const fileNumber = useRef<HTMLInputElement>(null);
  const { token, failed } = useTurnstile('details-turnstile', bookingTurnstileLook());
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
      ...(returning ? { file_number: answers.file_number } : { full_name: answers.full_name }),
      phone: answers.phone,
      country: countryOf(answers.phone, options),
      'cf-turnstile-response': token,
      website: '',
    });
  };

  return (
    <div className="flex w-full flex-col gap-4" data-screen="details">
      <BookingProgress
        progress={props.progress}
        title={t(returning ? 'booking.details.title_returning' : 'booking.details.title_new')}
        lead={t(returning ? 'booking.details.lead_returning' : 'booking.details.lead_new')}
      />
      <ErrorSummary props={props} />

      {returning && (noMatch || locked) ? (
        <div className="flex flex-col gap-3">
          <div role="alert" data-file-no-match>
            <Alert tone="warning" title={t('booking.details.no_match')}>
              {t(locked ? 'booking.details.locked' : 'booking.details.no_match_next')}
            </Alert>
          </div>
          <div className="flex flex-wrap gap-3">
            {!locked ? (
              <Button
                variant="secondary"
                onClick={() => {
                  set('file_number')('');
                  fileNumber.current?.focus();
                }}
                data-try-again
              >
                {t('booking.details.try_again')}
              </Button>
            ) : null}
            <Button variant="secondary" busy={pending} onClick={() => void submit(`/book/${props.slug}/details/new`, {})} data-continue-new>
              {t('booking.details.continue_new')}
            </Button>
          </div>
        </div>
      ) : null}

      {!(returning && locked) ? (
        <form
          className="flex flex-col gap-4"
          noValidate
          onSubmit={(event) => {
            event.preventDefault();
            send();
          }}
        >
          {!returning ? (
            <Field id="full_name" label={t('booking.details.name_label')} hint={t('booking.details.name_hint')} required error={fieldError(props, 'full_name')}>
              <Input
                name="full_name"
                type="text"
                autoComplete="name"
                autoCapitalize="words"
                enterKeyHint="next"
                maxLength={100}
                value={answers.full_name}
                onChange={(event) => set('full_name')(event.target.value)}
                required
              />
            </Field>
          ) : null}

          <Field id="phone-local" label={t('booking.details.phone_label')} required error={fieldError(props, 'phone')}>
            <PhoneCountryInput
              id="phone"
              name="phone"
              options={options}
              value={answers.phone}
              onChange={set('phone')}
              placeholder={country?.example}
              errorKey="phone-local"
              error={fieldError(props, 'phone')}
            />
          </Field>

          {returning ? (
            <Field id="file_number" label={t('booking.details.file_label')} hint={t('booking.details.file_hint')} required error={fieldError(props, 'file_number')}>
              <Input
                ref={fileNumber}
                name="file_number"
                type="text"
                autoComplete="off"
                autoCapitalize="characters"
                autoCorrect="off"
                spellCheck={false}
                enterKeyHint="done"
                maxLength={100}
                dir="ltr"
                placeholder={FILE_NUMBER_EXAMPLE}
                value={answers.file_number}
                onChange={(event) => set('file_number')(event.target.value)}
                required
              />
            </Field>
          ) : otp ? (
            <Text size="sm" tone="muted" id="phone-hint">
              <span className="flex items-center gap-2">
                <MessagesSquareIcon aria-hidden="true" />
                {t('booking.details.code_note')}
              </span>
            </Text>
          ) : null}

          <TurnstileBox id="details-turnstile" failed={failed} error={fieldError(props, 'turnstile')} />
          <BookingActionBar>
            <TurnstileSubmit label={otp && !returning ? t('booking.details.send_code') : t('booking.continue')} token={token} onSubmit={send} />
          </BookingActionBar>
        </form>
      ) : null}

      {returning ? <ClinicNumberLine props={props} lead={t('booking.details.no_file')} /> : null}
    </div>
  );
}
