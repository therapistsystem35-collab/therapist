import { Button } from '@/components/common/Button';
import { useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { BellIcon, CalendarCheckIcon, CalendarDaysIcon, CalendarIcon, ChevronRightIcon, CircleAlertIcon, CircleCheckIcon, FolderOpenIcon, Icon, SparklesIcon } from '@/components/common/icons';
import type { DailyBriefing as DailyBriefingData } from '../../lib/api/shared/shell';
import type { ReactNode } from 'react';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Drawer } from '@/components/common/Drawer';
import { EmptyState } from '@/components/common/EmptyState';
import { useDailyBriefing, useDismissExpiryNotice, useDismissReferralGift, usePhysioPopups } from '../../lib/api/shared/shell';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { intlLocale } from '@/lib/dates/format';
import { normalizeLocale } from '@/lib/i18n/translator';
import { Ltr, ltrText } from '@/components/common/Ltr';
import { isMigrated } from '../../lib/shell/paths';
import { ShellLink } from '../shared/ShellLink';
import { t, tChoice } from '@/lib/i18n/t';

/**
 * Physio BODY_END popups (referral gift, expiry notice, daily briefing).
 * Priority: referral gift → expiry notice, never two at once.
 * The daily briefing does not auto-open on login; the header sparkles
 * button opens it any time via openDailyBriefing().
 */
const OPEN_BRIEFING_EVENT = 'theralink:open-daily-briefing';

export function openDailyBriefing(): void {
  window.dispatchEvent(new Event(OPEN_BRIEFING_EVENT));
}

export function GlobalPopups() {
  const navigate = useNavigate();
  const { data } = usePhysioPopups();

  const [giftClosed, setGiftClosed] = useState(false);
  const [expiryClosed, setExpiryClosed] = useState(false);

  const dismissGift = useDismissReferralGift();
  const dismissExpiry = useDismissExpiryNotice();

  const giftOpen = Boolean(data?.referral_gift) && !giftClosed;
  const expiryOpen = Boolean(data?.expiry_notice) && !giftOpen && !expiryClosed;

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
        confirmLabel={t('physio.shell_global_popups.got_it')}
        hideCancel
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
        cancelLabel={t('physio.shell_global_popups.dismiss')}
        confirmLabel={t('physio.shell_global_popups.renew_now')}
      >
        {data?.expiry_notice?.show_plan_grace ? (
          <p>{days > 0 ? <ExpirySentence days={days} /> : t('physio.shell_global_popups.plan_expired_today')}</p>
        ) : null}
      </ConfirmModal>

      <DailyBriefing />
    </>
  );
}

const DAYS_MARK = '\u0000';

/** "Your plan has expired. Resubscribe within {days} to avoid …": one sentence key, with the day count in bold. */
function ExpirySentence({ days }: { days: number }) {
  const [before, after = ''] = t('physio.shell_global_popups.plan_expired_resubscribe', { days: DAYS_MARK }).split(DAYS_MARK);

  return (
    <>
      {before}
      <strong>{tChoice('physio.shell_global_popups.days_count', days)}</strong>
      {after}
    </>
  );
}

const WEEKDAYS = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
const BRIEFING_DATE = /^([A-Za-z]+),\s*([A-Za-z]{3})\s+(\d{1,2})$/;
const MONTH_CODES = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

/** The briefing's PHP `l, M j` date ("Saturday, Nov 21") in the app locale; English and unknown shapes come back as sent. */
function briefingDate(label: string, locale: string): string {
  const match = locale === 'en' ? null : BRIEFING_DATE.exec(label.trim());
  const month = match === null ? -1 : MONTH_CODES.indexOf(match[2].toLowerCase());
  const weekday = match === null ? -1 : WEEKDAYS.indexOf(match[1].toLowerCase());
  if (match === null || month < 0 || weekday < 0) {
    return label;
  }
  // The label has no year: take the nearest one where that day falls on that weekday.
  const year = [0, -1, 1].map((shift) => new Date().getFullYear() + shift).find((candidate) => new Date(Date.UTC(candidate, month, Number(match[3]))).getUTCDay() === weekday);
  if (year === undefined) {
    return label;
  }

  return new Intl.DateTimeFormat(intlLocale(normalizeLocale(locale)), { weekday: 'long', month: 'long', day: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(year, month, Number(match[3]))));
}

type BriefingAppointment = DailyBriefingData['today_appointments'][number];

