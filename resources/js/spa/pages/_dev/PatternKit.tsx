import { useState, type ReactNode } from 'react';
import { CalendarDaysIcon, EllipsisVerticalIcon, EyeIcon, FileTextIcon, FolderOpenIcon, HeartIcon, Icon, InboxIcon, PencilIcon, PlusIcon, Trash2Icon } from '@/components/common/icons';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { CheckList } from '@/components/common/CheckList';
import { ChoiceCards } from '@/components/common/ChoiceCards';
import { ChoiceGroup } from '@/components/common/ChoiceGroup';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DateRangeFilter, type DateRange } from '@/components/common/DateRangeFilter';
import { EmptyState } from '@/components/common/EmptyState';
import { Field } from '@/components/common/Field';
import { FileField } from '@/components/common/FileField';
import { FilesBrowser, FilesSearchField, FilesTree, FilesTreeEmpty, FilesTreeGroup, FilesTreeTools, FilesUploadBar, FileTypePills } from '@/components/common/FilesBrowser';
import { FilePreviewPanel } from '@/components/common/FilePreviewPanel';
import { FilterBar } from '@/components/common/FilterBar';
import { FilterSelect } from '@/components/common/FilterSelect';
import { FolderTile } from '@/components/common/FolderTile';
import { FormSection } from '@/components/common/FormSection';
import { IdentityCell } from '@/components/common/IdentityCell';
import { InfoChip } from '@/components/common/InfoChip';
import { InfoActions, InfoGroup, InfoGroups } from '@/components/common/InfoGroup';
import { InlineLink } from '@/components/common/InlineLink';
import { Input } from '@/components/common/Input';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { PasswordInput } from '@/components/common/PasswordInput';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { RecordCard } from '@/components/common/RecordCard';
import { RowActions } from '@/components/common/RowActions';
import { SearchInput } from '@/components/common/SearchInput';
import { SectionCard } from '@/components/common/SectionCard';
import { StatusDot, type StatusDotTone } from '@/components/common/StatusDot';
import { StickySaveBar } from '@/components/common/StickySaveBar';
import { SummaryStrip } from '@/components/common/SummaryStrip';
import { Tabs } from '@/components/common/Tabs';
import { TimeField, type TimeValue } from '@/components/common/TimeField';
import { EntityHeader } from '@/components/common/layout/EntityHeader';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { PageIdentityHeader } from '@/components/common/layout/PageIdentityHeader';
import { Stack } from '@/components/common/layout/layout';
import { AppointmentBookingFields, blankBookingFields } from '../shared/appointments/AppointmentBookingFields';
import { t } from '@/lib/i18n/t';
import { AppointmentChainDemo } from './AppointmentChainDemo';
import { RecordFormDemo } from './RecordFormDemo';
import { RecordTableDemo } from './RecordTableDemo';

/*
 * UI standardization, Phase 4: the new patterns, one demo each, so they can be reviewed in the browser (light, dark,
 * phone width). Sample data only; nothing here calls the API.
 */

type Person = { id: string; name: string; initials: string; role: string };

const PEOPLE: Person[] = [
  { id: '1', name: 'Maya Saab', initials: 'MS', role: 'Sports' },
  { id: '2', name: 'Karim Daou', initials: 'KD', role: 'Neuro' },
];

const SAMPLE_NAME = 'Maya Saab';
const SAMPLE_EMAIL = 'maya@example.test';

const OPTIONS = {
  durations: { '30': '30 min', '45': '45 min' },
  types: { followup: 'Follow-up', assessment: 'Assessment' },
  locations: [{ id: 'L1', name: 'Hamra clinic' }, { id: 'L2', name: 'Achrafieh clinic' }],
  requiresClinicLocation: false,
};

function Demo({ title, children }: { title: string; children: ReactNode }) {
  return (
    <Card title={title}>
      <Stack gap="4">{children}</Stack>
    </Card>
  );
}

