import { useEffect, useLayoutEffect, useRef, useState, type ComponentType, type FormEvent, type KeyboardEvent, type ReactNode, type SVGProps } from 'react';
import {
  BuildingOffice2Icon,
  CalendarDaysIcon,
  ChatBubbleLeftRightIcon,
  EyeIcon,
  EyeSlashIcon,
  MapPinIcon,
  PlayCircleIcon,
  ShieldCheckIcon,
  TagIcon,
  UserCircleIcon,
} from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { BusyButton } from '../../components/loading/BusyButton';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { PhoneCountryInput } from '../../components/form/PhoneCountryInput';
import { EmptyState } from '../../components/ui/EmptyState';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import type { PhoneCountryOption } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { physioBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';

type Tab = { key: string; label: string; hint: string };
type Profile = { first_name: string; middle_name: string; last_name: string; email: string; phone: string; gender: string };
type Location = {
  id: string;
  name: string;
  address: string;
  phone: string;
  maps_url: string;
  latitude: string;
  longitude: string;
  is_default: boolean;
  map_url: string | null;
};
type Device = { id: string; label: string; is_current: boolean; is_revocable: boolean };
type Category = { id: string; name: string; isSystem: boolean; transactionCount: number };
type SettingsPayload = {
  section: string;
  tabs: Tab[];
  profile: Profile;
  photo_url: string | null;
  initials: string;
  currency: string;
  lbp_rate: string;
  timezone: string;
  timezones: Record<string, string>;
  storage: { used_label: string; used_percent: number; status: string; used_compact: string; file_count: number; remaining_label: string } | null;
  locations: Location[];
  devices: Device[];
  library_enabled: boolean;
  reminders_enabled: boolean;
  reminders: { mode: string; time: string; display_name: string; timezone_label: string } | null;
  booking_enabled: boolean;
  phone_countries: PhoneCountryOption[];
};
type BookingPayload = {
  form: {
    enabled: boolean;
    new_duration_min: number;
    returning_duration_min: number;
    buffer_min: number;
    min_notice_hours: number;
    horizon_days: number;
    cancel_cutoff_hours: number;
    max_upcoming_per_phone: number;
    notify_email: boolean;
  };
  link: { url: string; display: string };
  locations: { id: string; name: string; address: string; offered: boolean; capacity: number }[];
  hours: Record<string, Record<string, { start: string; end: string }[]>>;
  blocks: { id: string; label: string; start_date: string | null; end_date: string | null; start_time: string | null; end_time: string | null }[];
};

const ICONS: Record<string, ComponentType<SVGProps<SVGSVGElement>>> = {
  profile: UserCircleIcon,
  practice: BuildingOffice2Icon,
  booking: CalendarDaysIcon,
  reminders: ChatBubbleLeftRightIcon,
  exercises: PlayCircleIcon,
  categories: TagIcon,
  security: ShieldCheckIcon,
};

const WEEKDAYS = [
  ['1', 'Monday'],
  ['2', 'Tuesday'],
  ['3', 'Wednesday'],
  ['4', 'Thursday'],
  ['5', 'Friday'],
  ['6', 'Saturday'],
  ['0', 'Sunday'],
] as const;

function resolveTab(section: string | null, tabs: Tab[]): string {
  const keys = new Set(tabs.map((tab) => tab.key));
  const mapped = ({
    account: 'profile',
    profile: 'profile',
    security: 'security',
    reminders: 'reminders',
    appointment: 'practice',
    practice: 'practice',
    locations: 'practice',
    exercises: 'exercises',
    categories: 'categories',
    booking: 'booking',
  } as Record<string, string>)[section ?? ''] ?? 'profile';
  if (keys.has(mapped)) return mapped;
  if (mapped === 'reminders') return 'practice';
  if (mapped === 'booking') return 'profile';
  return 'profile';
}

function fieldError(errors: Record<string, string>, key: string): string {
  return errors[key] ?? '';
}

export function SettingsPage() {
  const settings = useQuery({
    queryKey: queryKeys.physio.settings,
    queryFn: async () => (await api.get<{ data: SettingsPayload }>('/physio/settings')).data.data,
  });
  const bookingOn = Boolean(settings.data?.booking_enabled);
  usePageStyles({
    page: [
      'css/filament/Physio/Pages/settings.css',
      'css/filament/Physio/Pages/income-statement.css',
      ...(bookingOn ? ['css/filament/Physio/Pages/booking-settings.css'] : []),
    ],
    bundles: physioBundleStyles('Settings'),
  });
  usePageMeta({ title: 'Settings' });

  if (!settings.data) return <div className="tm-settings-page" />;

  return <SettingsBody payload={settings.data} />;
}

function SettingsBody({ payload }: { payload: SettingsPayload }) {
  const [params, setParams] = useSearchParams();
  const [active, setActive] = useState(() => resolveTab(params.get('section'), payload.tabs));
  const tabsRef = useRef<HTMLElement>(null);
  const indicatorRef = useRef<HTMLSpanElement>(null);

  useEffect(() => {
    setActive(resolveTab(params.get('section'), payload.tabs));
  }, [params, payload.tabs]);

  useLayoutEffect(() => {
    const tab = document.getElementById(`settings-tab-${active}`);
    const bar = indicatorRef.current;
    const strip = tabsRef.current;
    if (!tab || !bar || !strip) return;
    if (strip.scrollWidth > strip.clientWidth) {
      strip.scrollTo({ left: tab.offsetLeft - (strip.clientWidth - tab.offsetWidth) / 2, behavior: 'auto' });
    }
    const wide = window.matchMedia('(min-width: 1280px)').matches;
    bar.style.transform = wide
      ? `translateY(${tab.offsetTop}px) scaleY(${tab.offsetHeight / 100})`
      : `translateX(${tab.offsetLeft}px) scaleX(${tab.offsetWidth / 100})`;
    bar.style.opacity = '1';
  }, [active, payload.tabs]);

  function setTab(key: string) {
    const next = new URLSearchParams(params);
    next.set('section', key);
    setParams(next, { replace: true });
  }

  function onTabKeydown(event: KeyboardEvent) {
    const step = ({ ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 } as Record<string, number>)[event.key];
    const keys = payload.tabs.map((tab) => tab.key);
    const current = keys.indexOf(active);
    if (event.key === 'Home') {
      event.preventDefault();
      setTab(keys[0]);
      return;
    }
    if (event.key === 'End') {
      event.preventDefault();
      setTab(keys[keys.length - 1]);
      return;
    }
    if (step === undefined) return;
    event.preventDefault();
    setTab(keys[(current + step + keys.length) % keys.length]);
  }

  return (
    <div className="tm-settings-page">
      <header className="tm-settings-page__header">
        <div>
          <h1 className="tm-settings-page__title">Settings</h1>
          <p className="tm-settings-page__subtitle">Manage your profile, appointments, exercise library, categories and security.</p>
        </div>
      </header>
      <div className="tm-settings-shell">
        <nav ref={tabsRef} className="tm-settings-tabs" role="tablist" aria-label="Settings sections" onKeyDown={onTabKeydown}>
          {payload.tabs.map((tab) => {
            const Icon = ICONS[tab.key] ?? UserCircleIcon;
            const selected = active === tab.key;
            return (
              <button
                key={tab.key}
                type="button"
                role="tab"
                id={`settings-tab-${tab.key}`}
                className={`tm-settings-tab${selected ? ' is-active' : ''}`}
                aria-selected={selected}
                tabIndex={selected ? 0 : -1}
                onClick={() => setTab(tab.key)}
              >
                <span className="tm-settings-tab__icon" aria-hidden="true"><Icon /></span>
                <span className="tm-settings-tab__text">
                  <span className="tm-settings-tab__label">{tab.label}</span>
                  <span className="tm-settings-tab__hint">{tab.hint}</span>
                </span>
              </button>
            );
          })}
          <span ref={indicatorRef} className="tm-settings-tabs__indicator" aria-hidden="true" />
        </nav>
        <div className="tm-settings-stage" role="tabpanel" data-tab={active} aria-labelledby={`settings-tab-${active}`}>
          {active === 'security' && (
            <div className="tm-settings-panel tm-tab-section">
              <PasswordForm />
            </div>
          )}
          {active === 'reminders' && payload.reminders && (
            <div className="tm-settings-panel tm-tab-section tm-settings-workspace tm-settings-workspace--appointment appt-settings-layout appt-settings-layout--reminders-only">
              <RemindersForm reminders={payload.reminders} />
            </div>
          )}
          {active === 'practice' && (
            <div className="tm-settings-panel tm-tab-section tm-stage-locations tm-settings-workspace tm-settings-workspace--appointment appt-settings-layout appt-settings-layout--locations-only">
              <LocationsPanel locations={payload.locations} reminders={payload.reminders_enabled} countries={payload.phone_countries} />
            </div>
          )}
          {active === 'booking' && payload.booking_enabled && (
            <div className="tm-settings-panel tm-tab-section">
              <BookingPanel />
            </div>
          )}
          {(active === 'profile' || active === 'practice' || active === 'security') && (
            <div className="tm-settings-panel tm-stage-profile">
              <div className="tm-settings-workspace tm-settings-workspace--profile">
                {active === 'profile' && <ProfileForm payload={payload} />}
                {active === 'practice' && <PracticeForm payload={payload} />}
                {active === 'security' && <DevicesPanel devices={payload.devices} />}
              </div>
            </div>
          )}
          {active === 'exercises' && (
            <div className="tm-settings-panel tm-tab-section stg-exercise-library">
              <LibraryPanel enabled={payload.library_enabled} />
            </div>
          )}
          {active === 'categories' && (
            <div className="tm-settings-panel tm-tab-section">
              <CategoriesPanel />
            </div>
          )}
        </div>
      </div>
    </div>
  );
}

function ProfileForm({ payload }: { payload: SettingsPayload }) {
  const client = useQueryClient();
  const [profile, setProfile] = useState(payload.profile);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const save = useMutation({
    mutationFn: async () => api.put('/physio/settings/profile', profile),
    onSuccess: async () => {
      setErrors({});
      toast({ title: 'Profile saved successfully', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });
  const photo = useMutation({
    mutationFn: async (file: File) => {
      const body = new FormData();
      body.append('photo', file);
      return api.post('/physio/settings/photo', body);
    },
    onSuccess: async () => {
      toast({ title: 'Photo saved', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Photo save failed', status: 'danger' }),
  });
  const removePhoto = useMutation({
    mutationFn: async () => api.delete('/physio/settings/photo'),
    onSuccess: async () => {
      toast({ title: 'Photo removed', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
  });

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!event.currentTarget.reportValidity()) return;
    save.mutate();
  }

  return (
    <section className="tm-settings-sheet tm-settings-sheet--split tm-tab-section" aria-labelledby="settings-profile-heading">
      <header className="tm-settings-sheet__head">
        <h2 id="settings-profile-heading" className="tm-settings-sheet__title">Profile</h2>
        <p className="tm-settings-sheet__lede">Name and contact details used on patient records and reminders.</p>
      </header>
      <div className="tm-settings-sheet__body tm-settings-sheet__body--photo">
        <div className="tm-settings-form-section pph">
          <span className="pph__title"><span className="tm-settings-form-section__label">Photo</span></span>
          <div className="pph__row">
            {payload.photo_url ? (
              <span className="pph__avatar-btn"><img className="pph__avatar" src={payload.photo_url} alt="" width={80} height={80} /></span>
            ) : (
              <label htmlFor="pph-input" className="pph__avatar-btn"><span className="pph__avatar pph__avatar--initials">{payload.initials}</span></label>
            )}
            <div className="pph__body">
              <div className="pph__buttons">
                <label className="tm-btn tm-btn--secondary pph__upload">
                  <span>{photo.isPending ? 'Saving…' : payload.photo_url ? 'Change photo' : 'Upload photo'}</span>
                  <input id="pph-input" type="file" className="pph__input" accept="image/jpeg,image/png,image/webp" onChange={(event) => { const file = event.target.files?.[0]; if (file) photo.mutate(file); event.target.value = ''; }} />
                </label>
                {payload.photo_url && (
                  <button type="button" className="tm-btn pph__remove" onClick={() => removePhoto.mutate()} disabled={removePhoto.isPending}>Remove</button>
                )}
              </div>
              <span className="tm-hint">JPEG, PNG or WebP, up to 10 MB. Saved automatically.</span>
            </div>
          </div>
        </div>
      </div>
      <form className="tm-settings-sheet__body" onSubmit={submit}>
        <div className="tm-settings-form-section">
          <p className="tm-settings-form-section__label">Personal details</p>
          <div className="tm-grid tm-grid--profile-names">
            <Field id="profile-first-name" label="First name" required error={fieldError(errors, 'first_name')}>
              <input id="profile-first-name" className="tm-input" required maxLength={100} autoComplete="given-name" value={profile.first_name} onChange={(event) => setProfile({ ...profile, first_name: event.target.value })} />
            </Field>
            <Field id="profile-middle-name" label="Middle name" error={fieldError(errors, 'middle_name')}>
              <input id="profile-middle-name" className="tm-input" maxLength={100} autoComplete="additional-name" value={profile.middle_name} onChange={(event) => setProfile({ ...profile, middle_name: event.target.value })} />
            </Field>
            <Field id="profile-last-name" label="Last name" required error={fieldError(errors, 'last_name')}>
              <input id="profile-last-name" className="tm-input" required maxLength={100} autoComplete="family-name" value={profile.last_name} onChange={(event) => setProfile({ ...profile, last_name: event.target.value })} />
            </Field>
            <Field id="profile-gender" label="Gender" required error={fieldError(errors, 'gender')}>
              <select id="profile-gender" className="tm-input" required value={profile.gender} onChange={(event) => setProfile({ ...profile, gender: event.target.value })}>
                <option value="">Select gender</option>
                <option value="male">Male</option>
                <option value="female">Female</option>
              </select>
            </Field>
          </div>
        </div>
        <div className="tm-settings-form-section">
          <p className="tm-settings-form-section__label">Contact information</p>
          <div className="tm-grid tm-grid--profile-contact">
            <Field id="profile-email" label="Email" required error={fieldError(errors, 'email')}>
              <input id="profile-email" type="email" className="tm-input" required maxLength={255} autoComplete="email" value={profile.email} onChange={(event) => setProfile({ ...profile, email: event.target.value })} />
            </Field>
            <Field id="profile-phone" label="Phone" required error={fieldError(errors, 'phone')}>
              <PhoneCountryInput id="profile-phone" name="phone" options={payload.phone_countries} value={profile.phone} blurSync className={fieldError(errors, 'phone') ? 'tm-input is-invalid' : 'tm-input'} errorKey="phone" error={fieldError(errors, 'phone')} onChange={(phone) => setProfile({ ...profile, phone })} />
            </Field>
          </div>
        </div>
        <div className="tm-settings-sheet__actions">
          <button type="submit" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" disabled={save.isPending}>
            <BusyButton busy={save.isPending} idleLabel="Save changes" busyLabel="Saving…" />
          </button>
        </div>
      </form>
    </section>
  );
}

function PracticeForm({ payload }: { payload: SettingsPayload }) {
  const client = useQueryClient();
  const [rate, setRate] = useState(payload.lbp_rate);
  const [timezone, setTimezone] = useState(payload.timezone);
  const [rateError, setRateError] = useState('');
  const [zoneError, setZoneError] = useState('');
  const saveRate = useMutation({
    mutationFn: async () => api.put('/physio/settings/currency', { lbp_rate: rate }),
    onSuccess: async () => {
      setRateError('');
      toast({ title: 'Currency saved', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => setRateError(axiosFieldErrors(error).lbp_rate || axiosMessage(error)),
  });
  const saveZone = useMutation({
    mutationFn: async () => api.put('/physio/settings/timezone', { timezone }),
    onSuccess: async () => {
      setZoneError('');
      toast({ title: 'Practice time zone saved', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => setZoneError(axiosFieldErrors(error).timezone || axiosMessage(error)),
  });

  return (
    <>
      <section className="tm-settings-sheet tm-settings-sheet--split tm-tab-section" aria-labelledby="settings-currency-heading">
        <header className="tm-settings-sheet__head">
          <h2 id="settings-currency-heading" className="tm-settings-sheet__title">Currency</h2>
          <p className="tm-settings-sheet__lede">Used to convert USD amounts to Lebanese pounds.</p>
        </header>
        <form className="tm-settings-sheet__body" onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) saveRate.mutate(); }}>
          <div className="tm-field">
            <label htmlFor="settings-lbp-rate" className="tm-label">LBP rate <span className="tm-required">*</span></label>
            <div className="tm-inline-save">
              <div className="tm-inline-save__control tm-inline-save__control--short">
                <span className="tm-inline-save__prefix" aria-hidden="true">1 USD =</span>
                <input id="settings-lbp-rate" className={`tm-input tm-input--with-prefix${rateError ? ' is-invalid' : ''}`} required inputMode="numeric" placeholder="e.g. 89,500" value={rate} onChange={(event) => setRate(event.target.value)} />
                <span className="tm-inline-save__suffix" aria-hidden="true">L.L</span>
              </div>
              <button type="submit" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" disabled={saveRate.isPending}>
                <BusyButton busy={saveRate.isPending} idleLabel="Save rate" busyLabel="Saving…" />
              </button>
            </div>
            {rateError && <span className="tm-error" role="alert">{rateError}</span>}
          </div>
        </form>
      </section>
      <section className="tm-settings-sheet tm-settings-sheet--split tm-tab-section" aria-labelledby="settings-timezone-heading">
        <header className="tm-settings-sheet__head">
          <h2 id="settings-timezone-heading" className="tm-settings-sheet__title">Time zone</h2>
          <p className="tm-settings-sheet__lede">Sets when reminders are sent.</p>
        </header>
        <form className="tm-settings-sheet__body" onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) saveZone.mutate(); }}>
          <div className="tm-field">
            <label htmlFor="settings-timezone" className="tm-label">Practice time zone <span className="tm-required">*</span></label>
            <div className="tm-inline-save">
              <div className="tm-inline-save__control">
                <select id="settings-timezone" className={`tm-input${zoneError ? ' is-invalid' : ''}`} required value={timezone} onChange={(event) => setTimezone(event.target.value)}>
                  {Object.entries(payload.timezones).map(([id, label]) => <option key={id} value={id}>{label}</option>)}
                </select>
              </div>
              <button type="submit" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" disabled={saveZone.isPending}>
                <BusyButton busy={saveZone.isPending} idleLabel="Save time zone" busyLabel="Saving…" />
              </button>
            </div>
            {zoneError && <span className="tm-error" role="alert">{zoneError}</span>}
            <p className="tm-hint tm-hint--readable">Appointments and reminders are scheduled in this zone. Changing it never moves existing appointments.</p>
          </div>
        </form>
      </section>
      {payload.storage && (
        <section className="tm-settings-sheet tm-settings-sheet--split tm-tab-section" aria-labelledby="settings-storage-heading">
          <header className="tm-settings-sheet__head">
            <h2 id="settings-storage-heading" className="tm-settings-sheet__title">Storage</h2>
            <p className="tm-settings-sheet__lede">Patient files and documents uploaded to your account.</p>
          </header>
          <div className="tm-settings-sheet__pane">
            <div className="stg-usage-row">
              <div className="stg-usage-row__main">
                <div className="stg-usage-row__labels">
                  <span className="stg-usage-row__used">{payload.storage.used_label}</span>
                  <span className="stg-usage-row__percent">{payload.storage.used_percent}%</span>
                </div>
                <div className="stg-bar-track">
                  <div className={`stg-bar-fill ${payload.storage.status}`} style={{ width: `${payload.storage.used_percent}%` }} />
                </div>
              </div>
              <div className="stg-usage-row__badge"><span className={`stg-badge ${payload.storage.status}`}>{payload.storage.status.toUpperCase()}</span></div>
            </div>
            <div className="stg-stats-row stg-stats-row--compact">
              <div className="stg-stat-tile"><p className="stg-stat-label">Used</p><p className="stg-stat-value">{payload.storage.used_compact}</p></div>
              <div className="stg-stat-tile"><p className="stg-stat-label">Files</p><p className="stg-stat-value">{payload.storage.file_count.toLocaleString()}</p></div>
              <div className="stg-stat-tile"><p className="stg-stat-label">Remaining</p><p className="stg-stat-value">{payload.storage.remaining_label}</p></div>
            </div>
            {payload.storage.status === 'warning' && <div className="stg-alert warning">You are approaching your storage limit. Contact your administrator to increase your quota.</div>}
            {payload.storage.status === 'full' && <div className="stg-alert full">Your storage is full. New file uploads are blocked. Contact your administrator to increase your quota.</div>}
          </div>
        </section>
      )}
    </>
  );
}

function LocationsPanel({ locations, reminders, countries }: { locations: Location[]; reminders: boolean; countries: PhoneCountryOption[] }) {
  const client = useQueryClient();
  const empty = { id: '', name: '', address: '', phone: '', maps_url: '', latitude: '', longitude: '', is_default: locations.length === 0 };
  const [draft, setDraft] = useState(empty);
  const [open, setOpen] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [pendingDelete, setPendingDelete] = useState<Location | null>(null);
  const save = useMutation({
    mutationFn: async () => {
      const body = { name: draft.name, address: draft.address, phone: draft.phone, maps_url: draft.maps_url, latitude: draft.latitude, longitude: draft.longitude, is_default: draft.is_default };
      return draft.id ? api.put(`/physio/settings/locations/${draft.id}`, body) : api.post('/physio/settings/locations', body);
    },
    onSuccess: async () => {
      setOpen(false);
      setErrors({});
      toast({ title: draft.id ? 'Location updated' : 'Location added', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });
  const remove = useMutation({
    mutationFn: async (location: Location) => api.delete(`/physio/settings/locations/${location.id}`),
    onSuccess: async () => {
      setPendingDelete(null);
      toast({ title: 'Location deleted', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Location delete failed', status: 'danger' }),
  });
  const makeDefault = useMutation({
    mutationFn: async (location: Location) => api.post(`/physio/settings/locations/${location.id}/default`),
    onSuccess: async () => {
      toast({ title: 'Default location updated', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
  });

  return (
    <div className="tm-settings-card appt-settings-card tm-settings-card--compact">
      <header className="tm-settings-card__head appt-settings-head">
        <div>
          <h2 className="tm-settings-card__title">Clinic locations</h2>
          {reminders && <p className="tm-hint">The default location&apos;s address, phone and map link are included in patient reminders.</p>}
        </div>
        <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" onClick={() => { setDraft(empty); setErrors({}); setOpen(true); }}>
          <span className="pcd-btn__label">Add location</span>
        </button>
      </header>
      <div className="tm-settings-card__body">
        {locations.length === 0 ? (
          <EmptyState title="No clinic locations yet" icon={MapPinIcon} actions={<button type="button" className="pcd-btn pcd-btn--secondary-blue pcd-btn--section-edit" onClick={() => { setDraft(empty); setOpen(true); }}><span className="pcd-btn__label">Add location</span></button>} />
        ) : (
          <ul className="appt-location-list">
            {locations.map((location) => (
              <li key={location.id} className="appt-location-row">
                <div className="appt-location-row__main">
                  <div className="appt-location-row__titleline">
                    <h3>{location.name}</h3>
                    {location.is_default && <span className="appt-location-badge">Default</span>}
                  </div>
                  <dl className="appt-location-meta">
                    <div><dt>Address</dt><dd className={location.address ? undefined : 'is-unset'}>{location.address || 'Not set'}</dd></div>
                    <div><dt>Phone</dt><dd className={location.phone ? undefined : 'is-unset'}>{location.phone || 'Not set'}</dd></div>
                    {location.map_url && <div><dt>Map</dt><dd><a className="appt-location-maplink" href={location.map_url} target="_blank" rel="noopener noreferrer"><MapPinIcon className="appt-location-maplink__icon" aria-hidden="true" />View on map</a></dd></div>}
                  </dl>
                </div>
                <div className="appt-location-row__actions">
                  {!location.is_default && <button type="button" className="pcd-btn pcd-btn--secondary-blue pcd-btn--section-edit" onClick={() => makeDefault.mutate(location)}><span className="pcd-btn__label">Set default</span></button>}
                  <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" onClick={() => { setDraft(location); setErrors({}); setOpen(true); }}><span className="pcd-btn__label">Edit</span></button>
                  <button type="button" className="pcd-btn pcd-btn--danger-outline pcd-btn--section-edit" onClick={() => setPendingDelete(location)}><span className="pcd-btn__label">Delete</span></button>
                </div>
              </li>
            ))}
          </ul>
        )}
      </div>
      <FormModal title={draft.id ? 'Edit location' : 'Add location'} subtitle="Used for clinic appointments." dialogId="physio-location-form" open={open} locked={save.isPending} onClose={() => { if (!save.isPending) setOpen(false); }}>
        <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
          <Field id="location-name" label="Location name" required error={fieldError(errors, 'name')}>
            <input id="location-name" className="tm-input" required minLength={2} maxLength={120} value={draft.name} onChange={(event) => setDraft({ ...draft, name: event.target.value })} />
          </Field>
          <Field id="location-address" label="Address" error={fieldError(errors, 'address')}>
            <input id="location-address" className="tm-input" maxLength={500} value={draft.address} onChange={(event) => setDraft({ ...draft, address: event.target.value })} />
          </Field>
          <Field id="location-phone" label="Phone" error={fieldError(errors, 'phone')}>
            <PhoneCountryInput id="location-phone" options={countries} value={draft.phone} className="tm-input" error={fieldError(errors, 'phone')} onChange={(phone) => setDraft({ ...draft, phone })} />
          </Field>
          <Field id="location-maps" label="Google Maps link" error={fieldError(errors, 'maps_url')}>
            <input id="location-maps" className="tm-input" type="url" maxLength={2048} value={draft.maps_url} onChange={(event) => setDraft({ ...draft, maps_url: event.target.value })} onBlur={async () => {
              if (!draft.maps_url) return;
              const response = await api.post<{ data: { pin: { latitude: string; longitude: string } | null } }>('/physio/settings/locations/pin', { maps_url: draft.maps_url });
              const pin = response.data.data.pin;
              if (pin) setDraft((current) => ({ ...current, latitude: pin.latitude, longitude: pin.longitude }));
            }} />
          </Field>
          <label className="tm-check"><input type="checkbox" checked={draft.is_default} onChange={(event) => setDraft({ ...draft, is_default: event.target.checked })} /> Default location</label>
          <div className="tm-footer">
            <button type="submit" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" disabled={save.isPending}><BusyButton busy={save.isPending} idleLabel="Save location" busyLabel="Saving…" /></button>
          </div>
        </form>
      </FormModal>
      <ConfirmModal title="Delete location?" subtitle="This only works when the location is safe to remove." variant="alert" dialogId="physio-location-delete" open={pendingDelete !== null} onClose={() => { if (!remove.isPending) setPendingDelete(null); }} footer={
        <>
          <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setPendingDelete(null)} disabled={remove.isPending}>Cancel</button>
          <button type="button" className="tm-btn tm-btn--danger" disabled={remove.isPending} onClick={() => pendingDelete && remove.mutate(pendingDelete)}><BusyButton busy={remove.isPending} idleLabel="Delete location" busyLabel="Deleting…" /></button>
        </>
      }>
        <p className="tm-confirm-text">Delete <strong>{pendingDelete?.name}</strong>? Existing guard rails will block deletion if it is the last, default, or has future appointments.</p>
      </ConfirmModal>
    </div>
  );
}

function PasswordForm() {
  const [current, setCurrent] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [show, setShow] = useState({ current: false, next: false, confirm: false });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const save = useMutation({
    mutationFn: async () => api.put('/physio/settings/password', { current_password: current, password, password_confirmation: confirmation }),
    onSuccess: () => {
      setCurrent('');
      setPassword('');
      setConfirmation('');
      setErrors({});
      toast({ title: 'Password changed successfully', status: 'success' });
    },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });
  const match = password.length > 0 && confirmation.length > 0;

  return (
    <div className="tm-settings-workspace tm-settings-workspace--security">
      <div className="tm-settings-main tm-settings-main--narrow">
        <article className="tm-settings-card tm-settings-card--split">
          <header className="tm-settings-card__head">
            <h2 className="tm-settings-card__title">Change password</h2>
            <p className="tm-settings-card__subtitle">Update your password to keep your account secure.</p>
          </header>
          <form className="tm-settings-card__body" onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
            <div className="stg-password-stack">
              <PasswordField id="current-password" label="Current password" autoComplete="current-password" value={current} shown={show.current} error={fieldError(errors, 'current_password')} onChange={setCurrent} onToggle={() => setShow({ ...show, current: !show.current })} />
              <PasswordField id="new-password" label="New password" autoComplete="new-password" value={password} shown={show.next} minLength={8} hint="At least 8 characters" error={fieldError(errors, 'password')} onChange={setPassword} onToggle={() => setShow({ ...show, next: !show.next })} />
              <PasswordField id="confirm-password" label="Confirm password" autoComplete="new-password" value={confirmation} shown={show.confirm} error={fieldError(errors, 'password_confirmation')} onChange={setConfirmation} onToggle={() => setShow({ ...show, confirm: !show.confirm })} />
              {match && <span className={`stg-password-match ${password === confirmation ? 'is-match' : 'is-mismatch'}`} aria-live="polite">{password === confirmation ? 'Passwords match' : 'Passwords do not match'}</span>}
            </div>
            <div className="tm-settings-card__actions">
              <button type="submit" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" disabled={save.isPending}><BusyButton busy={save.isPending} idleLabel="Change password" busyLabel="Saving…" /></button>
            </div>
          </form>
        </article>
      </div>
    </div>
  );
}

function DevicesPanel({ devices }: { devices: Device[] }) {
  const client = useQueryClient();
  const [pending, setPending] = useState<Device | null>(null);
  const revoke = useMutation({
    mutationFn: async (device: Device) => api.post(`/physio/settings/devices/${device.id}/revoke`),
    onSuccess: async () => {
      setPending(null);
      toast({ title: 'Device signed out', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Something went wrong', status: 'danger' }),
  });

  return (
    <section className="tm-settings-sheet tm-settings-sheet--split tm-tab-section" aria-labelledby="settings-devices-heading">
      <header className="tm-settings-sheet__head">
        <h2 id="settings-devices-heading" className="tm-settings-sheet__title">Devices</h2>
        <p className="tm-settings-sheet__lede">{devices.length > 0 ? `${devices.length} active ${devices.length === 1 ? 'device' : 'devices'} — sign out devices you no longer use.` : 'Browsers and devices currently signed in to your account.'}</p>
      </header>
      {devices.length === 0 ? <p className="dev-empty">No active devices.</p> : (
        <ul className="dev-device-list">
          {devices.map((device) => (
            <li key={device.id} className="dev-device-row">
              <div className="dev-device-row__main">
                <div className="dev-device-row__label">
                  {device.label}
                  {device.is_current && <span className="dev-badge dev-badge--current">This device</span>}
                </div>
              </div>
              {device.is_revocable && (
                <div className="dev-device-row__action">
                  <button type="button" className="pcd-btn pcd-btn--danger-outline pcd-btn--section-edit" onClick={() => setPending(device)}><span className="pcd-btn__label">Log out</span></button>
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
      <ConfirmModal title="Sign out device?" subtitle={pending?.label} variant="alert" dialogId="physio-device-revoke" open={pending !== null} onClose={() => { if (!revoke.isPending) setPending(null); }} footer={
        <>
          <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setPending(null)}>Cancel</button>
          <button type="button" className="tm-btn tm-btn--danger" disabled={revoke.isPending} onClick={() => pending && revoke.mutate(pending)}><BusyButton busy={revoke.isPending} idleLabel="Log out" busyLabel="Signing out…" /></button>
        </>
      } />
    </section>
  );
}

function RemindersForm({ reminders }: { reminders: NonNullable<SettingsPayload['reminders']> }) {
  const [mode, setMode] = useState(reminders.mode);
  const [time, setTime] = useState(reminders.time);
  const [name, setName] = useState(reminders.display_name);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const save = useMutation({
    mutationFn: async () => api.put('/physio/settings/reminders', { formReminderMode: mode, formReminderTime: mode === 'fixed_time' ? time : null, formReminderDisplayName: name }),
    onSuccess: () => {
      setErrors({});
      toast({ title: 'Reminder settings saved', status: 'success' });
    },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });

  return (
    <section className="tm-settings-card appt-reminder-card tm-settings-card--compact" aria-labelledby="reminder-settings-heading">
      <header className="tm-settings-card__head"><h2 id="reminder-settings-heading" className="tm-settings-card__title">WhatsApp reminders</h2></header>
      <form className="tm-settings-card__body appt-reminder-fields" onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
        <div className="appt-reminder-field">
          <span id="reminder-timing-heading">When to send</span>
          <div className="appt-template-toggle appt-timing-block__toggle" role="radiogroup" aria-labelledby="reminder-timing-heading">
            <button type="button" role="radio" className={`appt-template-toggle__btn${mode === 'relative' ? ' is-selected' : ''}`} aria-checked={mode === 'relative'} onClick={() => setMode('relative')}>24 hours before</button>
            <button type="button" role="radio" className={`appt-template-toggle__btn${mode === 'fixed_time' ? ' is-selected' : ''}`} aria-checked={mode === 'fixed_time'} onClick={() => setMode('fixed_time')}>Fixed daily time</button>
          </div>
          {mode === 'fixed_time' && (
            <label className="appt-timing-block__time" htmlFor="reminder-time">
              <span>Daily send time</span>
              <input id="reminder-time" type="time" className="tm-input" required value={time} onChange={(event) => setTime(event.target.value)} aria-describedby="reminder-time-zone-hint" />
            </label>
          )}
          <span id="reminder-time-zone-hint" className="tm-hint">In your practice time zone: {reminders.timezone_label}</span>
          {fieldError(errors, 'formReminderTime') && <span className="tm-error" role="alert">{fieldError(errors, 'formReminderTime')}</span>}
        </div>
        <div className="appt-reminder-field">
          <label htmlFor="reminder-display-name" className="tm-label">Name on the message</label>
          <input id="reminder-display-name" className="tm-input" maxLength={255} autoComplete="name" value={name} onChange={(event) => setName(event.target.value)} />
        </div>
        <div className="appt-reminder-actions">
          <button id="save-reminder-settings" type="submit" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" disabled={save.isPending}><BusyButton busy={save.isPending} idleLabel="Save" busyLabel="Saving…" /></button>
        </div>
      </form>
    </section>
  );
}

function LibraryPanel({ enabled }: { enabled: boolean }) {
  const client = useQueryClient();
  const toggle = useMutation({
    mutationFn: async (next: boolean) => api.put('/physio/settings/library', { enabled: next }),
    onSuccess: async (_result, next) => {
      toast({ title: next ? 'Default exercise library turned on.' : 'Default exercise library turned off.', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Could not update the library', status: 'danger' }),
  });

  return (
    <div className="tm-settings-workspace">
      <div className="tm-settings-main tm-settings-main--narrow">
        <article className="tm-settings-card tm-settings-card--split">
          <header className="tm-settings-card__head">
            <h2 className="tm-settings-card__title">Exercise library</h2>
            <p className="tm-settings-card__subtitle">Choose which exercises appear when you assign them to patients.</p>
          </header>
          <div className="tm-settings-card__body">
            <div className="toggle-row stg-exercise-library__row">
              <div className="stg-exercise-library__copy">
                <p id="stg-default-library-label" className="toggle-title">Use the default exercise library</p>
                <p id="stg-default-library-help" className="field-help stg-exercise-library__help">Show the built-in exercises alongside your own.</p>
              </div>
              <label className="switch">
                <input type="checkbox" role="switch" aria-labelledby="stg-default-library-label" aria-describedby="stg-default-library-help" checked={enabled} disabled={toggle.isPending} onChange={(event) => toggle.mutate(event.target.checked)} />
                <span className="slider" />
              </label>
            </div>
          </div>
        </article>
        <article className="tm-settings-card tm-settings-card--split">
          <header className="tm-settings-card__head">
            <h2 className="tm-settings-card__title">How it works</h2>
            <p className="tm-settings-card__subtitle">What the switch changes, and what it never touches.</p>
          </header>
          <div className="tm-settings-card__body">
            <ul className="stg-exercise-library__facts">
              <li><span className="stg-exercise-library__fact-title">Switched off</span> Default exercises are hidden from your library and the assign picker, except ones you activate individually.</li>
              <li><span className="stg-exercise-library__fact-title">Never affected</span> Your own exercises and existing patient sessions.</li>
              <li><span className="stg-exercise-library__fact-title">Remembered</span> Exercises you deactivated one by one stay deactivated when you turn the library back on.</li>
            </ul>
            <div className="tm-settings-card__actions">
              <PanelLink to="/physio-dashboard/exercises" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit"><span className="pcd-btn__label">Open exercise library</span></PanelLink>
            </div>
          </div>
        </article>
      </div>
    </div>
  );
}

function CategoriesPanel() {
  const client = useQueryClient();
  const [type, setType] = useState<'income' | 'expense'>('income');
  const [showLocked, setShowLocked] = useState(false);
  const [draft, setDraft] = useState<{ id: string; name: string } | null>(null);
  const [pendingDelete, setPendingDelete] = useState<Category | null>(null);
  const [error, setError] = useState('');
  const categories = useQuery({
    queryKey: queryKeys.physio.settingsCategories(type),
    queryFn: async () => (await api.get<{ data: { rows: Category[] } }>(`/physio/settings/categories?type=${type}`)).data.data.rows,
  });
  const rows = categories.data ?? [];
  const custom = rows.filter((row) => !row.isSystem);
  const system = rows.filter((row) => row.isSystem);
  const preview = system.slice(0, 4);
  const overflow = system.slice(4);
  const save = useMutation({
    mutationFn: async () => draft?.id
      ? api.put(`/physio/settings/categories/${draft.id}`, { name: draft.name })
      : api.post('/physio/settings/categories', { name: draft?.name ?? '', type }),
    onSuccess: async () => {
      setDraft(null);
      setError('');
      toast({ title: draft?.id ? 'Category updated' : 'Category added', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsCategories(type) });
    },
    onError: (error) => setError(axiosFieldErrors(error).name || axiosMessage(error)),
  });
  const remove = useMutation({
    mutationFn: async (row: Category) => api.delete(`/physio/settings/categories/${row.id}`),
    onSuccess: async () => {
      setPendingDelete(null);
      toast({ title: 'Category deleted', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsCategories(type) });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Cannot be deleted — this category has transactions.', status: 'danger' }),
  });

  return (
    <div className="tm-settings-workspace">
      <div className="tm-settings-main">
        <div className="is-card is-categories-card">
          <div className="is-categories-card__header">
            <div>
              <h2 className="is-card-title">Categories</h2>
              <p className="is-categories-card__subtitle">Manage income and expense categories used in transactions.</p>
            </div>
            <div className="is-categories-card__actions">
              <select className="is-filters-popover__select" aria-label="Filter categories by type" value={type} onChange={(event) => { setType(event.target.value === 'expense' ? 'expense' : 'income'); setShowLocked(false); }}>
                <option value="income">Income</option>
                <option value="expense">Expense</option>
              </select>
              <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit pcd-btn--compact is-categories-card__add-btn" onClick={() => { setError(''); setDraft({ id: '', name: '' }); }}>
                <span className="pcd-btn__label">Add category</span>
              </button>
            </div>
          </div>
          <p className="is-table-scroll-hint">Swipe horizontally to see all columns</p>
          <div className="is-table-scroll">
            <table className="is-table is-categories-table">
              <thead><tr><th>Name</th><th>Type</th><th>Source</th><th className="is-categories-table__num">Transactions</th><th className="is-categories-table__actions">Actions</th></tr></thead>
              <tbody>
                {custom.map((row) => <CategoryRow key={row.id} row={row} type={type} onEdit={() => { setError(''); setDraft({ id: row.id, name: row.name }); }} onDelete={() => setPendingDelete(row)} />)}
                {preview.map((row) => <CategoryRow key={row.id} row={row} type={type} />)}
                {showLocked && overflow.map((row) => <CategoryRow key={row.id} row={row} type={type} />)}
              </tbody>
            </table>
          </div>
          {overflow.length > 0 && <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" onClick={() => setShowLocked((current) => !current)}><span className="pcd-btn__label">{showLocked ? 'Show fewer' : `Show ${overflow.length} more`}</span></button>}
        </div>
      </div>
      <FormModal title={draft?.id ? 'Edit category' : 'Add category'} dialogId="physio-category-form" open={draft !== null} locked={save.isPending} onClose={() => { if (!save.isPending) setDraft(null); }}>
        <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
          <Field id="category-name" label="Name" required error={error}>
            <input id="category-name" className="tm-input" required maxLength={100} value={draft?.name ?? ''} onChange={(event) => setDraft((current) => current ? { ...current, name: event.target.value } : current)} />
          </Field>
          <div className="tm-footer"><button type="submit" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" disabled={save.isPending}><BusyButton busy={save.isPending} idleLabel="Save category" busyLabel="Saving…" /></button></div>
        </form>
      </FormModal>
      <ConfirmModal title="Delete category?" variant="alert" dialogId="physio-category-delete" open={pendingDelete !== null} onClose={() => { if (!remove.isPending) setPendingDelete(null); }} footer={
        <>
          <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setPendingDelete(null)}>Cancel</button>
          <button type="button" className="tm-btn tm-btn--danger" disabled={remove.isPending} onClick={() => pendingDelete && remove.mutate(pendingDelete)}><BusyButton busy={remove.isPending} idleLabel="Delete" busyLabel="Deleting…" /></button>
        </>
      }>
        <p className="tm-confirm-text">Delete <strong>{pendingDelete?.name}</strong>?</p>
      </ConfirmModal>
    </div>
  );
}

function CategoryRow({ row, type, onEdit, onDelete }: { row: Category; type: string; onEdit?: () => void; onDelete?: () => void }) {
  const name = row.name.length > 40 ? `${row.name.slice(0, 40)}…` : row.name;
  return (
    <tr>
      <td className="is-categories-table__name" data-label="Name" title={row.name}>{name}</td>
      <td data-label="Type"><span className={`is-category-type-pill is-category-type-pill--${type}`}>{type === 'expense' ? 'Expense' : 'Income'}</span></td>
      <td data-label="Source">{row.isSystem ? <span className="is-category-source-pill is-category-source-pill--system">System</span> : <span className="is-category-source-pill is-category-source-pill--custom">Custom</span>}</td>
      <td className="is-categories-table__num" data-label="Transactions">{row.transactionCount.toLocaleString()}</td>
      <td className="is-categories-table__actions" data-label="Actions">
        {row.isSystem ? <span className="is-categories-table__locked">Locked</span> : (
          <div className="is-table-actions is-categories-table__action-btns">
            <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" onClick={onEdit}><span className="pcd-btn__label">Edit</span></button>
            <button type="button" className="pcd-btn pcd-btn--danger-outline pcd-btn--section-edit" onClick={onDelete}><span className="pcd-btn__label">Delete</span></button>
          </div>
        )}
      </td>
    </tr>
  );
}

function BookingPanel() {
  const booking = useQuery({
    queryKey: queryKeys.physio.settingsBooking,
    queryFn: async () => (await api.get<{ data: BookingPayload }>('/physio/settings/booking')).data.data,
  });
  const client = useQueryClient();
  const [form, setForm] = useState<BookingPayload | null>(null);
  const [blockOpen, setBlockOpen] = useState(false);
  const [resetOpen, setResetOpen] = useState(false);
  const [copied, setCopied] = useState(false);
  useEffect(() => { if (booking.data) setForm(booking.data); }, [booking.data]);
  const save = useMutation({
    mutationFn: async () => api.put('/physio/settings/booking', { form: form?.form, locations: form?.locations, hours: form?.hours }),
    onSuccess: async () => {
      toast({ title: 'Booking settings saved', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsBooking });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Could not save booking settings', status: 'danger' }),
  });
  const reset = useMutation({
    mutationFn: async () => api.post<{ data: { url: string; display: string } }>('/physio/settings/booking/link/reset'),
    onSuccess: async (response) => {
      setResetOpen(false);
      setForm((current) => current ? { ...current, link: response.data.data } : current);
      toast({ title: 'Booking link reset', status: 'success' });
    },
  });
  const addBlock = useMutation({
    mutationFn: async (body: { kind: string; start_date: string; end_date: string; label: string }) => api.post('/physio/settings/booking/blocks', body),
    onSuccess: async () => {
      setBlockOpen(false);
      toast({ title: 'Time off added', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsBooking });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Could not add time off', status: 'danger' }),
  });
  const removeBlock = useMutation({
    mutationFn: async (id: string) => api.delete(`/physio/settings/booking/blocks/${id}`),
    onSuccess: async () => {
      toast({ title: 'Time off removed', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsBooking });
    },
  });

  if (!form) return null;

  return (
    <div className="bkset">
      <header className="bkset__card-head">
        <h2 id="bkset-heading" className="bkset__card-title">Online appointments</h2>
        <span className="bkset__master">
          <label id="bkset-enabled-label" className="bkset__master-label" htmlFor="bkset-enabled">Accept bookings</label>
          <input id="bkset-enabled" className="bkset__switch bkset__switch--lg" type="checkbox" role="switch" checked={form.form.enabled} onChange={(event) => setForm({ ...form, form: { ...form.form, enabled: event.target.checked } })} />
        </span>
      </header>
      <div className="bkset__link-block">
        <div className="bkset__link-row">
          <span className="bkset__link" dir="ltr"><span className="bkset__link-url">{form.link.display}</span></span>
          <div className="bkset__link-buttons">
            <button type="button" className="bkset__text-btn" onClick={() => { void navigator.clipboard.writeText(form.link.url); setCopied(true); window.setTimeout(() => setCopied(false), 2000); }}>{copied ? 'Copied' : 'Copy'}</button>
            <a className="bkset__text-btn" href={form.link.url} target="_blank" rel="noopener noreferrer">Open</a>
            <button type="button" className="bkset__text-btn" onClick={() => setResetOpen(true)}>Reset link</button>
            <a className="bkset__text-btn" href="/api/physio/settings/booking/qr?format=png">PNG</a>
          </div>
        </div>
      </div>
      <div className="bkset__grid">
        {([
          ['new_duration_min', 'New patient (minutes)'],
          ['returning_duration_min', 'Returning patient (minutes)'],
          ['buffer_min', 'Buffer (minutes)'],
          ['min_notice_hours', 'Minimum notice (hours)'],
          ['horizon_days', 'Booking window (days)'],
          ['cancel_cutoff_hours', 'Cancel cutoff (hours)'],
          ['max_upcoming_per_phone', 'Upcoming bookings per patient'],
        ] as const).map(([key, label]) => (
          <label key={key} className="tm-field">
            <span className="tm-label">{label}</span>
            <input className="tm-input" type="number" required value={form.form[key]} onChange={(event) => setForm({ ...form, form: { ...form.form, [key]: Number(event.target.value) } })} />
          </label>
        ))}
        <label className="tm-check"><input type="checkbox" checked={form.form.notify_email} onChange={(event) => setForm({ ...form, form: { ...form.form, notify_email: event.target.checked } })} /> Email me when a patient books</label>
      </div>
      {form.locations.map((location) => (
        <section key={location.id} className="bkset__location">
          <header className="bkset__card-head">
            <h3 className="bkset__card-title">{location.name}</h3>
            <label className="tm-check"><input type="checkbox" checked={location.offered} onChange={(event) => setForm({ ...form, locations: form.locations.map((row) => row.id === location.id ? { ...row, offered: event.target.checked } : row) })} /> Offered</label>
          </header>
          <label className="tm-field">
            <span className="tm-label">Capacity</span>
            <input className="tm-input" type="number" min={1} value={location.capacity} onChange={(event) => setForm({ ...form, locations: form.locations.map((row) => row.id === location.id ? { ...row, capacity: Number(event.target.value) } : row) })} />
          </label>
          {WEEKDAYS.map(([day, label]) => (
            <div key={day} className="bkset__day">
              <span>{label}</span>
              {(form.hours[location.id]?.[day] ?? []).map((range, index) => (
                <span key={`${day}-${index}`} className="bkset__range">
                  <input type="time" value={range.start} onChange={(event) => updateRange(location.id, day, index, 'start', event.target.value)} />
                  <input type="time" value={range.end} onChange={(event) => updateRange(location.id, day, index, 'end', event.target.value)} />
                </span>
              ))}
              <button type="button" className="bkset__text-btn" onClick={() => updateHours(location.id, day, [...(form.hours[location.id]?.[day] ?? []), { start: '09:00', end: '17:00' }])}>Add hours</button>
            </div>
          ))}
        </section>
      ))}
      <div className="bkset__blocks">
        <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" onClick={() => setBlockOpen(true)}><span className="pcd-btn__label">Add time off</span></button>
        <ul>
          {form.blocks.map((block) => (
            <li key={block.id} className="bkset__block">
              <span>{[block.start_date, block.end_date].filter(Boolean).join(' – ')} {block.label}</span>
              <button type="button" className="bkset__text-btn" onClick={() => removeBlock.mutate(block.id)}>Remove</button>
            </li>
          ))}
        </ul>
      </div>
      <div id="bkset-savebar" className="bkset__savebar">
        <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" disabled={save.isPending} onClick={() => save.mutate()}><BusyButton busy={save.isPending} idleLabel="Save changes" busyLabel="Saving…" /></button>
      </div>
      <ConfirmModal title="Reset booking link?" subtitle="The current link will stop working." variant="alert" dialogId="physio-booking-reset" open={resetOpen} onClose={() => setResetOpen(false)} footer={
        <>
          <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setResetOpen(false)}>Cancel</button>
          <button type="button" className="tm-btn tm-btn--danger" disabled={reset.isPending} onClick={() => reset.mutate()}><BusyButton busy={reset.isPending} idleLabel="Reset link" busyLabel="Resetting…" /></button>
        </>
      } />
      <FormModal title="Add time off" dialogId="physio-booking-block" open={blockOpen} locked={addBlock.isPending} onClose={() => { if (!addBlock.isPending) setBlockOpen(false); }}>
        <form className="tm-form-body" onSubmit={(event) => {
          event.preventDefault();
          if (!event.currentTarget.reportValidity()) return;
          const data = new FormData(event.currentTarget);
          addBlock.mutate({ kind: 'full_day', start_date: String(data.get('start_date') ?? ''), end_date: String(data.get('end_date') ?? ''), label: String(data.get('label') ?? '') });
        }}>
          <Field id="block-start" label="Start date" required><input id="block-start" name="start_date" type="date" className="tm-input" required /></Field>
          <Field id="block-end" label="End date"><input id="block-end" name="end_date" type="date" className="tm-input" /></Field>
          <Field id="block-label" label="Label"><input id="block-label" name="label" className="tm-input" maxLength={120} /></Field>
          <div className="tm-footer"><button type="submit" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" disabled={addBlock.isPending}><BusyButton busy={addBlock.isPending} idleLabel="Add time off" busyLabel="Saving…" /></button></div>
        </form>
      </FormModal>
    </div>
  );

  function updateHours(locationId: string, day: string, ranges: { start: string; end: string }[]) {
    setForm((current) => {
      if (!current) return current;
      return { ...current, hours: { ...current.hours, [locationId]: { ...current.hours[locationId], [day]: ranges } } };
    });
  }

  function updateRange(locationId: string, day: string, index: number, edge: 'start' | 'end', value: string) {
    if (!form) return;
    const ranges = [...(form.hours[locationId]?.[day] ?? [])];
    ranges[index] = { ...ranges[index], [edge]: value };
    updateHours(locationId, day, ranges);
  }
}

function Field({ id, label, required, error, children }: { id: string; label: string; required?: boolean; error?: string; children: ReactNode }) {
  return (
    <div className="tm-field">
      <label htmlFor={id} className="tm-label">{label}{required && <> <span className="tm-required">*</span></>}</label>
      {children}
      {error && <span className="tm-error" role="alert">{error}</span>}
    </div>
  );
}

function PasswordField({ id, label, value, shown, error, hint, minLength, autoComplete, onChange, onToggle }: { id: string; label: string; value: string; shown: boolean; error: string; hint?: string; minLength?: number; autoComplete: string; onChange: (value: string) => void; onToggle: () => void }) {
  return (
    <div className="tm-field">
      <label htmlFor={id} className="tm-label">{label} <span className="tm-required">*</span></label>
      <div className="tm-input-wrap">
        <input id={id} type={shown ? 'text' : 'password'} className={`tm-input tm-input--password${error ? ' is-invalid' : ''}`} required minLength={minLength} autoComplete={autoComplete} value={value} onChange={(event) => onChange(event.target.value)} />
        <button type="button" className="tm-input-toggle" aria-label={shown ? 'Hide password' : 'Show password'} aria-pressed={shown} onClick={onToggle}>
          {shown ? <EyeSlashIcon width={18} height={18} /> : <EyeIcon width={18} height={18} />}
        </button>
      </div>
      {hint && <span className="tm-hint stg-password-hint">{hint}</span>}
      {error && <span className="tm-error" role="alert">{error}</span>}
    </div>
  );
}
