import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { useTurnstile } from '../auth/AuthScreen';
import { useNavigate, useParams } from 'react-router-dom';
import axios from 'axios';
import { CalendarDaysIcon, MapPinIcon, UserCircleIcon, UserPlusIcon } from '@heroicons/react/24/outline';
import { Field } from '../../components/form/Field';
import { Input } from '../../components/form/Input';
import { Button } from '../../components/ui/Button';
import { Card } from '../../components/ui/Card';
import { SegmentedControl } from '../../components/ui/SegmentedControl';
import { BookingShell } from '../../shells/BookingLayout';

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
    return <p>{text(payload?.copy, 'please_wait')}</p>;
  }

  const copy = payload.copy;
  const props = payload.props;
  const locale = payload.locale ?? 'en';
  const therapist = props.therapist as { initials?: string; name?: string } | null;

  return (
    <BookingShell
      locale={locale}
      nav={payload.nav}
      head={
        <Card>
          <div className="flex items-center gap-3">
            <span className="flex items-center justify-center" aria-hidden="true">
              {String(therapist?.initials ?? 'T')}
            </span>
            <p className="min-w-0">{String(therapist?.name ?? text(copy, 'brand'))}</p>
          </div>
        </Card>
      }
    >
      <div className="flex flex-col gap-3" data-booking-step>
        <Screen payload={payload} pending={pending} slug={slug} onSubmit={submit} />
      </div>
    </BookingShell>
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
    <div className="flex w-full flex-col gap-3">
      <h1>{text(copy, 'landing.who')}</h1>
      <p>{text(copy, 'landing.lead')}</p>
      {typeof props.nextAvailable === 'string' ? (
        <p className="flex items-center gap-2">
          <CalendarDaysIcon aria-hidden="true" />
          <span>{props.nextAvailable}</span>
        </p>
      ) : null}
      <div className="grid gap-3 md:grid-cols-2">
        <Choice icon={<UserPlusIcon aria-hidden="true" />} title={text(copy, 'landing.new')} hint={text(copy, 'landing.new_hint')} next={typeNext.new} copy={copy} disabled={pending || props.newPaused === true} onClick={() => choose('new')} />
        <Choice icon={<UserCircleIcon aria-hidden="true" />} title={text(copy, 'landing.returning')} hint={text(copy, 'landing.returning_hint')} next={typeNext.returning} copy={copy} disabled={pending} onClick={() => choose('returning')} />
      </div>
    </div>
  );
}

function Choice({ icon, title, hint, next, copy, disabled, onClick }: { icon: ReactNode; title: string; hint: string; next: string | null | undefined; copy: Copy | undefined; disabled: boolean; onClick: () => void }): ReactNode {
  return (
    <Button variant="secondary" type="button" disabled={disabled} onClick={onClick}>
      <span className="flex items-center justify-center">{icon}</span>
      <span className="flex flex-col gap-1">
        <span>{title}</span>
        <span>{hint}</span>
        <span>{next ? text(copy, 'landing.card_next', { when: next }) : text(copy, 'location.none')}</span>
      </span>
    </Button>
  );
}

function Locations({ copy, props, pending, onSubmit }: { copy: Copy | undefined; props: Record<string, unknown>; pending: boolean; onSubmit: (path: string, body: Record<string, unknown>) => Promise<void> }): ReactNode {
  return (
    <div className="flex flex-col gap-3">
      <h1>{text(copy, 'location.title')}</h1>
      <div className="flex flex-col gap-3">
        {list<Location>(props.locations).map((location) => (
          <Button key={location.id} variant="secondary" type="button" disabled={pending} onClick={() => void onSubmit('location', { location_id: location.id })}>
            <span className="flex items-center gap-2">
              <MapPinIcon aria-hidden="true" />
              {location.name}
            </span>
            {location.address ? <span>{location.address}</span> : null}
          </Button>
        ))}
      </div>
    </div>
  );
}

