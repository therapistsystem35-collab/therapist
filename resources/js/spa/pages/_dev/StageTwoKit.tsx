import { useMemo, useState } from 'react';
import { UsersIcon } from '@heroicons/react/24/outline';
import type { ChartConfiguration } from 'chart.js';

import { ChartJs } from '../../components/charts/ChartJs';
import { Input } from '../../components/form/Input';
import { FilterChips, FilterSelect } from '../../components/form/FilterSelect';
import { PeriodPicker } from '../../components/form/PeriodPicker';
import { SearchInput } from '../../components/form/SearchInput';
import { Avatar } from '../../components/ui/Avatar';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { ChartCard } from '../../components/ui/ChartCard';
import { DataTable } from '../../components/ui/DataTable';
import { DescriptionList } from '../../components/ui/DescriptionList';
import { DetailHeader } from '../../components/ui/DetailHeader';
import { Drawer } from '../../components/ui/Drawer';
import { FileList } from '../../components/ui/FileList';
import { List, ListRow } from '../../components/ui/List';
import { MediaCard } from '../../components/ui/MediaCard';
import { PricingCard } from '../../components/ui/PricingCard';
import { SegmentedControl } from '../../components/ui/SegmentedControl';
import { SettingsSection } from '../../components/ui/SettingsSection';
import { StatCard, StatGrid } from '../../components/ui/StatCard';
import { Timeline } from '../../components/ui/Timeline';
import { Toolbar } from '../../components/ui/Toolbar';
import { UploadZone } from '../../components/ui/UploadZone';

const STATUS = [
  { value: 'all', label: 'All' },
  { value: 'active', label: 'Active' },
  { value: 'hold', label: 'On hold' },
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
    { id: 'report', name: 'Intake report.pdf', meta: '1.2 MB', href: '#' },
  ]);

  const chartConfig = useMemo<ChartConfiguration<'line'>>(
    () => ({
      type: 'line',
      data: {
        labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'],
        datasets: [{ label: 'Sessions', data: [4, 6, 5, 8, 7], borderColor: 'currentColor', tension: 0.3 }],
      },
      options: { responsive: true, maintainAspectRatio: false },
    }),
    [],
  );

  return (
    <section className="grid w-full gap-6">
      <h2 className="text-base font-semibold">Stage 2 components</h2>

      <StatGrid>
        <StatCard label="Active patients" value="128" delta="+12 this month" tone="success" icon={<UsersIcon className="size-5" />} />
        <StatCard label="Sessions" value="46" delta="4 fewer" tone="warning" icon={<UsersIcon className="size-5" />} />
        <StatCard label="Loading" value="—" loading />
      </StatGrid>

      <Toolbar
        search={<SearchInput value={query} placeholder="Search patients" onChange={setQuery} onSubmit={() => undefined} />}
        filters={
          <>
            <FilterSelect label="Status" value={status} options={STATUS} onChange={setStatus} />
            <FilterChips label="Visit" value={chip} options={[{ value: 'clinic', label: 'Clinic' }, { value: 'home', label: 'Home' }]} onChange={setChip} />
          </>
        }
        actions={<Button type="button" onClick={() => setDrawer(true)}>Filters</Button>}
      />

      <SegmentedControl
        label="Layout"
        value={view}
        options={[{ value: 'list', label: 'List' }, { value: 'grid', label: 'Grid' }]}
        onChange={setView}
      />

      <DataTable
        columns={[
          { key: 'name', header: 'Patient' },
          { key: 'email', header: 'Email', hideBelow: 'xl' },
          { key: 'status', header: 'Status' },
        ]}
        rows={ROWS.filter((row) => query === '' || row.name.toLowerCase().includes(query.toLowerCase()))}
        rowKey={(row) => row.id}
        onRowClick={(row) => setPicked(row.name)}
        emphasized={(row) => row.id === '1'}
        empty="No patients match that search."
        pagination={{ page, lastPage: 3, onPage: setPage }}
      />
      <p className="text-sm text-muted">Selected: {picked}</p>

      <PeriodPicker
        value={period}
        onChange={setPeriod}
        custom={
          <div className="flex flex-wrap gap-3">
            <Input id="kit-period-from" type="date" aria-label="From" />
            <Input id="kit-period-to" type="date" aria-label="To" />
          </div>
        }
      />

      <DetailHeader
        avatar={<Avatar fallback="NH" alt="" />}
        title="Nour Haddad"
        meta="Patient · since March 2024"
        badges={<Badge tone="success">Active</Badge>}
        actions={<Button type="button" variant="secondary">Edit</Button>}
      />

      <DescriptionList
        columns={2}
        items={[
          { label: 'Phone', value: '+961 70 123 456' },
          { label: 'Nationality', value: 'Lebanese' },
          { label: 'Clinic', value: 'Cedar Physio' },
          { label: 'Therapist', value: 'Elias Saad' },
        ]}
      />

      <ChartCard title="Sessions this week" actions={<Button type="button" variant="ghost" size="sm">Export</Button>}>
        <div className="h-48">
          <ChartJs config={chartConfig} aria-label="Sessions this week" />
        </div>
      </ChartCard>

      <Timeline
        items={['Intake completed', 'First session', 'Plan updated']}
        renderItem={(item) => <p className="text-sm">{item}</p>}
      />

      <List label="Notifications">
        <ListRow title="Appointment confirmed" meta="Today, 10:00" trailing="Now" unread onClick={() => undefined} />
        <ListRow title="Invoice paid" meta="Yesterday" trailing="Read" />
      </List>

      <FileList files={files.map((file) => ({ ...file, onRemove: () => setFiles((current) => current.filter((item) => item.id !== file.id)) }))} />
      <UploadZone accept="application/pdf,image/*" progress={progress} onUpload={() => setProgress(40)} />

      <div className="grid gap-4 md:grid-cols-2">
        <PricingCard
          name="Clinic"
          price="$49 / month"
          features={['Unlimited patients', 'Exercise library', 'Online booking']}
          current
          action={<Button type="button">Current plan</Button>}
        />
        <PricingCard
          name="Practice"
          price="$29 / month"
          features={['Up to 40 patients', 'Exercise library']}
          action={<Button type="button" variant="secondary">Choose plan</Button>}
        />
      </div>

      <div className="grid gap-4 sm:grid-cols-2">
        <MediaCard title="Shoulder stretch" meta="8 minutes · Mobility" badges={<Badge>Upper body</Badge>} onClick={() => undefined} />
        <MediaCard title="Elias Saad" meta="Orthopedics" image={<span className="block h-full w-full bg-primary/10" />} />
      </div>

      <SettingsSection title="Practice" description="Shown on the public booking page.">
        <Input id="kit-practice" placeholder="Clinic name" defaultValue="Cedar Physio" />
      </SettingsSection>

      <Drawer open={drawer} title="Filters" onClose={() => setDrawer(false)}>
        <FilterChips label="Visit" value={chip} options={[{ value: 'clinic', label: 'Clinic' }, { value: 'home', label: 'Home' }]} onChange={setChip} />
      </Drawer>
    </section>
  );
}