function FilterBarDemo() {
  const [q, setQ] = useState('');
  const [status, setStatus] = useState('all');
  const [draft, setDraft] = useState('');
  const [plan, setPlan] = useState('all');
  const statusOptions = [{ value: 'all', label: t('dev.pattern_kit.all') }, { value: 'active', label: t('dev.pattern_kit.active') }];
  const planOptions = [{ value: 'all', label: t('dev.pattern_kit.all') }, { value: 'pro', label: t('dev.pattern_kit.pro') }];

  return (
    <Demo title={t('dev.pattern_kit.filter_bar')}>
      <p>{t('dev.pattern_kit.immediate_mode')}</p>
      <FilterBar
        search={{ value: q, onChange: setQ, placeholder: t('dev.pattern_kit.search'), debounceMs: 300 }}
        filters={<FilterSelect label={t('dev.pattern_kit.status')} value={status} onChange={setStatus} options={statusOptions} />}
        active={q !== '' || status !== 'all'}
        onClear={() => { setQ(''); setStatus('all'); }}
        actions={<Button variant="secondary">{t('dev.pattern_kit.export')}</Button>}
      />
      <p>{t('dev.pattern_kit.apply_mode')}</p>
      <FilterBar
        search={{ value: draft, onChange: setDraft, placeholder: t('dev.pattern_kit.search') }}
        onApply={() => undefined}
        more={<FilterSelect label={t('dev.pattern_kit.plan')} value={plan} onChange={setPlan} options={planOptions} />}
        moreCount={plan === 'all' ? 0 : 1}
        active={draft !== '' || plan !== 'all'}
        onClear={() => { setDraft(''); setPlan('all'); }}
      />
      <p>{t('dev.pattern_kit.collapse_on_mobile')}</p>
      <FilterBar
        collapseOnMobile
        search={{ value: q, onChange: setQ, placeholder: t('dev.pattern_kit.search') }}
        filters={<FilterSelect label={t('dev.pattern_kit.status')} value={status} onChange={setStatus} options={statusOptions} />}
        moreCount={status === 'all' ? 0 : 1}
        active={q !== '' || status !== 'all'}
        onClear={() => { setQ(''); setStatus('all'); }}
      />
    </Demo>
  );
}

