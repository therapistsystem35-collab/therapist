import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { useTurnstile } from '../auth/AuthScreen';
import { useNavigate, useParams } from 'react-router-dom';
import axios from 'axios';
import { CalendarDaysIcon, MapPinIcon, UserCircleIcon, UserPlusIcon } from '@heroicons/react/24/outline';

type Copy = Record<string, unknown>;

type BookingPayload = {
  screen?: string;
  locale?: string;
  dir?: 'ltr' | 'rtl';
  copy?: Copy;
  nav?: Record<string, string>;
  turnstile_site_key?: string;
  props?: Record<string, unknown>;
  redirect?: string;
  message?: string;
};

type Slot = { date?: string; start_time?: string; label?: string; zone_label?: string };
type Location = { id?: number; name?: string; address?: string };
type Day = { date?: string; day?: string };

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

function list<T>(value: unknown): T[] {
  return Array.isArray(value) ? (value as T[]) : [];
}

async function bookingRequest(method: 'get' | 'post', url: string, body?: Record<string, unknown>): Promise<BookingPayload> {
  const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
  const response = await axios.request<BookingPayload>({
    method,
    url,
    data: body,
    withCredentials: true,
    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
    validateStatus: (status) => status < 500,
  });

  return response.data ?? {};
}

export function BookingFlow(): ReactNode {
  const { slug = '', step = '' } = useParams();
  const navigate = useNavigate();
  const [payload, setPayload] = useState<BookingPayload | null>(null);
  const [pending, setPending] = useState(false);

  useEffect(() => {
    let cancelled = false;

    const load = async (): Promise<void> => {
      const search = window.location.search;
      const data = await bookingRequest('get', `/book/${slug}${step ? `/${step}` : ''}${search}`);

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
  }, [slug, step, navigate]);

  const submit = async (path: string, body: Record<string, unknown>): Promise<void> => {
    setPending(true);
    const data = await bookingRequest('post', `/book/${slug}/${path}`, body);
    setPending(false);

    if (data.redirect) {
      navigate(data.redirect);
      return;
    }

    setPayload(data);
  };

  if (!payload?.screen || !payload.props) {
    return <p className="tlb-gutter mx-auto max-w-[640px] py-8">{text(payload?.copy, 'please_wait')}</p>;
  }

  const copy = payload.copy;
  const props = payload.props;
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
      <main className="tlb-gutter mx-auto w-full max-w-[640px] flex-1 pt-4 pb-8 sm:pt-8 sm:pb-10" id="main-content">
        <section className="tlb-card tlb-headcard flex flex-col gap-3" aria-label={text(copy, 'online_booking')}>
          <div className="flex min-w-0 items-center gap-3">
            <span className="inline-flex size-12 flex-none items-center justify-center rounded-full bg-tl-blue-dark text-base font-bold text-white" aria-hidden="true">
              {String((props.therapist as { initials?: string } | null)?.initials ?? 'T')}
            </span>
            <p className="m-0 truncate text-[1.05rem] leading-tight font-bold">{String((props.therapist as { name?: string } | null)?.name ?? text(copy, 'brand'))}</p>
          </div>
        </section>
        <div className="tlb-card sm:p-8" data-booking-step>
          <Screen payload={payload} pending={pending} slug={slug} onSubmit={submit} />
        </div>
      </main>
    </div>
  );
}

function Screen({
  payload,
  pending,
  slug,
  onSubmit,
}: {
  payload: BookingPayload;
  pending: boolean;
  slug: string;
  onSubmit: (path: string, body: Record<string, unknown>) => Promise<void>;
}): ReactNode {
  const copy = payload.copy;
  const props = payload.props ?? {};
  const screen = payload.screen;

  if (screen === 'landing') {
    return <Landing copy={copy} props={props} pending={pending} onSubmit={onSubmit} />;
  }

  if (screen === 'location') {
    return <Locations copy={copy} props={props} pending={pending} onSubmit={onSubmit} />;
  }

  if (screen === 'time' || screen === 'times') {
    return <Times copy={copy} props={props} pending={pending} slug={slug} onSubmit={onSubmit} />;
  }

  if (screen === 'details') {
    return <Details copy={copy} props={props} pending={pending} onSubmit={onSubmit} />;
  }

  if (screen === 'code') {
    return <Code copy={copy} props={props} pending={pending} onSubmit={onSubmit} />;
  }

  if (screen === 'review') {
    return <Review copy={copy} props={props} pending={pending} onSubmit={onSubmit} />;
  }

  return <Status copy={copy} props={props} screen={screen ?? 'notice'} />;
}