function Times({ copy, props, pending, slug, onSubmit }: { copy: Copy | undefined; props: Record<string, unknown>; pending: boolean; slug: string; onSubmit: (path: string, body: Record<string, unknown>) => Promise<void> }): ReactNode {
  const navigate = useNavigate();
  const selected = props.selectedDate as Day | undefined;
  const days = list<Day>(props.dates);
  const selectedDate = selected?.date ?? days[0]?.date ?? '';

  return (
    <div className="flex flex-col gap-3">
      <h1>{text(copy, 'time.title')}</h1>
      {days.length > 0 ? (
        <SegmentedControl
          label={text(copy, 'time.title')}
          value={selectedDate}
          options={days.map((day) => ({ value: day.date ?? '', label: day.day ?? day.date ?? '' }))}
          onChange={(value) => navigate(`/book/${slug}/time?date=${value}`)}
        />
      ) : null}
      <div className="flex flex-col gap-2">
        {list<Slot>(props.slots).map((slot) => (
          <Button key={`${slot.date}-${slot.start_time}`} variant="secondary" type="button" disabled={pending} onClick={() => void onSubmit('time', { date: slot.date ?? selected?.date, time: slot.start_time })}>
            <span>{slot.label ?? slot.start_time}</span>
            {slot.zone_label ? <span>{slot.zone_label}</span> : null}
          </Button>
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
    <form onSubmit={submit} className="flex flex-col gap-3">
      <h1>{text(copy, 'details.title')}</h1>
      <Input type="hidden" name="website" tabIndex={-1} autoComplete="off" />
      <Field id="full_name" label={text(copy, 'details.name')} required error={errors.full_name?.[0]}>
        <Input name="full_name" required />
      </Field>
      <Field id="phone" label={text(copy, 'details.phone')} required error={errors.phone?.[0]}>
        <Input name="phone" required />
      </Field>
      <div id="details-turnstile" />
      <Button variant="primary" type="submit" busy={pending} busyLabel={text(copy, 'details.continue')}>
        {text(copy, 'details.continue')}
      </Button>
    </form>
  );
}

function Code({ copy, props, pending, onSubmit }: { copy: Copy | undefined; props: Record<string, unknown>; pending: boolean; onSubmit: (path: string, body: Record<string, unknown>) => Promise<void> }): ReactNode {
  const [otp, setOtp] = useState('');

  return (
    <form
      className="flex flex-col gap-3"
      onSubmit={(event) => {
        event.preventDefault();
        void onSubmit('code', { code: otp });
      }}
    >
      <h1>{text(copy, 'code.title')}</h1>
      <p>{String(props.phone ?? '')}</p>
      <Field id="code" label={text(copy, 'code.title')} required>
        <Input name="code" inputMode="numeric" autoComplete="one-time-code" value={otp} onChange={(event) => setOtp(event.target.value)} required />
      </Field>
      <Button variant="primary" type="submit" busy={pending} busyLabel={text(copy, 'code.verify')}>
        {text(copy, 'code.verify')}
      </Button>
    </form>
  );
}

function Review({ copy, pending, onSubmit }: { copy: Copy | undefined; props: Record<string, unknown>; pending: boolean; onSubmit: (path: string, body: Record<string, unknown>) => Promise<void> }): ReactNode {
  const { token } = useTurnstile('review-turnstile');

  return (
    <form
      className="flex flex-col gap-3"
      onSubmit={(event) => {
        event.preventDefault();
        void onSubmit('review', { 'cf-turnstile-response': token, website: '' });
      }}
    >
      <h1>{text(copy, 'review.title')}</h1>
      <p>{text(copy, 'review.lead')}</p>
      <div id="review-turnstile" />
      <Button variant="primary" type="submit" busy={pending} busyLabel={text(copy, 'review.confirm')}>
        {text(copy, 'review.confirm')}
      </Button>
    </form>
  );
}

function Status({ copy, props, screen }: { copy: Copy | undefined; props: Record<string, unknown>; screen: string }): ReactNode {
  const kind = typeof props.kind === 'string' ? props.kind : screen;

  return (
    <div className="flex flex-col gap-3">
      <h1>{text(copy, `${kind}.title`) || text(copy, `notice.${kind}_title`) || text(copy, `${screen}.title`)}</h1>
      <p>{text(copy, `${kind}.lead`) || text(copy, `notice.${kind}_lead`) || text(copy, `${screen}.lead`)}</p>
    </div>
  );
}
