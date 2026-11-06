import { useMemo, useState } from 'react';
import { UsersIcon } from '@/components/common/icons';
import type { ChartConfiguration } from 'chart.js';

import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { Input } from '@/components/common/Input';
import { FilterChips, FilterSelect } from '@/components/common/FilterSelect';
import { PeriodPicker } from '@/components/common/PeriodPicker';
import { SearchInput } from '@/components/common/SearchInput';
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { ChartCard } from '@/components/common/ChartCard';
import { DataTable } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { DetailHeader } from '@/components/common/layout/DetailHeader';
import { Drawer } from '@/components/common/Drawer';
import { FileList } from '@/components/common/FileList';
import { List, ListRow } from '@/components/common/List';
import { MediaCard } from '@/components/common/MediaCard';
import { PricingCard } from '@/components/common/PricingCard';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { SettingsSection } from '@/components/common/SettingsSection';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { Timeline } from '@/components/common/Timeline';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { UploadZone } from '@/components/common/UploadZone';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

const STATUS = [
  { value: 'all', get label() { return t('dev.stage_two_kit.all'); } },
  { value: 'active', get label() { return t('dev.stage_two_kit.active'); } },
  { value: 'hold', get label() { return t('dev.stage_two_kit.on_hold'); } },
];

const ROWS = [
  { id: '1', name: 'Nour Haddad', email: 'nour@example.com', status: 'Active' },
  { id: '2', name: 'Elias Saad', email: 'elias@example.com', status: 'On hold' },
];

/**
 * Living examples of the Stage 2b components.
 * A page passes only the props named on each component.
 */
