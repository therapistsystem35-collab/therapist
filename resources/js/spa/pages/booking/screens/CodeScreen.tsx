import { useEffect, useState, type ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { useBookingActions } from '@/lib/booking/BookingActions';
import { countdown } from '@/lib/booking/calendar';
import type { BookingPayload, BookingProps, Progress } from '@/lib/booking/types';
import { BookingProgress } from '../../../shells/booking/BookingHeading';
import { BookingActionBar } from '../../../shells/booking/BookingActionBar';
import { BookingFieldError, ClinicNumberLine, ErrorSummary, fieldError } from './parts';

export interface CodeProps extends BookingProps {
  slug: string;
  progress: Progress;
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
      className="tlb-link tlb-tap font-semibold"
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
  const error = fieldError(props, 'code');

  useEffect(() => {
    if (error) {
      document.getElementById('code')?.focus();
    }
  }, [error]);

  return (
    <div className="w-full" data-screen="code">
      <BookingProgress progress={props.progress} title={t('booking.code.title')} lead={t('booking.code.sent_generic')} />
      <ErrorSummary props={props} inline={['code']} />
      <form
        className="tlb-form"
        noValidate
        onSubmit={(event) => {
          event.preventDefault();
          void submit(`/book/${props.slug}/code`, { code });
        }}
      >
        <label className="tlb-label mt-0" htmlFor="code">
          {t('booking.code.label')}
        </label>
        <input
          className="tlb-input text-center text-[1.4rem] tracking-[0.4em]"
          id="code"
          name="code"
          type="text"
          inputMode="numeric"
          autoComplete="one-time-code"
          enterKeyHint="done"
          maxLength={6}
          dir="ltr"
          value={code}
          onChange={(event) => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))}
          aria-invalid={error ? 'true' : undefined}
          aria-describedby={error ? 'code-error' : undefined}
          required
        />
        <BookingFieldError name="code" error={error} />
        <BookingActionBar>
          <button type="submit" className="tlb-btn tlb-btn--primary" aria-busy={pending ? 'true' : undefined}>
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
