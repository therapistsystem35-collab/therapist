import { Button } from '@/components/common/Button';
import { useCallback, useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CalendarIcon, CircleCheckIcon } from '@/components/common/icons';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Card } from '@/components/common/Card';
import { Drawer } from '@/components/common/Drawer';
import { EmptyState } from '@/components/common/EmptyState';
import { List, ListRow } from '@/components/common/List';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { isMigrated } from '../../lib/shell/paths';
import { ShellLink } from '../shared/ShellLink';
import { t } from '@/lib/i18n/t';

/**
 * Physio BODY_END popups (referral gift, expiry notice, daily briefing).
 * Priority: referral gift → expiry notice → daily briefing, never two at once.
 * Briefing auto-opens once a day on desktop (≥ 1024px) after the others are dismissed;
 * the header sparkles button opens it any time via openDailyBriefing().
 */
type PopupState = {
  referral_gift: boolean;
  expiry_notice: { show_plan_grace: boolean; plan_grace_days_remaining: number; subscription_path: string } | null;
  daily_briefing_seen_today: boolean;
};

const OPEN_BRIEFING_EVENT = 'theralink:open-daily-briefing';

export function openDailyBriefing(): void {
  window.dispatchEvent(new Event(OPEN_BRIEFING_EVENT));
}

export function GlobalPopups() {
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const { data } = useQuery({
    queryKey: queryKeys.physio.popups,
    queryFn: async (): Promise<PopupState> => (await api.get<{ data: PopupState }>('/physio/popups')).data.data,
    staleTime: Infinity,
  });

  const [giftClosed, setGiftClosed] = useState(false);
  const [expiryClosed, setExpiryClosed] = useState(false);

  const dismissGift = useMutation({
    mutationFn: () => api.post('/physio/popups/referral-gift/dismiss'),
    onSettled: () => queryClient.invalidateQueries({ queryKey: queryKeys.physio.popups }),
  });
  const dismissExpiry = useMutation({
    mutationFn: () => api.post('/physio/popups/expiry-notice/dismiss'),
    onSettled: () => queryClient.invalidateQueries({ queryKey: queryKeys.physio.popups }),
  });

  const giftOpen = Boolean(data?.referral_gift) && !giftClosed;
  const expiryOpen = Boolean(data?.expiry_notice) && !giftOpen && !expiryClosed;
  const higherPriorityPending = giftOpen || expiryOpen || data === undefined;
  const autoOpenBriefing = data !== undefined && !data.daily_briefing_seen_today && !higherPriorityPending;

  const closeGift = useCallback(() => {
    setGiftClosed(true);
    dismissGift.mutate();
  }, [dismissGift]);

  const closeExpiry = useCallback(() => {
    setExpiryClosed(true);
    dismissExpiry.mutate();
  }, [dismissExpiry]);

  const goToSubscription = () => {
    const path = data?.expiry_notice?.subscription_path ?? '/physio-dashboard/subscription';
    closeExpiry();
    if (isMigrated(path)) {
      navigate(path);
    } else {
      window.location.assign(path);
    }
  };

  const days = data?.expiry_notice?.plan_grace_days_remaining ?? 0;

  return (
    <>
      <ConfirmModal
        title={t('physio.shell_global_popups.you_got_a_free_month')}
        subtitle={t('portal.physio_global_popups.a_gift_from_the_thera_link_team')}
        open={giftOpen}
        onClose={closeGift}
        dialogId="physio-referral-gift"
        variant="celebration"
        onConfirm={closeGift}
      >
        <p>{t('physio.shell_global_popups.n1_month_extended_free_from_the_theralink')}</p>
      </ConfirmModal>

      <ConfirmModal
        title={t('physio.shell_global_popups.plan_expired')}
        subtitle={t('portal.physio_global_popups.action_required_on_your_account')}
        open={expiryOpen}
        onClose={closeExpiry}
        dialogId="physio-expiry-notice"
        variant="alert"
        onConfirm={goToSubscription}
      >
        {data?.expiry_notice?.show_plan_grace ? (
          <p>{t('physio.shell_global_popups.your_plan_has_expired_resubscribe_within')}<strong>{days === 1 ? t('portal.physio_global_popups.1_day') : `${days} days`}</strong>{t('physio.shell_global_popups.to_avoid_losing_access_to_the_physio_panel')}</p>
        ) : null}
      </ConfirmModal>

      <DailyBriefing autoOpen={autoOpenBriefing} />
    </>
  );
}

