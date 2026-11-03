import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import axios from 'axios';
import {
  CalendarDaysIcon,
  CircleCheckIcon,
  CircleMinusIcon,
  CircleXIcon,
  ClipboardCopyIcon,
  ClockIcon,
  PhoneIcon,
  Share2Icon,
  UnlinkIcon,
} from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { Alert } from '@/components/common/Alert';
import { Button } from '@/components/common/Button';
import { DescriptionList } from '@/components/common/DescriptionList';
import { BookingShell } from '../../shells/BookingLayout';
import type { BookingPayload } from '@/lib/booking/types';

type Copy = Record<string, unknown>;

type Payload = {
  screen?: string;
  locale?: string;
  dir?: 'ltr' | 'rtl';
  copy?: Copy;
  nav?: Record<string, string>;
  props?: Record<string, unknown>;
  redirect?: string;
  external?: boolean;
};

type ScreenFlags = {
  tone?: string;
  showDetails?: boolean;
  keepLink?: boolean;
  cancelRequest?: boolean;
  cancelAppointment?: boolean;
  insideCutoff?: boolean;
  bookAgain?: boolean;
  addToCalendar?: boolean;
};

type Summary = {
  therapist?: string | null;
  date?: { day_with_year?: string } | null;
  timeLabel?: string | null;
  duration?: number;
  zone?: string | null;
  location?: { name?: string; address?: string } | null;
  directions?: string | null;
};

function text(copy: Copy | undefined, path: string, replace: Record<string, string> = {}): string {
  const value = path.split('.').reduce<unknown>((node, key) => {
    if (node && typeof node === 'object') {
      return (node as Record<string, unknown>)[key];
    }

    return undefined;
  }, copy);

  if (typeof value !== 'string') {
    return path;
  }

  return Object.entries(replace).reduce((line, [key, replacement]) => line.replaceAll(`:${key}`, replacement), value);
}

async function request(method: 'get' | 'post', url: string): Promise<Payload> {
  const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
  const response = await axios.request<Payload>({
    method,
    url,
    withCredentials: true,
    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
    validateStatus: (status) => status < 500,
  });

  return response.data ?? {};
}

export function BookingManage(): ReactNode {
  const { token = '', kind = '' } = useParams();
  const navigate = useNavigate();
  const [payload, setPayload] = useState<Payload | null>(null);
  const [pending, setPending] = useState(false);

  useEffect(() => {
    let cancelled = false;
    const path = kind ? `/booking/${token}/cancel/${kind}` : `/booking/${token}`;

    const load = async (): Promise<void> => {
      const data = await request('get', `${path}${window.location.search}`);

      if (cancelled) {
        return;
      }

      if (data.redirect) {
        navigate(data.redirect);
        return;
      }

      setPayload(data);
      document.documentElement.lang = data.locale ?? 'en';
      document.documentElement.dir = data.dir ?? 'ltr';
    };

    void load();

    return () => {
      cancelled = true;
    };
  }, [token, kind, navigate]);

  const cancel = async (event: FormEvent): Promise<void> => {
    event.preventDefault();
    setPending(true);
    const data = await request('post', `/booking/${token}/cancel/${kind}`);
    setPending(false);

    if (data.redirect) {
      navigate(data.redirect);
      return;
    }

    setPayload(data);
  };

  if (!payload?.screen) {
    return <p>{text(payload?.copy, 'please_wait')}</p>;
  }

  const copy = payload.copy;
  const props = payload.props ?? {};

  return (
    <BookingShell payload={payload as unknown as BookingPayload}>
      <div className="flex flex-col gap-3" data-booking-step>
        {payload.screen === 'manage-confirm' ? (
          <Confirm copy={copy} props={props} pending={pending} onCancel={cancel} />
        ) : payload.screen === 'manage-gone' || payload.screen === 'manage-limited' ? (
          <Status copy={copy} screen={payload.screen} />
        ) : (
          <Show copy={copy} props={props} />
        )}
      </div>
    </BookingShell>
  );
}

