import { useState } from 'react';
import { Link } from 'react-router-dom';
import { ChevronDownIcon } from '@/components/common/icons';
import { Ltr } from '@/components/common/Ltr';
import type { ReminderLabel, ReminderRow, ReminderStep, ReminderTab } from '@/lib/api/physio/reminders';
import { useT } from '@/lib/i18n/I18nProvider';
import type { Locale } from '@/lib/i18n/translator';
import { barSegments, CHIP_TONE, hintKey, localEvent, localStamp, stepLabelKey } from './remindersFormat';
import {
  actionClass,
  alertClass,
  appointmentCellClass,
  appointmentTimeClass,
  barClass,
  barSegmentClass,
  chipClass,
  detailCellClass,
  detailRowClass,
  groupBodyClass,
  groupHeadClass,
  groupRowClass,
  hintClass,
  itemBodyClass,
  locationClass,
  metaClass,
  latestClass,
  nameClass,
  nameLinkClass,
  patientCellClass,
  rowClass,
  srOnlyClass,
  statusCellClass,
  statusClass,
  stepClass,
  stepDotClass,
  stepLabelClass,
  stepTimeClass,
  toggleClass,
  toggleIconClass,
  trackerClass,
  type StepState,
} from './remindersClasses';

const profileUrl = (patientId: string) => `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`;

/** Server-printed English that has no Arabic form (backend frozen) keeps its reading order inside Arabic text. */
const raw = (text: string, locale: Locale) => (locale === 'ar' && /[A-Za-z]/.test(text) ? <Ltr>{text}</Ltr> : text);

/** The colour a timeline step takes; a later flag wins, as the old modifier rules did. */
const stepState = (step: ReminderStep): StepState => (step.waiting ? 'waiting' : step.problem ? 'problem' : step.reached ? 'reached' : 'idle');

type ReminderItemProps = {
  row: ReminderRow;
  tab: ReminderTab;
  locale: Locale;
  labelText: (label: ReminderLabel) => string;
  dayHeading: string | null;
};

/** One reminder: an optional day heading (Upcoming), the row, and on Past the expandable timeline. */
export function ReminderItem({ row, tab, locale, labelText, dayHeading }: ReminderItemProps) {
  const { t } = useT();
  const [open, setOpen] = useState(false);
  const isPast = tab === 'past';
  const tone = CHIP_TONE[row.label];
  const latest = row.sends_at ?? localEvent(row.latest_event, locale, labelText);
  const hint = hintKey(row.label, tab);
  const hintText = row.hint === null ? null : hint !== null ? t(`physio.reminders_page.${hint}`) : row.hint;
  const profile = row.patient_id !== null ? profileUrl(row.patient_id) : null;
  const appointment = isPast ? row.appointment : row.appointment_time !== '' ? row.appointment_time : row.appointment;
  const detailId = `rm-detail-${row.key}`;

  return (
    <>
      {dayHeading !== null ? (
        <tbody className={groupBodyClass}>
          <tr className={groupRowClass}>
            <th className={groupHeadClass} colSpan={3} scope="colgroup">{raw(dayHeading, locale)}</th>
          </tr>
        </tbody>
      ) : null}

      <tbody className={itemBodyClass}>
        <tr className={rowClass}>
          <td className={patientCellClass}>
            {profile !== null ? (
              <Link className={nameLinkClass} dir="auto" to={profile}><bdi>{row.patient_name}</bdi></Link>
            ) : (
              <span className={nameClass} dir="auto"><bdi>{row.patient_name}</bdi></span>
            )}
          </td>
          <td className={appointmentCellClass}>
            <span className={appointmentTimeClass}>{raw(localStamp(appointment, locale), locale)}</span>
            <small className={locationClass} dir="auto">{row.location}</small>
          </td>
          <td className={statusCellClass}>
            <div className={statusClass}>
              <span className={chipClass(tone)} data-label-key={row.label}>{labelText(row.label)}</span>
              {isPast || latest !== null ? (
                <span className={metaClass}>
                  {isPast ? (
                    <span className={barClass} role="img" aria-label={t('physio.reminders_page.progress_label', { step: String(row.progress), label: labelText(row.label) })}>
                      {barSegments(row.progress, row.label).map((segment, index) => (
                        <span key={index} className={barSegmentClass(segment)} data-seg={segment} />
                      ))}
                    </span>
                  ) : null}
                  {latest !== null ? <span className={latestClass}>{raw(latest, locale)}</span> : null}
                </span>
              ) : null}
              {isPast ? (
                <button type="button" className={toggleClass} aria-expanded={open} aria-controls={detailId} aria-label={t('physio.reminders_page.timeline_for', { name: row.patient_name })} onClick={() => setOpen(!open)}>
                  <ChevronDownIcon className={toggleIconClass(open)} strokeWidth={1.5} aria-hidden="true" />
                </button>
              ) : null}
              {hintText !== null ? (
                <div className={alertClass}>
                  <p className={hintClass(tone === 'amber')}>{hintText}</p>
                  {profile !== null ? <Link className={actionClass} to={profile}>{t('physio.reminders_page.open_patient')}</Link> : null}
                </div>
              ) : null}
            </div>
          </td>
        </tr>
        {isPast && open ? (
          <tr className={detailRowClass} id={detailId}>
            <td className={detailCellClass} colSpan={3}>
              <ol className={trackerClass} aria-label={t('physio.reminders_page.tracker_label')}>
                {row.steps.map((step) => {
                  const state = stepState(step);

                  return (
                    <li key={step.key} className={stepClass(state, step.reached)} data-step={step.key} data-reached={step.reached ? 'true' : 'false'}>
                      <span className={stepDotClass(state)} aria-hidden="true" />
                      <span className={stepLabelClass}>{labelText(stepLabelKey(step))}</span>
                      {step.time !== null ? <span className={stepTimeClass}>{localStamp(step.time, locale)}</span> : null}
                      <span className={srOnlyClass}>
                        {step.problem ? t('physio.reminders_page.step_problem') : step.waiting ? t('physio.reminders_page.step_waiting') : step.reached ? t('physio.reminders_page.step_done') : t('physio.reminders_page.step_not_yet')}
                      </span>
                    </li>
                  );
                })}
              </ol>
            </td>
          </tr>
        ) : null}
      </tbody>
    </>
  );
}
