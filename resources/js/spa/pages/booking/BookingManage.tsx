import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import axios from 'axios';
import {
  CalendarDaysIcon,
  CheckCircleIcon,
  ChevronLeftIcon,
  ClipboardDocumentIcon,
  ClockIcon,
  LinkSlashIcon,
  MinusCircleIcon,
  PhoneIcon,
  ShareIcon,
  XCircleIcon,
  XMarkIcon,
} from '@heroicons/react/24/outline';
import { Input } from '../../components/form/Input';
import { Button } from '../../components/ui/Button';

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
    return <p className="tlb-gutter mx-auto max-w-[640px] py-8">{text(payload?.copy, 'please_wait')}</p>;
  }

  const copy = payload.copy;
  const props = payload.props ?? {};
  const locale = payload.locale ?? 'en';

  return (
    <div className="flex min-h-screen flex-col font-sans text-base leading-relaxed text-tl-text antialiased">
      <header className="bg-white" data-booking-header>
        <div className="tlb-gutter mx-auto flex min-h-14 max-w-[640px] items-center justify-between gap-3 py-1.5">
          <a className="tl-nav__logo" href={`/${locale}`}>
            <span className="tl-nav__logo-crop">
              <img className="tl-nav__logo-img" src="/Images/Logo-dashboards.webp" alt={payload.nav?.logo_alt ?? 'TheraLink'} />
            </span>
          </a>
          <nav className="flex gap-2" aria-label={payload.nav?.locale_menu ?? 'Language'}>
            <a className="tlb-link" href="?lang=en">{payload.nav?.locale_en ?? 'English'}</a>
            <a className="tlb-link" href="?lang=ar">{payload.nav?.locale_ar ?? 'العربية'}</a>
          </nav>
        </div>
        <div className="tlb-brand-rule" aria-hidden="true" />
      </header>
      <main className="tlb-gutter mx-auto w-full max-w-[640px] flex-1 pt-4 pb-8 sm:pt-8 sm:pb-10">
        <div className="tlb-card sm:p-8" data-booking-step>
          {payload.screen === 'manage-confirm' ? (
            <Confirm copy={copy} props={props} pending={pending} onCancel={cancel} />
          ) : payload.screen === 'manage-gone' || payload.screen === 'manage-limited' ? (
            <Status copy={copy} screen={payload.screen} />
          ) : (
            <Show copy={copy} props={props} />
          )}
        </div>
      </main>
    </div>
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
    <div className="w-full">
      <h1 className="mt-0 mb-4 text-[clamp(1.375rem,6vw,1.75rem)] font-bold">{text(copy, 'manage.title')}</h1>
      <Notice notice={notice} copy={copy} />
      <div className={statusClass(tone)} data-status={tone} data-state={state}>
        <span className={`mt-0.5 flex size-9 flex-none items-center justify-center rounded-full bg-white ${toneClass(tone)}`} aria-hidden="true">
          <StatusIcon tone={tone} />
        </span>
        <div className="min-w-0">
          <p className="m-0 font-bold">{text(copy, `manage.status_${state}`)}</p>
          <p className="mt-1 mb-0 text-tl-muted">{text(copy, `manage.lead_${state}`)}</p>
        </div>
      </div>
      {screen.showDetails ? <SummaryCard copy={copy} summary={(props.summary ?? {}) as Summary} /> : null}
      {calendar?.google ? (
        <div className="mt-5 flex flex-col gap-3 sm:flex-row" data-action="add-to-calendar">
          <a className="tlb-btn tlb-btn--secondary w-full sm:w-auto" href={calendar.google} target="_blank" rel="noopener noreferrer">
            <CalendarDaysIcon className="size-5" aria-hidden="true" />
            <span>{text(copy, 'calendar.google')}</span>
          </a>
        </div>
      ) : null}
      <div className="mt-6 flex flex-col gap-3">
        <PhoneButtons copy={copy} props={props} quiet />
        {screen.keepLink && typeof props.manageUrl === 'string' ? <KeepLink copy={copy} url={props.manageUrl} /> : null}
        {screen.cancelRequest || screen.cancelAppointment || screen.insideCutoff ? (
          <div className="mt-3 border-t border-tl-border pt-5">
            {screen.cancelRequest ? <CancelLink token={String(props.token ?? '')} kind="request" label={text(copy, 'manage.cancel_request')} /> : null}
            {screen.cancelAppointment ? <CancelLink token={String(props.token ?? '')} kind="appointment" label={text(copy, 'manage.cancel_appointment')} /> : null}
            {screen.insideCutoff && !screen.cancelAppointment ? (
              <div className="tlb-alert tlb-alert--warn m-0" data-action="inside-cutoff">
                {text(copy, 'manage.inside_cutoff', { hours: String(view.cutoffHours ?? '') })}
              </div>
            ) : null}
          </div>
        ) : null}
        {screen.bookAgain && typeof props.bookUrl === 'string' ? (
          <p className="m-0 text-center">
            <a className="tlb-link tlb-tap font-semibold" href={props.bookUrl} data-action="book-again">{text(copy, 'manage.book_again')}</a>
          </p>
        ) : null}
      </div>
    </div>
  );
}