const ARABIC_DIGITS = '٠١٢٣٤٥٦٧٨٩';
const ROW = 'rounded-xl border border-border bg-muted/40';
const CHIP = 'inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-[0.6875rem] font-semibold leading-none';

/** Minutes since midnight for a 24-hour "HH:MM" label; null if it does not parse. */
function clockMinutes(label: string): number | null {
  const match = /^(\d{1,2}):(\d{2})/.exec(label.trim());
  return match ? Number(match[1]) * 60 + Number(match[2]) : null;
}

/** Number inside a formatted money string (any currency symbol, Arabic digits ok); null when there is none. */
function moneyValue(formatted: string): number | null {
  const ascii = formatted.replace(/[٠-٩]/g, (digit) => String(ARABIC_DIGITS.indexOf(digit)));
  const value = Number.parseFloat(ascii.replace(/[^0-9.]/g, ''));
  return Number.isFinite(value) ? value : null;
}

const isNegativeMoney = (formatted: string) => /[-−(]/.test(formatted);

function initials(name: string): string {
  return name
    .split(/\s+/)
    .filter((part) => part !== '')
    .slice(0, 2)
    .map((part) => Array.from(part)[0]?.toUpperCase() ?? '')
    .join('');
}

const isDone = (status: string) => status === 'completed' || status === 'missed' || status === 'cancelled';

/** Index of the next scheduled appointment that has not started yet, or -1. */
function nextIndex(rows: BriefingAppointment[]): number {
  const now = new Date();
  const nowMinutes = now.getHours() * 60 + now.getMinutes();
  return rows.findIndex((row) => {
    const minutes = clockMinutes(row.time_label);
    return !isDone(row.status) && (minutes === null || minutes >= nowMinutes);
  });
}

function summaryLine(b: DailyBriefingData, next: BriefingAppointment | undefined, locale: string): string {
  if (b.today_appointment_count === 0) {
    return t('physio.shell_global_popups.no_appointments_today');
  }
  if (!next) {
    return t('physio.shell_global_popups.all_done_for_today');
  }
  const count = tChoice('physio.dashboard_page.appointments_today_count', b.today_appointment_count);
  return `${count} · ${t('physio.shell_global_popups.next_name_at_time', { name: next.patient_name, time: locale === 'ar' ? ltrText(next.time_label) : next.time_label })}`;
}

function Reveal({ index, children }: { index: number; children: ReactNode }) {
  return (
    <div className="animate-in fade-in slide-in-from-bottom-1 duration-200 fill-mode-backwards motion-reduce:animate-none" style={{ animationDelay: `${index * 40}ms` }}>
      {children}
    </div>
  );
}

function DailyBriefing() {
  const [open, setOpen] = useState(false);
  const load = useDailyBriefing();
  const briefing = load.data ?? null;
  const loadingBrief = load.isPending;
  const loadBriefing = load.mutate;

  const openSheet = useCallback(() => {
    setOpen(true);
    if (briefing || loadingBrief) {
      return;
    }
    loadBriefing();
  }, [briefing, loadingBrief, loadBriefing]);

  const closeSheet = useCallback(() => setOpen(false), []);

  useEffect(() => {
    window.addEventListener(OPEN_BRIEFING_EVENT, openSheet);
    return () => window.removeEventListener(OPEN_BRIEFING_EVENT, openSheet);
  }, [openSheet]);

  const { locale } = useLocale();
  const b = briefing;
  const title = b && b.date_label !== '' ? briefingDate(b.date_label, locale) : t('physio.shell_global_popups.today');

  return (
    <Drawer
      open={open}
      title={
        <>
          <span className="block text-[0.6875rem] font-semibold uppercase tracking-[0.08em] text-muted-foreground">{t('physio.shell_global_popups.daily_briefing')}</span>
          <span className="mt-1 block text-lg font-semibold tracking-tight">{title}</span>
        </>
      }
      onClose={closeSheet}
      footer={
        <div className="w-full">
          <Button type="button" faceClassName="w-full" onClick={closeSheet}>{t('physio.shell_global_popups.got_it')}</Button>
        </div>
      }
    >
      <div className="flex flex-col gap-5">
        {loadingBrief ? <p className="text-sm text-muted-foreground">{t('physio.shell_global_popups.preparing_your_briefing')}</p> : null}
        {!loadingBrief && b ? <BriefingBody b={b} /> : null}
        {!loadingBrief && !b ? (
          <EmptyState title={t('physio.shell_global_popups.your_daily_briefing')} description={t('physio.shell_global_popups.open_to_see_today_s_schedule_follow_ups_and')} icon={CalendarIcon} size="compact" />
        ) : null}
      </div>
    </Drawer>
  );
}

function BriefingBody({ b }: { b: DailyBriefingData }) {
  const { locale } = useLocale();
  const nextAt = nextIndex(b.today_appointments);
  const next = nextAt >= 0 ? b.today_appointments[nextAt] : undefined;
  const moreAppointments = b.today_appointment_count - b.today_appointments.length;
  const moreFollowUps = b.follow_up_total - b.follow_ups.length;

  const revenue = moneyValue(b.month_revenue_formatted);
  const expenses = moneyValue(b.month_expenses_formatted);
  const share = revenue !== null && revenue > 0 && expenses !== null ? Math.min(100, Math.round((expenses / revenue) * 100)) : null;
  const netNegative = isNegativeMoney(b.month_net_formatted);

  return (
    <>
      <Reveal index={0}>
        <div className="flex items-center gap-3 rounded-2xl border border-primary/15 bg-gradient-to-br from-primary/10 to-transparent p-4">
          <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
            <Icon icon={CalendarCheckIcon} size="md" />
          </span>
          <div className="min-w-0">
            <p dir="auto" className="text-lg font-semibold leading-snug">{b.greeting}</p>
            <p className="mt-0.5 text-sm text-muted-foreground">{summaryLine(b, next, locale)}</p>
          </div>
        </div>
      </Reveal>

      <Reveal index={1}>
        <section>
          <SectionHead title={t('physio.shell_global_popups.today')} count={b.today_appointment_count} href={b.urls.appointments} linkLabel={t('physio.shell_global_popups.appointments')} />
          {b.today_appointments.length === 0 ? (
            <InlineNote icon={CalendarDaysIcon} tone="primary" title={t('physio.shell_global_popups.no_appointments_today')} body={t('physio.shell_global_popups.your_schedule_is_clear_for_today')} />
          ) : (
            <ul aria-label={t('physio.shell_global_popups.today_s_appointments')} className="relative m-0 flex list-none flex-col gap-1.5 p-0 ps-5 before:absolute before:inset-y-3 before:start-[5px] before:w-px before:bg-border">
              {b.today_appointments.map((appointment, index) => (
                <TimelineRow key={`briefing-appt-${index}`} appointment={appointment} isNext={index === nextAt} />
              ))}
            </ul>
          )}
          {moreAppointments > 0 ? (
            <ShellLink href={b.urls.appointments} className="mt-2 flex items-center justify-between rounded-lg px-3 py-2 text-[0.8125rem] text-muted-foreground transition-colors hover:bg-primary/5 hover:text-primary">
              <span>{tChoice('physio.shell_global_popups.more_on_the_schedule_count', moreAppointments)}</span>
              <Icon icon={ChevronRightIcon} mirrored />
            </ShellLink>
          ) : null}
        </section>
      </Reveal>

      <Reveal index={2}>
        <section>
          <SectionHead title={t('physio.shell_global_popups.needs_attention')} href={b.urls.patients} linkLabel={t('physio.shell_global_popups.patients')} />
          {b.follow_ups.length === 0 ? (
            <InlineNote icon={CircleCheckIcon} tone="success" title={t('physio.shell_global_popups.all_caught_up')} body={t('physio.shell_global_popups.nothing_needs_attention_right_now')} />
          ) : (
            <ul aria-label={t('physio.shell_global_popups.follow_ups')} className="m-0 flex list-none flex-col gap-1.5 p-0">
              {b.follow_ups.map((followUp, index) => (
                <li key={`briefing-fu-${index}`} className={`flex items-center gap-3 px-3 py-2.5 ${ROW}`}>
                  <span aria-hidden="true" className="size-2 shrink-0 rounded-full bg-warning" />
                  <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                    {followUp.case_url ? (
                      <ShellLink href={followUp.case_url} dir="auto" className="truncate text-sm font-medium hover:text-primary hover:underline focus-visible:underline">{followUp.patient_name}</ShellLink>
                    ) : (
                      <span dir="auto" className="truncate text-sm font-medium">{followUp.patient_name}</span>
                    )}
                    <span dir="auto" className="truncate text-xs text-muted-foreground">{followUp.case_title || t('physio.patients_patient_profile_page.untitled_case')}</span>
                  </span>
                  {followUp.days_since_last_session !== null ? (
                    <span className={`${CHIP} bg-warning/15 text-warning-soft-foreground`}>{tChoice('physio.shell_global_popups.d_since_last_visit_count', followUp.days_since_last_session)}</span>
                  ) : null}
                </li>
              ))}
            </ul>
          )}
          {moreFollowUps > 0 ? (
            <ShellLink href={b.urls.patients} className="mt-2 flex items-center justify-between rounded-lg px-3 py-2 text-[0.8125rem] text-muted-foreground transition-colors hover:bg-primary/5 hover:text-primary">
              <span>{tChoice('physio.shell_global_popups.more_follow_ups_count', moreFollowUps)}</span>
              <Icon icon={ChevronRightIcon} mirrored />
            </ShellLink>
          ) : null}
        </section>
      </Reveal>

      <Reveal index={3}>
        <section>
          <SectionHead title={t('physio.shell_global_popups.snapshot')} />
          <div className="grid grid-cols-2 gap-2">
            <SnapshotTile href={b.urls.patients} icon={FolderOpenIcon} value={b.open_case_count} label={t('physio.shell_global_popups.open_cases')} />
            <SnapshotTile href={b.urls.notifications} icon={BellIcon} value={b.unread_notification_count} label={t('physio.shell_global_popups.unread')} />
            <SnapshotTile href={b.urls.appointments} icon={CalendarDaysIcon} value={b.upcoming_week_count} label={t('physio.shell_global_popups.upcoming_this_week')} />
            <SnapshotTile href={b.urls.appointments} icon={CircleAlertIcon} value={b.missed_week_count} label={t('physio.shell_global_popups.missed_this_week')} danger />
          </div>
        </section>
      </Reveal>

      {b.insight_message.trim() !== '' ? (
        <Reveal index={4}>
          <section>
            <SectionHead title={t('physio.shell_global_popups.insight')} href={b.urls.analysis} linkLabel={t('physio.shell_global_popups.analysis')} />
            <div className="flex items-start gap-3 rounded-xl border border-primary/15 bg-primary-soft p-3">
              <span className="mt-0.5 text-primary"><Icon icon={SparklesIcon} /></span>
              <p className="text-sm leading-relaxed">{b.insight_message}</p>
            </div>
          </section>
        </Reveal>
      ) : null}

      <Reveal index={5}>
        <section>
          <SectionHead title={t('physio.shell_global_popups.this_month')} href={b.urls.income_statement} linkLabel={t('physio.shell_global_popups.income_statement')} />
          <div className={`flex flex-col gap-2 p-3 text-[0.8125rem] ${ROW}`}>
            <FinanceRow label={t('physio.shell_global_popups.revenue')} value={b.month_revenue_formatted} />
            <FinanceRow label={t('physio.shell_global_popups.expenses')} value={b.month_expenses_formatted} />
            {share !== null ? (
              <div
                role="img"
                aria-label={t('physio.shell_global_popups.expenses_share_of_revenue', { percent: share })}
                title={t('physio.shell_global_popups.expenses_share_of_revenue', { percent: share })}
                className="h-1.5 overflow-hidden rounded-full bg-success/30"
              >
                <div className="h-full rounded-full bg-destructive/70" style={{ width: `${share}%` }} />
              </div>
            ) : null}
            <FinanceRow label={t('physio.shell_global_popups.net')} value={b.month_net_formatted} net negative={netNegative} />
          </div>
        </section>
      </Reveal>
    </>
  );
}

function TimelineRow({ appointment, isNext }: { appointment: BriefingAppointment; isNext: boolean }) {
  const { status } = appointment;
  const done = isDone(status) || (!isNext && status === 'scheduled' && (clockMinutes(appointment.time_label) ?? 24 * 60) < new Date().getHours() * 60 + new Date().getMinutes());
  const statusChip =
    status === 'completed'
      ? { label: t('physio.shell_global_popups.status_completed'), cls: 'bg-success/15 text-success-soft-foreground' }
      : status === 'missed'
        ? { label: t('physio.shell_global_popups.status_missed'), cls: 'bg-destructive/10 text-destructive' }
        : status === 'cancelled'
          ? { label: t('physio.shell_global_popups.status_cancelled'), cls: 'bg-muted text-muted-foreground' }
          : null;

  return (
    <li className={`relative flex items-center gap-3 rounded-xl border px-3 py-2 ${isNext ? 'border-primary/30 bg-primary/10' : 'border-transparent'}`}>
      <span aria-hidden="true" className={`absolute -start-5 top-1/2 size-[11px] -translate-y-1/2 rounded-full ring-2 ring-background ${isNext ? 'bg-primary' : done ? 'bg-muted-foreground/40' : 'bg-border'}`} />
      <span className={`w-11 shrink-0 text-[0.8125rem] font-semibold tabular-nums ${done ? 'text-muted-foreground' : 'text-primary'}`}><Ltr>{appointment.time_label}</Ltr></span>
      <span aria-hidden="true" className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary-soft text-[0.6875rem] font-semibold text-primary">{initials(appointment.patient_name)}</span>
      <span className="flex min-w-0 flex-1 flex-col">
        <span dir="auto" className={`truncate text-sm font-medium ${done ? 'text-muted-foreground' : ''}`}>{appointment.patient_name}</span>
        <span dir="auto" className="truncate text-xs text-muted-foreground">{appointment.type_label}</span>
      </span>
      {isNext ? <span className={`${CHIP} bg-primary text-primary-foreground`}>{t('physio.shell_global_popups.next')}</span> : null}
      {statusChip ? <span className={`${CHIP} ${statusChip.cls}`}>{statusChip.label}</span> : null}
    </li>
  );
}

function SectionHead({ title, count, href, linkLabel }: { title: string; count?: number; href?: string; linkLabel?: string }) {
  return (
    <div className="mb-2 flex items-center justify-between gap-3">
      <h3 className="m-0 flex items-center gap-2 text-[0.6875rem] font-semibold uppercase tracking-[0.08em] text-muted-foreground">
        {title}
        {count !== undefined ? <span className="rounded-full bg-primary-soft px-1.5 py-0.5 text-[0.6875rem] font-semibold normal-case tabular-nums tracking-normal text-primary">{count}</span> : null}
      </h3>
      {href && linkLabel ? (
        <ShellLink href={href} className="text-xs font-medium text-primary hover:underline focus-visible:underline">{linkLabel}</ShellLink>
      ) : null}
    </div>
  );
}

function InlineNote({ icon, tone, title, body }: { icon: typeof CircleCheckIcon; tone: 'success' | 'primary'; title: string; body: string }) {
  return (
    <div className={`flex items-center gap-3 px-3 py-2.5 ${ROW}`}>
      <span className={`flex size-8 shrink-0 items-center justify-center rounded-full ${tone === 'success' ? 'bg-success/15 text-success-soft-foreground' : 'bg-primary-soft text-primary'}`}>
        <Icon icon={icon} />
      </span>
      <span className="flex min-w-0 flex-col">
        <span className="text-sm font-medium">{title}</span>
        <span className="text-xs text-muted-foreground">{body}</span>
      </span>
    </div>
  );
}

function FinanceRow({ label, value, net = false, negative = false }: { label: string; value: string; net?: boolean; negative?: boolean }) {
  const valueTone = net ? (negative ? 'text-destructive' : 'text-success-soft-foreground') : 'text-foreground';
  return (
    <div className={net ? 'flex items-center justify-between gap-3 border-t border-border pt-2 font-medium text-foreground' : 'flex items-center justify-between gap-3 text-muted-foreground'}>
      <span>{label}</span>
      <strong className={`font-semibold tabular-nums ${valueTone}`}><Ltr>{value}</Ltr></strong>
    </div>
  );
}

function SnapshotTile({ href, icon, value, label, danger = false }: { href: string; icon: typeof CircleCheckIcon; value: number; label: string; danger?: boolean }) {
  return (
    <ShellLink href={href} className="flex items-center gap-2.5 rounded-xl border border-border bg-background p-2.5 transition-colors hover:border-primary/30 hover:bg-primary/5">
      <span className={`flex size-8 shrink-0 items-center justify-center rounded-lg ${danger && value > 0 ? 'bg-destructive/10 text-destructive' : 'bg-primary/10 text-primary'}`}>
        <Icon icon={icon} />
      </span>
      <span className="flex min-w-0 flex-col">
        <span className="text-xl font-bold leading-tight tabular-nums">{value}</span>
        <span className="text-xs leading-snug text-muted-foreground">{label}</span>
      </span>
    </ShellLink>
  );
}
