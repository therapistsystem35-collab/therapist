import { useEffect, useState, type ReactNode } from 'react';
import { Checkbox } from '@/components/common/Checkbox';
import { FormFieldError } from '@/components/common/FormFieldError';
import { Text } from '@/components/common/Text';
import { InfoIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { useTurnstile } from '@/lib/auth/useTurnstile';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps, Progress, Summary } from '@/lib/booking/types';
import { BookingProgress } from '../../../shells/booking/BookingHeading';
import { BookingActionBar } from '../../../shells/booking/BookingActionBar';
import { bookingTurnstileLook, ErrorSummary, fieldError, SummaryList, TurnstileBox, TurnstileSubmit } from './parts';

export interface ReviewProps extends BookingProps {
  slug: string;
  progress: Progress;
  summary: Summary;
  changeLinks: { when: string | null; where: string | null; patient: string | null };
  cutoffHours: number;
  idempotencyKey: string;
}

/** Check your booking, agree, send (booking/review.blade.php). */
export function ReviewScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const { submit } = useBookingActions();
  const props = payload.props as ReviewProps;
  const [consent, setConsent] = useState(false);
  const [unticked, setUnticked] = useState(false);
  const { token, failed } = useTurnstile('review-turnstile', bookingTurnstileLook());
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
      website: '',
    });
  };

  return (
    <div className="flex w-full flex-col gap-4" data-screen="review">
      <BookingProgress progress={props.progress} title={t('booking.review.title')} />
      <ErrorSummary props={props} />
      <SummaryList summary={props.summary} changeLinks={props.changeLinks} showType={false} />
      <Text size="sm" tone="muted">
        <span className="flex items-start gap-2">
          <InfoIcon aria-hidden="true" />
          <span>{props.cutoffHours > 0 ? t('booking.review.policy', { hours: props.cutoffHours }) : t('booking.review.policy_zero')}</span>
        </span>
      </Text>
      <form
        className="flex flex-col gap-4"
        noValidate
        onSubmit={(event) => {
          event.preventDefault();
          send();
        }}
      >
        <div className="flex flex-col gap-1" data-consent-row>
          <Checkbox
            id="consent"
            name="consent"
            value="1"
            checked={consent}
            invalid={consentError !== null}
            aria-describedby={consentError !== null ? 'consent-error' : undefined}
            onCheckedChange={(checked) => {
              setConsent(checked);
              if (checked) {
                setUnticked(false);
              }
            }}
            label={t('booking.review.consent')}
          />
          <FormFieldError field="consent" error={consentError} />
        </div>
        <TurnstileBox id="review-turnstile" failed={failed} error={fieldError(props, 'turnstile')} />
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
