import { useEffect, useRef, useState, type MouseEvent, type ReactNode, type Ref } from 'react';
import { CircleAlertIcon, ClipboardCopyIcon, MessagesSquareIcon, PhoneIcon, RefreshCwIcon, Share2Icon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { spaConfig } from '@/lib/spaConfig';
import type { TurnstileLook } from '@/lib/auth/turnstileOptions';
import { isBookingUrl, useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingProps, Summary } from '@/lib/booking/types';
import { cn } from '@/lib/cn';
import {
  bookingAlertClass,
  bookingButtonClass,
  bookingCheckingLabelClass,
  bookingLinkFieldClass,
  bookingSpinnerClass,
  bookingSummaryRowClass,
  bookingSummaryTermClass,
  bookingSummaryValueClass,
  bookingTapLinkClass,
  bookingTurnstileClass,
} from '@/lib/booking/classes';
import { BookingLink } from '@/shells/BookingLayout';

/** onClick for a booking URL drawn as a button: shown in place, a modified click keeps the browser's own. */
export function useInPlace(): (href: string) => ((event: MouseEvent<HTMLAnchorElement>) => void) | undefined {
  const { go } = useBookingActions();

  return (href) =>
    isBookingUrl(href)
      ? (event) => {
          if (!(event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0)) {
            event.preventDefault();
            go(href);
          }
        }
      : undefined;
}

/** The error of one field, right under it; the field points here with aria-describedby="{name}-error" (partials/field-error). */
export function BookingFieldError({ name, error }: { name: string; error: string | null | undefined }): ReactNode {
  if (!error) {
    return null;
  }

  return (
    <p className="mt-2 mb-0 flex items-start gap-1.5 text-sm font-semibold text-tl-danger" id={`${name}-error`} data-field-error>
      <CircleAlertIcon className="mt-0.5 size-4 flex-none" aria-hidden="true" />
      <span>{error}</span>
    </p>
  );
}

/** The clinic phone as a Call and a WhatsApp button (partials/phone-button). `quiet`: both outlined. */
export function PhoneButtons({
  props,
  quiet = false,
  contact,
  labels,
}: {
  props: BookingProps;
  quiet?: boolean;
  /** Another number than the page's own clinic phone (one location of several). */
  contact?: { phone: string; call: string | null; whatsApp: string | null };
  /** Other button words than "Call the clinic" and "WhatsApp the clinic". */
  labels?: { call: string; whatsApp: string };
}): ReactNode {
  const { t } = useT();
  const call = contact ? contact.call : (props.clinicLinks?.call ?? null);
  const whatsApp = contact ? contact.whatsApp : (props.clinicLinks?.whatsApp ?? null);
  const phone = contact ? contact.phone : props.clinicPhone;

  if (call === null) {
    return null;
  }

  return (
    <div className={quiet ? 'flex flex-col gap-3 sm:flex-row [&>a]:sm:flex-1' : 'flex flex-col gap-3 sm:flex-row sm:justify-center'} data-clinic-buttons>
      <a className={bookingButtonClass(quiet ? 'secondary' : 'primary', 'w-full sm:w-auto')} href={call} data-call-clinic>
        <PhoneIcon className="size-5 flex-none" aria-hidden="true" />
        <span className="flex flex-wrap items-center justify-center gap-x-1.5">
          <span>{labels?.call ?? t('booking.call_clinic')}</span>
          <span className="whitespace-nowrap tabular-nums [overflow-wrap:normal]" dir="ltr" data-clinic-number>
            {phone}
          </span>
        </span>
      </a>
      {whatsApp !== null ? (
        <a className={bookingButtonClass('secondary', 'w-full sm:w-auto')} href={whatsApp} target="_blank" rel="noopener noreferrer">
          <MessagesSquareIcon className="size-5 flex-none" aria-hidden="true" />
          <span>{labels?.whatsApp ?? t('booking.whatsapp_clinic')}</span>
        </a>
      ) : null}
    </div>
  );
}

/** The clinic number as a call link, after a line of text (details, code). */
export function ClinicNumberLine({ props, lead, className }: { props: BookingProps; lead: string; className?: string }): ReactNode {
  const call = props.clinicLinks?.call ?? null;
  if (!props.clinicPhone || call === null) {
    return null;
  }

  return (
    <p className={className}>
      {lead}{' '}
      <a className={cn(bookingTapLinkClass, 'font-semibold whitespace-nowrap [overflow-wrap:normal]')} href={call} dir="ltr">
        {props.clinicPhone}
      </a>
    </p>
  );
}

const FIELD_KEYS = ['full_name', 'phone', 'booking_code', 'code', 'consent'];

/** The errors of the last failed step that the screen does not show under a field (`inline`), each a link to its field when it is on the page (partials/errors). */
export function ErrorSummary({ props, inline = [] }: { props: BookingProps; inline?: readonly string[] }): ReactNode {
  const errors = Object.entries(props.errors ?? {}).filter(([key]) => !inline.includes(key));
  const focus = (key: string) => (event: MouseEvent<HTMLAnchorElement>) => {
    const field = document.querySelector<HTMLElement>(`[id="${key}-local"]`) ?? document.getElementById(key);
    if (field && !(field instanceof HTMLInputElement && field.type === 'hidden')) {
      event.preventDefault();
      field.focus();
    }
  };

  return (
    <>
      {errors.length > 0 ? (
        <div className={bookingAlertClass('error')} role="alert" data-errors data-error-summary>
          <ul>
            {errors.flatMap(([key, messages]) =>
              messages.map((message) => (
                <li key={`${key}-${message}`}>
                  {FIELD_KEYS.includes(key) ? (
                    <a className={cn(bookingTapLinkClass, 'font-semibold text-tl-text hover:text-tl-text')} href={`#${key}`} onClick={focus(key)} data-errors-link={key}>
                      {message}
                    </a>
                  ) : (
                    message
                  )}
                </li>
              )),
            )}
          </ul>
        </div>
      ) : null}
      {props.bookingNotice ? (
        <div className={bookingAlertClass('warn')} role="status" data-booking-notice>
          {props.bookingNotice}
        </div>
      ) : null}
    </>
  );
}

/** The booking forms' bot check: invisible unless Cloudflare needs a click, compact under 360px (partials/turnstile). */
export function bookingTurnstileLook(): TurnstileLook {
  return { appearance: 'interaction-only', size: typeof window !== 'undefined' && window.innerWidth < 360 ? 'compact' : undefined };
}

/** Whether this page runs the Cloudflare bot check (the server says so in the host config). */
export function turnstileOn(): boolean {
  const config = spaConfig();

  return config.turnstileEnabled !== false && (config.turnstileSiteKey ?? '') !== '';
}

/** The hidden field no person fills; a bot that fills every input gives itself away (partials/turnstile). */
export function BotTrap({ inputRef }: { inputRef: Ref<HTMLInputElement> }): ReactNode {
  return (
    <div className="sr-only" aria-hidden="true">
      <input ref={inputRef} type="text" name="website" defaultValue="" tabIndex={-1} autoComplete="off" />
    </div>
  );
}

/** The bot check of a form (partials/turnstile): the widget, the server's error, and a real failure. */
export function TurnstileBox({ id, failed, error }: { id: string; failed: boolean; error: string | null }): ReactNode {
  const { t } = useT();

  if (!turnstileOn()) {
    return null;
  }

  return (
    <div className={bookingTurnstileClass} data-turnstile-box>
      <div id={id} />
      <BookingFieldError name="turnstile" error={error} />
      {failed ? (
        <div className={bookingAlertClass('error', 'mt-2 mb-0')} role="alert" data-turnstile-failed>
          <p className="m-0 flex items-start gap-1.5 font-semibold">
            <CircleAlertIcon className="mt-0.5 size-5 flex-none text-tl-danger" aria-hidden="true" />
            <span>{t('turnstile.failed')}</span>
          </p>
          <button type="button" className={bookingButtonClass('secondary', 'mt-3 w-full sm:w-auto')} onClick={() => window.location.reload()}>
            <RefreshCwIcon className="size-5 flex-none" aria-hidden="true" />
            <span>{t('turnstile.try_again')}</span>
          </button>
        </div>
      ) : null}
    </div>
  );
}

/**
 * While a held press waits for the token ("Checking…"): full opacity and the progress cursor over the disabled face.
 * The data-turnstile-state selector keeps the old rule's condition.
 */
const checkingClass = 'data-[turnstile-state=checking]:opacity-100 data-[turnstile-state=checking]:cursor-progress';

/**
 * The submit of a form with the bot check (partials/turnstile-submit). It shows its own label from the start.
 * A press before the token is there is held: only then it reads "Checking…" and the form is sent once the token comes.
 */
export function TurnstileSubmit({ label, token, onSubmit }: { label: string; token: string; onSubmit: () => void }): ReactNode {
  const { t } = useT();
  const { pending } = useBookingActions();
  const [held, setHeld] = useState(false);
  const checking = held && turnstileOn() && token === '';
  const submit = useRef(onSubmit);
  submit.current = onSubmit;

  const release = useRef(() => {
    setHeld(false);
    submit.current();
  });

  useEffect(() => {
    if (held && token !== '') {
      release.current();
    }
  }, [held, token]);

  return (
    <button
      type="button"
      className={bookingButtonClass('primary', checkingClass)}
      aria-busy={pending ? 'true' : undefined}
      aria-disabled={checking ? 'true' : undefined}
      onClick={() => {
        if (turnstileOn() && token === '') {
          setHeld(true);
        } else {
          onSubmit();
        }
      }}
      data-turnstile-submit
      data-turnstile-state={checking ? 'checking' : 'ready'}
    >
      {checking ? (
        <span className={bookingCheckingLabelClass} data-label-checking>
          <span className={bookingSpinnerClass} aria-hidden="true" />
          {t('turnstile.checking')}
        </span>
      ) : (
        <span data-label-ready>{label}</span>
      )}
    </button>
  );
}

/** The first error of one field. */
export function fieldError(props: BookingProps, key: string): string | null {
  return props.errors?.[key]?.[0] ?? null;
}

/** The booking summary of review, done and manage (partials/summary). */
export function SummaryList({
  summary,
  changeLinks = {},
  showType = true,
}: {
  summary: Summary;
  changeLinks?: Partial<Record<'when' | 'where' | 'patient', string | null>>;
  showType?: boolean;
}): ReactNode {
  const { t } = useT();
  const change = (key: 'when' | 'where' | 'patient', item: string) =>
    changeLinks[key] ? (
      <BookingLink
        href={changeLinks[key] as string}
        label={t('booking.review.change_label', { item })}
        className={cn(bookingTapLinkClass, '-my-2.5 shrink-0 font-semibold')}
        data-change={key}
      >
        {t('booking.review.change')}
      </BookingLink>
    ) : null;
  const time = summary.timeLabel ?? summary.time;
  const hasWhen = Boolean(summary.date || summary.time);
  const hasWhere = Boolean(summary.location);
  const row = (label: string, value: ReactNode, key: string) => (
    <div key={key} className={bookingSummaryRowClass}>
      <dt className={bookingSummaryTermClass}>{label}</dt>
      <dd className={bookingSummaryValueClass}>{value}</dd>
    </div>
  );
  const actionRow = (label: string, value: ReactNode, action: ReactNode, key: string) =>
    row(
      label,
      <span className="flex items-baseline justify-between gap-3">
        <span>{value}</span>
        {action}
      </span>,
      key,
    );
  const rows: ReactNode[] = [];

  if (summary.therapist) {
    rows.push(row(t('booking.review.with'), summary.therapist, 'with'));
  }
  if (hasWhen) {
    rows.push(
      <div key="when" className={bookingSummaryRowClass}>
        <dt className={bookingSummaryTermClass}>{t('booking.review.when')}</dt>
        <dd className={cn(bookingSummaryValueClass, 'flex items-baseline justify-between gap-3')}>
          <span>
            {summary.date ? <span className="block">{summary.date.day_with_year}</span> : null}
            {time ? (
              <span className="block">
                {time}
                {summary.zone ? <> <span className="font-normal text-tl-muted">({summary.zone})</span></> : null}
              </span>
            ) : null}
          </span>
          {change('when', t('booking.review.when'))}
        </dd>
      </div>,
    );
  }
  if ((summary.duration ?? 0) > 0) {
    rows.push(row(t('booking.review.duration'), t('booking.minutes', { count: summary.duration ?? 0 }), 'duration'));
  }
  if (hasWhere && summary.location) {
    rows.push(
      <div key="where" className={bookingSummaryRowClass}>
        <dt className={bookingSummaryTermClass}>{t('booking.review.where')}</dt>
        <dd className={cn(bookingSummaryValueClass, 'flex items-baseline justify-between gap-3')}>
          <span>
            {summary.location.name}
            {summary.location.address.trim() !== '' ? (
              <>
                <br />
                <span className="font-normal text-tl-muted">{summary.location.address}</span>
              </>
            ) : null}
            {summary.directions ? (
              <>
                <br />
                <a className={cn(bookingTapLinkClass, 'font-semibold')} href={summary.directions} rel="noopener noreferrer" target="_blank">
                  {t('booking.get_directions')}
                </a>
              </>
            ) : null}
          </span>
          {change('where', t('booking.review.where'))}
        </dd>
      </div>,
    );
  }
  if (summary.patient) {
    rows.push(actionRow(t('booking.review.who'), summary.patient, change('patient', t('booking.review.who')), 'who'));
  }
  if (summary.bookingFor) {
    rows.push(row(t('booking.review.for'), summary.bookingFor, 'for'));
    if (summary.bookerName) {
      rows.push(row(t('booking.review.booked_by'), summary.bookerName, 'booked-by'));
    }
  }
  if (summary.type && showType) {
    rows.push(row(t('booking.review.type'), t(summary.type === 'returning' ? 'booking.review.type_returning' : 'booking.review.type_new'), 'type'));
  }

  return rows.length > 0 ? (
    <dl className="w-full m-0" data-booking-summary>
      {rows}
    </dl>
  ) : null;
}

/**
 * Copy and share the private manage link (partials/link-tools). The field is always there to select;
 * Copy link needs the Clipboard API, Share a touch device with a share sheet.
 */
export function LinkTools({ url }: { url: string }): ReactNode {
  const { t } = useT();
  const [copied, setCopied] = useState(false);
  const [showField, setShowField] = useState(false);
  const canCopy = typeof navigator !== 'undefined' && typeof navigator.clipboard?.writeText === 'function';
  const canShare =
    typeof navigator !== 'undefined' && typeof navigator.share === 'function' && typeof window !== 'undefined' && window.matchMedia?.('(pointer: coarse)').matches === true;
  const select = () => {
    const field = document.getElementById('booking-link-field');
    if (field instanceof HTMLInputElement) {
      field.focus();
      field.select();
    }
  };
  // Clipboard or share refused: show the field (hidden until now), then select it for a long press.
  const reveal = () => {
    setShowField(true);
    window.setTimeout(select, 0);
  };

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(url);
      setCopied(true);
      window.setTimeout(() => setCopied(false), 2000);
    } catch {
      reveal();
    }
  };

  const share = async () => {
    try {
      await navigator.share({ title: t('booking.manage.title'), url });
    } catch (error) {
      if ((error as { name?: string } | null)?.name !== 'AbortError') {
        reveal();
      }
    }
  };

  return (
    <>
      {canCopy ? (
        <button type="button" className={bookingButtonClass('secondary', 'w-full sm:w-auto')} onClick={() => void copy()} data-copy>
          <ClipboardCopyIcon className="size-5" aria-hidden="true" />
          <span>{copied ? t('booking.done.copied') : t('booking.done.copy_link')}</span>
        </button>
      ) : null}
      {canShare ? (
        <button type="button" className={bookingButtonClass('secondary', 'w-full sm:w-auto')} onClick={() => void share()} data-share>
          <Share2Icon className="size-5" aria-hidden="true" />
          <span>{t('booking.done.share')}</span>
        </button>
      ) : null}
      <div className="w-full" data-copy-fallback hidden={canCopy && !showField}>
        <label className="sr-only" htmlFor="booking-link-field">
          {t('booking.done.link_field')}
        </label>
        <input className={bookingLinkFieldClass} id="booking-link-field" type="text" readOnly value={url} autoComplete="off" spellCheck={false} onFocus={select} onClick={select} data-copy-field />
        <p className="mt-2 mb-0 text-[0.8125rem] text-tl-muted">{t('booking.done.copy_hint')}</p>
      </div>
    </>
  );
}
