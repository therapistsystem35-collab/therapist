import { Component, useMemo, useState, type ErrorInfo, type ReactNode } from 'react';
import { InboxIcon, MagnifyingGlassIcon } from '@heroicons/react/24/outline';
import type { ChartConfiguration } from 'chart.js';

import { FormModal } from '../../components/modal/FormModal';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { DraftRestoredNote } from '../../components/modal/DraftRestoredNote';
import { SettingsSaveConfirmModal } from '../../components/modal/SettingsSaveConfirmModal';
import { SettingsPasswordConfirmModal } from '../../components/modal/SettingsPasswordConfirmModal';
import { DevicesRevokeConfirmModal } from '../../components/modal/DevicesRevokeConfirmModal';
import { Button } from '../../components/ui/Button';
import { BrandMark } from '../../components/loading/BrandMark';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { TableOverlay } from '../../components/loading/TableOverlay';
import { UploadProgress } from '../../components/loading/UploadProgress';
import { StatGridSkeleton } from '../../components/loading/StatGridSkeleton';
import { HeartbeatLoader } from '../../components/loading/HeartbeatLoader';
import { LogoLoader } from '../../components/loading/LogoLoader';
import { EmptyState } from '../../components/ui/EmptyState';
import { PageHeader } from '../../components/ui/PageHeader';
import { Breadcrumb } from '../../components/ui/Breadcrumb';
import { Icon } from '../../components/ui/Icon';
import { UI_ICON_PATHS } from '../../components/ui/iconPaths';
import { Pagination } from '../../components/ui/Pagination';
import { InfoTip } from '../../components/ui/InfoTip';
import { CharLimitHint } from '../../components/ui/CharLimitHint';
import { TruncatedNotes } from '../../components/ui/TruncatedNotes';
import { fieldA11y } from '../../components/form/FormFieldError';
import { Field } from '../../components/form/Field';
import { Input } from '../../components/form/Input';
import { Textarea } from '../../components/form/Textarea';
import { Select } from '../../components/form/Select';
import { Checkbox } from '../../components/form/Checkbox';
import { RadioGroup } from '../../components/form/RadioGroup';
import { Switch } from '../../components/form/Switch';
import { DatePicker } from '../../components/form/DatePicker';
import { Label } from '../../components/form/Label';
import { Card } from '../../components/ui/Card';
import { Badge } from '../../components/ui/Badge';
import { Alert } from '../../components/ui/Alert';
import { Tabs } from '../../components/ui/Tabs';
import { Popover } from '../../components/ui/Popover';
import { Tooltip } from '../../components/ui/Tooltip';
import { Stack, Grid, Cluster } from '../../components/ui/layout';
import { Table } from '../../components/ui/Table';
import { PhoneCountryInput } from '../../components/form/PhoneCountryInput';
import { NationalitySelect } from '../../components/form/NationalitySelect';
import { PracticeTimezoneInput } from '../../components/form/PracticeTimezoneInput';
import { SearchableSelect } from '../../components/form/SearchableSelect';
import { Toaster } from '../../components/toast/Toaster';
import { toast } from '../../lib/toast/toast';
import { Avatar } from '../../components/ui/Avatar';
import { Collapsible } from '../../components/ui/Collapsible';
import { DropdownMenu } from '../../components/ui/DropdownMenu';
import { Separator } from '../../components/ui/Separator';
import { Skeleton } from '../../components/ui/Skeleton';
import { Page } from '../../components/ui/Page';
import { StageTwoKit } from './StageTwoKit';
import { ChartJs } from '../../components/charts/ChartJs';
import { Calendar } from '../../components/calendar/Calendar';
import { SurveyForm, type SurveySchema } from '../../components/survey/SurveyForm';
import type { PhoneCountryOption } from '../../lib/phone';
import type { TimezoneOption } from '../../components/form/TimezoneSelect';