function Confirm({ copy, props, pending, onCancel }: { copy: Copy | undefined; props: Record<string, unknown>; pending: boolean; onCancel: (event: FormEvent) => Promise<void> }): ReactNode {
  const kind = String(props.kind ?? 'request');

  return (
    <div className="contents">
      <Link className="tlb-link tlb-tap -ms-2 gap-1 ps-2 pe-3 font-semibold no-underline" to={`/booking/${String(props.token ?? '')}`}>
        <ChevronLeftIcon className="size-4 rtl:rotate-180" aria-hidden="true" />
        {text(copy, 'back')}
      </Link>
      <h1 className="mt-4 mb-2 text-[clamp(1.375rem,6vw,1.75rem)] font-bold">{text(copy, `manage.confirm_title_${kind}`)}</h1>
      <p className="mt-0 mb-5 text-tl-muted">{text(copy, `manage.confirm_lead_${kind}`)}</p>
      <SummaryCard copy={copy} summary={(props.summary ?? {}) as Summary} />
      <form className="tlb-form" onSubmit={(event) => void onCancel(event)}>
        <div className="tlb-actionbar">
          <Button variant="danger" type="submit" busy={pending} busyLabel={text(copy, 'manage.confirm_yes')}>{text(copy, 'manage.confirm_yes')}</Button>
        </div>
      </form>
      <p className="mt-3 mb-0">
        <Link className="tlb-btn tlb-btn--secondary w-full sm:w-auto" to={`/booking/${String(props.token ?? '')}`}>{text(copy, 'manage.confirm_no')}</Link>
      </p>
    </div>
  );
}

function Status({ copy, screen }: { copy: Copy | undefined; screen: string }): ReactNode {
  const limited = screen === 'manage-limited';

  return (
    <div className="mx-auto w-full py-4 text-center">
      <span className="mx-auto flex size-16 items-center justify-center rounded-full bg-tl-tint text-tl-blue" aria-hidden="true">
        {limited ? <ClockIcon className="size-8" /> : <LinkSlashIcon className="size-8" />}
      </span>
      <h1 className="mt-5 mb-2 text-[clamp(1.375rem,6vw,1.75rem)] font-bold">
        {limited ? text(copy, 'notice.rate_limited_slots_title') : text(copy, 'manage.gone_title')}
      </h1>
      <p className="mx-auto mb-6 max-w-md text-tl-muted">
        {limited ? text(copy, 'notice.rate_limited_slots_lead') : text(copy, 'manage.gone_lead')}
      </p>
    </div>
  );
}

function Notice({ notice, copy }: { notice: string; copy: Copy | undefined }): ReactNode {
  const key = notice === 'request' ? 'notice_request_cancelled'
    : notice === 'appointment' ? 'notice_appointment_cancelled'
      : notice === 'appointment_already' ? 'notice_appointment_already_cancelled'
        : notice === 'clinic_cancelled' ? 'notice_clinic_cancelled'
          : notice === 'not_allowed' ? 'notice_not_allowed'
            : '';

  if (key === '') {
    return null;
  }

  const warn = notice === 'clinic_cancelled' || notice === 'not_allowed';

  return <div className={`tlb-alert ${warn ? 'tlb-alert--warn' : 'tlb-alert--ok'} mt-0`} role={warn && notice === 'not_allowed' ? 'alert' : 'status'}>{text(copy, `manage.${key}`)}</div>;
}

