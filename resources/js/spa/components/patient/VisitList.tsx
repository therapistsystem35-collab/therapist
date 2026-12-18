import {
  CalendarDaysIcon,
  CalendarOffIcon,
  ChevronDownIcon,
  ClockIcon,
  HistoryIcon,
  InfoIcon,
  MapPinIcon,
  StethoscopeIcon,
  UserIcon,
} from '@/components/common/icons';
import type { BookingCopy, BookingRow } from '@/lib/api/patient/booking';
import { formatNumber } from '@/lib/format';
import { t, tChoice } from '@/lib/i18n/t';
import { careCardClass, careEmptyClass, careEmptyIconClass, careEmptyTitleClass, careSummaryClass, careTitleClass } from './classes';

export function BookingDetails({
  patient,
  therapist,
  location,
  meta,
}: {
  patient?: string | null;
  therapist?: string | null;
  location?: string | null;
  meta?: string;
}) {
  const fields = [
    { Icon: UserIcon, label: t('patient.mobile.patient'), value: patient },
    { Icon: StethoscopeIcon, label: t('patient.home_page.therapist'), value: therapist },
    { Icon: MapPinIcon, label: t('patient.mobile.clinic'), value: location },
  ];
  return (
    <dl className="pt-appointment-details">
      {fields.map(({ Icon, label, value }) =>
        value ? (
          <div key={label}>
            <dt>
              <Icon aria-hidden="true" />
              {label}
            </dt>
            <dd>
              <bdi>{value}</bdi>
            </dd>
          </div>
        ) : null,
      )}
      {!therapist && !location && meta && (
        <div>
          <dt>
            <MapPinIcon aria-hidden="true" />
            {t('patient.mobile.visit_details')}
          </dt>
          <dd>{meta.replace(/^· /, '')}</dd>
        </div>
      )}
    </dl>
  );
}

type VisitActions = {
  copy?: BookingCopy;
  standalone: boolean;
  onChangeTime: (row: BookingRow) => void;
  onCancel: (row: BookingRow) => void;
};

function visitTimeInfo(row: BookingRow) {
  return [row.duration && row.duration > 0 ? tChoice('patient.case_detail_page.minutes_short', row.duration) : null, row.zoneLabel || row.zone]
    .filter(Boolean)
    .join(' · ');
}

export function VisitSummary({ row, changing = false }: { row: BookingRow; changing?: boolean }) {
  const timeInfo = visitTimeInfo(row);
  return (
    <div className="pt-visit-summary">
      {row.when && (
        <div className="pt-date">
          <CalendarDaysIcon aria-hidden="true" />
          <div>
            <strong>{changing ? t('patient.book_appointment_page.change_now', { when: row.when }) : row.when}</strong>
            {timeInfo && <small>{timeInfo}</small>}
          </div>
        </div>
      )}
      <BookingDetails patient={row.patientName || row.forName} therapist={row.therapistName} location={row.location} meta={row.meta} />
    </div>
  );
}

const actionClass = 'flex min-h-12 items-center justify-center gap-2 rounded-xl p-2 text-[0.95rem] font-bold cursor-pointer hover:brightness-95';

function VisitControls({ row, featured, standalone, copy, onChangeTime, onCancel }: VisitActions & { row: BookingRow; featured: boolean }) {
  const changeable = row.canChange && row.change;
  const cancellable = row.canCancelRequest || row.canCancelAppointment;
  if (!changeable && !cancellable) return null;

  return (
    <details
      className="group"
      open={!standalone}
      onToggle={({ currentTarget }) => {
        if (!standalone || !currentTarget.open) return;
        const nav = document.querySelector<HTMLElement>('[data-pt="mobile-nav"]');
        const bottom = nav?.offsetHeight ? nav.getBoundingClientRect().top : window.innerHeight;
        const bounds = currentTarget.getBoundingClientRect();
        const overlap = bounds.bottom + 12 - bottom;
        if (overlap > 0 && bounds.top - overlap > 64) window.scrollBy(0, Math.ceil(overlap));
      }}
    >
      <summary className={careSummaryClass + (featured ? ' pt-action' : ' pt-action pt-secondary')}>
        <CalendarDaysIcon className="max-[355px]:hidden" aria-hidden="true" />
        <span className="flex-1">{row.canCancelRequest ? t('patient.mobile.manage_request') : t('patient.mobile.manage')}</span>
        <ChevronDownIcon aria-hidden="true" />
      </summary>
      <div className="mt-2 grid grid-cols-[repeat(auto-fit,minmax(min(100%,12rem),1fr))] gap-2">
        {changeable && (
          <button type="button" className={actionClass + ' bg-(--care-tint) text-(--care-blue)'} data-change-time onClick={() => onChangeTime(row)}>
            <ClockIcon aria-hidden="true" size={18} />
            {t('patient.book_appointment_page.change_time')}
          </button>
        )}
        {cancellable && (
          <button type="button" className={actionClass + ' bg-(--care-rose) text-(--care-red)'} onClick={() => onCancel(row)}>
            <CalendarOffIcon aria-hidden="true" size={18} />
            {row.canCancelAppointment
              ? (copy?.cancelAppointment ?? t('patient.book_appointment_page.cancel_appointment'))
              : (copy?.cancelRequest ?? t('patient.book_appointment_page.cancel_request'))}
          </button>
        )}
      </div>
    </details>
  );
}