/* Same stylesheets the Physio panel loads for these components (dev page only). */
import '../../../../../public/css/filament/shared/manrope.css';
import '../../../../../public/css/filament/Physio/theme-tokens.css';
import '../../../../../public/css/filament/Physio/physio-panel.css';
import '../../../../../public/css/filament/shared/breadcrumb.css';
import '../../../../../public/css/filament/shared/nationality-select.css';
import '../../../../../public/css/filament/shared/animated-cover.css';
import '../../../../../public/css/filament/shared/pagination-footer.css';
import '../../../../../public/css/filament/shared/empty-state.css';
import '../../../../../public/css/filament/loading.css';
import '../../../../../public/css/filament/page-loader.css';
import '../../../../../public/css/filament/Physio/physio-pcd-components.css';
import '../../../../../public/css/filament/form-modal.css';
import '../../styles/tokens.css';
import '../../../../../public/css/filament/modal-overlay.css';
import '../../../../../public/css/filament/Physio/Patient/patientMedicalHistory.css';
import '../../../../../public/css/filament/Physio/Pages/settings.css';

/**
 * /next/_components — dev-only showcase of every Phase 1.7 shared component with its states.
 * Registered in router.tsx only when import.meta.env.DEV. Sample data is static (the real option lists
 * come from PhoneCountryHelper / NationalityHelper / TherapistTimezone through the API).
 */
const flag = (iso: string) => `https://flagcdn.com/24x18/${iso.toLowerCase()}.png`;

const PHONE_OPTIONS: PhoneCountryOption[] = [
  { iso: 'LB', name: 'Lebanon', dial: '961', flag: flag('LB') },
  { iso: 'AE', name: 'United Arab Emirates', dial: '971', flag: flag('AE') },
  { iso: 'FR', name: 'France', dial: '33', flag: flag('FR') },
  { iso: 'GB', name: 'United Kingdom', dial: '44', flag: flag('GB') },
  { iso: 'US', name: 'United States', dial: '1', flag: flag('US') },
];

const NATIONALITY_OPTIONS: PhoneCountryOption[] = [
  { iso: 'LB', name: 'Lebanese', dial: '', flag: flag('LB'), pinned: true },
  { iso: 'FR', name: 'French', dial: '', flag: flag('FR') },
  { iso: 'SY', name: 'Syrian', dial: '', flag: flag('SY') },
];

const TIMEZONE_OPTIONS: TimezoneOption[] = [
  { id: 'Asia/Beirut', label: 'Beirut, Lebanon (GMT+3)', name: 'Beirut, Lebanon', meta: 'GMT+3', iso: 'LB', flag: flag('LB'), searchText: 'beirut lebanon asia/beirut gmt+3' },
  { id: 'Asia/Dubai', label: 'Dubai, United Arab Emirates (GMT+4)', name: 'Dubai, United Arab Emirates', meta: 'GMT+4', iso: 'AE', flag: flag('AE'), searchText: 'dubai uae asia/dubai gmt+4' },
  { id: 'Europe/Paris', label: 'Paris, France (GMT+1)', name: 'Paris, France', meta: 'GMT+1', iso: 'FR', flag: flag('FR'), searchText: 'paris france europe/paris gmt+1' },
];

const SURVEY: SurveySchema = {
  pages: [
    {
      name: 'page1',
      elements: [
        { type: 'text', name: 'q1', title: 'Main complaint' },
        { type: 'rating', name: 'q2', title: 'Pain today', rateMin: 0, rateMax: 10 },
        { type: 'checkbox', name: 'q3', title: 'Symptoms', choices: ['Stiffness', 'Swelling', 'Numbness'] },
      ],
    },
  ],
};

class ShowcaseBoundary extends Component<{ children: ReactNode }, { message: string | null }> {
  state = { message: null as string | null };

  static getDerivedStateFromError(error: Error) {
    return { message: error.message };
  }

  componentDidCatch(error: Error, info: ErrorInfo) {
    console.error(error, info);
  }

  render() {
    if (this.state.message) {
      return <p className="tm-error">This demo failed to render: {this.state.message}</p>;
    }
    return this.props.children;
  }
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section style={{ margin: '0 0 2.5rem' }}>
      <h2 style={{ font: '600 1rem/1.4 Manrope, sans-serif', margin: '0 0 0.75rem' }}>{title}</h2>
      <div style={{ display: 'flex', flexWrap: 'wrap', gap: '1rem', alignItems: 'flex-start' }}>{children}</div>
    </section>
  );
}