function Landing({
  copy,
  props,
  pending,
  onSubmit,
}: {
  copy: Copy | undefined;
  props: Record<string, unknown>;
  pending: boolean;
  onSubmit: (path: string, body: Record<string, unknown>) => Promise<void>;
}): ReactNode {
  const typeNext = (props.typeNext ?? {}) as Record<string, string | null>;
  const choose = (patientType: string) => void onSubmit('type', { patient_type: patientType });

  return (
    <div className="w-full">
      <h1 className="mt-0 mb-1 text-center text-[clamp(1.375rem,6vw,1.75rem)] font-bold">{text(copy, 'landing.who')}</h1>
      <p className="mt-0 mb-6 text-center text-tl-muted">{text(copy, 'landing.lead')}</p>
      {typeof props.nextAvailable === 'string' ? (
        <p className="mx-auto mt-0 mb-6 flex w-fit items-center gap-2 rounded-2xl bg-tl-pale-green px-4 py-1.5 text-sm font-semibold text-tl-green-dark">
          <CalendarDaysIcon className="size-4" aria-hidden="true" />
          <span>{props.nextAvailable}</span>
        </p>
      ) : null}
      <div className="grid gap-3 min-[600px]:grid-cols-2">
        <Choice icon={<UserPlusIcon className="size-7" />} title={text(copy, 'landing.new')} hint={text(copy, 'landing.new_hint')} next={typeNext.new} copy={copy} disabled={pending || props.newPaused === true} onClick={() => choose('new')} />
        <Choice icon={<UserCircleIcon className="size-7" />} title={text(copy, 'landing.returning')} hint={text(copy, 'landing.returning_hint')} next={typeNext.returning} copy={copy} disabled={pending} onClick={() => choose('returning')} />
      </div>
    </div>
  );
}

function Choice({ icon, title, hint, next, copy, disabled, onClick }: { icon: ReactNode; title: string; hint: string; next: string | null | undefined; copy: Copy | undefined; disabled: boolean; onClick: () => void }): ReactNode {
  return (
    <button type="button" className="tlb-choice min-h-28 items-center gap-4 p-4 text-start" disabled={disabled} onClick={onClick}>
      <span className="flex size-14 items-center justify-center rounded-full bg-tl-tint text-tl-blue">{icon}</span>
      <span className="flex flex-col gap-1">
        <span className="text-lg font-bold">{title}</span>
        <span className="text-tl-muted">{hint}</span>
        <span className="text-sm text-tl-muted">{next ? text(copy, 'landing.card_next', { when: next }) : text(copy, 'location.none')}</span>
      </span>
    </button>
  );
}

function Locations({ copy, props, pending, onSubmit }: { copy: Copy | undefined; props: Record<string, unknown>; pending: boolean; onSubmit: (path: string, body: Record<string, unknown>) => Promise<void> }): ReactNode {
  return (
    <div>
      <h1 className="mt-0 mb-4 text-center text-2xl font-bold">{text(copy, 'location.title')}</h1>
      <div className="grid gap-3">
        {list<Location>(props.locations).map((location) => (
          <button key={location.id} type="button" className="tlb-choice p-4 text-start" disabled={pending} onClick={() => void onSubmit('location', { location_id: location.id })}>
            <span className="flex items-center gap-2 font-bold"><MapPinIcon className="size-5" aria-hidden="true" />{location.name}</span>
            {location.address ? <span className="text-sm text-tl-muted">{location.address}</span> : null}
          </button>
        ))}
      </div>
    </div>
  );
}

function Times({ copy, props, pending, slug, onSubmit }: { copy: Copy | undefined; props: Record<string, unknown>; pending: boolean; slug: string; onSubmit: (path: string, body: Record<string, unknown>) => Promise<void> }): ReactNode {
  const navigate = useNavigate();
  const selected = props.selectedDate as Day | undefined;

  return (
    <div>
      <h1 className="mt-0 mb-4 text-center text-2xl font-bold">{text(copy, 'time.title')}</h1>
      <div className="mb-4 flex gap-2 overflow-x-auto">
        {list<Day>(props.dates).map((day) => (
          <button key={day.date} type="button" className="tlb-choice px-3 py-2" onClick={() => navigate(`/book/${slug}/time?date=${day.date ?? ''}`)}>
            {day.day}
          </button>
        ))}
      </div>
      <div className="grid gap-2">
        {list<Slot>(props.slots).map((slot) => (
          <button key={`${slot.date}-${slot.start_time}`} type="button" className="tlb-choice px-4 py-3 text-start" disabled={pending} onClick={() => void onSubmit('time', { date: slot.date ?? selected?.date, time: slot.start_time })}>
            <span className="font-bold">{slot.label ?? slot.start_time}</span>
            {slot.zone_label ? <span className="ms-2 text-sm text-tl-muted">{slot.zone_label}</span> : null}
          </button>
        ))}
      </div>
    </div>
  );
}

