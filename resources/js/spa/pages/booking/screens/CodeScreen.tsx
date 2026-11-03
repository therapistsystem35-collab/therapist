import { useEffect, useState, type ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { useT } from '@/lib/i18n/I18nProvider';
import { useBookingActions } from '@/lib/booking/BookingActions';
import { countdown } from '@/lib/booking/calendar';
import type { BookingPayload, BookingProps, Progress } from '@/lib/booking/types';
import { BookingProgress } from '../../../shells/booking/BookingHeading';
import { BookingActionBar } from '../../../shells/booking/BookingActionBar';
import { ClinicNumberLine, ErrorSummary, fieldError } from './parts';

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

/** The six digit code (booking/code.blade.php), only with booking.otp_enabled for new patients. */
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
    <div className="flex w-full flex-col gap-4" data-screen="code">
      <BookingProgress progress={props.progress} title={t('booking.code.title')} lead={t('booking.code.sent_generic')} />
      <ErrorSummary props={props} />
      <form
        className="flex flex-col gap-4"
        noValidate
        onSubmit={(event) => {
          event.preventDefault();
          void submit(`/book/${props.slug}/code`, { code });
        }}
      >
        <Field id="code" label={t('booking.code.label')} required error={error}>
          <Input
            name="code"
            type="text"
            inputMode="numeric"
            autoComplete="one-time-code"
            enterKeyHint="done"
            maxLength={6}
            dir="ltr"
            value={code}
            onChange={(event) => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))}
            required
          />
        </Field>
        <BookingActionBar>
          <Button type="submit" busy={pending} busyLabel={t('booking.please_wait')}>
            {t('booking.code.verify')}
          </Button>
        </BookingActionBar>
      </form>
      <div className="flex flex-col items-start gap-1">
        <Resend props={props} />
        <ClinicNumberLine props={props} lead={t('booking.code.not_received')} />
      </div>
    </div>
  );
}