/**
 * Phase 0 contract. Names and allowed props match
 * docs/[09] Sweid/react-conversion/6-design-system-plan.md.
 * The control under each list is the live component. A page may pass only the listed props.
 */
function ContractRow({ name, allowed, live, children }: { name: string; allowed: string; live?: string; children?: ReactNode }) {
  return (
    <div style={{ width: '100%', maxWidth: 720 }}>
      <h3 style={{ font: '600 0.95rem/1.3 Manrope, sans-serif', margin: '0 0 0.15rem' }}>{name}</h3>
      <p style={{ margin: '0 0 0.35rem', fontSize: 13, color: '#334155' }}>Allowed: {allowed}</p>
      {live !== undefined && <p style={{ margin: '0 0 0.5rem', fontSize: 12, color: '#64748b' }}>Live today: {live}</p>}
      {children}
    </div>
  );
}

function DesignContract() {
  const [open, setOpen] = useState(false);
  const [confirmOpen, setConfirmOpen] = useState(false);
  const [name, setName] = useState('');
  const [visit, setVisit] = useState('clinic');
  const [reminders, setReminders] = useState(true);
  const [tab, setTab] = useState('profile');
  const [page, setPage] = useState(1);
  const [phone, setPhone] = useState('+96170123456');
  const [nationality, setNationality] = useState('Lebanese');
  const [timezone, setTimezone] = useState('Asia/Beirut');
  const [country, setCountry] = useState('Lebanon');

  return (
    <section style={{ margin: '0 0 2.5rem' }}>
      <h2 style={{ font: '600 1rem/1.4 Manrope, sans-serif', margin: '0 0 0.35rem' }}>Contract</h2>
      <p style={{ margin: '0 0 1rem', maxWidth: 720, color: '#334155' }}>
        These names and allowed props are the design-system plan. The control under each list is the live component. A page passes only the allowed props.
      </p>
      <div style={{ display: 'flex', flexDirection: 'column', gap: '1.25rem' }}>
        <ContractRow name="Button" allowed="variant (primary | secondary | danger | ghost), type, disabled, busy, busyLabel, icon">
          <Cluster>
            <Button type="button">Save changes</Button>
            <Button type="button" variant="secondary">Secondary</Button>
            <Button type="button" variant="danger">Danger</Button>
            <Button type="button" variant="ghost">Ghost</Button>
            <Button type="button" busy busyLabel="Saving…">Saving</Button>
          </Cluster>
        </ContractRow>

        <ContractRow name="Input" allowed="id, type, value, defaultValue, placeholder, disabled, readOnly, invalid, autoComplete, inputMode, maxLength, onChange, onBlur">
          <Input id="contract-name" value={name} placeholder="Full name" onChange={(event) => setName(event.target.value)} />
        </ContractRow>

        <ContractRow name="Textarea" allowed="same as Input, plus rows (3 | 6)">
          <Textarea id="contract-notes" rows={3} defaultValue="Morning stiffness." />
        </ContractRow>

        <ContractRow name="Select" allowed="id, value, disabled, invalid, placeholder, onChange, children Option">
          <Select id="contract-site" defaultValue="clinic">
            <option value="clinic">Clinic</option>
            <option value="home">Home visit</option>
          </Select>
        </ContractRow>

        <ContractRow name="SearchableSelect" allowed="id, value, options, disabled, invalid, placeholder, onChange">
          <SearchableSelect
            variant="flag"
            options={[{ name: 'Lebanon', flag: flag('LB') }, { name: 'France', flag: flag('FR') }]}
            valueKey="name"
            value={country}
            onChange={(option) => setCountry(option.name)}
            placeholder="Country"
            searchPlaceholder="Search"
          />
        </ContractRow>

        <ContractRow name="Checkbox" allowed="id, checked, disabled, onChange">
          <Checkbox id="contract-consent" label="Consent to contact" defaultChecked />
        </ContractRow>

        <ContractRow name="Switch" allowed="id, checked, disabled, onChange">
          <Switch id="contract-reminders" checked={reminders} onChange={setReminders} label={reminders ? 'On' : 'Off'} />
        </ContractRow>

        <ContractRow name="RadioGroup" allowed="name, value, options, disabled, onChange">
          <RadioGroup
            name="contract-visit"
            value={visit}
            onChange={setVisit}
            options={[
              { value: 'clinic', label: 'Clinic' },
              { value: 'home', label: 'Home' },
            ]}
          />
        </ContractRow>

        <ContractRow name="PhoneCountryInput" allowed="id, value, disabled, invalid, onChange. Same height and focus as Input.">
          <PhoneCountryInput id="contract-phone" options={PHONE_OPTIONS} value={phone} onChange={setPhone} />
        </ContractRow>

        <ContractRow name="NationalitySelect" allowed="id, value, disabled, invalid, onChange. Same height and focus as Input.">
          <NationalitySelect id="contract-nationality" options={NATIONALITY_OPTIONS} value={nationality} onChange={setNationality} />
        </ContractRow>

        <ContractRow name="PracticeTimezoneInput" allowed="id, value, disabled, invalid, onChange. Same height and focus as Input.">
          <PracticeTimezoneInput id="contract-timezone" options={TIMEZONE_OPTIONS} value={timezone} onChange={setTimezone} />
        </ContractRow>

        <ContractRow name="Field" allowed="id, label, required, hint, error, full">
          <Field id="contract-given" label="Full name" required hint="As it appears on the file" error={name === '' ? 'The full name field is required.' : null}>
            <Input id="contract-given" value={name} invalid={name === ''} onChange={(event) => setName(event.target.value)} />
          </Field>
        </ContractRow>

        <ContractRow name="FormModal" allowed="open, title, subtitle, busy, onClose, children">
          <Button type="button" onClick={() => setOpen(true)}>Open form</Button>
          <FormModal title="Add patient" subtitle="Fill the required fields." open={open} busy={false} onClose={() => setOpen(false)} submitLabel="Save changes" onSubmit={() => setOpen(false)}>
            <Field id="contract-modal-name" label="Full name" error={name ? null : undefined}>
              <Input id="contract-modal-name" value={name} onChange={(event) => setName(event.target.value)} />
            </Field>
          </FormModal>
        </ContractRow>

        <ContractRow name="ConfirmModal" allowed="open, title, body, variant (confirm | danger), busy, onConfirm, onClose">
          <Button type="button" variant="danger" onClick={() => setConfirmOpen(true)}>Delete</Button>
          <ConfirmModal title="Delete patient?" body="This cannot be undone." variant="danger" open={confirmOpen} onClose={() => setConfirmOpen(false)} onConfirm={() => setConfirmOpen(false)} confirmLabel="Delete">
            <p>Remove this patient from the list.</p>
          </ConfirmModal>
        </ContractRow>

        <ContractRow name="PageHeader" allowed="title, subtitle, actions" live="PageHeader">
          <PageHeader title="Patients" subtitle="Active cases" actions={<Button type="button">Add patient</Button>} />
        </ContractRow>

        <ContractRow name="Card" allowed="title, actions, children">
          <Card title="Patient" actions={<Button type="button" variant="ghost">Edit</Button>}>
            Elias Saad
          </Card>
        </ContractRow>

        <ContractRow name="Table" allowed="columns, rows, empty">
          <Table
            columns={[{ key: 'patient', header: 'Patient' }, { key: 'status', header: 'Status' }]}
            rows={[{ patient: 'Elias Saad', status: 'Active' }]}
            empty="No patients"
          />
        </ContractRow>

        <ContractRow name="Tabs" allowed="value, tabs, onChange">
          <Tabs
            value={tab}
            onChange={setTab}
            tabs={[
              { id: 'profile', label: 'Profile' },
              { id: 'security', label: 'Security' },
            ]}
          />
        </ContractRow>

        <ContractRow name="EmptyState" allowed="title, description, icon, action">
          <EmptyState title="No patients yet" description="Add your first patient to get started." icon={InboxIcon} action={<Button type="button">Add patient</Button>} />
        </ContractRow>

        <ContractRow name="Pagination" allowed="page, lastPage, onPage">
          <Pagination page={page} lastPage={10} onPage={setPage} />
        </ContractRow>

        <ContractRow name="Badge" allowed="tone (neutral | success | warning | danger), children" live="pcd status tones">
          <Badge tone="success">Active</Badge>
        </ContractRow>

        <ContractRow name="Alert" allowed="tone, title, children">
          <Alert tone="warning">This case is read only.</Alert>
        </ContractRow>

        <ContractRow name="toast()" allowed="tone, title, description" live="toast({ title, body, status })">
          <Button type="button" onClick={() => toast({ tone: 'success', title: 'Saved', description: 'The patient was added.' })}>
            Show toast
          </Button>
          <Toaster />
        </ContractRow>

        <ContractRow name="Stack" allowed="gap (2 | 3 | 4 | 6)">
          <Stack gap="4">
            <Input id="contract-stack-a" placeholder="First" />
            <Input id="contract-stack-b" placeholder="Second" />
          </Stack>
        </ContractRow>

        <ContractRow name="Grid" allowed="full on a child via Field full">
          <Grid>
            <Field id="contract-grid-a" label="Given name">
              <Input id="contract-grid-a" placeholder="Given name" />
            </Field>
            <Field id="contract-grid-b" label="Family name">
              <Input id="contract-grid-b" placeholder="Family name" />
            </Field>
            <Field id="contract-grid-c" label="Notes" full>
              <Input id="contract-grid-c" placeholder="Notes" />
            </Field>
          </Grid>
        </ContractRow>

        <ContractRow name="Cluster" allowed="children only">
          <Cluster>
            <Button type="button" variant="ghost">Cancel</Button>
            <Button type="button">Save changes</Button>
          </Cluster>
        </ContractRow>

        <ContractRow name="Panel shell" allowed="No page props. The shell owns the sidebar, the header, and the content width." live="AdminShell, PhysioShell, PatientShell" />
      </div>
    </section>
  );
}

