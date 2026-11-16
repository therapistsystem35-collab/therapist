import { useState, type ReactNode } from 'react';
import { InboxIcon, PencilIcon, Trash2Icon, EyeIcon, Icon } from '@/components/common/icons';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { ChoiceGroup } from '@/components/common/ChoiceGroup';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DateRangeFilter, type DateRange } from '@/components/common/DateRangeFilter';
import { EmptyState } from '@/components/common/EmptyState';
import { Field } from '@/components/common/Field';
import { FileField } from '@/components/common/FileField';
import { FilterBar } from '@/components/common/FilterBar';
import { FilterSelect } from '@/components/common/FilterSelect';
import { FormSection } from '@/components/common/FormSection';
import { IdentityCell } from '@/components/common/IdentityCell';
import { Input } from '@/components/common/Input';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { PasswordInput } from '@/components/common/PasswordInput';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { RowActions } from '@/components/common/RowActions';
import { StickySaveBar } from '@/components/common/StickySaveBar';
import { SummaryStrip } from '@/components/common/SummaryStrip';
import { TimeField, type TimeValue } from '@/components/common/TimeField';
import { EntityHeader } from '@/components/common/layout/EntityHeader';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Stack } from '@/components/common/layout/layout';
import { AppointmentBookingFields, blankBookingFields } from '../shared/appointments/AppointmentBookingFields';
import { t } from '@/lib/i18n/t';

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
      <FormSection title={t('dev.pattern_kit.booking_fields')}>
        <AppointmentBookingFields idPrefix="pk-booking" fields={fields} options={OPTIONS} onChange={(patch) => setFields({ ...fields, ...patch })} />
      </FormSection>
      <StickySaveBar dirty onSave={() => undefined} onCancel={() => undefined} />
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

export function PatternKit() {
  return (
    <Stack gap="6">
      <PageHeader title={t('dev.pattern_kit.heading')} subtitle={t('dev.pattern_kit.intro')} />
      <FilterBarDemo />
      <ListDemo />
      <FormDemo />
      <PageDemo />
    </Stack>
  );
}
