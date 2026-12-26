import { toAsciiDigits } from '@/lib/booking/digits';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { useBookingActions } from '@/lib/booking/BookingActions';
import { countdown } from '@/lib/booking/calendar';
import { cn } from '@/lib/cn';
import { bookingButtonClass, bookingFormClass, bookingInputClass, bookingLabelClass, bookingTapLinkClass } from '@/lib/booking/classes';
import type { BookingPayload, BookingProps, ChosenSlot, Progress } from '@/lib/booking/types';
import { BookingProgress } from '@/shells/booking/BookingHeading';
import { BookingActionBar } from '../../../shells/booking/BookingActionBar';
import { BookingSummaryBar } from '../../../shells/booking/BookingSummaryBar';
import { BookingLink } from '../../../shells/BookingLayout';
import { BookingFieldError, ClinicNumberLine, ErrorSummary, fieldError } from './parts';

export interface CodeProps extends BookingProps {
  slug: string;
  progress: Progress;
  /** The day and time picked on the time step, for the summary bar. */
  slot?: ChosenSlot | null;
  /** The number the code went to, middle hidden: "+961 71 ••• 456". */
  maskedPhone?: string | null;
  /** Seconds until a new code may be asked for. */
  cooldown: number;
}

/** "Send a new code": held for the cooldown, then back through the details step (a new code needs the bot check again). */
function Resend({ props }: { props: CodeProps }): ReactNode {
  const { t } = useT();
  const { go } = useBookingActions();
  const [left, setLeft] = useState(Math.max(0, props.cooldown ?? 0));
  const href = `/book/${props.slug}/details`;

  useEffect(() => {
    if (left <= 0) {
      return;
    }
    const timer = window.setTimeout(() => setLeft((seconds) => seconds - 1), 1000);

    return () => window.clearTimeout(timer);
  }, [left]);

  return (
    <a
      href={href}
      className={cn(bookingTapLinkClass, 'font-semibold')}
      aria-disabled={left > 0 ? 'true' : undefined}
      onClick={(event) => {
        event.preventDefault();
        if (left <= 0) {
          go(href);
        }
      }}
      data-resend
    >
      {left > 0 ? t('booking.code.resend_in', { time: countdown(left) }) : t('booking.code.resend')}
    </a>
  );
}

/** The six digit code, only with booking.otp_enabled for new patients. */
export function CodeScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const { submit, pending } = useBookingActions();
  const props = payload.props as CodeProps;
  const [code, setCode] = useState('');
  // The code last sent, by itself or by the button, so the sixth digit submits once, a re-render never
  // does, and tapping Verify on a code already answered waits for an edit.
  const autoSent = useRef<string | null>(null);
  const error = fieldError(props, 'code');

  useEffect(() => {
    if (error) {
      document.getElementById('code')?.focus();
    }
  }, [error]);

  return (
    <div className="w-full" data-screen="code">
      <BookingProgress progress={props.progress} above={<BookingSummaryBar slot={props.slot} />} title={t('booking.code.title')} lead={t('booking.code.sent_generic')} />
      {props.maskedPhone ? (
        <p className="mt-0 mb-4 flex flex-wrap items-center gap-x-3 text-base font-semibold" data-code-sent-to>
          <span>{t('booking.code.sent_to', { phone: `\u2066${props.maskedPhone}\u2069` })}</span>
          <BookingLink href={`/book/${props.slug}/details`} data-change-number>
            {t('booking.code.change_number')}
          </BookingLink>
        </p>
      ) : null}
      <ErrorSummary props={props} inline={['code']} />
      <form
        className={bookingFormClass}
        noValidate
        onSubmit={(event) => {
          event.preventDefault();
          if (autoSent.current === code) {
            return;
          }
          autoSent.current = code;
          void submit(`/book/${props.slug}/code`, { code });
        }}
      >
        <label className={cn(bookingLabelClass, 'mt-0')} htmlFor="code">
          {t('booking.code.label')}
        </label>
        <input
          className={cn(bookingInputClass, 'text-center text-[1.75rem] tracking-[0.4em]')}
          id="code"
          name="code"
          type="text"
          inputMode="numeric"
          autoComplete="one-time-code"
          enterKeyHint="done"
          maxLength={6}
          dir="ltr"
          value={code}
          onChange={(event) => {
            const digits = toAsciiDigits(event.target.value).replace(/\D/g, '').slice(0, 6);
            setCode(digits);
            if (digits.length < 6) {
              autoSent.current = null;
            } else if (autoSent.current !== digits) {
              autoSent.current = digits;
              void submit(`/book/${props.slug}/code`, { code: digits });
            }
          }}
          aria-invalid={error ? 'true' : undefined}
          aria-describedby={error ? 'code-error' : undefined}
          required
        />
        <BookingFieldError name="code" error={error} />
        <BookingActionBar>
          <button type="submit" className={bookingButtonClass('primary')} aria-busy={pending ? 'true' : undefined}>
            {t('booking.code.verify')}
          </button>
        </BookingActionBar>
      </form>
      <div className="mt-6 flex flex-col items-start gap-1">
        <Resend props={props} />
        <ClinicNumberLine props={props} lead={t('booking.code.not_received')} className="m-0 text-sm text-tl-muted" />
      </div>
    </div>
  );
}
