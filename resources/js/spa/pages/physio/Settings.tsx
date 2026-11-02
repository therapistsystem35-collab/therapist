import { Checkbox } from '../../components/form/Checkbox';
import { Select } from '../../components/form/Select';
import { Input } from '../../components/form/Input';
import { Button } from '../../components/ui/Button';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';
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
  usePageMeta({ title: 'Settings' });

  if (!settings.data) {
    return (
      <Page>
        <PageHeader title="Settings" subtitle="Manage your profile, appointments, exercise library, categories and security." />
      </Page>
    );
  }

  return (
    <Page>
      <PageHeader title="Settings" subtitle="Manage your profile, appointments, exercise library, categories and security." />
      <SettingsBody payload={settings.data} />
    </Page>
  );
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
    <div>
      <header>
        <div>
          <h1>Settings</h1>
          <p>Manage your profile, appointments, exercise library, categories and security.</p>
        </div>
      </header>
      <div>
        <nav ref={tabsRef} role="tablist" aria-label="Settings sections" onKeyDown={onTabKeydown}>
          {payload.tabs.map((tab) => {
            const Icon = ICONS[tab.key] ?? UserCircleIcon;
            const selected = active === tab.key;
            return (
              <Button variant="secondary"
                key={tab.key}
                type="button"
                role="tab"
                id={`settings-tab-${tab.key}`}

                aria-selected={selected}
                tabIndex={selected ? 0 : -1}
                onClick={() => setTab(tab.key)}
              >
                <span aria-hidden="true"><Icon /></span>
                <span>
                  <span>{tab.label}</span>
                  <span>{tab.hint}</span>
                </span>
              </Button>
            );
          })}
          <span ref={indicatorRef} aria-hidden="true" />
        </nav>
        <div role="tabpanel" data-tab={active} aria-labelledby={`settings-tab-${active}`}>
          {active === 'security' && (
            <div>
              <PasswordForm />
            </div>
          )}
          {active === 'reminders' && payload.reminders && (
            <div>
              <RemindersForm reminders={payload.reminders} />
            </div>
          )}
          {active === 'practice' && (
            <div>
              <LocationsPanel locations={payload.locations} reminders={payload.reminders_enabled} countries={payload.phone_countries} />
            </div>
          )}
          {active === 'booking' && payload.booking_enabled && (
            <div>
              <BookingPanel />
            </div>
          )}
          {(active === 'profile' || active === 'practice' || active === 'security') && (
            <div>
              <div>
                {active === 'profile' && <ProfileForm payload={payload} />}
                {active === 'practice' && <PracticeForm payload={payload} />}
                {active === 'security' && <DevicesPanel devices={payload.devices} />}
              </div>
            </div>
          )}
          {active === 'exercises' && (
            <div>
              <LibraryPanel enabled={payload.library_enabled} />
            </div>
          )}
          {active === 'categories' && (
            <div>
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
    <section aria-labelledby="settings-profile-heading">
      <header>
        <h2 id="settings-profile-heading">Profile</h2>
        <p>Name and contact details used on patient records and reminders.</p>
      </header>
      <div>
        <div>
          <span><span>Photo</span></span>
          <div>
            {payload.photo_url ? (
              <span><img src={payload.photo_url} alt="" width={80} height={80} /></span>
            ) : (
              <label htmlFor="pph-input"><span>{payload.initials}</span></label>
            )}
            <div>
              <div>
                <label>
                  <span>{photo.isPending ? 'Saving…' : payload.photo_url ? 'Change photo' : 'Upload photo'}</span>
                  <Input id="pph-input" type="file" accept="image/jpeg,image/png,image/webp" onChange={(event) => { const file = event.target.files?.[0]; if (file) photo.mutate(file); event.target.value = ''; }} />
                </label>
                {payload.photo_url && (
                  <Button variant="secondary" type="button" onClick={() => removePhoto.mutate()} disabled={removePhoto.isPending}>Remove</Button>
                )}
              </div>
              <span>JPEG, PNG or WebP, up to 10 MB. Saved automatically.</span>
            </div>
          </div>
        </div>
      </div>
      <form onSubmit={submit}>
        <div>
          <p>Personal details</p>
          <div>
            <Field id="profile-first-name" label="First name" required error={fieldError(errors, 'first_name')}>
              <Input id="profile-first-name" required maxLength={100} autoComplete="given-name" value={profile.first_name} onChange={(event) => setProfile({ ...profile, first_name: event.target.value })} />
            </Field>
            <Field id="profile-middle-name" label="Middle name" error={fieldError(errors, 'middle_name')}>
              <Input id="profile-middle-name" maxLength={100} autoComplete="additional-name" value={profile.middle_name} onChange={(event) => setProfile({ ...profile, middle_name: event.target.value })} />
            </Field>
            <Field id="profile-last-name" label="Last name" required error={fieldError(errors, 'last_name')}>
              <Input id="profile-last-name" required maxLength={100} autoComplete="family-name" value={profile.last_name} onChange={(event) => setProfile({ ...profile, last_name: event.target.value })} />
            </Field>
            <Field id="profile-gender" label="Gender" required error={fieldError(errors, 'gender')}>
              <Select id="profile-gender" required value={profile.gender} onChange={(event) => setProfile({ ...profile, gender: event.target.value })}>
                <option value="">Select gender</option>
                <option value="male">Male</option>
                <option value="female">Female</option>
              </Select>
            </Field>
          </div>
        </div>
        <div>
          <p>Contact information</p>
          <div>
            <Field id="profile-email" label="Email" required error={fieldError(errors, 'email')}>
              <Input id="profile-email" type="email" required maxLength={255} autoComplete="email" value={profile.email} onChange={(event) => setProfile({ ...profile, email: event.target.value })} />
            </Field>
            <Field id="profile-phone" label="Phone" required error={fieldError(errors, 'phone')}>
              <PhoneCountryInput id="profile-phone" name="phone" options={payload.phone_countries} value={profile.phone} blurSync errorKey="phone" error={fieldError(errors, 'phone')} onChange={(phone) => setProfile({ ...profile, phone })} />
            </Field>
          </div>
        </div>
        <div>
          <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">Save changes</Button>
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
      <section aria-labelledby="settings-currency-heading">
        <header>
          <h2 id="settings-currency-heading">Currency</h2>
          <p>Used to convert USD amounts to Lebanese pounds.</p>
        </header>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) saveRate.mutate(); }}>
          <div>
            <label htmlFor="settings-lbp-rate">LBP rate <span>*</span></label>
            <div>
              <div>
                <span aria-hidden="true">1 USD =</span>
                <Input id="settings-lbp-rate" required inputMode="numeric" placeholder="e.g. 89,500" value={rate} onChange={(event) => setRate(event.target.value)} />
                <span aria-hidden="true">L.L</span>
              </div>
              <Button variant="primary" type="submit" disabled={saveRate.isPending} busy={saveRate.isPending} busyLabel="Saving…">Save rate</Button>
            </div>
            {rateError && <span role="alert">{rateError}</span>}
          </div>
        </form>
      </section>
      <section aria-labelledby="settings-timezone-heading">
        <header>
          <h2 id="settings-timezone-heading">Time zone</h2>
          <p>Sets when reminders are sent.</p>
        </header>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) saveZone.mutate(); }}>
          <div>
            <label htmlFor="settings-timezone">Practice time zone <span>*</span></label>
            <div>
              <div>
                <Select id="settings-timezone" required value={timezone} onChange={(event) => setTimezone(event.target.value)}>
                  {Object.entries(payload.timezones).map(([id, label]) => <option key={id} value={id}>{label}</option>)}
                </Select>
              </div>
              <Button variant="primary" type="submit" disabled={saveZone.isPending} busy={saveZone.isPending} busyLabel="Saving…">Save time zone</Button>
            </div>
            {zoneError && <span role="alert">{zoneError}</span>}
            <p>Appointments and reminders are scheduled in this zone. Changing it never moves existing appointments.</p>
          </div>
        </form>
      </section>
      {payload.storage && (
        <section aria-labelledby="settings-storage-heading">
          <header>
            <h2 id="settings-storage-heading">Storage</h2>
            <p>Patient files and documents uploaded to your account.</p>
          </header>
          <div>
            <div>
              <div>
                <div>
                  <span>{payload.storage.used_label}</span>
                  <span>{payload.storage.used_percent}%</span>
                </div>
                <div>
                  <div style={{ width: `${payload.storage.used_percent}%` }} />
                </div>
              </div>
              <div><span>{payload.storage.status.toUpperCase()}</span></div>
            </div>
            <div>
              <div><p>Used</p><p>{payload.storage.used_compact}</p></div>
              <div><p>Files</p><p>{payload.storage.file_count.toLocaleString()}</p></div>
              <div><p>Remaining</p><p>{payload.storage.remaining_label}</p></div>
            </div>
            {payload.storage.status === 'warning' && <div>You are approaching your storage limit. Contact your administrator to increase your quota.</div>}
            {payload.storage.status === 'full' && <div>Your storage is full. New file uploads are blocked. Contact your administrator to increase your quota.</div>}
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
    <div>
      <header>
        <div>
          <h2>Clinic locations</h2>
          {reminders && <p>The default location&apos;s address, phone and map link are included in patient reminders.</p>}
        </div>
        <Button variant="primary" type="button" onClick={() => { setDraft(empty); setErrors({}); setOpen(true); }}>
          <span>Add location</span>
        </Button>
      </header>
      <div>
        {locations.length === 0 ? (
          <EmptyState title="No clinic locations yet" icon={MapPinIcon} actions={<Button variant="secondary" type="button" onClick={() => { setDraft(empty); setOpen(true); }}><span>Add location</span></Button>} />
        ) : (
          <ul>
            {locations.map((location) => (
              <li key={location.id}>
                <div>
                  <div>
                    <h3>{location.name}</h3>
                    {location.is_default && <span>Default</span>}
                  </div>
                  <dl>
                    <div><dt>Address</dt><dd className={location.address ? undefined : 'is-unset'}>{location.address || 'Not set'}</dd></div>
                    <div><dt>Phone</dt><dd className={location.phone ? undefined : 'is-unset'}>{location.phone || 'Not set'}</dd></div>
                    {location.map_url && <div><dt>Map</dt><dd><a href={location.map_url} target="_blank" rel="noopener noreferrer"><MapPinIcon aria-hidden="true" />View on map</a></dd></div>}
                  </dl>
                </div>
                <div>
                  {!location.is_default && <Button variant="secondary" type="button" onClick={() => makeDefault.mutate(location)}><span>Set default</span></Button>}
                  <Button variant="secondary" type="button" onClick={() => { setDraft(location); setErrors({}); setOpen(true); }}><span>Edit</span></Button>
                  <Button variant="danger" type="button" onClick={() => setPendingDelete(location)}><span>Delete</span></Button>
                </div>
              </li>
            ))}
          </ul>
        )}
      </div>
      <FormModal title={draft.id ? 'Edit location' : 'Add location'} subtitle="Used for clinic appointments." dialogId="physio-location-form" open={open} locked={save.isPending} onClose={() => { if (!save.isPending) setOpen(false); }}>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
          <Field id="location-name" label="Location name" required error={fieldError(errors, 'name')}>
            <Input id="location-name" required minLength={2} maxLength={120} value={draft.name} onChange={(event) => setDraft({ ...draft, name: event.target.value })} />
          </Field>
          <Field id="location-address" label="Address" error={fieldError(errors, 'address')}>
            <Input id="location-address" maxLength={500} value={draft.address} onChange={(event) => setDraft({ ...draft, address: event.target.value })} />
          </Field>
          <Field id="location-phone" label="Phone" error={fieldError(errors, 'phone')}>
            <PhoneCountryInput id="location-phone" options={countries} value={draft.phone} error={fieldError(errors, 'phone')} onChange={(phone) => setDraft({ ...draft, phone })} />
          </Field>
          <Field id="location-maps" label="Google Maps link" error={fieldError(errors, 'maps_url')}>
            <Input id="location-maps" type="url" maxLength={2048} value={draft.maps_url} onChange={(event) => setDraft({ ...draft, maps_url: event.target.value })} onBlur={async () => {
              if (!draft.maps_url) return;
              const response = await api.post<{ data: { pin: { latitude: string; longitude: string } | null } }>('/physio/settings/locations/pin', { maps_url: draft.maps_url });
              const pin = response.data.data.pin;
              if (pin) setDraft((current) => ({ ...current, latitude: pin.latitude, longitude: pin.longitude }));
            }} />
          </Field>
          <label><Checkbox checked={draft.is_default} onChange={(event) => setDraft({ ...draft, is_default: event.target.checked })} /> Default location</label>
          <div>
            <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">Save location</Button>
          </div>
        </form>
      </FormModal>
      <ConfirmModal title="Delete location?" subtitle="This only works when the location is safe to remove." variant="alert" dialogId="physio-location-delete" open={pendingDelete !== null} onClose={() => { if (!remove.isPending) setPendingDelete(null); }}  onConfirm={() => pendingDelete && remove.mutate(pendingDelete)} confirmLabel="Delete location" busy={remove.isPending} busyLabel="Deleting…" confirmDisabled={remove.isPending}>
        <p>Delete <strong>{pendingDelete?.name}</strong>? Existing guard rails will block deletion if it is the last, default, or has future appointments.</p>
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
    <div>
      <div>
        <article>
          <header>
            <h2>Change password</h2>
            <p>Update your password to keep your account secure.</p>
          </header>
          <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
            <div>
              <PasswordField id="current-password" label="Current password" autoComplete="current-password" value={current} shown={show.current} error={fieldError(errors, 'current_password')} onChange={setCurrent} onToggle={() => setShow({ ...show, current: !show.current })} />
              <PasswordField id="new-password" label="New password" autoComplete="new-password" value={password} shown={show.next} minLength={8} hint="At least 8 characters" error={fieldError(errors, 'password')} onChange={setPassword} onToggle={() => setShow({ ...show, next: !show.next })} />
              <PasswordField id="confirm-password" label="Confirm password" autoComplete="new-password" value={confirmation} shown={show.confirm} error={fieldError(errors, 'password_confirmation')} onChange={setConfirmation} onToggle={() => setShow({ ...show, confirm: !show.confirm })} />
              {match && <span aria-live="polite">{password === confirmation ? 'Passwords match' : 'Passwords do not match'}</span>}
            </div>
            <div>
              <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">Change password</Button>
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
    <section aria-labelledby="settings-devices-heading">
      <header>
        <h2 id="settings-devices-heading">Devices</h2>
        <p>{devices.length > 0 ? `${devices.length} active ${devices.length === 1 ? 'device' : 'devices'} — sign out devices you no longer use.` : 'Browsers and devices currently signed in to your account.'}</p>
      </header>
      {devices.length === 0 ? <p>No active devices.</p> : (
        <ul>
          {devices.map((device) => (
            <li key={device.id}>
              <div>
                <div>
                  {device.label}
                  {device.is_current && <span>This device</span>}
                </div>
              </div>
              {device.is_revocable && (
                <div>
                  <Button variant="danger" type="button" onClick={() => setPending(device)}><span>Log out</span></Button>
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
      <ConfirmModal title="Sign out device?" subtitle={pending?.label} variant="alert" dialogId="physio-device-revoke" open={pending !== null} onClose={() => { if (!revoke.isPending) setPending(null); }}  onConfirm={() => pending && revoke.mutate(pending)} confirmLabel="Log out" busy={revoke.isPending} busyLabel="Signing out…" confirmDisabled={revoke.isPending} />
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
    <section aria-labelledby="reminder-settings-heading">
      <header><h2 id="reminder-settings-heading">WhatsApp reminders</h2></header>
      <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
        <div>
          <span id="reminder-timing-heading">When to send</span>
          <div role="radiogroup" aria-labelledby="reminder-timing-heading">
            <Button variant="secondary" type="button" role="radio" aria-checked={mode === 'relative'} onClick={() => setMode('relative')}>24 hours before</Button>
            <Button variant="secondary" type="button" role="radio" aria-checked={mode === 'fixed_time'} onClick={() => setMode('fixed_time')}>Fixed daily time</Button>
          </div>
          {mode === 'fixed_time' && (
            <label htmlFor="reminder-time">
              <span>Daily send time</span>
              <Input id="reminder-time" type="time" required value={time} onChange={(event) => setTime(event.target.value)} aria-describedby="reminder-time-zone-hint" />
            </label>
          )}
          <span id="reminder-time-zone-hint">In your practice time zone: {reminders.timezone_label}</span>
          {fieldError(errors, 'formReminderTime') && <span role="alert">{fieldError(errors, 'formReminderTime')}</span>}
        </div>
        <div>
          <label htmlFor="reminder-display-name">Name on the message</label>
          <Input id="reminder-display-name" maxLength={255} autoComplete="name" value={name} onChange={(event) => setName(event.target.value)} />
        </div>
        <div>
          <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">Save</Button>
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
    <div>
      <div>
        <article>
          <header>
            <h2>Exercise library</h2>
            <p>Choose which exercises appear when you assign them to patients.</p>
          </header>
          <div>
            <div>
              <div>
                <p id="stg-default-library-label">Use the default exercise library</p>
                <p id="stg-default-library-help">Show the built-in exercises alongside your own.</p>
              </div>
              <label>
                <Checkbox role="switch" aria-labelledby="stg-default-library-label" aria-describedby="stg-default-library-help" checked={enabled} disabled={toggle.isPending} onChange={(event) => toggle.mutate(event.target.checked)} />
                <span />
              </label>
            </div>
          </div>
        </article>
        <article>
          <header>
            <h2>How it works</h2>
            <p>What the switch changes, and what it never touches.</p>
          </header>
          <div>
            <ul>
              <li><span>Switched off</span> Default exercises are hidden from your library and the assign picker, except ones you activate individually.</li>
              <li><span>Never affected</span> Your own exercises and existing patient sessions.</li>
              <li><span>Remembered</span> Exercises you deactivated one by one stay deactivated when you turn the library back on.</li>
            </ul>
            <div>
              <PanelLink to="/physio-dashboard/exercises"><span>Open exercise library</span></PanelLink>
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
    <div>
      <div>
        <div>
          <div>
            <div>
              <h2>Categories</h2>
              <p>Manage income and expense categories used in transactions.</p>
            </div>
            <div>
              <Select aria-label="Filter categories by type" value={type} onChange={(event) => { setType(event.target.value === 'expense' ? 'expense' : 'income'); setShowLocked(false); }}>
                <option value="income">Income</option>
                <option value="expense">Expense</option>
              </Select>
              <Button variant="secondary" type="button" onClick={() => { setError(''); setDraft({ id: '', name: '' }); }}>
                <span>Add category</span>
              </Button>
            </div>
          </div>
          <p>Swipe horizontally to see all columns</p>
          <div>
            <table>
              <thead><tr><th>Name</th><th>Type</th><th>Source</th><th>Transactions</th><th>Actions</th></tr></thead>
              <tbody>
                {custom.map((row) => <CategoryRow key={row.id} row={row} type={type} onEdit={() => { setError(''); setDraft({ id: row.id, name: row.name }); }} onDelete={() => setPendingDelete(row)} />)}
                {preview.map((row) => <CategoryRow key={row.id} row={row} type={type} />)}
                {showLocked && overflow.map((row) => <CategoryRow key={row.id} row={row} type={type} />)}
              </tbody>
            </table>
          </div>
          {overflow.length > 0 && <Button variant="secondary" type="button" onClick={() => setShowLocked((current) => !current)}><span>{showLocked ? 'Show fewer' : `Show ${overflow.length} more`}</span></Button>}
        </div>
      </div>
      <FormModal title={draft?.id ? 'Edit category' : 'Add category'} dialogId="physio-category-form" open={draft !== null} locked={save.isPending} onClose={() => { if (!save.isPending) setDraft(null); }}>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
          <Field id="category-name" label="Name" required error={error}>
            <Input id="category-name" required maxLength={100} value={draft?.name ?? ''} onChange={(event) => setDraft((current) => current ? { ...current, name: event.target.value } : current)} />
          </Field>
          <div><Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">Save category</Button></div>
        </form>
      </FormModal>
      <ConfirmModal title="Delete category?" variant="alert" dialogId="physio-category-delete" open={pendingDelete !== null} onClose={() => { if (!remove.isPending) setPendingDelete(null); }}  onConfirm={() => pendingDelete && remove.mutate(pendingDelete)} confirmLabel="Delete" busy={remove.isPending} busyLabel="Deleting…" confirmDisabled={remove.isPending}>
        <p>Delete <strong>{pendingDelete?.name}</strong>?</p>
      </ConfirmModal>
    </div>
  
  );
}

function CategoryRow({ row, type, onEdit, onDelete }: { row: Category; type: string; onEdit?: () => void; onDelete?: () => void }) {
  const name = row.name.length > 40 ? `${row.name.slice(0, 40)}…` : row.name;
  return (
    <tr>
      <td data-label="Name" title={row.name}>{name}</td>
      <td data-label="Type"><span>{type === 'expense' ? 'Expense' : 'Income'}</span></td>
      <td data-label="Source">{row.isSystem ? <span>System</span> : <span>Custom</span>}</td>
      <td data-label="Transactions">{row.transactionCount.toLocaleString()}</td>
      <td data-label="Actions">
        {row.isSystem ? <span>Locked</span> : (
          <div>
            <Button variant="secondary" type="button" onClick={onEdit}><span>Edit</span></Button>
            <Button variant="danger" type="button" onClick={onDelete}><span>Delete</span></Button>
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
    <div>
      <header>
        <h2 id="bkset-heading">Online appointments</h2>
        <span>
          <label id="bkset-enabled-label" htmlFor="bkset-enabled">Accept bookings</label>
          <Checkbox id="bkset-enabled" role="switch" checked={form.form.enabled} onChange={(event) => setForm({ ...form, form: { ...form.form, enabled: event.target.checked } })} />
        </span>
      </header>
      <div>
        <div>
          <span dir="ltr"><span>{form.link.display}</span></span>
          <div>
            <Button variant="secondary" type="button" onClick={() => { void navigator.clipboard.writeText(form.link.url); setCopied(true); window.setTimeout(() => setCopied(false), 2000); }}>{copied ? 'Copied' : 'Copy'}</Button>
            <a href={form.link.url} target="_blank" rel="noopener noreferrer">Open</a>
            <Button variant="secondary" type="button" onClick={() => setResetOpen(true)}>Reset link</Button>
            <a href="/api/physio/settings/booking/qr?format=png">PNG</a>
          </div>
        </div>
      </div>
      <div>
        {([
          ['new_duration_min', 'New patient (minutes)'],
          ['returning_duration_min', 'Returning patient (minutes)'],
          ['buffer_min', 'Buffer (minutes)'],
          ['min_notice_hours', 'Minimum notice (hours)'],
          ['horizon_days', 'Booking window (days)'],
          ['cancel_cutoff_hours', 'Cancel cutoff (hours)'],
          ['max_upcoming_per_phone', 'Upcoming bookings per patient'],
        ] as const).map(([key, label]) => (
          <label key={key}>
            <span>{label}</span>
            <Input type="number" required value={form.form[key]} onChange={(event) => setForm({ ...form, form: { ...form.form, [key]: Number(event.target.value) } })} />
          </label>
        ))}
        <label><Checkbox checked={form.form.notify_email} onChange={(event) => setForm({ ...form, form: { ...form.form, notify_email: event.target.checked } })} /> Email me when a patient books</label>
      </div>
      {form.locations.map((location) => (
        <section key={location.id}>
          <header>
            <h3>{location.name}</h3>
            <label><Checkbox checked={location.offered} onChange={(event) => setForm({ ...form, locations: form.locations.map((row) => row.id === location.id ? { ...row, offered: event.target.checked } : row) })} /> Offered</label>
          </header>
          <label>
            <span>Capacity</span>
            <Input type="number" min={1} value={location.capacity} onChange={(event) => setForm({ ...form, locations: form.locations.map((row) => row.id === location.id ? { ...row, capacity: Number(event.target.value) } : row) })} />
          </label>
          {WEEKDAYS.map(([day, label]) => (
            <div key={day}>
              <span>{label}</span>
              {(form.hours[location.id]?.[day] ?? []).map((range, index) => (
                <span key={`${day}-${index}`}>
                  <Input type="time" value={range.start} onChange={(event) => updateRange(location.id, day, index, 'start', event.target.value)} />
                  <Input type="time" value={range.end} onChange={(event) => updateRange(location.id, day, index, 'end', event.target.value)} />
                </span>
              ))}
              <Button variant="secondary" type="button" onClick={() => updateHours(location.id, day, [...(form.hours[location.id]?.[day] ?? []), { start: '09:00', end: '17:00' }])}>Add hours</Button>
            </div>
          ))}
        </section>
      ))}
      <div>
        <Button variant="secondary" type="button" onClick={() => setBlockOpen(true)}><span>Add time off</span></Button>
        <ul>
          {form.blocks.map((block) => (
            <li key={block.id}>
              <span>{[block.start_date, block.end_date].filter(Boolean).join(' – ')} {block.label}</span>
              <Button variant="secondary" type="button" onClick={() => removeBlock.mutate(block.id)}>Remove</Button>
            </li>
          ))}
        </ul>
      </div>
      <div id="bkset-savebar">
        <Button variant="primary" type="button" disabled={save.isPending} onClick={() => save.mutate()} busy={save.isPending} busyLabel="Saving…">Save changes</Button>
      </div>
      <ConfirmModal title="Reset booking link?" subtitle="The current link will stop working." variant="alert" dialogId="physio-booking-reset" open={resetOpen} onClose={() => setResetOpen(false)}  onConfirm={() => reset.mutate()} confirmLabel="Reset link" busy={reset.isPending} busyLabel="Resetting…" confirmDisabled={reset.isPending} />
      <FormModal title="Add time off" dialogId="physio-booking-block" open={blockOpen} locked={addBlock.isPending} onClose={() => { if (!addBlock.isPending) setBlockOpen(false); }}>
        <form onSubmit={(event) => {
          event.preventDefault();
          if (!event.currentTarget.reportValidity()) return;
          const data = new FormData(event.currentTarget);
          addBlock.mutate({ kind: 'full_day', start_date: String(data.get('start_date') ?? ''), end_date: String(data.get('end_date') ?? ''), label: String(data.get('label') ?? '') });
        }}>
          <Field id="block-start" label="Start date" required><Input id="block-start" name="start_date" type="date" required /></Field>
          <Field id="block-end" label="End date"><Input id="block-end" name="end_date" type="date" /></Field>
          <Field id="block-label" label="Label"><Input id="block-label" name="label" maxLength={120} /></Field>
          <div><Button variant="primary" type="submit" disabled={addBlock.isPending} busy={addBlock.isPending} busyLabel="Saving…">Add time off</Button></div>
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
    <div>
      <label htmlFor={id}>{label}{required && <> <span>*</span></>}</label>
      {children}
      {error && <span role="alert">{error}</span>}
    </div>
  
  );
}

function PasswordField({ id, label, value, shown, error, hint, minLength, autoComplete, onChange, onToggle }: { id: string; label: string; value: string; shown: boolean; error: string; hint?: string; minLength?: number; autoComplete: string; onChange: (value: string) => void; onToggle: () => void }) {
  return (
    <div>
      <label htmlFor={id}>{label} <span>*</span></label>
      <div>
        <Input id={id} type={shown ? 'text' : 'password'} required minLength={minLength} autoComplete={autoComplete} value={value} onChange={(event) => onChange(event.target.value)} />
        <Button variant="secondary" type="button" aria-label={shown ? 'Hide password' : 'Show password'} aria-pressed={shown} onClick={onToggle}>
          {shown ? <EyeSlashIcon width={18} height={18} /> : <EyeIcon width={18} height={18} />}
        </Button>
      </div>
      {hint && <span>{hint}</span>}
      {error && <span role="alert">{error}</span>}
    </div>
  
  );
}
