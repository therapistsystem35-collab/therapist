import { useCallback, useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CalendarIcon, CheckCircleIcon, XMarkIcon } from '@heroicons/react/24/outline';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { EmptyState } from '../../components/ui/EmptyState';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { cn } from '../../lib/cn';
import { useBodyScrollLock, useEscapeKey, useFocusTrap } from '../../lib/overlay';
import { isMigrated } from '../../lib/shell/paths';
import { ShellLink } from '../shared/ShellLink';

/**
 * Physio BODY_END popups (App\Livewire\PhysioReferralGiftModal, PhysioExpiryNoticeModal, PhysioDailyBriefing).
 * Priority: referral gift → expiry notice → daily briefing, never two at once. The briefing auto-opens once a
 * day on desktop (≥ 1024px) after the others are dismissed; the header sparkles button opens it any time
 * (`openDailyBriefing()`, today: Livewire.dispatch('open-daily-briefing')).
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

  // Closed locally right away (the server dismissal runs in the background, like $wire.dismiss()).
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
  // Deferred while the gift is pending (deferOpen), shown after it is dismissed.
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
      <div>
        <ConfirmModal
          title="You got a free month!"
          subtitle="A gift from the TheraLink team"
          open={giftOpen}
          onClose={closeGift}
          dialogId="physio-referral-gift"
          variant="celebration"
          footer={
            <button type="button" className="tm-btn tm-btn--primary tm-btn--full" onClick={closeGift}>
              Awesome, thanks!
            </button>
          }
        >
          <p className="tm-confirm-text">1 month extended — free, from the TheraLink team!</p>
        </ConfirmModal>
      </div>

      <div>
        <ConfirmModal
          title="Plan expired"
          subtitle="Action required on your account"
          open={expiryOpen}
          onClose={closeExpiry}
          dialogId="physio-expiry-notice"
          variant="alert"
          footer={
            <>
              <button type="button" className="tm-btn tm-btn--cancel" onClick={closeExpiry}>
                Dismiss
              </button>
              <button type="button" className="tm-btn tm-btn--primary" onClick={goToSubscription}>
                Go to Subscription
              </button>
            </>
          }
        >
          {data?.expiry_notice?.show_plan_grace ? (
            <p className="tm-confirm-text">
              Your plan has expired. Resubscribe within <strong>{days === 1 ? '1 day' : `${days} days`}</strong> to avoid losing access to the physio panel.
            </p>
          ) : null}
        </ConfirmModal>
      </div>

      <DailyBriefing autoOpen={autoOpenBriefing} />
    </>
  );
}

// —— Daily briefing sheet (livewire/physio-daily-briefing.blade.php) ——————————————————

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

const CLOSE_MS = 320;

function DailyBriefing({ autoOpen }: { autoOpen: boolean }) {
  const [sheetOpen, setSheetOpen] = useState(false);
  const [sheetClosing, setSheetClosing] = useState(false);
  const [briefing, setBriefing] = useState<Briefing | null>(null);
  const [loadingBrief, setLoadingBrief] = useState(false);
  const autoTried = useRef(false);
  const backdropRef = useRef<HTMLDivElement>(null);
  const active = sheetOpen && !sheetClosing;

  const openSheet = useCallback(() => {
    setSheetOpen((open) => {
      if (open) return open;
      return true;
    });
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

  const closeSheet = useCallback(() => {
    if (!sheetOpen || sheetClosing) return;
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    setSheetClosing(true);
    window.setTimeout(
      () => {
        setSheetOpen(false);
        setSheetClosing(false);
      },
      reduced ? 0 : CLOSE_MS,
    );
  }, [sheetOpen, sheetClosing]);

  // tryAutoOpen(): once, desktop only.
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

  useFocusTrap(backdropRef, active);
  useBodyScrollLock(active);
  useEscapeKey(active, closeSheet);

  const b = briefing;

  return (
    <div className="physio-daily-briefing">
      <div
        ref={backdropRef}
        className={cn('physio-daily-briefing__backdrop', active && 'is-open', sheetClosing && 'is-closing')}
        role="dialog"
        aria-modal="true"
        aria-labelledby="physio-daily-briefing-title"
        aria-hidden={sheetOpen || sheetClosing ? 'false' : 'true'}
        onClick={(event) => {
          if (event.target === event.currentTarget) closeSheet();
        }}
      >
        <aside className="physio-daily-briefing__panel" onClick={(event) => event.stopPropagation()}>
          <header className="physio-daily-briefing__header">
            <div className="physio-daily-briefing__header-main">
              <p className="physio-daily-briefing__eyebrow">Daily briefing</p>
              <h2 id="physio-daily-briefing-title" className="physio-daily-briefing__title">
                {b && b.date_label !== '' ? b.date_label : 'Today'}
              </h2>
            </div>
            <button type="button" className="physio-daily-briefing__close" onClick={closeSheet} aria-label="Close daily briefing">
              <XMarkIcon className="size-5" />
            </button>
          </header>

          <div className="physio-daily-briefing__body tl-loading-section-anchor tl-loading-section-anchor--min">
            {loadingBrief && <p className="physio-daily-briefing__lead">Preparing your briefing…</p>}

            {!loadingBrief && (
              <div>
                {b ? (
                  <>
                    <p className="physio-daily-briefing__greeting">{b.greeting}</p>

                    <section className="physio-daily-briefing__section">
                      <div className="physio-daily-briefing__section-head">
                        <h3 className="physio-daily-briefing__section-title">Today</h3>
                        <ShellLink href={b.urls.appointments} className="physio-daily-briefing__link">
                          Appointments
                        </ShellLink>
                      </div>
                      <p className="physio-daily-briefing__section-meta">
                        {b.today_appointment_count} {b.today_appointment_count === 1 ? 'appointment' : 'appointments'}
                      </p>
                      {b.today_appointments.length === 0 ? (
                        <EmptyState title="No appointments today" description="Your schedule is clear for today." icon={CalendarIcon} size="compact" />
                      ) : (
                        <>
                          <ul className="physio-daily-briefing__list">
                            {b.today_appointments.map((appointment, index) => (
                              <li className="physio-daily-briefing__list-item" key={`briefing-appt-${index}`}>
                                <span className="physio-daily-briefing__list-time">{appointment.time_label}</span>
                                <span className="physio-daily-briefing__list-main">
                                  <span className="physio-daily-briefing__list-name">{appointment.patient_name}</span>
                                  <span className="physio-daily-briefing__list-sub">{appointment.type_label}</span>
                                </span>
                              </li>
                            ))}
                          </ul>
                          {b.today_appointment_count > b.today_appointments.length && (
                            <p className="physio-daily-briefing__more">+{b.today_appointment_count - b.today_appointments.length} more on the schedule</p>
                          )}
                        </>
                      )}
                    </section>

                    <section className="physio-daily-briefing__section">
                      <div className="physio-daily-briefing__section-head">
                        <h3 className="physio-daily-briefing__section-title">Needs attention</h3>
                        <ShellLink href={b.urls.patients} className="physio-daily-briefing__link">
                          Patients
                        </ShellLink>
                      </div>
                      {b.follow_ups.length === 0 ? (
                        <EmptyState title="No follow-ups due" description="Nothing needs attention right now." icon={CheckCircleIcon} size="compact" />
                      ) : (
                        <>
                          <ul className="physio-daily-briefing__list">
                            {b.follow_ups.map((followUp, index) => (
                              <li className="physio-daily-briefing__list-item" key={`briefing-fu-${index}`}>
                                <span className="physio-daily-briefing__list-main">
                                  {followUp.case_url ? (
                                    <ShellLink href={followUp.case_url} className="physio-daily-briefing__list-name physio-daily-briefing__list-link">
                                      {followUp.patient_name}
                                    </ShellLink>
                                  ) : (
                                    <span className="physio-daily-briefing__list-name">{followUp.patient_name}</span>
                                  )}
                                  <span className="physio-daily-briefing__list-sub">
                                    {followUp.case_title}
                                    {followUp.days_since_last_session !== null && <> · {followUp.days_since_last_session}d since last visit</>}
                                  </span>
                                </span>
                              </li>
                            ))}
                          </ul>
                          {b.follow_up_total > b.follow_ups.length && (
                            <p className="physio-daily-briefing__more">+{b.follow_up_total - b.follow_ups.length} more follow-ups</p>
                          )}
                        </>
                      )}
                    </section>

                    <section className="physio-daily-briefing__section">
                      <h3 className="physio-daily-briefing__section-title">Snapshot</h3>
                      <div className="physio-daily-briefing__chips">
                        <Chip href={b.urls.patients} value={b.open_case_count} label="Open cases" />
                        <Chip href={b.urls.notifications} value={b.unread_notification_count} label="Unread" />
                        <Chip href={b.urls.appointments} value={b.upcoming_week_count} label="Upcoming this week" />
                        <Chip href={b.urls.appointments} value={b.missed_week_count} label="Missed this week" />
                      </div>
                    </section>

                    {b.insight_message.trim() !== '' && (
                      <section className="physio-daily-briefing__section">
                        <div className="physio-daily-briefing__section-head">
                          <h3 className="physio-daily-briefing__section-title">Insight</h3>
                          <ShellLink href={b.urls.analysis} className="physio-daily-briefing__link">
                            Analysis
                          </ShellLink>
                        </div>
                        <p className="physio-daily-briefing__insight">{b.insight_message}</p>
                      </section>
                    )}

                    <section className="physio-daily-briefing__section">
                      <div className="physio-daily-briefing__section-head">
                        <h3 className="physio-daily-briefing__section-title">This month</h3>
                        <ShellLink href={b.urls.income_statement} className="physio-daily-briefing__link">
                          Income statement
                        </ShellLink>
                      </div>
                      <div className="physio-daily-briefing__finance">
                        <div className="physio-daily-briefing__finance-row">
                          <span>Revenue</span>
                          <strong>{b.month_revenue_formatted}</strong>
                        </div>
                        <div className="physio-daily-briefing__finance-row">
                          <span>Expenses</span>
                          <strong>{b.month_expenses_formatted}</strong>
                        </div>
                        <div className="physio-daily-briefing__finance-row physio-daily-briefing__finance-row--net">
                          <span>Net</span>
                          <strong>{b.month_net_formatted}</strong>
                        </div>
                      </div>
                    </section>
                  </>
                ) : (
                  <EmptyState title="Your daily briefing" description="Open to see today’s schedule, follow-ups, and month snapshot." icon={CalendarIcon} size="compact" />
                )}
              </div>
            )}
          </div>

          <footer className="physio-daily-briefing__footer">
            <button type="button" className="physio-daily-briefing__got-it" onClick={closeSheet}>
              Got it
            </button>
          </footer>
        </aside>
      </div>
    </div>
  );
}

function Chip({ href, value, label }: { href: string; value: number; label: string }) {
  return (
    <ShellLink href={href} className="physio-daily-briefing__chip">
      <span className="physio-daily-briefing__chip-value">{value}</span>
      <span className="physio-daily-briefing__chip-label">{label}</span>
    </ShellLink>
  );
}
