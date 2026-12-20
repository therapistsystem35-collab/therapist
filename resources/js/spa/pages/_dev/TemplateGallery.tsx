import { useState, type ReactNode } from 'react';
import { InboxIcon, PlusIcon } from '@/components/common/icons';
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { ChartCard } from '@/components/common/ChartCard';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { Pagination } from '@/components/common/Pagination';
import { PeriodPicker } from '@/components/common/PeriodPicker';
import { SearchInput } from '@/components/common/SearchInput';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { SettingsSection } from '@/components/common/SettingsSection';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { Tabs } from '@/components/common/Tabs';
import { Textarea } from '@/components/common/Textarea';
import { DetailHeader } from '@/components/common/layout/DetailHeader';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { Stack } from '@/components/common/layout/layout';
import { t } from '@/lib/i18n/t';

/*
 * UI standardization, Phase 0: a gallery of the six page templates the plan defines, built only from the
 * kit that exists today, in the three Physio themes this host can paint. Each frame names the template and
 * what it is for. Phase 4 swaps the hand-assembled rows (filters, row actions, summary) for the new kit
 * components, so a reviewer can compare the same template before and after. Sample data only.
 */

type Theme = 'colored' | 'white' | 'dark';
type Row = { id: string; name: string; initials: string; plan: string; status: string };

const SAMPLE_NAME = 'Maya Saab';

const ROWS: Row[] = [
  { id: '1', name: 'Maya Saab', initials: 'MS', plan: 'Pro', status: 'active' },
  { id: '2', name: 'Karim Daou', initials: 'KD', plan: 'Starter', status: 'trial' },
  { id: '3', name: 'Lina Haddad', initials: 'LH', plan: 'Pro', status: 'expired' },
];

function Frame({ name, purpose, how, theme, children }: { name: string; purpose: string; how: string; theme: Theme; children: ReactNode }) {
  return (
    <Stack gap="2">
      <Stack gap="2">
        <Badge>{name}</Badge>
        <p>{purpose}</p>
        <p>{how}</p>
      </Stack>
      <div data-portal="physio" data-theme={theme}>
        <Card>
          <Stack gap="6">{children}</Stack>
        </Card>
      </div>
    </Stack>
  );
}

function ListTemplate() {
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('all');
  const columns: DataTableColumn<Row>[] = [
    {
      key: 'name',
      header: t('dev.template_gallery.name'),
      render: (row) => (
        <span className="flex items-center gap-3">
          <Avatar fallback={row.initials} />
          <span>{row.name}</span>
        </span>
      ),
    },
    { key: 'plan', header: t('dev.template_gallery.plan') },
    { key: 'status', header: t('dev.template_gallery.status'), render: (row) => <Badge tone={row.status === 'active' ? 'success' : row.status === 'trial' ? 'neutral' : 'warning'}>{t(`dev.template_gallery.status_${row.status}`)}</Badge> },
  ];

  return (
    <>
      <PageHeader title={t('dev.template_gallery.people')} subtitle={t('dev.template_gallery.list_subtitle')} actions={<Button icon={<PlusIcon aria-hidden="true" />}>{t('dev.template_gallery.add')}</Button>} />
      <Toolbar
        search={<SearchInput value={search} placeholder={t('dev.template_gallery.search')} onChange={setSearch} />}
        filters={
          <FilterSelect
            label={t('dev.template_gallery.status')}
            value={status}
            onChange={setStatus}
            options={[
              { value: 'all', label: t('dev.template_gallery.all_statuses') },
              { value: 'active', label: t('dev.template_gallery.status_active') },
            ]}
          />
        }
      />
      <DataTable columns={columns} rows={ROWS} rowKey={(row) => row.id} />
      <Pagination variant="footer" total={3} perPage={20} currentPage={1} hasMore={false} hasPrev={false} label={t('dev.template_gallery.people')} onNext={() => undefined} onPrev={() => undefined} />
    </>
  );
}

function DetailTemplate() {
  const [tab, setTab] = useState('profile');

  return (
    <>
      <DetailHeader
        avatar={<Avatar fallback="MS" size="md" tone="primary" />}
        title={SAMPLE_NAME}
        meta="maya@example.test"
        badges={<Badge tone="success">{t('dev.template_gallery.status_active')}</Badge>}
        actions={<Button variant="secondary">{t('dev.template_gallery.edit')}</Button>}
      />
      <Tabs
        label={t('dev.template_gallery.sections')}
        value={tab}
        onChange={setTab}
        tabs={[
          { id: 'profile', label: t('dev.template_gallery.profile') },
          { id: 'activity', label: t('dev.template_gallery.activity'), hint: '3' },
        ]}
      >
        <Card title={t('dev.template_gallery.information')}>
          <DescriptionList
            columns={2}
            items={[
              { label: t('dev.template_gallery.email'), value: 'maya@example.test' },
              { label: t('dev.template_gallery.plan'), value: 'Pro' },
            ]}
          />
        </Card>
      </Tabs>
    </>
  );
}

