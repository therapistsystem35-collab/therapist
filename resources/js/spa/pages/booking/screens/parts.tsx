import { useEffect, useRef, useState, type MouseEvent, type ReactNode } from 'react';
import { Alert } from '@/components/common/Alert';
import { Button, ButtonLink } from '@/components/common/Button';
import { DescriptionList, type DescriptionItem } from '@/components/common/DescriptionList';
import { FormFieldError } from '@/components/common/FormFieldError';
import { Input } from '@/components/common/Input';
import { Text } from '@/components/common/Text';
import { ClipboardCopyIcon, MessagesSquareIcon, PhoneIcon, RefreshCwIcon, Share2Icon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { spaConfig } from '@/lib/spaConfig';
import type { TurnstileLook } from '@/lib/auth/turnstileOptions';
import { isBookingUrl, useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingProps, Summary } from '@/lib/booking/types';
import { BookingLink } from '../../../shells/BookingLayout';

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

/** The clinic phone as a Call and a WhatsApp button (partials/phone-button). `quiet`: both outlined. */
export function PhoneButtons({ props, quiet = false }: { props: BookingProps; quiet?: boolean }): ReactNode {
  const { t } = useT();
  const call = props.clinicLinks?.call ?? null;
  const whatsApp = props.clinicLinks?.whatsApp ?? null;

  if (call === null) {
    return null;
  }

  return (
    <div className={quiet ? 'grid gap-3 md:grid-cols-2' : 'grid justify-center gap-3'} data-clinic-buttons>
      <ButtonLink to={call} variant={quiet ? 'secondary' : 'primary'} icon={<PhoneIcon aria-hidden="true" />} data-call-clinic>
        <span>{t('booking.call_clinic')}</span>
        <span dir="ltr" data-clinic-number>
          {props.clinicPhone}
        </span>
      </ButtonLink>
      {whatsApp !== null ? (
        <ButtonLink to={whatsApp} variant="secondary" target="_blank" rel="noopener noreferrer" icon={<MessagesSquareIcon aria-hidden="true" />}>
          {t('booking.whatsapp_clinic')}
        </ButtonLink>
      ) : null}
    </div>
  );
}

/** The clinic number as a call link, after a line of text (details, code). */
export function ClinicNumberLine({ props, lead }: { props: BookingProps; lead: string }): ReactNode {
  const call = props.clinicLinks?.call ?? null;
  if (!props.clinicPhone || call === null) {
    return null;
  }

  return (
    <Text size="sm" tone="muted">
      {lead}{' '}
      <a href={call} dir="ltr">
        {props.clinicPhone}
      </a>
    </Text>
  );
}

const FIELD_KEYS = ['full_name', 'phone', 'file_number', 'code', 'consent'];

/** Every error of the last failed step, each a link to its field when the field is on the page (partials/errors). */
export function ErrorSummary({ props }: { props: BookingProps }): ReactNode {
  const errors = Object.entries(props.errors ?? {});
  const focus = (key: string) => (event: MouseEvent<HTMLAnchorElement>) => {
    const field = document.getElementById(key) ?? document.getElementById(`${key}-local`);
    if (field) {
      event.preventDefault();
      field.focus();
    }
  };

  return (
    <>
      {errors.length > 0 ? (
        <div role="alert" data-errors>
          <Alert tone="danger">
            <ul>
              {errors.flatMap(([key, messages]) =>
                messages.map((message) => (
                  <li key={`${key}-${message}`}>
                    {FIELD_KEYS.includes(key) ? (
                      <a href={`#${key}`} onClick={focus(key)} data-errors-link={key}>
                        {message}
                      </a>
                    ) : (
                      message
                    )}
                  </li>
                )),
              )}
            </ul>
          </Alert>
        </div>
      ) : null}
      {props.bookingNotice ? (
        <div role="status" data-booking-notice>
          <Alert tone="warning">{props.bookingNotice}</Alert>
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

/** The bot check of a form (partials/turnstile): the widget, the server's error, and a real failure. */
export function TurnstileBox({ id, failed, error }: { id: string; failed: boolean; error: string | null }): ReactNode {
  const { t } = useT();

  if (!turnstileOn()) {
    return null;
  }

  return (
    <div className="flex flex-col gap-2" data-turnstile-box>
      <div id={id} />
      {error ? <FormFieldError field="turnstile" error={error} /> : null}
      {failed ? (
        <div role="alert" data-turnstile-failed>
          <Alert tone="danger" title={t('turnstile.failed')}>
            <Button variant="secondary" icon={<RefreshCwIcon aria-hidden="true" />} onClick={() => window.location.reload()}>
              {t('turnstile.try_again')}
            </Button>
          </Alert>
        </div>
      ) : null}
    </div>
  );
}

/**
 * The submit of a form with the bot check (partials/turnstile-submit): "Checking…" until the token comes.
 * It stays pressable: a press before the token is held and sent once the token arrives.
 */
export function TurnstileSubmit({ label, token, onSubmit }: { label: string; token: string; onSubmit: () => void }): ReactNode {
  const { t } = useT();
  const { pending } = useBookingActions();
  const checking = turnstileOn() && token === '';
  const held = useRef(false);
  const submit = useRef(onSubmit);
  submit.current = onSubmit;

  useEffect(() => {
    if (held.current && !checking) {
      held.current = false;
      submit.current();
    }
  }, [checking]);

  return (
    <Button
      type="button"
      busy={pending}
      busyLabel={t('booking.please_wait')}
      aria-disabled={checking ? 'true' : undefined}
      onClick={() => {
        if (checking) {
          held.current = true;
        } else {
          onSubmit();
        }
      }}
      data-turnstile-submit
      data-turnstile-state={checking ? 'checking' : 'ready'}
    >
      {checking ? t('turnstile.checking') : label}
    </Button>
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
  const items: DescriptionItem[] = [];
  const change = (key: 'when' | 'where' | 'patient', item: string) =>
    changeLinks[key] ? (
      <BookingLink href={changeLinks[key] as string} label={t('booking.review.change_label', { item })}>
        {t('booking.review.change')}
      </BookingLink>
    ) : null;
  const row = (value: ReactNode, action: ReactNode) => (
    <span className="flex items-start justify-between gap-3">
      <span className="flex min-w-0 flex-col">{value}</span>
      {action}
    </span>
  );

  if (summary.therapist) {
    items.push({ label: t('booking.review.with'), value: summary.therapist });
  }
  if (summary.date || summary.time) {
    const time = summary.timeLabel ?? summary.time;
    items.push({
      label: t('booking.review.when'),
      value: row(
        <>
          {summary.date ? <span>{summary.date.day_with_year}</span> : null}
          {time ? <span>{summary.zone ? `${time} (${summary.zone})` : time}</span> : null}
        </>,
        change('when', t('booking.review.when')),
      ),
    });
  }
  if ((summary.duration ?? 0) > 0) {
    items.push({ label: t('booking.review.duration'), value: t('booking.minutes', { count: summary.duration ?? 0 }) });
  }
  if (summary.location) {
    items.push({
      label: t('booking.review.where'),
      value: row(
        <>
          <span>{summary.location.name}</span>
          {summary.location.address.trim() !== '' ? <Text as="span" tone="muted">{summary.location.address}</Text> : null}
          {summary.directions ? (
            <a href={summary.directions} rel="noopener noreferrer" target="_blank">
              {t('booking.get_directions')}
            </a>
          ) : null}
        </>,
        change('where', t('booking.review.where')),
      ),
    });
  }
  if (summary.patient) {
    items.push({ label: t('booking.review.who'), value: row(<span>{summary.patient}</span>, change('patient', t('booking.review.who'))) });
  }
  if (summary.type && showType) {
    items.push({ label: t('booking.review.type'), value: t(summary.type === 'returning' ? 'booking.review.type_returning' : 'booking.review.type_new') });
  }

  return items.length > 0 ? (
    <div data-booking-summary>
      <DescriptionList items={items} />
    </div>
  ) : null;
}

/**
 * Copy and share the private manage link (partials/link-tools). The field is always there to select;
 * Copy link needs the Clipboard API, Share a touch device with a share sheet.
 */
export function LinkTools({ url }: { url: string }): ReactNode {
  const { t } = useT();
  const [copied, setCopied] = useState(false);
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

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(url);
      setCopied(true);
      window.setTimeout(() => setCopied(false), 2000);
    } catch {
      select();
    }
  };

  const share = async () => {
    try {
      await navigator.share({ title: t('booking.manage.title'), url });
    } catch (error) {
      if ((error as { name?: string } | null)?.name !== 'AbortError') {
        select();
      }
    }
  };

  return (
    <div className="flex w-full flex-col gap-3" data-link-tools>
      <div className="grid gap-3 md:grid-cols-2">
        {canCopy ? (
          <Button variant="secondary" icon={<ClipboardCopyIcon aria-hidden="true" />} onClick={() => void copy()} data-copy>
            {copied ? t('booking.done.copied') : t('booking.done.copy_link')}
          </Button>
        ) : null}
        {canShare ? (
          <Button variant="secondary" icon={<Share2Icon aria-hidden="true" />} onClick={() => void share()} data-share>
            {t('booking.done.share')}
          </Button>
        ) : null}
      </div>
      <div className="flex w-full flex-col gap-1" data-copy-fallback>
        <label className="sr-only" htmlFor="booking-link-field">
          {t('booking.done.link_field')}
        </label>
        <Input id="booking-link-field" type="text" readOnly value={url} autoComplete="off" spellCheck={false} onFocus={select} onClick={select} data-copy-field />
        <Text size="sm" tone="muted">
          {t('booking.done.copy_hint')}
        </Text>
      </div>
    </div>
  );
}