function ListDemo() {
  const [period, setPeriod] = useState('monthly');
  const [range, setRange] = useState<DateRange>({ from: '', to: '' });
  const columns: DataTableColumn<Person>[] = [
    { key: 'name', header: t('dev.pattern_kit.name'), render: (row) => <IdentityCell name={row.name} subtitle={row.role} initials={row.initials} to="/admin-dashboard/therapists" /> },
    {
      key: 'actions',
      header: <span className="sr-only">{t('dev.pattern_kit.actions')}</span>,
      align: 'end',
      render: (row) => (
        <RowActions
          label={row.name}
          primary={{ label: t('dev.pattern_kit.view'), icon: <Icon icon={EyeIcon} />, to: '/admin-dashboard/therapists' }}
          items={[
            { label: t('dev.pattern_kit.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => undefined },
            { label: t('dev.pattern_kit.edit'), icon: <Icon icon={PencilIcon} />, onSelect: () => undefined },
          ]}
        />
      ),
    },
  ];

  return (
    <Demo title={t('dev.pattern_kit.list_pieces')}>
      <SummaryStrip label={t('dev.pattern_kit.summary')} items={[{ label: t('dev.pattern_kit.patients'), value: '42' }, { label: t('dev.pattern_kit.open_cases'), value: '17' }]} />
      <SummaryStrip label={t('dev.pattern_kit.summary')} loading items={[{ label: t('dev.pattern_kit.patients'), value: '0' }, { label: t('dev.pattern_kit.open_cases'), value: '0' }]} />
      <DateRangeFilter value={period} onChange={setPeriod} range={range} onRange={setRange} onClear={() => { setRange({ from: '', to: '' }); setPeriod('monthly'); }} />
      <DataTable columns={columns} rows={PEOPLE} rowKey={(row) => row.id} />
      <IdentityCell name={SAMPLE_NAME} subtitle={t('dev.pattern_kit.tone_auto')} initials="MS" />
      <IdentityCell name={SAMPLE_NAME} subtitle={t('dev.pattern_kit.tone_primary')} initials="MS" tone="primary" />
    </Demo>
  );
}

function FormDemo() {
  const [time, setTime] = useState<TimeValue>({ hour: '9', minute: '00', period: 'AM' });
  const [password, setPassword] = useState('');
  const [accept, setAccept] = useState('self');
  const [scope, setScope] = useState('full');
  const [sections, setSections] = useState<Record<string, boolean>>({ cases: true, notes: false });
  const [progress, setProgress] = useState(0);
  const [fields, setFields] = useState(blankBookingFields('2026-06-10', 'L1'));

  return (
    <Demo title={t('dev.pattern_kit.form_pieces')}>
      <FormSection title={t('dev.pattern_kit.contact')} description={t('dev.pattern_kit.contact_help')} columns={2}>
        <Field id="pk-email" label={t('dev.pattern_kit.email')}>
          <Input id="pk-email" defaultValue="maya@example.test" />
        </Field>
        <Field id="pk-time" label={t('dev.pattern_kit.time')}>
          <TimeField id="pk-time" value={time} onChange={(patch) => setTime({ ...time, ...patch })} />
        </Field>
        <Field id="pk-password" label={t('dev.pattern_kit.new_password')} error={password.length > 0 && password.length < 8 ? t('dev.pattern_kit.too_short') : null}>
          <PasswordInput id="pk-password" value={password} onChange={(event) => setPassword(event.target.value)} />
        </Field>
        <Field id="pk-file" label={t('dev.pattern_kit.document')}>
          <FileField id="pk-file" accept=".pdf" uploading={progress > 0 && progress < 100} progress={progress} onChange={() => setProgress(60)} />
        </Field>
      </FormSection>
      <FormSection title={t('dev.pattern_kit.choice_group')}>
        <ChoiceGroup
          label={t('dev.pattern_kit.accept_as')}
          value={accept}
          onChange={setAccept}
          options={[
            { value: 'self', label: t('dev.pattern_kit.patient'), hint: t('dev.pattern_kit.patient_hint') },
            { value: 'guardian', label: t('dev.pattern_kit.guardian'), hint: t('dev.pattern_kit.guardian_hint') },
          ]}
        />
      </FormSection>
      <FormSection title={t('dev.pattern_kit.choice_cards')}>
        <ChoiceCards
          label={t('physio.patients_patient_profile_page.export_scope')}
          value={scope}
          onChange={setScope}
          options={[
            { value: 'full', icon: FileTextIcon, title: t('physio.patients_patient_profile_page.full_record'), description: t('physio.patients_patient_profile_page.full_record_description') },
            { value: 'cases', icon: FolderOpenIcon, title: t('physio.patients_patient_profile_page.cases_only'), description: t('physio.patients_patient_profile_page.cases_only_description') },
          ]}
        />
      </FormSection>
      <FormSection title={t('dev.pattern_kit.check_list')}>
        <CheckList
          items={[
            { value: 'cases', label: t('physio.patients_patient_profile_page.export_section_cases'), checked: sections.cases === true },
            { value: 'notes', label: t('physio.patients_patient_profile_page.export_section_notes'), checked: sections.notes === true },
          ]}
          onChange={(value, checked) => setSections({ ...sections, [value]: checked })}
        />
      </FormSection>
      <FormSection title={t('dev.pattern_kit.booking_fields')}>
        <AppointmentBookingFields idPrefix="pk-booking" fields={fields} options={OPTIONS} onChange={(patch) => setFields({ ...fields, ...patch })} />
      </FormSection>
      <StickySaveBar dirty onSave={() => undefined} onCancel={() => undefined} />
    </Demo>
  );
}

type SampleCase = { id: number; name: string; status: 'active' | 'on_hold' | 'closed' };

const SAMPLE_CASES: SampleCase[] = [
  { id: 1, name: 'Knee sprain', status: 'active' },
  { id: 2, name: 'Lower back pain', status: 'on_hold' },
  { id: 3, name: 'Shoulder impingement', status: 'closed' },
];

const CASE_TONE: Record<SampleCase['status'], StatusDotTone> = { active: 'success', on_hold: 'warning', closed: 'neutral' };

/** The physio patient profile's pieces (Filament parity): header, information card, cases card. */
function RecordDemo() {
  const [q, setQ] = useState('');
  const statusLabel = { active: t('dev.pattern_kit.active'), on_hold: t('dev.pattern_kit.on_hold'), closed: t('dev.pattern_kit.closed') };
  const rows = SAMPLE_CASES.filter((row) => row.name.toLowerCase().includes(q.toLowerCase()));
  const columns: DataTableColumn<SampleCase>[] = [
    { key: 'name', header: t('dev.pattern_kit.case_title') },
    { key: 'status', header: t('dev.pattern_kit.status'), render: (row) => <StatusDot tone={CASE_TONE[row.status]}>{statusLabel[row.status]}</StatusDot> },
    {
      key: 'actions',
      header: <span className="sr-only">{t('dev.pattern_kit.actions')}</span>,
      align: 'end',
      render: (row) => (
        <RowActions
          variant="outlined"
          label={row.name}
          primary={row.status === 'closed' ? undefined : { label: t('dev.pattern_kit.edit'), icon: <Icon icon={PencilIcon} />, onSelect: () => undefined }}
          secondary={{ label: t('dev.pattern_kit.view'), icon: <Icon icon={EyeIcon} />, to: '/physio-dashboard/patients', tone: 'view' }}
        />
      ),
    },
  ];

  return (
    <Demo title={t('dev.pattern_kit.record_pieces')}>
      <PageIdentityHeader
        initials="MS"
        name={SAMPLE_NAME}
        actions={
          <>
            <Button variant="tinted" size="record" icon={<Icon icon={CalendarDaysIcon} />}>{t('dev.pattern_kit.schedule')}</Button>
            <Button variant="outlined" size="record" iconOnly icon={<Icon icon={EllipsisVerticalIcon} />}>{t('dev.pattern_kit.more_actions')}</Button>
          </>
        }
      />
      <SectionCard
        eyebrow={t('dev.pattern_kit.patient_information')}
        subtitle={t('dev.pattern_kit.demographics_and_contact')}
        collapsedSubtitle={t('dev.pattern_kit.show_details')}
        badge={<Badge tone="success" appearance="record">{t('dev.pattern_kit.active')}</Badge>}
        toggleLabel={t('dev.pattern_kit.record_toggle')}
        collapsible
      >
        <InfoGroups>
          <InfoGroup title={t('dev.pattern_kit.identity')} rows={[{ label: t('dev.pattern_kit.file_number'), value: 'P-0015' }, { label: t('dev.pattern_kit.age'), value: null }]} />
          <InfoGroup
            title={t('dev.pattern_kit.contact')}
            rows={[
              { label: t('dev.pattern_kit.phone'), value: <InlineLink variant="info" dir="ltr" href="tel:+96181995000">+961 81 995 000</InlineLink> },
              { label: t('dev.pattern_kit.email'), value: <InlineLink variant="info" truncate href={`mailto:${SAMPLE_EMAIL}`}>{SAMPLE_EMAIL}</InlineLink> },
            ]}
          />
          <InfoActions label={t('dev.pattern_kit.shortcuts')}>
            <InfoChip label={t('dev.pattern_kit.cases')} value={t('dev.pattern_kit.cases_active', { count: 2 })} suffix="/ 3" onClick={() => undefined} />
            <InfoChip label={t('dev.pattern_kit.next_visit')} value={t('dev.pattern_kit.book_now')} onClick={() => undefined} />
            <FolderTile to="/physio-dashboard/patients" icon={FileTextIcon} title={t('dev.pattern_kit.subjective_info')} count={t('dev.pattern_kit.intake_forms')} filled />
            <FolderTile to="/physio-dashboard/patients" icon={HeartIcon} variant="medical" title={t('dev.pattern_kit.health_profile')} count={t('dev.pattern_kit.not_filled')} />
          </InfoActions>
        </InfoGroups>
      </SectionCard>
      <SectionCard
        collapsible
        toolbarStart={<SearchInput variant="record" value={q} onChange={setQ} placeholder={t('dev.pattern_kit.search_cases')} />}
        toolbarEnd={<Button size="record" icon={<Icon icon={PlusIcon} />}>{t('dev.pattern_kit.new_case')}</Button>}
        toggleLabel={t('dev.pattern_kit.toggle_cases')}
        bodyLabel={t('dev.pattern_kit.cases_list')}
      >
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(row) => row.id}
          onRowClick={() => undefined}
          mobile={(row) => (
            <RecordCard
              title={row.name}
              subtitle={t('dev.pattern_kit.record_card_subtitle')}
              status={<StatusDot tone={CASE_TONE[row.status]} size="md">{statusLabel[row.status]}</StatusDot>}
              details={[t('dev.pattern_kit.record_card_detail')]}
              aside={t('dev.pattern_kit.record_card_date')}
              inactive={row.status !== 'active'}
              to="/physio-dashboard/patients"
              label={row.name}
            />
          )}
          headerTone="caps"
          density="relaxed"
          frame="flush"
          pagination={{ page: 1, lastPage: 1, total: rows.length, perPage: 10, onPage: () => undefined, summary: true, label: t('dev.pattern_kit.cases_label') }}
        />
      </SectionCard>
      <Badge tone="neutral" appearance="record">{t('dev.pattern_kit.inactive')}</Badge>
    </Demo>
  );
}

function RecordTabsDemo() {
  const [tab, setTab] = useState('chronic');
  const tabs = [
    { id: 'chronic', label: t('dev.pattern_kit.tab_chronic') },
    { id: 'allergy', label: t('dev.pattern_kit.tab_allergies') },
    { id: 'rehab', label: t('dev.pattern_kit.tab_rehab') },
    { id: 'surgical', label: t('dev.pattern_kit.tab_surgical') },
    { id: 'medications', label: t('dev.pattern_kit.tab_medication') },
    { id: 'documents', label: t('dev.pattern_kit.tab_documents') },
  ];

  return (
    <Demo title={t('dev.pattern_kit.record_tabs')}>
      <Tabs appearance="record" tabs={tabs} value={tab} onChange={setTab} label={t('dev.pattern_kit.record_tabs_label')}>
        <EmptyState title={tabs.find((item) => item.id === tab)?.label ?? ''} />
      </Tabs>
    </Demo>
  );
}

function PageDemo() {
  const [state, setState] = useState<'pending' | 'error' | 'data' | 'empty'>('pending');
  const query = { data: state === 'data' ? ['Maya Saab'] : state === 'empty' ? [] : undefined, isError: state === 'error', isFetching: false, refetch: () => setState('data') };

  return (
    <Demo title={t('dev.pattern_kit.page_pieces')}>
      <EntityHeader back={{ to: '/admin-dashboard/therapists', label: t('dev.pattern_kit.back_to_list') }} title={SAMPLE_NAME} meta={SAMPLE_EMAIL} avatar={<IdentityCell name="" initials="MS" size="md" />} actions={<Button variant="secondary">{t('dev.pattern_kit.edit')}</Button>} />
      <Stack gap="2">
        <p>{t('dev.pattern_kit.query_boundary')}</p>
        <div>
          {(['pending', 'error', 'data', 'empty'] as const).map((next) => (
            <Button key={next} variant={state === next ? 'primary' : 'secondary'} size="sm" onClick={() => setState(next)}>{t(`dev.pattern_kit.state_${next}`)}</Button>
          ))}
        </div>
        <QueryBoundary query={query} variant="detail" size="compact" empty={{ when: (rows) => rows.length === 0, state: <EmptyState size="compact" icon={InboxIcon} title={t('dev.pattern_kit.nothing_here')} /> }}>
          {(rows) => <p>{rows.join(', ')}</p>}
        </QueryBoundary>
      </Stack>
      <p>{t('dev.pattern_kit.page_skeleton')}</p>
      <PageSkeleton variant="list" />
      <PageSkeleton variant="form" />
    </Demo>
  );
}

/** FilesBrowser (Filament global documents modal); in the app it sits in `FormModal size="files" headerTone="subtle" bodyFlush`. */
function FilesBrowserDemo() {
  const [query, setQuery] = useState('');
  const [type, setType] = useState<'all' | 'pdf' | 'images'>('all');
  const [open, setOpen] = useState(true);

  return (
    <Demo title={t('dev.pattern_kit.files_browser')}>
      <FilesBrowser
        toolbar={(
          <>
            <FilesSearchField value={query} placeholder={t('dev.pattern_kit.files_search')} label={t('dev.pattern_kit.files_search')} onChange={setQuery} />
            <FileTypePills
              label={t('dev.pattern_kit.files_type')}
              value={type}
              options={[
                { value: 'all', label: t('dev.pattern_kit.all') },
                { value: 'pdf', label: t('dev.pattern_kit.files_pdf') },
                { value: 'images', label: t('dev.pattern_kit.files_images') },
              ]}
              onChange={setType}
            />
          </>
        )}
        tree={(
          <>
            <FilesTreeTools summary={t('dev.pattern_kit.files_shown')} expandLabel={t('dev.pattern_kit.files_expand')} collapseLabel={t('dev.pattern_kit.files_collapse')} onExpand={() => setOpen(true)} onCollapse={() => setOpen(false)} />
            <FilesTree title={t('dev.pattern_kit.files_root')} count={0}>
              <FilesTreeGroup title={t('dev.pattern_kit.files_general')} count={0} open={open} onOpenChange={setOpen}>
                <FilesTreeEmpty>{t('dev.pattern_kit.files_none')}</FilesTreeEmpty>
              </FilesTreeGroup>
              <FilesTreeGroup title={SAMPLE_NAME} count={0} open={false} onOpenChange={() => undefined} closedLabel={t('dev.pattern_kit.files_closed')} />
            </FilesTree>
          </>
        )}
        preview={<FilePreviewPanel framed={false} emptyTitle={t('dev.pattern_kit.files_select')} emptyDescription={t('dev.pattern_kit.files_select_hint')} />}
        footer={(
          <FilesUploadBar
            id="pattern-kit-files-group"
            label={t('dev.pattern_kit.files_upload_to')}
            groupLabel={t('dev.pattern_kit.files_group')}
            group="general"
            groups={[{ value: 'general', label: t('dev.pattern_kit.files_general'), count: 0 }]}
            onGroupChange={() => undefined}
            buttonLabel={t('dev.pattern_kit.files_upload')}
            busy={false}
            busyLabel={t('dev.pattern_kit.files_upload')}
            progress={0}
            progressLabel={t('dev.pattern_kit.files_upload')}
            accept=".pdf"
            onFiles={() => undefined}
            status={t('dev.pattern_kit.files_hint')}
          />
        )}
      />
    </Demo>
  );
}

export function PatternKit() {
  return (
    <Stack gap="6">
      <PageHeader title={t('dev.pattern_kit.heading')} subtitle={t('dev.pattern_kit.intro')} />
      <FilterBarDemo />
      <ListDemo />
      <FormDemo />
      <PageDemo />
      <RecordDemo />
      <RecordTabsDemo />
      <RecordTableDemo />
      <FilesBrowserDemo />
      <AppointmentChainDemo />
      <RecordFormDemo />
    </Stack>
  );
}