function Show({ copy, props }: { copy: Copy | undefined; props: Record<string, unknown> }): ReactNode {
  const view = (props.view ?? {}) as { state?: string; cutoffHours?: number };
  const screen = (props.screen ?? {}) as ScreenFlags;
  const state = view.state ?? '';
  const tone = screen.tone ?? 'off';
  const notice = typeof props.notice === 'string' ? props.notice : '';
  const calendar = (props.calendarUrls ?? null) as { google?: string } | null;

  return (
    <div className="flex w-full flex-col gap-3">
      <h1>{text(copy, 'manage.title')}</h1>
      <Notice notice={notice} copy={copy} />
      <div data-status={tone} data-state={state}>
        <Alert tone={tone === 'ok' ? 'success' : tone === 'no' ? 'danger' : tone === 'wait' ? 'warning' : 'neutral'}>
          <span className="flex items-center gap-2">
            <StatusIcon tone={tone} />
            <span className="flex flex-col gap-1">
              <strong>{text(copy, `manage.status_${state}`)}</strong>
              <span>{text(copy, `manage.lead_${state}`)}</span>
            </span>
          </span>
        </Alert>
      </div>
      {screen.showDetails ? <SummaryBlock copy={copy} summary={(props.summary ?? {}) as Summary} /> : null}
      {calendar?.google ? (
        <div className="flex flex-col gap-3" data-action="add-to-calendar">
          <Button variant="secondary" type="button" icon={<CalendarDaysIcon aria-hidden="true" />} onClick={() => window.open(calendar.google, '_blank', 'noopener,noreferrer')}>
            {text(copy, 'calendar.google')}
          </Button>
        </div>
      ) : null}
      <div className="flex flex-col gap-3">
        <PhoneButtons copy={copy} props={props} />
        {screen.keepLink && typeof props.manageUrl === 'string' ? <KeepLink copy={copy} url={props.manageUrl} /> : null}
        {screen.cancelRequest || screen.cancelAppointment || screen.insideCutoff ? (
          <div className="flex flex-col gap-3">
            {screen.cancelRequest ? <CancelLink token={String(props.token ?? '')} kind="request" label={text(copy, 'manage.cancel_request')} /> : null}
            {screen.cancelAppointment ? <CancelLink token={String(props.token ?? '')} kind="appointment" label={text(copy, 'manage.cancel_appointment')} /> : null}
            {screen.insideCutoff && !screen.cancelAppointment ? (
              <div data-action="inside-cutoff">
                <Alert tone="warning">{text(copy, 'manage.inside_cutoff', { hours: String(view.cutoffHours ?? '') })}</Alert>
              </div>
            ) : null}
          </div>
        ) : null}
        {screen.bookAgain && typeof props.bookUrl === 'string' ? (
          <a href={props.bookUrl} data-action="book-again">
            {text(copy, 'manage.book_again')}
          </a>
        ) : null}
      </div>
    </div>
  );
}

function Confirm({ copy, props, pending, onCancel }: { copy: Copy | undefined; props: Record<string, unknown>; pending: boolean; onCancel: (event: FormEvent) => Promise<void> }): ReactNode {
  const kind = String(props.kind ?? 'request');

  return (
    <div className="flex flex-col gap-3">
      <Link to={`/booking/${String(props.token ?? '')}`}>{text(copy, 'back')}</Link>
      <h1>{text(copy, `manage.confirm_title_${kind}`)}</h1>
      <p>{text(copy, `manage.confirm_lead_${kind}`)}</p>
      <SummaryBlock copy={copy} summary={(props.summary ?? {}) as Summary} />
      <form className="flex flex-col gap-3" onSubmit={(event) => void onCancel(event)}>
        <Button variant="danger" type="submit" busy={pending} busyLabel={text(copy, 'manage.confirm_yes')}>
          {text(copy, 'manage.confirm_yes')}
        </Button>
      </form>
      <Link to={`/booking/${String(props.token ?? '')}`}>{text(copy, 'manage.confirm_no')}</Link>
    </div>
  );
}

function Status({ copy, screen }: { copy: Copy | undefined; screen: string }): ReactNode {
  const limited = screen === 'manage-limited';

  return (
    <div className="flex w-full flex-col items-center gap-3">
      <span aria-hidden="true">{limited ? <ClockIcon /> : <UnlinkIcon />}</span>
      <h1>{limited ? text(copy, 'notice.rate_limited_slots_title') : text(copy, 'manage.gone_title')}</h1>
      <p>{limited ? text(copy, 'notice.rate_limited_slots_lead') : text(copy, 'manage.gone_lead')}</p>
    </div>
  );
}

function Notice({ notice, copy }: { notice: string; copy: Copy | undefined }): ReactNode {
  const key =
    notice === 'request'
      ? 'notice_request_cancelled'
      : notice === 'appointment'
        ? 'notice_appointment_cancelled'
        : notice === 'appointment_already'
          ? 'notice_appointment_already_cancelled'
          : notice === 'clinic_cancelled'
            ? 'notice_clinic_cancelled'
            : notice === 'not_allowed'
              ? 'notice_not_allowed'
              : '';

  if (key === '') {
    return null;
  }

  const warn = notice === 'clinic_cancelled' || notice === 'not_allowed';

  return <Alert tone={warn ? 'warning' : 'success'}>{text(copy, `manage.${key}`)}</Alert>;
}

