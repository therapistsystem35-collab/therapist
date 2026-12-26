import { useEffect, useState, type ReactNode, useRef } from 'react';
import { InfoIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { bookingChoiceClass, bookingChoiceInputClass, bookingFormClass } from '@/lib/booking/classes';
import { useTurnstile } from '@/lib/auth/useTurnstile';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps, Progress, Summary } from '@/lib/booking/types';
import { BookingProgress } from '@/shells/booking/BookingHeading';
import { BookingActionBar } from '../../../shells/booking/BookingActionBar';
import { BookingFieldError, bookingTurnstileLook, BotTrap, ErrorSummary, fieldError, SummaryList, TurnstileBox, TurnstileSubmit, turnstileOn } from './parts';

export interface ReviewProps extends BookingProps {
  slug: string;
  progress: Progress;
  summary: Summary;
  changeLinks: { when: string | null; where: string | null; patient: string | null };
  cutoffHours: number;
  idempotencyKey: string;
}

/** Check your booking, agree, send. */
export function ReviewScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const { submit } = useBookingActions();
  const props = payload.props as ReviewProps;
  const [consent, setConsent] = useState(false);
  const [unticked, setUnticked] = useState(false);
  const { token, failed } = useTurnstile('review-turnstile', bookingTurnstileLook());
  const trap = useRef<HTMLInputElement>(null);
  const consentError = unticked ? t('booking.errors.consent') : fieldError(props, 'consent');

  useEffect(() => {
    if (fieldError(props, 'consent')) {
      document.getElementById('consent')?.focus();
    }
  }, [props]);

  const send = () => {
    // An unticked box says why and nothing is sent, so the bot check's token is not spent.
    if (!consent) {
      setUnticked(true);
      document.getElementById('consent')?.focus();
      return;
    }

    void submit(`/book/${props.slug}/review`, {
      idempotency_key: props.idempotencyKey,
      consent: '1',
      'cf-turnstile-response': token,
      website: trap.current?.value ?? '',
    });
  };

  return (
    <div className="contents" data-screen="review">
      <BookingProgress progress={props.progress} title={t('booking.review.title')} />
      <ErrorSummary props={props} inline={turnstileOn() ? ['consent', 'turnstile'] : ['consent']} />
      <SummaryList summary={props.summary} changeLinks={props.changeLinks} showType={false} />
      <p className="mt-4 mb-0 flex items-start gap-2 text-sm text-tl-muted">
        <InfoIcon className="mt-0.5 size-4 flex-none" aria-hidden="true" />
        <span>{props.cutoffHours > 0 ? t('booking.review.policy', { hours: props.cutoffHours }) : t('booking.review.policy_zero')}</span>
      </p>
      <form
        className={bookingFormClass}
        noValidate
        onSubmit={(event) => {
          event.preventDefault();
          send();
        }}
      >
        <label className={bookingChoiceClass('rounded-brand-control mt-5 items-center', consentError !== null)} data-consent-row>
          <input
            className={bookingChoiceInputClass}
            type="checkbox"
            id="consent"
            name="consent"
            value="1"
            checked={consent}
            aria-invalid={consentError !== null ? 'true' : undefined}
            aria-describedby={consentError !== null ? 'consent-error' : undefined}
            onChange={(event) => {
              setConsent(event.target.checked);
              if (event.target.checked) {
                setUnticked(false);
              }
            }}
          />
          <span>{t('booking.review.consent')}</span>
        </label>
        <BookingFieldError name="consent" error={consentError} />
        <BotTrap inputRef={trap} />
        <div className="mt-4">
          <TurnstileBox id="review-turnstile" failed={failed} error={fieldError(props, 'turnstile')} />
        </div>
        <BookingActionBar>
          <TurnstileSubmit
            label={props.summary.type === 'returning' ? t('booking.review.submit_returning') : t('booking.review.submit_new')}
            token={token}
            onSubmit={send}
          />
        </BookingActionBar>
      </form>
    </div>
  );
}
