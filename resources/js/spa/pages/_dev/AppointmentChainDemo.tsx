import { useState } from 'react';
import {
  AppointmentChain,
  AppointmentChainNode,
  AppointmentCountChip,
  AppointmentCounts,
  AppointmentFlag,
  AppointmentManageButton,
  AppointmentMeta,
} from '@/components/common/AppointmentChain';
import { AppointmentStatusPill, AppointmentTypeBadge } from '@/components/common/Pill';
import { AppointmentLegend } from '@/components/common/AppointmentLegend';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { FilterPill, FilterPillGroup } from '@/components/common/FilterPill';
import { Building2Icon, CalendarDaysIcon, ClockIcon, FileTextIcon, HouseIcon, Icon, SettingsIcon } from '@/components/common/icons';
import { ToolbarHeader } from '@/components/common/layout/ToolbarHeader';
import { Stack } from '@/components/common/layout/layout';
import { formatWeekdayDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';

const SAMPLE_NAME = 'Rana Haddad';
const SAMPLE_CASE = 'Knee pain';
const SAMPLE_NOTES = 'Bring the MRI';
const SAMPLE_TIME = '10:00 AM';

/** Showcase of the appointment chain kit (pages/physio/patients/AppointmentsChainPage). */
export function AppointmentChainDemo() {
  const key = (name: string) => t(`physio.patients_appointments_chain_page.${name}`);
  const { locale } = useLocale();
  const [picked, setPicked] = useState(false);
  const visits = [
    { date: '2026-11-16', status: 'scheduled', type: 'follow-up', flag: 'upcoming' as const },
    { date: '2026-11-09', status: 'completed', type: 'initial', past: true },
    { date: '2026-11-02', status: 'missed', type: 're-assessment', past: true },
    { date: '2026-10-26', status: 'cancelled', type: 'discharge', past: true, private: true },
  ];

  return (
    <Card>
      <Stack gap="6">
        <ToolbarHeader
          eyebrow={key('eyebrow_patient')}
          title={key('appointment_chain')}
          subtitle={(
            <AppointmentCounts name={SAMPLE_NAME}>
              <AppointmentCountChip status="all">{t('physio.patients_appointments_chain_page.many_visits', { count: 4 })}</AppointmentCountChip>
              <AppointmentCountChip status="completed">{t('physio.patients_appointments_chain_page.count_completed', { count: 1 })}</AppointmentCountChip>
              <AppointmentCountChip status="cancelled">{t('physio.patients_appointments_chain_page.count_cancelled', { count: 1 })}</AppointmentCountChip>
              <AppointmentCountChip status="missed">{t('physio.patients_appointments_chain_page.count_missed', { count: 1 })}</AppointmentCountChip>
            </AppointmentCounts>
          )}
          tool={(
            <FilterPillGroup clear={picked ? { label: key('clear'), onClick: () => setPicked(false) } : undefined}>
              <FilterPill icon={CalendarDaysIcon} active={picked} count={picked ? 1 : undefined} onClick={() => setPicked(true)}>
                {picked ? formatWeekdayDay(visits[1].date, locale) : key('filter_by_date')}
              </FilterPill>
            </FilterPillGroup>
          )}
          actions={(
            <>
              <AppointmentLegend
                label={key('appointment_legends')}
                headings={{ status: key('status'), type: key('type'), location: key('location') }}
                statuses={[
                  { status: 'scheduled', label: key('legend_scheduled') },
                  { status: 'completed', label: key('legend_completed') },
                  { status: 'missed', label: key('legend_missed') },
                  { status: 'cancelled', label: key('legend_cancelled') },
                ]}
                types={[
                  { type: 'initial', label: key('legend_initial') },
                  { type: 'followup', label: key('legend_follow_up') },
                  { type: 'reassessment', label: key('legend_re_assessment') },
                  { type: 'discharge', label: key('legend_discharge') },
                ]}
                locations={[{ location: 'clinic', label: key('legend_clinic') }, { location: 'private', label: key('legend_private') }]}
              />
              <Button variant="tinted" size="record" icon={<Icon icon={CalendarDaysIcon} />}>{key('schedule')}</Button>
            </>
          )}
        />
        <AppointmentChain label={key('appointment_timeline')}>
          {visits.map((visit) => (
            <AppointmentChainNode
              key={visit.date}
              status={visit.status}
              past={visit.past}
              date={<time dateTime={visit.date}>{formatWeekdayDay(visit.date, locale)}</time>}
              time={SAMPLE_TIME}
              flag={visit.flag === 'upcoming' ? <AppointmentFlag tone="upcoming">{key('upcoming')}</AppointmentFlag> : undefined}
              badges={(
                <>
                  <AppointmentStatusPill status={visit.status}>{key(`legend_${visit.status}`)}</AppointmentStatusPill>
                  <AppointmentTypeBadge type={visit.type}>{key(`legend_${visit.type.replace('-', '_')}`)}</AppointmentTypeBadge>
                </>
              )}
              meta={(
                <>
                  <AppointmentMeta icon={ClockIcon}>45{key('min')}</AppointmentMeta>
                  <AppointmentMeta icon={visit.private ? HouseIcon : Building2Icon}>{key(visit.private ? 'legend_private' : 'legend_clinic')}</AppointmentMeta>
                  <AppointmentMeta icon={FileTextIcon} emphasis>{SAMPLE_CASE}</AppointmentMeta>
                </>
              )}
              action={<AppointmentManageButton icon={SettingsIcon} onClick={() => undefined}>{key('manage')}</AppointmentManageButton>}
              notes={visit.status === 'completed' ? SAMPLE_NOTES : null}
            />
          ))}
        </AppointmentChain>
      </Stack>
    </Card>
  );
}