type Briefing = {
  greeting: string;
  date_label: string;
  today_appointment_count: number;
  today_appointments: { time_label: string; patient_name: string; type_label: string; status: string }[];
  follow_ups: { patient_name: string; case_title: string; days_since_last_session: number | null; case_url: string | null }[];
  follow_up_total: number;
  open_case_count: number;
  unread_notification_count: number;
  upcoming_week_count: number;
  missed_week_count: number;
  insight_message: string;
  month_revenue_formatted: string;
  month_expenses_formatted: string;
  month_net_formatted: string;
  urls: { appointments: string; patients: string; notifications: string; analysis: string; income_statement: string };
};

function DailyBriefing({ autoOpen }: { autoOpen: boolean }) {
  const [open, setOpen] = useState(false);
  const [briefing, setBriefing] = useState<Briefing | null>(null);
  const [loadingBrief, setLoadingBrief] = useState(false);
  const autoTried = useRef(false);

  const openSheet = useCallback(() => {
    setOpen(true);
    if (briefing || loadingBrief) {
      return;
    }
    setLoadingBrief(true);
    api
      .post<{ data: Briefing }>('/physio/daily-briefing')
      .then((response) => setBriefing(response.data.data))
      .catch(() => undefined)
      .finally(() => setLoadingBrief(false));
  }, [briefing, loadingBrief]);

  const closeSheet = useCallback(() => setOpen(false), []);

  useEffect(() => {
    if (autoOpen && !autoTried.current && window.matchMedia('(min-width: 1024px)').matches) {
      autoTried.current = true;
      openSheet();
    }
  }, [autoOpen, openSheet]);

  useEffect(() => {
    window.addEventListener(OPEN_BRIEFING_EVENT, openSheet);
    return () => window.removeEventListener(OPEN_BRIEFING_EVENT, openSheet);
  }, [openSheet]);

  const b = briefing;
  const title = b && b.date_label !== '' ? b.date_label : 'Today';

  return (
    <Drawer open={open} title={title} onClose={closeSheet}>
      <div className="flex flex-col gap-6">
        <p>{t('physio.shell_global_popups.daily_briefing')}</p>

        {loadingBrief ? <p>{t('physio.shell_global_popups.preparing_your_briefing')}</p> : null}

        {!loadingBrief && b ? (
          <>
            <p>{b.greeting}</p>

            <Card title={t('physio.shell_global_popups.today')} actions={<ShellLink href={b.urls.appointments}>{t('physio.shell_global_popups.appointments')}</ShellLink>}>
              <p>
                {b.today_appointment_count} {b.today_appointment_count === 1 ? 'appointment' : 'appointments'}
              </p>
              {b.today_appointments.length === 0 ? (
                <EmptyState title={t('physio.shell_global_popups.no_appointments_today')} description={t('physio.shell_global_popups.your_schedule_is_clear_for_today')} icon={CalendarIcon} size="compact" />
              ) : (
                <div className="flex flex-col gap-2">
                  <List label={t('physio.shell_global_popups.today_s_appointments')}>
                    {b.today_appointments.map((appointment, index) => (
                      <ListRow
                        key={`briefing-appt-${index}`}
                        title={appointment.patient_name}
                        meta={appointment.type_label}
                        trailing={appointment.time_label}
                      />
                    ))}
                  </List>
                  {b.today_appointment_count > b.today_appointments.length ? (
                    <p>+{b.today_appointment_count - b.today_appointments.length}{t('physio.shell_global_popups.more_on_the_schedule')}</p>
                  ) : null}
                </div>
              )}
            </Card>

            <Card title={t('physio.shell_global_popups.needs_attention')} actions={<ShellLink href={b.urls.patients}>{t('physio.shell_global_popups.patients')}</ShellLink>}>
              {b.follow_ups.length === 0 ? (
                <EmptyState title={t('physio.shell_global_popups.no_follow_ups_due')} description={t('physio.shell_global_popups.nothing_needs_attention_right_now')} icon={CircleCheckIcon} size="compact" />
              ) : (
                <div className="flex flex-col gap-2">
                  <List label={t('physio.shell_global_popups.follow_ups')}>
                    {b.follow_ups.map((followUp, index) => (
                      <ListRow
                        key={`briefing-fu-${index}`}
                        title={
                          followUp.case_url ? (
                            <ShellLink href={followUp.case_url}>{followUp.patient_name}</ShellLink>
                          ) : (
                            followUp.patient_name
                          )
                        }
                        meta={
                          <>
                            {followUp.case_title}
                            {followUp.days_since_last_session !== null ? <> · {followUp.days_since_last_session}{t('physio.shell_global_popups.d_since_last_visit')}</> : null}
                          </>
                        }
                      />
                    ))}
                  </List>
                  {b.follow_up_total > b.follow_ups.length ? (
                    <p>+{b.follow_up_total - b.follow_ups.length}{t('physio.shell_global_popups.more_follow_ups')}</p>
                  ) : null}
                </div>
              )}
            </Card>

            <Card title={t('physio.shell_global_popups.snapshot')}>
              <div className="grid grid-cols-2 gap-2">
                <SnapshotChip href={b.urls.patients} value={b.open_case_count} label={t('physio.shell_global_popups.open_cases')} />
                <SnapshotChip href={b.urls.notifications} value={b.unread_notification_count} label={t('physio.shell_global_popups.unread')} />
                <SnapshotChip href={b.urls.appointments} value={b.upcoming_week_count} label={t('physio.shell_global_popups.upcoming_this_week')} />
                <SnapshotChip href={b.urls.appointments} value={b.missed_week_count} label={t('physio.shell_global_popups.missed_this_week')} />
              </div>
            </Card>

            {b.insight_message.trim() !== '' ? (
              <Card title={t('physio.shell_global_popups.insight')} actions={<ShellLink href={b.urls.analysis}>{t('physio.shell_global_popups.analysis')}</ShellLink>}>
                <p>{b.insight_message}</p>
              </Card>
            ) : null}

            <Card title={t('physio.shell_global_popups.this_month')} actions={<ShellLink href={b.urls.income_statement}>{t('physio.shell_global_popups.income_statement')}</ShellLink>}>
              <div className="flex flex-col gap-2">
                <div className="flex items-center justify-between gap-2">
                  <span>{t('physio.shell_global_popups.revenue')}</span>
                  <strong>{b.month_revenue_formatted}</strong>
                </div>
                <div className="flex items-center justify-between gap-2">
                  <span>{t('physio.shell_global_popups.expenses')}</span>
                  <strong>{b.month_expenses_formatted}</strong>
                </div>
                <div className="flex items-center justify-between gap-2">
                  <span>{t('physio.shell_global_popups.net')}</span>
                  <strong>{b.month_net_formatted}</strong>
                </div>
              </div>
            </Card>
          </>
        ) : null}

        {!loadingBrief && !b ? (
          <EmptyState title={t('physio.shell_global_popups.your_daily_briefing')} description={t('physio.shell_global_popups.open_to_see_today_s_schedule_follow_ups_and')} icon={CalendarIcon} size="compact" />
        ) : null}

        <div>
          <Button variant="secondary" type="button" onClick={closeSheet}>{t('physio.shell_global_popups.got_it')}</Button>
        </div>
      </div>
    </Drawer>
  );
}

function SnapshotChip({ href, value, label }: { href: string; value: number; label: string }) {
  return (
    <ShellLink href={href} className="flex flex-col gap-1">
      <span>{value}</span>
      <span>{label}</span>
    </ShellLink>
  );
}