function Details({ copy, props, pending, onSubmit }: { copy: Copy | undefined; props: Record<string, unknown>; pending: boolean; onSubmit: (path: string, body: Record<string, unknown>) => Promise<void> }): ReactNode {
  const { token } = useTurnstile('details-turnstile');
  const errors = (props.errors ?? {}) as Record<string, string[]>;

  const submit = (event: FormEvent<HTMLFormElement>): void => {
    event.preventDefault();
    const data = Object.fromEntries(new FormData(event.currentTarget).entries());
    void onSubmit('details', { ...data, 'cf-turnstile-response': token, website: '' });
  };

  return (
    <form onSubmit={submit} className="grid gap-3">
      <h1 className="mt-0 text-center text-2xl font-bold">{text(copy, 'details.title')}</h1>
      <input className="sr-only" name="website" tabIndex={-1} autoComplete="off" />
      <label className="grid gap-1">{text(copy, 'details.name')}<input className="rounded-brand-control border px-3 py-2" name="full_name" required /></label>
      <label className="grid gap-1">{text(copy, 'details.phone')}<input className="rounded-brand-control border px-3 py-2" name="phone" required /></label>
      {errors.phone?.[0] ? <p className="text-sm text-red-700">{errors.phone[0]}</p> : null}
      <div id="details-turnstile" />
      <button type="submit" className="tlb-choice justify-center font-bold" disabled={pending}>{text(copy, 'details.continue')}</button>
    </form>
  );
}

function Code({ copy, props, pending, onSubmit }: { copy: Copy | undefined; props: Record<string, unknown>; pending: boolean; onSubmit: (path: string, body: Record<string, unknown>) => Promise<void> }): ReactNode {
  const [otp, setOtp] = useState('');

  return (
    <form className="grid gap-3" onSubmit={(event) => { event.preventDefault(); void onSubmit('code', { code: otp }); }}>
      <h1 className="mt-0 text-center text-2xl font-bold">{text(copy, 'code.title')}</h1>
      <p className="text-center text-tl-muted">{String(props.phone ?? '')}</p>
      <input className="rounded-brand-control border px-3 py-2 text-center" name="code" inputMode="numeric" autoComplete="one-time-code" value={otp} onChange={(event) => setOtp(event.target.value)} required />
      <button type="submit" className="tlb-choice justify-center font-bold" disabled={pending}>{text(copy, 'code.verify')}</button>
    </form>
  );
}

function Review({ copy, pending, onSubmit }: { copy: Copy | undefined; props: Record<string, unknown>; pending: boolean; onSubmit: (path: string, body: Record<string, unknown>) => Promise<void> }): ReactNode {
  const { token } = useTurnstile('review-turnstile');

  return (
    <form className="grid gap-3" onSubmit={(event) => { event.preventDefault(); void onSubmit('review', { 'cf-turnstile-response': token, website: '' }); }}>
      <h1 className="mt-0 text-center text-2xl font-bold">{text(copy, 'review.title')}</h1>
      <p className="text-center text-tl-muted">{text(copy, 'review.lead')}</p>
      <div id="review-turnstile" />
      <button type="submit" className="tlb-choice justify-center font-bold" disabled={pending}>{text(copy, 'review.confirm')}</button>
    </form>
  );
}

function Status({ copy, props, screen }: { copy: Copy | undefined; props: Record<string, unknown>; screen: string }): ReactNode {
  const kind = typeof props.kind === 'string' ? props.kind : screen;

  return (
    <div className="text-center">
      <h1 className="mt-0 text-2xl font-bold">{text(copy, `${kind}.title`) || text(copy, `notice.${kind}_title`) || text(copy, `${screen}.title`)}</h1>
      <p className="text-tl-muted">{text(copy, `${kind}.lead`) || text(copy, `notice.${kind}_lead`) || text(copy, `${screen}.lead`)}</p>
    </div>
  );
}
