import { Component, useMemo, useState, type ErrorInfo, type ReactNode } from 'react';
import { ICON_NAMES, InboxIcon, SearchIcon, UiIcon } from '@/components/common/icons';
import type { ChartConfiguration } from 'chart.js';

import { FormModal } from '@/components/common/modal/FormModal';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { SettingsSaveConfirmModal } from '@/components/common/modal/SettingsSaveConfirmModal';
import { Button } from '@/components/common/Button';
import { BrandMark } from '@/components/common/loading/BrandMark';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';
import { TableOverlay } from '@/components/common/loading/TableOverlay';
import { UploadProgress } from '@/components/common/loading/UploadProgress';
import { HeartbeatLoader } from '@/components/common/loading/HeartbeatLoader';
import { LogoLoader } from '@/components/common/loading/LogoLoader';
import { EmptyState } from '@/components/common/EmptyState';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { Pagination } from '@/components/common/Pagination';
import { fieldA11y } from '@/components/common/FormFieldError';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { Textarea } from '@/components/common/Textarea';
import { Select } from '@/components/common/Select';
import { Checkbox } from '@/components/common/Checkbox';
import { RadioGroup } from '@/components/common/RadioGroup';
import { Switch } from '@/components/common/Switch';
import { ToggleChip } from '@/components/common/ToggleChip';
import { DatePicker } from '@/components/common/DatePicker';
import { Label } from '@/components/common/Label';
import { Card } from '@/components/common/Card';
import { Badge } from '@/components/common/Badge';
import { Alert } from '@/components/common/Alert';
import { Tabs } from '@/components/common/Tabs';
import { Popover } from '@/components/common/Popover';
import { Tooltip } from '@/components/common/Tooltip';
import { Stack, Grid, Cluster } from '@/components/common/layout/layout';
import { Table } from '@/components/common/Table';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { NationalitySelect } from '@/components/common/NationalitySelect';
import { SearchableSelect } from '@/components/common/SearchableSelect';
import { Toaster } from '@/components/common/Toaster';
import { toast } from '../../lib/toast/toast';
import { Avatar } from '@/components/common/Avatar';
import { Collapsible } from '@/components/common/Collapsible';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { Separator } from '@/components/common/Separator';
import { Skeleton } from '@/components/common/Skeleton';
import { Page } from '@/components/common/layout/Page';
import { StageTwoKit } from './StageTwoKit';
import { SiteKit } from './SiteKit';
import { PatternKit } from './PatternKit';
import { TemplateGallery } from './TemplateGallery';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { Calendar } from '@/components/common/canvas/calendar/Calendar';
import { SurveyForm, type SurveySchema } from '@/components/common/canvas/survey/SurveyForm';
import type { PhoneCountryOption } from '../../lib/phone';
import { t } from '@/lib/i18n/t';

/* Kit showcase uses the panel Vite stylesheet from the SPA host. */

/**
 * /_components — dev-only showcase of every shared component with its states.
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

const SURVEY: SurveySchema = {
  pages: [
    {
      name: 'page1',
      elements: [
        { type: 'text', name: 'q1', get title() { return t('dev.components_showcase.main_complaint'); } },
        { type: 'rating', name: 'q2', get title() { return t('dev.components_showcase.pain_today'); }, rateMin: 0, rateMax: 10 },
        { type: 'checkbox', name: 'q3', get title() { return t('dev.components_showcase.symptoms'); }, choices: ['Stiffness', 'Swelling', 'Numbness'] },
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
      return <p>{t('dev.components_showcase.this_demo_failed_to_render')}{this.state.message}</p>;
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
 * Kit contract. The control under each list is the live component. A page may pass only the listed props.
 */
/** Two chips that can both be on (clinic and private). */
function ToggleChipDemo() {
  const [clinic, setClinic] = useState(true);
  const [home, setHome] = useState(false);
  return (
    <Cluster>
      <ToggleChip pressed={clinic} onPressedChange={setClinic}>{t('dev.components_showcase.clinic')}</ToggleChip>
      <ToggleChip pressed={home} onPressedChange={setHome}>{t('dev.components_showcase.home')}</ToggleChip>
      <ToggleChip pressed={false} onPressedChange={() => undefined} disabled>{t('dev.components_showcase.off')}</ToggleChip>
    </Cluster>
  );
}

