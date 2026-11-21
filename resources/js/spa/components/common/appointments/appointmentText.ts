import { t } from '@/lib/i18n/t';

/** AppointmentStatus values → the legend's labels; an unknown value keeps the label the server sent. */
export const STATUS_KEYS: Record<string, string> = {
  scheduled: 'legend_scheduled',
  completed: 'legend_completed',
  missed: 'legend_missed',
  cancelled: 'legend_cancelled',
};
/** AppointmentDetailPayload::typeClass values → the legend's labels; an unknown class keeps the server label. */
export const TYPE_KEYS: Record<string, string> = {
  initial: 'legend_initial',
  'follow-up': 'legend_follow_up',
  followup: 'legend_follow_up',
  're-assessment': 'legend_re_assessment',
  reassessment: 'legend_re_assessment',
  discharge: 'legend_discharge',
};
export const chainText = (keys: Record<string, string>, value: string, fallback: string): string =>
  (keys[value] ? t(`physio.patients_appointments_chain_page.${keys[value]}`) : fallback);