function VisitCard({ row, featured, ...actions }: VisitActions & { row: BookingRow; featured: boolean }) {
  const timeInfo = visitTimeInfo(row);
  const notice = row.insideCutoff && actions.copy?.startsSoon;
  return (
    <article className={featured ? 'pt-hero [&_:focus-visible]:outline-white' : careCardClass}>
      {featured ? (
        <div className="pt-status">
          <h2 className={careTitleClass + ' text-base!'}>
            <CalendarDaysIcon aria-hidden="true" />
            {t('patient.mobile.upcoming')}
          </h2>
          <strong>{row.statusText}</strong>
        </div>
      ) : (
        <span className="pt-state" data-state={row.state}>
          {row.statusText}
        </span>
      )}
      {row.when && (
        <header className="grid gap-1">
          <h3 className={featured ? 'text-balance text-[clamp(1.2rem,5.5vw,1.5rem)] font-extrabold' : 'text-balance text-[1.1rem] font-extrabold'}>
            {row.when}
          </h3>
          {timeInfo && (
            <div className={'flex items-center gap-2 text-[0.9rem] ' + (featured ? 'text-white' : 'text-(--care-secondary)')}>
              <ClockIcon aria-hidden="true" size={17} />
              {timeInfo}
            </div>
          )}
        </header>
      )}
      <div className={row.when ? 'border-t pt-3 ' + (featured ? 'border-white/30' : 'border-(--care-line)') : undefined}>
        <BookingDetails patient={row.patientName || row.forName} therapist={row.therapistName} location={row.location} meta={row.meta} />
      </div>
      {(notice || row.changeLimitReached) && (
        <div className="flex gap-2 rounded-xl p-3 bg-(--care-tint) text-(--care-ink) text-[0.9rem]">
          <InfoIcon aria-hidden="true" size={18} />
          <div>
            {notice && <div>{notice}</div>}
            {row.changeLimitReached && <div>{t('patient.book_appointment_page.change_limit_reached')}</div>}
          </div>
        </div>
      )}
      <VisitControls row={row} featured={featured} {...actions} />
    </article>
  );
}

export function VisitList({ rows, ...actions }: VisitActions & { rows: BookingRow[] }) {
  if (!rows.length) {
    return actions.standalone ? (
      <output className={careEmptyClass}>
        <span className={careEmptyIconClass}>
          <CalendarDaysIcon size={32} aria-hidden="true" />
        </span>
        <span className={careEmptyTitleClass}>{t('patient.mobile.empty')}</span>
      </output>
    ) : null;
  }

  const upcoming = rows.filter((row) => row.state === 'confirmed').sort((a, b) => (a.start ?? Infinity) - (b.start ?? Infinity));
  const groups = [
    { label: t('patient.mobile.requests'), Icon: ClockIcon, items: rows.filter((row) => row.state === 'pending') },
    { label: t('patient.mobile.history'), Icon: HistoryIcon, items: rows.filter((row) => row.state !== 'confirmed' && row.state !== 'pending') },
  ];

  return (
    <div className="pt-visits grid min-w-0 grid-cols-1 gap-5">
      {!actions.standalone && <h2>{actions.copy?.bookingsTitle}</h2>}
      {upcoming.length > 0 && (
        <section className="grid grid-cols-1 gap-3">
          {upcoming.map((row, index) => (
            <VisitCard key={row.requestId} row={row} featured={index === 0} {...actions} />
          ))}
        </section>
      )}
      {groups.map(
        ({ label, Icon, items }) =>
          items.length > 0 && (
            <section key={label} className="grid grid-cols-1 gap-3">
              <h2 className={careTitleClass}>
                <Icon aria-hidden="true" className="text-(--care-blue)" />
                {label}
                <span className="rounded-full bg-(--care-tint) text-(--care-blue) text-[0.85rem] px-2.5 py-0.5">{formatNumber(items.length)}</span>
              </h2>
              {items.map((row) => (
                <VisitCard key={row.requestId} row={row} featured={false} {...actions} />
              ))}
            </section>
          ),
      )}
    </div>
  );
}