function SummaryBlock({ copy, summary }: { copy: Copy | undefined; summary: Summary }): ReactNode {
  const items = [];

  if (summary.therapist) {
    items.push({ label: text(copy, 'review.with'), value: summary.therapist });
  }

  if (summary.date?.day_with_year || summary.timeLabel) {
    items.push({
      label: text(copy, 'review.when'),
      value: (
        <span className="flex flex-col gap-1">
          {summary.date?.day_with_year ? <span>{summary.date.day_with_year}</span> : null}
          {summary.timeLabel ? (
            <span>
              {summary.timeLabel}
              {summary.zone ? ` (${summary.zone})` : null}
            </span>
          ) : null}
        </span>
      ),
    });
  }

  if ((summary.duration ?? 0) > 0) {
    items.push({ label: text(copy, 'review.duration'), value: text(copy, 'minutes', { count: String(summary.duration) }) });
  }

  if (summary.location) {
    items.push({
      label: text(copy, 'review.where'),
      value: (
        <span className="flex flex-col gap-1">
          <span>{summary.location.name}</span>
          {summary.location.address ? <span>{summary.location.address}</span> : null}
          {summary.directions ? (
            <a href={summary.directions} rel="noopener noreferrer" target="_blank">
              {text(copy, 'get_directions')}
            </a>
          ) : null}
        </span>
      ),
    });
  }

  if (items.length === 0) {
    return null;
  }

  return <DescriptionList items={items} />;
}

function PhoneButtons({ copy, props }: { copy: Copy | undefined; props: Record<string, unknown> }): ReactNode {
  if (typeof props.callUrl !== 'string') {
    return null;
  }

  return (
    <div className="flex flex-col gap-3" data-clinic-buttons>
      <Button variant="secondary" type="button" icon={<PhoneIcon aria-hidden="true" />} onClick={() => { window.location.assign(props.callUrl as string); }} data-call-clinic>
        {text(copy, 'call_clinic')} {String(props.clinicPhone ?? '')}
      </Button>
      {typeof props.whatsAppUrl === 'string' ? (
        <Button variant="secondary" type="button" onClick={() => window.open(props.whatsAppUrl as string, '_blank', 'noopener,noreferrer')}>
          {text(copy, 'whatsapp_clinic')}
        </Button>
      ) : null}
    </div>
  );
}

function KeepLink({ copy, url }: { copy: Copy | undefined; url: string }): ReactNode {
  const [copied, setCopied] = useState(false);

  const copyLink = async (): Promise<void> => {
    await navigator.clipboard.writeText(url);
    setCopied(true);
  };

  const share = async (): Promise<void> => {
    if (navigator.share) {
      await navigator.share({ title: text(copy, 'manage.title'), url });
    }
  };

  return (
    <div className="flex flex-col gap-3" data-keep-link>
      <Button variant="secondary" type="button" icon={<ClipboardCopyIcon aria-hidden="true" />} onClick={() => void copyLink()}>
        {copied ? text(copy, 'done.copied') : text(copy, 'done.copy_link')}
      </Button>
      <Button variant="secondary" type="button" icon={<Share2Icon aria-hidden="true" />} onClick={() => void share()}>
        {text(copy, 'done.share')}
      </Button>
      <div className="w-full">
        <label className="sr-only" htmlFor="booking-link-field">
          {text(copy, 'done.link_field')}
        </label>
        <Input id="booking-link-field" type="text" readOnly value={url} autoComplete="off" spellCheck={false} />
        <p>{text(copy, 'done.copy_hint')}</p>
      </div>
    </div>
  );
}

function CancelLink({ token, kind, label }: { token: string; kind: string; label: string }): ReactNode {
  const navigate = useNavigate();

  return (
    <Button variant="danger" type="button" data-action={`cancel-${kind}`} onClick={() => navigate(`/booking/${token}/cancel/${kind}`)}>
      {label}
    </Button>
  );
}

function StatusIcon({ tone }: { tone: string }): ReactNode {
  if (tone === 'wait') return <ClockIcon aria-hidden="true" />;
  if (tone === 'ok') return <CircleCheckIcon aria-hidden="true" />;
  if (tone === 'no') return <CircleXIcon aria-hidden="true" />;
  return <CircleMinusIcon aria-hidden="true" />;
}