export function StageTwoKit() {
  const [query, setQuery] = useState('');
  const [status, setStatus] = useState('all');
  const [chip, setChip] = useState('clinic');
  const [period, setPeriod] = useState('monthly');
  const [view, setView] = useState('list');
  const [page, setPage] = useState(1);
  const [picked, setPicked] = useState('Nour Haddad');
  const [drawer, setDrawer] = useState(false);
  const [progress, setProgress] = useState<number | undefined>(undefined);
  const [files, setFiles] = useState([
    { id: 'report', name: 'Intake report.pdf', meta: t('dev.stage_two_kit.1_2_mb'), href: '#' },
  ]);

  const chartConfig = useMemo<ChartConfiguration<'line'>>(
    () => ({
      type: 'line',
      data: {
        labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'],
        datasets: [{ label: t('dev.stage_two_kit.sessions'), data: [4, 6, 5, 8, 7], borderColor: 'currentColor', tension: 0.3 }],
      },
      options: { responsive: true, maintainAspectRatio: false },
    }),
    [],
  );

  return (
    <section className="grid w-full gap-6">
      <h2 >{t('dev.stage_two_kit.stage_2_components')}</h2>

      <StatGrid>
        <StatCard label={t('dev.stage_two_kit.active_patients')} value="128" delta={t('dev.stage_two_kit.12_this_month')} tone="success" icon={<UsersIcon  />} />
        <StatCard label={t('dev.stage_two_kit.sessions')} value="46" delta={t('dev.stage_two_kit.4_fewer')} tone="warning" icon={<UsersIcon  />} />
        <StatCard label={t('dev.stage_two_kit.loading')} value="—" loading />
      </StatGrid>

      <Toolbar
        search={<SearchInput value={query} placeholder={t('dev.stage_two_kit.search_patients')} onChange={setQuery} onSubmit={() => undefined} />}
        filters={
          <>
            <FilterSelect label={t('dev.stage_two_kit.status')} value={status} options={STATUS} onChange={setStatus} />
            <FilterChips label={t('dev.stage_two_kit.visit')} value={chip} options={[{ value: 'clinic', label: t('dev.stage_two_kit.clinic') }, { value: 'home', label: t('dev.stage_two_kit.home') }]} onChange={setChip} />
          </>
        }
        actions={<Button type="button" onClick={() => setDrawer(true)}>{t('dev.stage_two_kit.filters')}</Button>}
      />

      <SegmentedControl
        label={t('dev.stage_two_kit.layout')}
        value={view}
        options={[{ value: 'list', label: t('dev.stage_two_kit.list') }, { value: 'grid', label: t('dev.stage_two_kit.grid') }]}
        onChange={setView}
      />

      <DataTable
        columns={[
          { key: 'name', header: t('dev.stage_two_kit.patient') },
          { key: 'email', header: t('dev.stage_two_kit.email'), hideBelow: 'xl' },
          { key: 'status', header: t('dev.stage_two_kit.status') },
        ]}
        rows={ROWS.filter((row) => query === '' || row.name.toLowerCase().includes(query.toLowerCase()))}
        rowKey={(row) => row.id}
        onRowClick={(row) => setPicked(row.name)}
        emphasized={(row) => row.id === '1'}
        empty="No patients match that search."
        pagination={{ page, lastPage: 3, onPage: setPage }}
      />
      <p >{t('dev.stage_two_kit.selected')}{picked}</p>

      <PeriodPicker
        value={period}
        onChange={setPeriod}
        custom={
          <div className="flex flex-wrap gap-3">
            <DatePicker id="kit-period-from" aria-label={t('dev.stage_two_kit.from')} />
            <DatePicker id="kit-period-to" aria-label={t('dev.stage_two_kit.to')} />
          </div>
        }
      />

      <DetailHeader
        avatar={<Avatar fallback="NH" alt="" />}
        title={t('dev.stage_two_kit.nour_haddad')}
        meta={t('dev.stage_two_kit.patient_since_march_2024')}
        badges={<Badge tone="success">{t('dev.stage_two_kit.active')}</Badge>}
        actions={<Button type="button" variant="secondary">{t('dev.stage_two_kit.edit')}</Button>}
      />

      <DescriptionList
        columns={2}
        items={[
          { label: t('dev.stage_two_kit.phone'), value: '+961 70 123 456' },
          { label: t('dev.stage_two_kit.nationality'), value: 'Lebanese' },
          { label: t('dev.stage_two_kit.clinic'), value: 'Cedar Physio' },
          { label: t('dev.stage_two_kit.therapist'), value: 'Elias Saad' },
        ]}
      />

      <ChartCard title={t('dev.stage_two_kit.sessions_this_week')} actions={<Button type="button" variant="ghost" size="sm">{t('dev.stage_two_kit.export')}</Button>}>
        <div className="w-full">
          <ChartJs config={chartConfig} aria-label={t('dev.stage_two_kit.sessions_this_week')} />
        </div>
      </ChartCard>

      <Timeline
        items={['Intake completed', 'First session', 'Plan updated']}
        renderItem={(item) => <p >{item}</p>}
      />

      <List label={t('dev.stage_two_kit.notifications')}>
        <ListRow title={t('dev.stage_two_kit.appointment_confirmed')} meta={t('dev.stage_two_kit.today_10_00')} trailing="Now" unread onClick={() => undefined} />
        <ListRow title={t('dev.stage_two_kit.invoice_paid')} meta={t('dev.stage_two_kit.yesterday')} trailing="Read" />
      </List>

      <FileList files={files.map((file) => ({ ...file, onRemove: () => setFiles((current) => current.filter((item) => item.id !== file.id)) }))} />
      <UploadZone accept="application/pdf,image/*" progress={progress} onUpload={() => setProgress(40)} />

      <div className="grid gap-4 md:grid-cols-2">
        <PricingCard
          name="Clinic"
          price="$49 / month"
          features={['Unlimited patients', 'Exercise library', 'Online booking']}
          current
          action={<Button type="button">{t('dev.stage_two_kit.current_plan')}</Button>}
        />
        <PricingCard
          name="Practice"
          price="$29 / month"
          features={['Up to 40 patients', 'Exercise library']}
          action={<Button type="button" variant="secondary">{t('dev.stage_two_kit.choose_plan')}</Button>}
        />
      </div>

      <div className="grid gap-4 md:grid-cols-2">
        <MediaCard title={t('dev.stage_two_kit.shoulder_stretch')} meta={t('dev.stage_two_kit.8_minutes_mobility')} badges={<Badge>{t('dev.stage_two_kit.upper_body')}</Badge>} onClick={() => undefined} />
        <MediaCard title={t('dev.stage_two_kit.elias_saad')} meta={t('dev.stage_two_kit.orthopedics')} image={<span className="w-full" />} />
      </div>

      <SettingsSection title={t('dev.stage_two_kit.practice')} description={t('dev.stage_two_kit.shown_on_the_public_booking_page')}>
        <Input id="kit-practice" placeholder={t('dev.stage_two_kit.clinic_name')} defaultValue="Cedar Physio" />
      </SettingsSection>

      <Drawer open={drawer} title={t('dev.stage_two_kit.filters')} onClose={() => setDrawer(false)}>
        <FilterChips label={t('dev.stage_two_kit.visit')} value={chip} options={[{ value: 'clinic', label: t('dev.stage_two_kit.clinic') }, { value: 'home', label: t('dev.stage_two_kit.home') }]} onChange={setChip} />
      </Drawer>
    </section>
  );
}