function FormTemplate() {
  return (
    <>
      <PageHeader title={t('dev.template_gallery.new_post')} subtitle={t('dev.template_gallery.form_subtitle')} />
      <Card title={t('dev.template_gallery.details')}>
        <Stack gap="4">
          <Field id="gallery-title" label={t('dev.template_gallery.title')} required>
            <Input id="gallery-title" defaultValue="Knee rehab basics" />
          </Field>
          <Field id="gallery-body" label={t('dev.template_gallery.body')}>
            <Textarea id="gallery-body" rows={3} />
          </Field>
        </Stack>
      </Card>
      <Toolbar actions={<><Button variant="secondary">{t('dev.template_gallery.cancel')}</Button><Button>{t('dev.template_gallery.save')}</Button></>} />
    </>
  );
}

function SettingsTemplate() {
  return (
    <>
      <PageHeader title={t('dev.template_gallery.settings')} subtitle={t('dev.template_gallery.settings_subtitle')} />
      <SettingsSection title={t('dev.template_gallery.profile')} description={t('dev.template_gallery.profile_help')}>
        <Field id="gallery-name" label={t('dev.template_gallery.name')}>
          <Input id="gallery-name" defaultValue="Maya Saab" />
        </Field>
        <Button>{t('dev.template_gallery.save')}</Button>
      </SettingsSection>
      <SettingsSection title={t('dev.template_gallery.reminders')} description={t('dev.template_gallery.reminders_help')}>
        <Field id="gallery-time" label={t('dev.template_gallery.time')}>
          <Input id="gallery-time" defaultValue="09:00" />
        </Field>
      </SettingsSection>
    </>
  );
}

function OverviewTemplate() {
  const [period, setPeriod] = useState('monthly');

  return (
    <>
      <PageHeader title={t('dev.template_gallery.overview')} subtitle={t('dev.template_gallery.overview_subtitle')} />
      <PeriodPicker value={period} onChange={setPeriod} />
      <StatGrid>
        <StatCard label={t('dev.template_gallery.patients')} value="128" delta="+6%" tone="success" />
        <StatCard label={t('dev.template_gallery.sessions')} value="342" />
        <StatCard label={t('dev.template_gallery.revenue')} value="$4,120" loading />
      </StatGrid>
      <ChartCard title={t('dev.template_gallery.sessions_over_time')}>
        <EmptyState size="compact" icon={InboxIcon} title={t('dev.template_gallery.no_data')} description={t('dev.template_gallery.no_data_help')} />
      </ChartCard>
    </>
  );
}

function WorkspaceTemplate() {
  const [view, setView] = useState('week');

  return (
    <>
      <Toolbar
        search={<SegmentedControl label={t('dev.template_gallery.view')} value={view} onChange={setView} options={[{ value: 'day', label: t('dev.template_gallery.day') }, { value: 'week', label: t('dev.template_gallery.week') }, { value: 'month', label: t('dev.template_gallery.month') }]} />}
        actions={<Button>{t('dev.template_gallery.new_appointment')}</Button>}
      />
      <Card>
        <EmptyState size="compact" title={t('dev.template_gallery.canvas')} description={t('dev.template_gallery.canvas_help')} />
      </Card>
    </>
  );
}

export function TemplateGallery() {
  const [theme, setTheme] = useState<Theme>('colored');

  return (
    <Stack gap="6">
      <PageHeader
        title={t('dev.template_gallery.heading')}
        subtitle={t('dev.template_gallery.intro')}
        actions={
          <SegmentedControl
            label={t('dev.template_gallery.theme')}
            value={theme}
            onChange={(value) => setTheme(value as Theme)}
            options={[
              { value: 'colored', label: t('dev.template_gallery.theme_colored') },
              { value: 'white', label: t('dev.template_gallery.theme_white') },
              { value: 'dark', label: t('dev.template_gallery.theme_dark') },
            ]}
          />
        }
      />
      <Frame name={t('dev.template_gallery.template_list')} purpose={t('dev.template_gallery.template_list_purpose')} how={t('dev.template_gallery.template_list_how')} theme={theme}><ListTemplate /></Frame>
      <Frame name={t('dev.template_gallery.template_detail')} purpose={t('dev.template_gallery.template_detail_purpose')} how={t('dev.template_gallery.template_detail_how')} theme={theme}><DetailTemplate /></Frame>
      <Frame name={t('dev.template_gallery.template_form')} purpose={t('dev.template_gallery.template_form_purpose')} how={t('dev.template_gallery.template_form_how')} theme={theme}><FormTemplate /></Frame>
      <Frame name={t('dev.template_gallery.template_settings')} purpose={t('dev.template_gallery.template_settings_purpose')} how={t('dev.template_gallery.template_settings_how')} theme={theme}><SettingsTemplate /></Frame>
      <Frame name={t('dev.template_gallery.template_overview')} purpose={t('dev.template_gallery.template_overview_purpose')} how={t('dev.template_gallery.template_overview_how')} theme={theme}><OverviewTemplate /></Frame>
      <Frame name={t('dev.template_gallery.template_workspace')} purpose={t('dev.template_gallery.template_workspace_purpose')} how={t('dev.template_gallery.template_workspace_how')} theme={theme}><WorkspaceTemplate /></Frame>
    </Stack>
  );
}