function SummaryCard({ copy, summary }: { copy: Copy | undefined; summary: Summary }): ReactNode {
  return (
    <dl className="my-0 grid w-full gap-px overflow-hidden rounded-brand-card border border-tl-border bg-tl-border [&>div]:grid [&>div]:grid-cols-[minmax(4.5rem,6.5rem)_minmax(0,1fr)] [&>div]:items-baseline [&>div]:gap-3 [&>div]:bg-white [&>div]:px-4 [&>div]:py-3 [&_dt]:text-sm [&_dt]:text-tl-muted [&_dd]:m-0 [&_dd]:font-semibold">
      {summary.therapist ? <div><dt>{text(copy, 'review.with')}</dt><dd>{summary.therapist}</dd></div> : null}
      {summary.date?.day_with_year || summary.timeLabel ? (
        <div>
          <dt>{text(copy, 'review.when')}</dt>
          <dd>
            {summary.date?.day_with_year ? <span className="block">{summary.date.day_with_year}</span> : null}
            {summary.timeLabel ? <span className="block">{summary.timeLabel}{summary.zone ? <span className="font-normal text-tl-muted"> ({summary.zone})</span> : null}</span> : null}
          </dd>
        </div>
      ) : null}
      {(summary.duration ?? 0) > 0 ? <div><dt>{text(copy, 'review.duration')}</dt><dd>{text(copy, 'minutes', { count: String(summary.duration) })}</dd></div> : null}
      {summary.location ? (
        <div>
          <dt>{text(copy, 'review.where')}</dt>
          <dd>
            {summary.location.name}
            {summary.location.address ? <><br /><span className="font-normal text-tl-muted">{summary.location.address}</span></> : null}
            {summary.directions ? <><br /><a className="tlb-link tlb-tap font-semibold" href={summary.directions} rel="noopener noreferrer" target="_blank">{text(copy, 'get_directions')}</a></> : null}
          </dd>
        </div>
      ) : null}
    </dl>
  );
}

function PhoneButtons({ copy, props, quiet }: { copy: Copy | undefined; props: Record<string, unknown>; quiet: boolean }): ReactNode {
  if (typeof props.callUrl !== 'string') {
    return null;
  }

  return (
    <div className={`flex flex-col gap-3 sm:flex-row ${quiet ? '[&>a]:sm:flex-1' : 'sm:justify-center'}`} data-clinic-buttons>
      <a className={`tlb-btn ${quiet ? 'tlb-btn--secondary' : 'tlb-btn--primary'} w-full sm:w-auto`} href={props.callUrl} data-call-clinic>
        <PhoneIcon className="size-5 flex-none" aria-hidden="true" />
        <span className="flex flex-wrap items-center justify-center gap-x-1.5">
          <span>{text(copy, 'call_clinic')}</span>
          <span className="whitespace-nowrap tabular-nums" dir="ltr">{String(props.clinicPhone ?? '')}</span>
        </span>
      </a>
      {typeof props.whatsAppUrl === 'string' ? (
        <a className="tlb-btn tlb-btn--secondary w-full sm:w-auto" href={props.whatsAppUrl} target="_blank" rel="noopener noreferrer">
          <span>{text(copy, 'whatsapp_clinic')}</span>
        </a>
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
    <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap" data-keep-link>
      <Button variant="secondary" type="button" icon={<ClipboardDocumentIcon className="size-5" aria-hidden="true" />} onClick={() => void copyLink()}>
        <span>{copied ? text(copy, 'done.copied') : text(copy, 'done.copy_link')}</span>
      </Button>
      <Button variant="secondary" type="button" icon={<ShareIcon className="size-5" aria-hidden="true" />} onClick={() => void share()}>
        <span>{text(copy, 'done.share')}</span>
      </Button>
      <div className="w-full">
        <label className="sr-only" htmlFor="booking-link-field">{text(copy, 'done.link_field')}</label>
        <Input id="booking-link-field" type="text" readOnly value={url} autoComplete="off" spellCheck={false} />
        <p className="mt-2 mb-0 text-sm text-tl-muted">{text(copy, 'done.copy_hint')}</p>
      </div>
    </div>
  );
}

function CancelLink({ token, kind, label }: { token: string; kind: string; label: string }): ReactNode {
  return (
    <Link className="tlb-btn tlb-btn--danger-quiet w-full" to={`/booking/${token}/cancel/${kind}`} data-action={`cancel-${kind}`}>
      <XMarkIcon className="size-5" aria-hidden="true" />
      <span>{label}</span>
    </Link>
  );
}

function StatusIcon({ tone }: { tone: string }): ReactNode {
  if (tone === 'wait') return <ClockIcon className="size-5" />;
  if (tone === 'ok') return <CheckCircleIcon className="size-5" />;
  if (tone === 'no') return <XCircleIcon className="size-5" />;
  return <MinusCircleIcon className="size-5" />;
}

function statusClass(tone: string): string {
  const toneBorder = tone === 'wait' ? 'border-tl-warn/30 bg-tl-pale-warn'
    : tone === 'ok' ? 'border-tl-green/30 bg-tl-pale-green'
      : tone === 'no' ? 'border-tl-danger/25 bg-tl-pale-danger'
        : 'border-tl-border bg-tl-page-soft';

  return `mb-5 flex items-start gap-3 rounded-brand-card border p-4 ${toneBorder}`;
}

function toneClass(tone: string): string {
  if (tone === 'wait') return 'text-tl-warn';
  if (tone === 'ok') return 'text-tl-green-dark';
  if (tone === 'no') return 'text-tl-danger';
  return 'text-tl-muted';
}
