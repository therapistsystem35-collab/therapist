import { useMemo, useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import axios from 'axios';
import { CalendarDaysIcon, LockClosedIcon } from '@/components/common/icons';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { Input } from '@/components/common/Input';
import { PeriodPicker } from '@/components/common/PeriodPicker';
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { ChartCard } from '@/components/common/ChartCard';
import { DataTable } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { toast } from '../../lib/toast/toast';
import { countChart, openedClosedChart, peakChart, readPalette, remindersChart, statusChart } from './analysisCharts';

type StatCards = {
  sessions_completed: number;
  sessions_completed_trend: string;
  sessions_completed_trend_up: boolean;
  active_patients: number;
  active_patients_trend: string;
  active_patients_trend_up: boolean;
  new_patients: number;
  new_patients_trend: string;
  new_patients_trend_up: boolean;
  sessions_in_period: number;
  sessions_in_period_trend: string;
  sessions_in_period_trend_up: boolean;
};

type UnbookedPatient = {
  patient_id: string;
  full_name: string;
  initials: string;
  last_session_date: string | null;
  days_inactive: number;
  open_cases_count: number;
};

type AnalysisPayload = {
  period: string;
  exports_enabled: boolean;
  exports_upgrade_plan: string | null;
  access: Record<string, boolean>;
  dashboard: {
    statCards: StatCards | null;
    caseCompletionRate: { rate?: number; closed_this_period?: number; caseload_in_period?: number; trend_display?: string } | null;
    clinicalPainChange: { has_data?: boolean; relief?: number | null; lasting?: number | null; relief_sessions?: number; lasting_cases?: number } | null;
    unbookedPatients: { patients: UnbookedPatient[]; flagged_count: number; truncated: boolean } | null;
    remindersSent: { count: number; trend: string; trend_up: boolean } | null;
    exerciseUsage: { has_data: boolean; rows: { exercise_id: string; name: string; times_prescribed: number; patients: number; share: number }[] } | null;
    bodyAreas: { has_data: boolean; rows: { body_area: string; count: number; share: number }[] } | null;
    keyInsight: { message?: string };
  };
  charts: {
    appointmentsByStatus: { has_data?: boolean; labels?: string[]; completed?: number[]; missed?: number[]; cancelled?: number[]; totals?: Record<string, number>; sparse?: boolean };
    casesOpenedVsClosed: { has_data?: boolean; labels?: string[]; opened?: number[]; closed?: number[]; sparse?: boolean };
    peakHours: { has_data?: boolean; labels?: string[]; counts?: number[] };
    busiestDays: { has_data?: boolean; labels?: string[]; counts?: number[] };
    remindersSent: { has_data?: boolean; labels?: string[]; sent?: number[] };
    bookingLeadTime: { has_data?: boolean; labels?: string[]; counts?: number[] };
    locked: Record<string, boolean>;
  };
};

function LockedInsight({ plan }: { plan: string | null }) {
  return (
    <EmptyState
      title={plan ? `Available on ${plan} plan` : 'Not included in your plan'}
      description={plan ? 'Upgrade your subscription to unlock this insight.' : 'Contact support if you need this insight.'}
      size="compact"
      icon={LockClosedIcon}
    />
  );
}

function ChartContent({ config }: { config: ReturnType<typeof statusChart> | null }) {
  return config
    ? <ChartJs config={config} />
    : <EmptyState title="No data for this period" description="Try selecting a wider date range." size="compact" icon={CalendarDaysIcon} />;
}

export function PhysioAnalysisPage() {
  const [period, setPeriod] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [appliedFrom, setAppliedFrom] = useState('');
  const [appliedTo, setAppliedTo] = useState('');
  const [exporting, setExporting] = useState<string | null>(null);
  const analysis = useQuery({
    queryKey: queryKeys.physio.analysis({ period, dateFrom: appliedFrom, dateTo: appliedTo }),
    queryFn: async () => (await api.get<AnalysisPayload>('/physio/analysis', {
      params: { period: period || undefined, dateFrom: appliedFrom || undefined, dateTo: appliedTo || undefined },
    })).data,
  });
  const remember = useMutation({ mutationFn: async (next: string) => api.post('/physio/ui-prefs/period', { period: next }) });
  const data = analysis.data;
  const activePeriod = data?.period ?? 'monthly';
  const palette = useMemo(() => readPalette(document.documentElement), [data]);
  const charts = data?.charts;
  const statusConfig = useMemo(() => charts?.appointmentsByStatus.has_data ? statusChart(charts.appointmentsByStatus, palette) : null, [charts, palette]);
  const casesConfig = useMemo(() => charts?.casesOpenedVsClosed.has_data ? openedClosedChart(charts.casesOpenedVsClosed, palette) : null, [charts, palette]);
  const peakConfig = useMemo(() => charts?.peakHours.has_data ? peakChart(charts.peakHours, palette) : null, [charts, palette]);
  const busiestConfig = useMemo(() => charts?.busiestDays.has_data ? countChart('Sessions', charts.busiestDays, palette.volume) : null, [charts, palette]);
  const remindersConfig = useMemo(() => charts?.remindersSent.has_data ? remindersChart(charts.remindersSent, palette) : null, [charts, palette]);
  const leadConfig = useMemo(() => charts?.bookingLeadTime.has_data ? countChart('Bookings', charts.bookingLeadTime, palette.volume) : null, [charts, palette]);

  const choosePeriod = (next: string) => {
    setPeriod(next);
    setDateFrom('');
    setDateTo('');
    setAppliedFrom('');
    setAppliedTo('');
    remember.mutate(next);
  };

  const queueExport = async (url: string) => {
    setExporting(url);
    try {
      const response = await axios.post(url, { period: activePeriod, date_from: appliedFrom, date_to: appliedTo }, {
        withCredentials: true,
        withXSRFToken: true,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      });
      toast({ title: response.data.title ?? 'Export queued', body: response.data.body, status: 'info' });
    } catch {
      toast({ title: 'Export failed', body: 'The export could not be queued.', status: 'danger' });
    } finally {
      setExporting(null);
    }
  };

  const cards = data?.dashboard.statCards;
  const unbooked = data?.dashboard.unbookedPatients;
  const completion = data?.dashboard.caseCompletionRate;
  const pain = data?.dashboard.clinicalPainChange;
  const custom = appliedFrom !== '' && appliedTo !== '';

  return (
    <Page>
      <PageHeader
        title="Analytics"
        subtitle="Track sessions, caseload trends, and clinical insights for your practice."
        actions={data?.exports_enabled ? (
          <>
            <Button variant="secondary" onClick={() => void queueExport('/physio-dashboard/exports/analytics/pdf')} busy={exporting?.endsWith('/pdf')}>Export PDF</Button>
            <Button variant="secondary" onClick={() => void queueExport('/physio-dashboard/exports/analytics/xlsx')} busy={exporting?.endsWith('/xlsx')}>Export Excel</Button>
          </>
        ) : <Badge tone="warning">{data?.exports_upgrade_plan ? `Exports require ${data.exports_upgrade_plan}` : 'Exports unavailable'}</Badge>}
      />
      <PeriodPicker
        value={custom ? 'custom' : activePeriod}
        onChange={(next) => next === 'custom' ? setPeriod('custom') : choosePeriod(next)}
        custom={(
          <div className="flex flex-wrap items-center gap-2">
            <Input type="date" aria-label="From date" value={dateFrom} onChange={(event) => setDateFrom(event.target.value)} />
            <Input type="date" aria-label="To date" value={dateTo} onChange={(event) => setDateTo(event.target.value)} />
            <Button disabled={!dateFrom || !dateTo} busy={analysis.isFetching} onClick={() => { setAppliedFrom(dateFrom); setAppliedTo(dateTo); }}>Apply</Button>
          </div>
        )}
      />
      <StatGrid>
        <StatCard label="Sessions completed" value={cards?.sessions_completed ?? 0} delta={cards?.sessions_completed_trend ?? '0'} tone={cards?.sessions_completed_trend_up ? 'success' : 'danger'} />
        <StatCard label="Active patients" value={cards?.active_patients ?? 0} delta={cards?.active_patients_trend ?? '0'} tone={cards?.active_patients_trend_up ? 'success' : 'danger'} />
        <StatCard label="New patients" value={cards?.new_patients ?? 0} delta={cards?.new_patients_trend ?? '0'} tone={cards?.new_patients_trend_up ? 'success' : 'danger'} />
        <StatCard label="Appointments held" value={cards?.sessions_in_period ?? 0} delta={cards?.sessions_in_period_trend ?? '0'} tone={cards?.sessions_in_period_trend_up ? 'success' : 'danger'} />
        {data?.access.reminders_sent ? <StatCard label="Reminders sent" value={data.dashboard.remindersSent?.count ?? 0} delta={data.dashboard.remindersSent?.trend ?? '0'} /> : null}
      </StatGrid>
      {data?.dashboard.keyInsight.message ? <Card title="Key insight">{data.dashboard.keyInsight.message}</Card> : null}
      {unbooked ? (
        <Card title="Mid-treatment, nothing booked" subtitle={`${unbooked.flagged_count} patients need attention`}>
          <DataTable
            columns={[
              { key: 'patient', header: 'Patient', render: (row) => <div className="flex items-center gap-2"><Avatar fallback={row.initials} /><PanelLink to={`/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(row.patient_id)}`}>{row.full_name}</PanelLink></div> },
              { key: 'last', header: 'Last activity', render: (row) => row.last_session_date ?? 'No visits yet' },
              { key: 'days', header: 'Inactive', render: (row) => <Badge tone={row.days_inactive > 35 ? 'danger' : 'warning'}>{row.days_inactive} days</Badge> },
              { key: 'cases', header: 'Open cases', render: (row) => row.open_cases_count },
            ]}
            rows={unbooked.patients}
            rowKey={(row) => row.patient_id}
            empty={<EmptyState title="Every open case has a next appointment" size="compact" />}
          />
        </Card>
      ) : null}
      <div className="grid gap-4 lg:grid-cols-2">
        <ChartCard title="Appointments by status"><ChartContent config={statusConfig} /></ChartCard>
        <Card title="Pain relief vs lasting change">
          {pain === null || pain === undefined ? <LockedInsight plan={null} /> : pain.has_data ? (
            <StatGrid>
              <StatCard label="Session change" value={pain.relief?.toFixed(1) ?? 'Not enough data'} delta={`${pain.relief_sessions ?? 0} sessions`} />
              <StatCard label="Case change" value={pain.lasting?.toFixed(1) ?? 'Not enough data'} delta={`${pain.lasting_cases ?? 0} cases`} />
            </StatGrid>
          ) : <EmptyState title="No scored sessions in this period" size="compact" />}
        </Card>
        <ChartCard title="Cases opened vs closed">{charts?.locked.casesOpenedVsClosed ? <LockedInsight plan={null} /> : <ChartContent config={casesConfig} />}</ChartCard>
        <Card title="Case completion rate">{completion ? <StatCard label="Completion rate" value={`${(completion.rate ?? 0).toFixed(1)}%`} delta={completion.trend_display ?? `${completion.closed_this_period ?? 0} of ${completion.caseload_in_period ?? 0} cases closed`} /> : <LockedInsight plan={null} />}</Card>
        <ChartCard title="Peak appointment hours">{charts?.locked.peakHours ? <LockedInsight plan={null} /> : <ChartContent config={peakConfig} />}</ChartCard>
        <ChartCard title="Busiest days"><ChartContent config={busiestConfig} /></ChartCard>
        {data?.access.reminders_sent ? <ChartCard title="WhatsApp reminders sent"><ChartContent config={remindersConfig} /></ChartCard> : null}
        <ChartCard title="Booking lead time">{charts?.locked.bookingLeadTime ? <LockedInsight plan={null} /> : <ChartContent config={leadConfig} />}</ChartCard>
      </div>
      {data?.dashboard.exerciseUsage?.has_data ? (
        <Card title="Exercise library usage">
          <DataTable columns={[
            { key: 'name', header: 'Exercise', render: (row) => <PanelLink to={`/physio-dashboard/exercises/details?exercise=${encodeURIComponent(row.exercise_id)}`}>{row.name}</PanelLink> },
            { key: 'times_prescribed', header: 'Prescribed' },
            { key: 'patients', header: 'Patients' },
          ]} rows={data.dashboard.exerciseUsage.rows} rowKey={(row) => row.exercise_id} />
        </Card>
      ) : null}
      {data?.dashboard.bodyAreas?.has_data ? <DataTable columns={[{ key: 'body_area', header: 'Body area' }, { key: 'count', header: 'Cases' }, { key: 'share', header: 'Share', render: (row) => `${row.share}%` }]} rows={data.dashboard.bodyAreas.rows} rowKey={(row) => row.body_area} /> : null}
    </Page>
  );
}