export function ComponentsShowcase() {
  const [formOpen, setFormOpen] = useState(false);
  const [formBusy, setFormBusy] = useState(false);
  const [confirmVariant, setConfirmVariant] = useState<'confirm' | 'alert' | 'celebration' | null>(null);
  const [settingsOpen, setSettingsOpen] = useState(false);
  const [passwordOpen, setPasswordOpen] = useState(false);
  const [deviceOpen, setDeviceOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [section, setSection] = useState(false);
  const [tableBusy, setTableBusy] = useState(false);
  const [upload, setUpload] = useState({ uploading: false, progress: 0 });
  const [page, setPage] = useState(3);
  const [phone, setPhone] = useState('+96170123456');
  const [nationality, setNationality] = useState('Lebanese');
  const [timezone, setTimezone] = useState('Asia/Beirut');
  const [notes, setNotes] = useState('Patient reports morning stiffness.');
  const [nameError, setNameError] = useState<string | null>('The first name field is required.');
  const [visit, setVisit] = useState('clinic');
  const [reminders, setReminders] = useState(true);
  const [tab, setTab] = useState('profile');

  const chartConfig = useMemo<ChartConfiguration<'line'>>(
    () => ({
      type: 'line',
      data: {
        labels: ['#1', '#2', '#3', '#4', '#5'],
        datasets: [
          { label: 'Pain before', data: [8, 7, 6, 5, 4], borderColor: '#d4846a', backgroundColor: 'rgba(212,132,106,0.10)', tension: 0.3 },
          { label: 'Pain after', data: [6, 5, 4, 3, 2], borderColor: '#4cae93', backgroundColor: 'rgba(76,174,147,0.10)', tension: 0.3 },
        ],
      },
      options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, max: 10 } } },
    }),
    [],
  );

  const fakeUpload = () => {
    setUpload({ uploading: true, progress: 0 });
    let p = 0;
    const timer = window.setInterval(() => {
      p += 20;
      setUpload({ uploading: p < 100, progress: p });
      if (p >= 100) {
        window.clearInterval(timer);
      }
    }, 300);
  };

  return (
    <div className="fi-body fi-panel-physio" style={{ padding: '2rem', background: '#f8fafc', minHeight: '100vh' }}>
      <Page>
      <PageHeader
        title="Shared components"
        subtitle="Phase 0 contract, then every React port with its states. Dev only."
        breadcrumb={<Breadcrumb items={[{ label: 'Dev' }, { label: 'Components' }]} />}
        meta={<Badge tone="success">Dev</Badge>}
        actions={<Button size="sm">Refresh</Button>}
      />

      <DesignContract />
      <StageTwoKit />

      <Section title="Modals (Pattern A)">
        <button type="button" className="tm-btn tm-btn--primary" onClick={() => setFormOpen(true)}>
          FormModal
        </button>
        {(['confirm', 'alert', 'celebration'] as const).map((variant) => (
          <button key={variant} type="button" className="tm-btn tm-btn--cancel" onClick={() => setConfirmVariant(variant)}>
            ConfirmModal · {variant}
          </button>
        ))}
        <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setSettingsOpen(true)}>
          SettingsSaveConfirm
        </button>
        <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setPasswordOpen(true)}>
          SettingsPasswordConfirm
        </button>
        <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setDeviceOpen(true)}>
          DevicesRevokeConfirm
        </button>
      </Section>

      <FormModal
        title="Add patient"
        subtitle="Fill the required fields."
        titleHelp="Fields marked * are required. Validation errors keep this modal open."
        dialogId="demo-form"
        open={formOpen}
        busy={formBusy}
        onClose={() => setFormOpen(false)}
        submitLabel="Save patient"
        busyLabel="Saving…"
        onSubmit={() => {
          setFormBusy(true);
          window.setTimeout(() => {
            setFormBusy(false);
            setNameError('The first name field is required.');
          }, 1200);
        }}
      >
        <DraftRestoredNote restored note={null} />
        <Field id="demo-first-name" label="First name" required error={nameError}>
          <Input id="demo-first-name" invalid={Boolean(nameError)} onChange={() => setNameError(null)} />
        </Field>
      </FormModal>

      <ConfirmModal
        title="Delete notifications?"
        subtitle="This action cannot be undone."
        variant={confirmVariant === 'alert' ? 'danger' : 'confirm'}
        open={confirmVariant !== null}
        onClose={() => setConfirmVariant(null)}
        onConfirm={() => setConfirmVariant(null)}
        confirmLabel="Delete"
      >
        <p className="tm-confirm-text">
          Are you sure you want to permanently delete <strong className="tm-confirm-name">3</strong> notification(s)?
        </p>
      </ConfirmModal>
      <SettingsSaveConfirmModal
        open={settingsOpen}
        submitting={false}
        pendingSectionLabel="Practice details"
        onCancel={() => setSettingsOpen(false)}
        onConfirm={() => setSettingsOpen(false)}
        timezoneHint
        pendingSaveAction="saveTimezone"
        upcomingScheduledCount={4}
        completedOnZoneChangeCount={1}
      />
      <SettingsPasswordConfirmModal open={passwordOpen} submitting={false} onCancel={() => setPasswordOpen(false)} onConfirm={() => setPasswordOpen(false)} />
      <DevicesRevokeConfirmModal
        open={deviceOpen}
        submitting={false}
        pendingRevokeLabel="Chrome on Windows"
        onCancel={() => setDeviceOpen(false)}
        onConfirm={() => setDeviceOpen(false)}
      />

      <Section title="Loading">
        <Button
          type="button"
          busy={busy}
          busyLabel="Saving…"
          onClick={() => {
            setBusy(true);
            window.setTimeout(() => setBusy(false), 1500);
          }}
        >
          Save changes
        </Button>
        <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setSection((v) => !v)}>
          Toggle section overlay
        </button>
        <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setTableBusy((v) => !v)}>
          Toggle table overlay
        </button>
        <div style={{ position: 'relative', width: 280, height: 120, border: '1px solid #e5e7eb', borderRadius: 12 }}>
          <SectionOverlay show={section} message="Loading section…" />
          <TableOverlay show={tableBusy} />
        </div>
        <div style={{ position: 'relative', width: 280, height: 120 }}>
          <SectionOverlay show variant="skeleton" message="Loading…" />
        </div>
        <UploadProgress uploading={upload.uploading} progress={upload.progress}>
          <button type="button" className="tm-btn tm-btn--cancel" onClick={fakeUpload}>
            Simulate upload
          </button>
        </UploadProgress>
        <BrandMark />
        <HeartbeatLoader />
        <LogoLoader />
        <div style={{ width: '100%' }}>
          <StatGridSkeleton count={4} />
        </div>
      </Section>

      <Section title="Empty state">
        <EmptyState title="No notifications yet" description="Notifications will appear here when there is activity on your account." icon={InboxIcon} />
        <EmptyState
          title="No patients match your filters"
          description="Try a different search or clear the filters."
          icon={MagnifyingGlassIcon}
          size="compact"
        />
        <EmptyState
          title="No patients yet"
          description="Add your first patient to get started."
          actions={
            <button type="button" className="pcd-btn pcd-btn--primary">
              Add first
            </button>
          }
        />
      </Section>

      <Section title="Navigation, hints, icons">
        <Breadcrumb items={[{ label: 'Home', url: '/patient-dashboard' }, { label: 'Dr. Demo', url: '/patient-dashboard/therapist/x' }, { label: 'Shoulder rehabilitation' }]} truncate />
        <Pagination variant="numbered" total={240} perPage={25} currentPage={page} lastPage={10} onPage={setPage} label="patients" />
        <Pagination variant="footer" total={240} perPage={50} currentPage={2} hasMore hasPrev onNext={() => undefined} onPrev={() => undefined} label="notifications" />
        <InfoTip label="About reminders">WhatsApp reminders are sent 24 hours before the appointment.</InfoTip>
        <div style={{ width: 320 }}>
          <textarea className="tm-input" value={notes} maxLength={40} onChange={(e) => setNotes(e.target.value)} />
          <CharLimitHint value={notes} max={40} />
        </div>
        <div style={{ width: 320 }}>
          <TruncatedNotes text={'Long clinical note. '.repeat(30)} />
        </div>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, fontSize: 20 }}>
          {Object.keys(UI_ICON_PATHS).map((name) => (
            <span key={name} title={name}>
              <Icon name={name} />
            </span>
          ))}
        </div>
      </Section>

      <Section title="Form controls">
        <Card title="Patient" subtitle="Shared field chrome">
          <Stack>
            <Grid>
              <Field id="demo-given" label="Given name" required error={nameError}>
                <Input id="demo-given" invalid={Boolean(nameError)} {...fieldA11y('demo-given', nameError)} onChange={() => setNameError(null)} />
              </Field>
              <Field id="demo-family" label="Family name">
                <Input id="demo-family" placeholder="Family name" />
              </Field>
              <Field id="demo-notes" label="Notes" full>
                <Textarea id="demo-notes" defaultValue="Morning stiffness." />
              </Field>
              <Field id="demo-site" label="Location">
                <Select id="demo-site" defaultValue="clinic">
                  <option value="clinic">Clinic</option>
                  <option value="home">Home visit</option>
                </Select>
              </Field>
              <Field id="demo-when" label="Date">
                <DatePicker id="demo-when" defaultValue="2026-11-02" />
              </Field>
            </Grid>
            <Checkbox label="Consent to contact" defaultChecked />
            <RadioGroup
              name="demo-visit"
              value={visit}
              onChange={setVisit}
              options={[
                { value: 'clinic', label: 'Clinic' },
                { value: 'home', label: 'Home' },
              ]}
            />
            <Switch id="demo-reminders" checked={reminders} onChange={setReminders} label={reminders ? 'On' : 'Off'} />
            <Label>Plain label</Label>
          </Stack>
        </Card>
      </Section>

      <Section title="Surface">
        <Cluster>
          <Badge tone="success">Active</Badge>
          <Badge tone="warning">On hold</Badge>
          <Badge tone="danger">Closed</Badge>
          <Badge tone="danger">Severe</Badge>
          <Badge tone="success">Approved</Badge>
        </Cluster>
        <Alert tone="warning">This case is read only.</Alert>
        <Alert tone="danger">The first name field is required.</Alert>
        <Tabs
          value={tab}
          onChange={setTab}
          tabs={[
            { id: 'profile', label: 'Profile' },
            { id: 'security', label: 'Security' },
          ]}
        />
        <Popover trigger={<Button variant="secondary">Open popover</Button>}>
          <p className="tm-hint">Same panel as the account menu.</p>
        </Popover>
        <Tooltip label="Save changes">
          <Button>Hover</Button>
        </Tooltip>
        <div style={{ width: '100%' }}>
          <Table
            columns={[{ key: 'patient', header: 'Patient' }, { key: 'status', header: 'Status' }]}
            rows={[{ patient: 'Elias Saad', status: 'Active' }]}
            empty="No patients"
          />
        </div>
      </Section>

      <Section title="Form inputs">
        <div style={{ width: 320 }}>
          <PhoneCountryInput id="demo-phone" options={PHONE_OPTIONS} value={phone} onChange={setPhone} />
          <p>E.164: {phone || '—'}</p>
        </div>
        <div style={{ width: 280 }}>
          <NationalitySelect id="demo-nationality" options={NATIONALITY_OPTIONS} value={nationality} onChange={setNationality} />
          <p>Value: {nationality}</p>
        </div>
        <div style={{ width: 320 }}>
          <PracticeTimezoneInput id="demo-timezone" options={TIMEZONE_OPTIONS} value={timezone} onChange={setTimezone} />
          <p>Value: {timezone}</p>
        </div>
      </Section>

      <Section title="laralcn primitives">
        <Avatar fallback="P" />
        <Avatar src="/Images/icon.png" alt="TheraLink" />
        {(['primary', 'secondary', 'danger', 'ghost'] as const).map((variant) => (
          <Button key={variant} variant={variant}>
            {variant}
          </Button>
        ))}
        <Button size="sm" variant="secondary">Small</Button>
        <Button size="sm" iconOnly variant="secondary" aria-label="Toolbar icon" icon={<span aria-hidden="true">+</span>}>Add</Button>
        <DropdownMenu align="end" trigger={<Button variant="secondary">Account ▾</Button>}>
          {(close) => (
            <button type="button" className="flex w-full items-center gap-2 whitespace-nowrap rounded-sm px-3 py-2 text-sm hover:bg-accent" onClick={close}>
              Sign out
            </button>
          )}
        </DropdownMenu>
        <div style={{ width: 240 }}>
          <Collapsible defaultOpen persistKey="laralcn.demo.collapsible">
            <Collapsible.Trigger>Clinical</Collapsible.Trigger>
            <Collapsible.Content>
              <p>Dashboard · Patients · Appointments</p>
            </Collapsible.Content>
          </Collapsible>
        </div>
        <Separator orientation="vertical" />
        <Skeleton width="md" />
      </Section>

      <Section title="Wrappers">
        <div style={{ width: 420, height: 220 }}>
          <ChartJs config={chartConfig} lazy role="img" aria-label="Pain levels" />
        </div>
        <div style={{ width: 520, height: 420 }}>
          <Calendar initialView="timeGridWeek" events={[{ title: 'Elias Saad', start: '2026-11-02T10:00:00', end: '2026-11-02T10:45:00' }]} />
        </div>
        <div style={{ width: 520 }}>
          <ShowcaseBoundary>
            <SurveyForm schema={SURVEY} errors={{ q1: 'This answer is required.' }} />
          </ShowcaseBoundary>
        </div>
      </Section>
      </Page>
    </div>
  );
}

export default ComponentsShowcase;