function ContractRow({ name, allowed, live, children }: { name: string; allowed: string; live?: string; children?: ReactNode }) {
  return (
    <div style={{ width: '100%', maxWidth: 720 }}>
      <h3 style={{ font: '600 0.95rem/1.3 Manrope, sans-serif', margin: '0 0 0.15rem' }}>{name}</h3>
      <p style={{ margin: '0 0 0.35rem', fontSize: 13, color: 'var(--chart-ink)' }}>{t('dev.components_showcase.allowed')}{allowed}</p>
      {live !== undefined && <p style={{ margin: '0 0 0.5rem', fontSize: 12, color: 'var(--chart-slate)' }}>{t('dev.components_showcase.live_today')}{live}</p>}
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
  const [country, setCountry] = useState('Lebanon');

  return (
    <section style={{ margin: '0 0 2.5rem' }}>
      <h2 style={{ font: '600 1rem/1.4 Manrope, sans-serif', margin: '0 0 0.35rem' }}>{t('dev.components_showcase.contract')}</h2>
      <p style={{ margin: '0 0 1rem', maxWidth: 720, color: 'var(--chart-ink)' }}>{t('dev.components_showcase.these_names_and_allowed_props_are_the_design')}</p>
      <div style={{ display: 'flex', flexDirection: 'column', gap: '1.25rem' }}>
        <ContractRow name="Button" allowed="variant (primary | secondary | danger | ghost), type, disabled, busy, busyLabel, icon">
          <Cluster>
            <Button type="button">{t('dev.components_showcase.save_changes')}</Button>
            <Button type="button" variant="secondary">{t('dev.components_showcase.secondary')}</Button>
            <Button type="button" variant="danger">{t('dev.components_showcase.danger')}</Button>
            <Button type="button" variant="ghost">{t('dev.components_showcase.ghost')}</Button>
            <Button type="button" busy busyLabel={t('dev.components_showcase.saving_2')}>{t('dev.components_showcase.saving')}</Button>
          </Cluster>
        </ContractRow>

        <ContractRow name="Input" allowed="id, type, value, defaultValue, placeholder, disabled, readOnly, invalid, autoComplete, inputMode, maxLength, onChange, onBlur">
          <Input id="contract-name" value={name} placeholder={t('dev.components_showcase.full_name')} onChange={(event) => setName(event.target.value)} />
        </ContractRow>

        <ContractRow name="Textarea" allowed="same as Input, plus rows (3 | 6)">
          <Textarea id="contract-notes" rows={3} defaultValue="Morning stiffness." />
        </ContractRow>

        <ContractRow name="Select" allowed="id, value, disabled, invalid, placeholder, onChange, children Option">
          <Select id="contract-site" defaultValue="clinic">
            <option value="clinic">{t('dev.components_showcase.clinic')}</option>
            <option value="home">{t('dev.components_showcase.home_visit')}</option>
          </Select>
        </ContractRow>

        <ContractRow name="SearchableSelect" allowed="id, value, options, disabled, invalid, placeholder, onChange">
          <SearchableSelect
            options={[{ name: 'Lebanon', flag: flag('LB') }, { name: 'France', flag: flag('FR') }]}
            valueKey="name"
            value={country}
            onChange={(option) => setCountry(option.name)}
            placeholder={t('dev.components_showcase.country')}
            searchPlaceholder="Search"
          />
        </ContractRow>

        <ContractRow name="Checkbox" allowed="id, checked, disabled, invalid, label, labelSize (default | field), onCheckedChange">
          <Stack gap="3">
            <Checkbox id="contract-consent" label={t('dev.components_showcase.consent_to_contact')} defaultChecked />
            <Field label={t('dev.components_showcase.location')}>
              <Cluster>
                <Checkbox id="contract-site-clinic" label={t('dev.components_showcase.clinic')} labelSize="field" defaultChecked />
                <Checkbox id="contract-site-home" label={t('dev.components_showcase.home_visit')} labelSize="field" />
              </Cluster>
            </Field>
          </Stack>
        </ContractRow>

        <ContractRow name="ToggleChip" allowed="pressed, onPressedChange, disabled, id">
          <ToggleChipDemo />
        </ContractRow>

        <ContractRow name="Switch" allowed="id, checked, disabled, onChange">
          <Switch id="contract-reminders" checked={reminders} onChange={setReminders} label={reminders ? t('dev.components_showcase.on') : t('dev.components_showcase.off')} />
        </ContractRow>

        <ContractRow name="RadioGroup" allowed="name, value, options, disabled, onChange">
          <RadioGroup
            name="contract-visit"
            value={visit}
            onChange={setVisit}
            options={[
              { value: 'clinic', label: t('dev.components_showcase.clinic') },
              { value: 'home', label: t('dev.components_showcase.home') },
            ]}
          />
        </ContractRow>

        <ContractRow name="PhoneCountryInput" allowed="id, value, disabled, invalid, onChange. Same height and focus as Input.">
          <PhoneCountryInput id="contract-phone" options={PHONE_OPTIONS} value={phone} onChange={setPhone} />
        </ContractRow>

        <ContractRow name="NationalitySelect" allowed="id, value, disabled, invalid, onChange. Same height and focus as Input.">
          <NationalitySelect id="contract-nationality" options={NATIONALITY_OPTIONS} value={nationality} onChange={setNationality} />
        </ContractRow>


        <ContractRow name="Field" allowed="id, label, required, hint, error, full">
          <Field id="contract-given" label={t('dev.components_showcase.full_name')} required hint={t('dev.components_showcase.as_it_appears_on_the_file')} error={name === '' ? 'The full name field is required.' : null}>
            <Input id="contract-given" value={name} invalid={name === ''} onChange={(event) => setName(event.target.value)} />
          </Field>
        </ContractRow>

        <ContractRow name="FormModal" allowed="open, title, subtitle, busy, onClose, submitLabel, onSubmit or formId (the page's own form), children">
          <Button type="button" onClick={() => setOpen(true)}>{t('dev.components_showcase.open_form')}</Button>
          <FormModal title={t('dev.components_showcase.add_patient')} subtitle={t('dev.components_showcase.fill_the_required_fields')} open={open} busy={false} onClose={() => setOpen(false)} submitLabel={t('dev.components_showcase.save_changes')} onSubmit={() => setOpen(false)}>
            <Field id="contract-modal-name" label={t('dev.components_showcase.full_name')} error={name ? null : undefined}>
              <Input id="contract-modal-name" value={name} onChange={(event) => setName(event.target.value)} />
            </Field>
          </FormModal>
        </ContractRow>

        <ContractRow name="ConfirmModal" allowed="open, title, body, variant (confirm | danger), busy, onConfirm, onClose">
          <Button type="button" variant="danger" onClick={() => setConfirmOpen(true)}>{t('dev.components_showcase.delete')}</Button>
          <ConfirmModal title={t('dev.components_showcase.delete_patient')} body={t('dev.components_showcase.this_cannot_be_undone')} variant="danger" open={confirmOpen} onClose={() => setConfirmOpen(false)} onConfirm={() => setConfirmOpen(false)} confirmLabel={t('dev.components_showcase.delete')}>
            <p>{t('dev.components_showcase.remove_this_patient_from_the_list')}</p>
          </ConfirmModal>
        </ContractRow>

        <ContractRow name="PageHeader" allowed="title, subtitle, actions, hideTitle, subtitleLabel, subtitleLoading" live="PageHeader">
          <Stack gap="4">
            <PageHeader title={t('dev.components_showcase.patients')} subtitle={t('dev.components_showcase.patients_totals')} subtitleLabel={t('dev.components_showcase.caseload_summary')} actions={<Button type="button">{t('dev.components_showcase.add_patient')}</Button>} />
            <PageHeader title={t('dev.components_showcase.patients')} subtitleLabel={t('dev.components_showcase.caseload_summary')} subtitleLoading actions={<Button type="button">{t('dev.components_showcase.add_patient')}</Button>} />
            <PageHeader title={t('dev.components_showcase.patients')} subtitle={t('dev.components_showcase.active_cases')} actions={<Button type="button">{t('dev.components_showcase.add_patient')}</Button>} />
            <PageHeader title={t('dev.components_showcase.patients')} hideTitle actions={<Button type="button">{t('dev.components_showcase.add_patient')}</Button>} />
          </Stack>
        </ContractRow>

        <ContractRow name="Card" allowed="title, subtitle, headerActions, actions, children">
          <Card
            title={t('dev.components_showcase.patient')}
            headerActions={<Button type="button" variant="ghost" size="sm">{t('dev.components_showcase.edit')}</Button>}
            actions={<Button type="button" variant="secondary">{t('dev.components_showcase.delete')}</Button>}
          >{t('dev.components_showcase.elias_saad')}</Card>
        </ContractRow>

        <ContractRow name="Table" allowed="columns, rows, empty">
          <Table
            columns={[{ key: 'patient', header: t('dev.components_showcase.patient') }, { key: 'status', header: t('dev.components_showcase.status') }]}
            rows={[{ patient: 'Elias Saad', status: 'Active' }]}
            empty="No patients"
          />
        </ContractRow>

        <ContractRow name="Tabs" allowed="value, tabs, onChange">
          <Tabs
            value={tab}
            onChange={setTab}
            tabs={[
              { id: 'profile', label: t('dev.components_showcase.profile') },
              { id: 'security', label: t('dev.components_showcase.security') },
            ]}
          />
        </ContractRow>

        <ContractRow name="EmptyState" allowed="title, description, icon, action">
          <EmptyState title={t('dev.components_showcase.no_patients_yet')} description={t('dev.components_showcase.add_your_first_patient_to_get_started')} icon={InboxIcon} action={<Button type="button">{t('dev.components_showcase.add_patient')}</Button>} />
        </ContractRow>

        <ContractRow name="Pagination" allowed="page, lastPage, onPage">
          <Pagination page={page} lastPage={10} onPage={setPage} />
        </ContractRow>

        <ContractRow name="Badge" allowed="tone (neutral | success | warning | danger), children" live="pcd status tones">
          <Badge tone="success">{t('dev.components_showcase.active')}</Badge>
        </ContractRow>

        <ContractRow name="Alert" allowed="tone, title, children">
          <Alert tone="warning">{t('dev.components_showcase.this_case_is_read_only')}</Alert>
        </ContractRow>

        <ContractRow name="toast()" allowed="tone, title, description" live="toast({ title, body, status })">
          <Button type="button" onClick={() => toast({ tone: 'success', title: t('dev.components_showcase.saved'), description: t('dev.components_showcase.the_patient_was_added') })}>{t('dev.components_showcase.show_toast')}</Button>
          <Toaster />
        </ContractRow>

        <ContractRow name="Stack" allowed="gap (2 | 3 | 4 | 6)">
          <Stack gap="4">
            <Input id="contract-stack-a" placeholder={t('dev.components_showcase.first')} />
            <Input id="contract-stack-b" placeholder={t('dev.components_showcase.second')} />
          </Stack>
        </ContractRow>

        <ContractRow name="Grid" allowed="full on a child via Field full">
          <Grid>
            <Field id="contract-grid-a" label={t('dev.components_showcase.given_name')}>
              <Input id="contract-grid-a" placeholder={t('dev.components_showcase.given_name')} />
            </Field>
            <Field id="contract-grid-b" label={t('dev.components_showcase.family_name')}>
              <Input id="contract-grid-b" placeholder={t('dev.components_showcase.family_name')} />
            </Field>
            <Field id="contract-grid-c" label={t('dev.components_showcase.notes')} full>
              <Input id="contract-grid-c" placeholder={t('dev.components_showcase.notes')} />
            </Field>
          </Grid>
        </ContractRow>

        <ContractRow name="Cluster" allowed="children only">
          <Cluster>
            <Button type="button" variant="ghost">{t('dev.components_showcase.cancel')}</Button>
            <Button type="button">{t('dev.components_showcase.save_changes')}</Button>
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
  const [busy, setBusy] = useState(false);
  const [section, setSection] = useState(false);
  const [tableBusy, setTableBusy] = useState(false);
  const [upload, setUpload] = useState({ uploading: false, progress: 0 });
  const [page, setPage] = useState(3);
  const [phone, setPhone] = useState('+96170123456');
  const [nationality, setNationality] = useState('Lebanese');
  const [nameError, setNameError] = useState<string | null>('The first name field is required.');
  const [visit, setVisit] = useState('clinic');
  const [reminders, setReminders] = useState(true);
  const [tab, setTab] = useState('profile');
  const [footerOpen, setFooterOpen] = useState(false);

  const chartConfig = useMemo<ChartConfiguration<'line'>>(
    () => ({
      type: 'line',
      data: {
        labels: ['#1', '#2', '#3', '#4', '#5'],
        datasets: [
          { label: t('dev.components_showcase.pain_before'), data: [8, 7, 6, 5, 4], borderColor: 'var(--chart-pain-before)', backgroundColor: 'var(--chart-pain-before-soft)', tension: 0.3 },
          { label: t('dev.components_showcase.pain_after'), data: [6, 5, 4, 3, 2], borderColor: 'var(--chart-pain-after)', backgroundColor: 'var(--chart-pain-after-soft)', tension: 0.3 },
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
    <div className="flex w-full flex-col gap-3">
      <Page>
      <PageHeader
        title={t('dev.components_showcase.shared_components')}
        subtitle={t('dev.components_showcase.phase_0_contract_then_every_react_port_with')}
        breadcrumb={<Breadcrumb items={[{ label: t('dev.components_showcase.dev') }, { label: t('dev.components_showcase.components') }]} />}
        meta={<Badge tone="success">{t('dev.components_showcase.dev')}</Badge>}
        actions={<Button size="sm">{t('dev.components_showcase.refresh')}</Button>}
      />

      <DesignContract />
      <StageTwoKit />
      <SiteKit />
      <PatternKit />
      <TemplateGallery />

      <Section title={t('dev.components_showcase.modals_pattern_a')}>
        <Button type="button" variant="primary" onClick={() => setFormOpen(true)}>{t('dev.components_showcase.formmodal')}</Button>
        {(['confirm', 'alert', 'celebration'] as const).map((variant) => (
          <Button key={variant} type="button" variant="secondary" onClick={() => setConfirmVariant(variant)}>{t('dev.components_showcase.confirmmodal')}{variant}
          </Button>
        ))}
        <Button type="button" variant="secondary" onClick={() => setSettingsOpen(true)}>{t('dev.components_showcase.settingssaveconfirm')}</Button>
      </Section>

      <FormModal
        title={t('dev.components_showcase.add_patient')}
        subtitle={t('dev.components_showcase.fill_the_required_fields')}
        titleHelp="Fields marked * are required. Validation errors keep this modal open."
        dialogId="demo-form"
        open={formOpen}
        busy={formBusy}
        onClose={() => setFormOpen(false)}
        submitLabel={t('dev.components_showcase.save_patient')}
        busyLabel={t('dev.components_showcase.saving_2')}
        onSubmit={() => {
          setFormBusy(true);
          window.setTimeout(() => {
            setFormBusy(false);
            setNameError('The first name field is required.');
          }, 1200);
        }}
      >
        <Field id="demo-first-name" label={t('dev.components_showcase.first_name')} required error={nameError}>
          <Input id="demo-first-name" invalid={Boolean(nameError)} onChange={() => setNameError(null)} />
        </Field>
      </FormModal>

      <ConfirmModal
        title={t('dev.components_showcase.delete_notifications')}
        subtitle={t('dev.components_showcase.this_action_cannot_be_undone')}
        variant={confirmVariant === 'alert' ? 'danger' : 'confirm'}
        open={confirmVariant !== null}
        onClose={() => setConfirmVariant(null)}
        onConfirm={() => setConfirmVariant(null)}
        confirmLabel={t('dev.components_showcase.delete')}
      >
        <p>{t('dev.components_showcase.are_you_sure_you_want_to_permanently_delete')}<strong>3</strong>{t('dev.components_showcase.notification_s')}</p>
      </ConfirmModal>
      <SettingsSaveConfirmModal
        open={settingsOpen}
        submitting={false}
        pendingSectionLabel={t('dev.components_showcase.practice_details')}
        onCancel={() => setSettingsOpen(false)}
        onConfirm={() => setSettingsOpen(false)}
        timezoneHint
        pendingSaveAction="saveTimezone"
        upcomingScheduledCount={4}
        completedOnZoneChangeCount={1}
      />

      <Section title={t('dev.components_showcase.loading')}>
        <Button
          type="button"
          busy={busy}
          busyLabel={t('dev.components_showcase.saving_2')}
          onClick={() => {
            setBusy(true);
            window.setTimeout(() => setBusy(false), 1500);
          }}
        >{t('dev.components_showcase.save_changes')}</Button>
        <Button type="button" variant="secondary" onClick={() => setSection((v) => !v)}>{t('dev.components_showcase.toggle_section_overlay')}</Button>
        <Button type="button" variant="secondary" onClick={() => setTableBusy((v) => !v)}>{t('dev.components_showcase.toggle_table_overlay')}</Button>
        <div style={{ position: 'relative', width: 280, height: 120, border: '1px solid var(--chart-border)', borderRadius: 12 }}>
          <SectionOverlay show={section} message={t('dev.components_showcase.loading_section')} />
          <TableOverlay show={tableBusy} />
        </div>
        <div style={{ position: 'relative', width: 280, height: 120 }}>
          <SectionOverlay show variant="skeleton" message={t('dev.components_showcase.loading_2')} />
        </div>
        <UploadProgress uploading={upload.uploading} progress={upload.progress}>
          <Button type="button" variant="secondary" onClick={fakeUpload}>{t('dev.components_showcase.simulate_upload')}</Button>
        </UploadProgress>
        <BrandMark />
        <HeartbeatLoader />
        <LogoLoader />
      </Section>

      <Section title={t('dev.components_showcase.empty_state')}>
        <EmptyState title={t('dev.components_showcase.no_notifications_yet')} description={t('dev.components_showcase.notifications_will_appear_here_when_there_is')} icon={InboxIcon} />
        <EmptyState
          title={t('dev.components_showcase.no_patients_match_your_filters')}
          description={t('dev.components_showcase.try_a_different_search_or_clear_the_filters')}
          icon={SearchIcon}
          size="compact"
        />
        <EmptyState
          title={t('dev.components_showcase.no_patients_yet')}
          description={t('dev.components_showcase.add_your_first_patient_to_get_started')}
          action={
            <Button type="button" variant="primary">{t('dev.components_showcase.add_first')}</Button>
          }
        />
      </Section>

      <Section title={t('dev.components_showcase.navigation_hints_icons')}>
        <Breadcrumb items={[{ label: t('dev.components_showcase.home'), url: '/patient-dashboard' }, { label: t('dev.components_showcase.dr_demo'), url: '/patient-dashboard/therapist/x' }, { label: t('dev.components_showcase.shoulder_rehabilitation') }]} truncate />
        <Breadcrumb appearance="page" items={[{ label: t('dev.components_showcase.home'), url: '/patient-dashboard' }, { label: t('dev.components_showcase.shoulder_rehabilitation') }]} truncate />
        <Pagination variant="numbered" total={240} perPage={25} currentPage={page} lastPage={10} onPage={setPage} label={t('dev.components_showcase.patients_2')} />
        <Pagination variant="footer" total={240} perPage={50} currentPage={2} hasMore hasPrev onNext={() => undefined} onPrev={() => undefined} label={t('dev.components_showcase.notifications')} />
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, fontSize: 20 }}>
          {ICON_NAMES.map((name) => (
            <span key={name} title={name}>
              <UiIcon name={name} />
            </span>
          ))}
        </div>
      </Section>

      <Section title={t('dev.components_showcase.form_controls')}>
        <Card title={t('dev.components_showcase.patient')} subtitle={t('dev.components_showcase.shared_field_chrome')}>
          <Stack>
            <Grid>
              <Field id="demo-given" label={t('dev.components_showcase.given_name')} required error={nameError}>
                <Input id="demo-given" invalid={Boolean(nameError)} {...fieldA11y('demo-given', nameError)} onChange={() => setNameError(null)} />
              </Field>
              <Field id="demo-family" label={t('dev.components_showcase.family_name')}>
                <Input id="demo-family" placeholder={t('dev.components_showcase.family_name')} />
              </Field>
              <Field id="demo-notes" label={t('dev.components_showcase.notes')} full>
                <Textarea id="demo-notes" defaultValue="Morning stiffness." />
              </Field>
              <Field id="demo-site" label={t('dev.components_showcase.location')}>
                <Select id="demo-site" defaultValue="clinic">
                  <option value="clinic">{t('dev.components_showcase.clinic')}</option>
                  <option value="home">{t('dev.components_showcase.home_visit')}</option>
                </Select>
              </Field>
              <Field id="demo-when" label={t('dev.components_showcase.date')}>
                <DatePicker id="demo-when" defaultValue="2026-11-02" />
              </Field>
            </Grid>
            <Checkbox label={t('dev.components_showcase.consent_to_contact')} defaultChecked />
            <RadioGroup
              name="demo-visit"
              value={visit}
              onChange={setVisit}
              options={[
                { value: 'clinic', label: t('dev.components_showcase.clinic') },
                { value: 'home', label: t('dev.components_showcase.home') },
              ]}
            />
            <Switch id="demo-reminders" checked={reminders} onChange={setReminders} label={reminders ? t('dev.components_showcase.on') : t('dev.components_showcase.off')} />
            <Label>{t('dev.components_showcase.plain_label')}</Label>
            <Grid>
              <Field id="demo-required" label={t('dev.components_showcase.required_field')} required>
                <Input id="demo-required" />
              </Field>
              <Field id="demo-optional" label={t('dev.components_showcase.optional_field')} optional>
                <Input id="demo-optional" placeholder={t('dev.components_showcase.nickname')} />
              </Field>
            </Grid>
            <Grid columns={3}>
              <Field id="demo-cols-a" label={t('dev.components_showcase.given_name')}>
                <Input id="demo-cols-a" />
              </Field>
              <Field id="demo-cols-b" label={t('dev.components_showcase.family_name')}>
                <Input id="demo-cols-b" />
              </Field>
              <Field id="demo-cols-c" label={t('dev.components_showcase.three_columns')}>
                <Input id="demo-cols-c" />
              </Field>
            </Grid>
            <Grid>
              <Field id="demo-caption-dropdown" label={t('dev.components_showcase.caption_dropdown')}>
                <DatePicker id="demo-caption-dropdown" defaultValue="2026-11-02" />
              </Field>
              <Field id="demo-caption-label" label={t('dev.components_showcase.caption_label')}>
                <DatePicker id="demo-caption-label" defaultValue="2026-11-02" captionLayout="label" />
              </Field>
            </Grid>
          </Stack>
        </Card>
        <Button type="button" onClick={() => setFooterOpen(true)}>{t('dev.components_showcase.open_form_footer_cancel')}</Button>
        <FormModal
          title={t('dev.components_showcase.add_patient')}
          dialogId="demo-footer-cancel"
          open={footerOpen}
          onClose={() => setFooterOpen(false)}
          footerCancel
          footer={<Button type="button" onClick={() => setFooterOpen(false)}>{t('dev.components_showcase.save_changes')}</Button>}
        >
          <Field id="demo-footer-name" label={t('dev.components_showcase.full_name')}>
            <Input id="demo-footer-name" />
          </Field>
        </FormModal>
      </Section>

      <Section title={t('dev.components_showcase.surface')}>
        <Cluster>
          <Badge tone="success">{t('dev.components_showcase.active')}</Badge>
          <Badge tone="warning">{t('dev.components_showcase.on_hold')}</Badge>
          <Badge tone="danger">{t('dev.components_showcase.closed')}</Badge>
          <Badge tone="info">{t('dev.components_showcase.info')}</Badge>
          <Badge tone="danger">{t('dev.components_showcase.severe')}</Badge>
          <Badge tone="success">{t('dev.components_showcase.approved')}</Badge>
          <Badge tone="outline">{t('dev.components_showcase.not_activated')}</Badge>
          <Badge tone="info" dot>{t('dev.components_showcase.info')}</Badge>
          <Badge tone="neutral" dot>{t('dev.components_showcase.closed')}</Badge>
        </Cluster>
        <Alert tone="warning">{t('dev.components_showcase.this_case_is_read_only')}</Alert>
        <Alert tone="danger">{t('dev.components_showcase.the_first_name_field_is_required')}</Alert>
        <Tabs
          value={tab}
          onChange={setTab}
          tabs={[
            { id: 'profile', label: t('dev.components_showcase.profile') },
            { id: 'security', label: t('dev.components_showcase.security') },
          ]}
        />
        <Popover trigger={<Button variant="secondary">{t('dev.components_showcase.open_popover')}</Button>}>
          <p>{t('dev.components_showcase.same_panel_as_the_account_menu')}</p>
        </Popover>
        <Tooltip label={t('dev.components_showcase.save_changes')}>
          <Button>{t('dev.components_showcase.hover')}</Button>
        </Tooltip>
        <div style={{ width: '100%' }}>
          <Table
            columns={[{ key: 'patient', header: t('dev.components_showcase.patient') }, { key: 'status', header: t('dev.components_showcase.status') }]}
            rows={[{ patient: 'Elias Saad', status: 'Active' }]}
            empty="No patients"
          />
        </div>
      </Section>

      <Section title={t('dev.components_showcase.form_inputs')}>
        <div style={{ width: 320 }}>
          <PhoneCountryInput id="demo-phone" options={PHONE_OPTIONS} value={phone} onChange={setPhone} />
          <p>{t('dev.components_showcase.e_164')}{phone || '—'}</p>
        </div>
        <div style={{ width: 280 }}>
          <NationalitySelect id="demo-nationality" options={NATIONALITY_OPTIONS} value={nationality} onChange={setNationality} />
          <p>{t('dev.components_showcase.value')}{nationality}</p>
        </div>
      </Section>

      <Section title={t('dev.components_showcase.primitives')}>
        <Avatar fallback="P" />
        <Avatar src="/Images/icon.png" alt={t('dev.components_showcase.theralink')} />
        {(['primary', 'secondary', 'danger', 'ghost'] as const).map((variant) => (
          <Button key={variant} variant={variant}>
            {variant}
          </Button>
        ))}
        <Button size="sm" variant="secondary">{t('dev.components_showcase.small')}</Button>
        <Button size="sm" iconOnly variant="ghost" aria-label={t('dev.components_showcase.toolbar_icon')} icon={<span aria-hidden="true">+</span>}>{t('dev.components_showcase.add')}</Button>
        <DropdownMenu align="end" trigger={<Button variant="secondary">{t('dev.components_showcase.account')}</Button>}>
          <DropdownMenuItem>{t('dev.components_showcase.sign_out')}</DropdownMenuItem>
        </DropdownMenu>
        <div style={{ width: 240 }}>
          <Collapsible defaultOpen persistKey="kit.demo.collapsible">
            <Collapsible.Trigger>{t('dev.components_showcase.clinical')}</Collapsible.Trigger>
            <Collapsible.Content>
              <p>{t('dev.components_showcase.dashboard_patients_appointments')}</p>
            </Collapsible.Content>
          </Collapsible>
        </div>
        <Separator orientation="vertical" />
        <Skeleton width="md" />
      </Section>

      <Section title={t('dev.components_showcase.wrappers')}>
        <div style={{ width: 420, height: 220 }}>
          <ChartJs config={chartConfig} lazy role="img" aria-label={t('dev.components_showcase.pain_levels')} />
        </div>
        <div style={{ width: 520, height: 420 }}>
          <Calendar initialView="timeGridWeek" events={[{ title: t('dev.components_showcase.elias_saad'), start: '2026-11-02T10:00:00', end: '2026-11-02T10:45:00' }]} />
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
