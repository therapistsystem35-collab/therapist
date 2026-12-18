import { useState, type ReactNode } from 'react';
import { ChevronRightIcon, CircleUserIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { bookingChoiceClass, bookingChoiceIconClass } from '@/lib/booking/classes';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps, ChosenSlot, Progress } from '@/lib/booking/types';
import { BookingProgress } from '@/shells/booking/BookingHeading';
import { BookingSummaryBar } from '../../../shells/booking/BookingSummaryBar';
import { ErrorSummary, PhoneButtons } from './parts';

export interface PatientProps extends BookingProps {
  slug: string;
  progress: Progress;
  slot?: ChosenSlot | null;
  /** Every file the phone reaches at this therapist: the id is the encrypted one the server decodes, the name is a first name. */
  patients: { id: string; firstName: string }[];
}

/** "Who is this appointment for?": a returning patient whose phone reaches more than one file. Choosing one goes straight on. */
export function PatientScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const { submit, pending } = useBookingActions();
  const props = payload.props as PatientProps;
  const names = props.patients.map((patient) =>
    patient.firstName
      .normalize('NFKC')
      .trim()
      .toLowerCase()
      .replace(/[\u0640\u064b-\u065f]/g, ''),
  );
  const ambiguous = !names.length || names.includes('') || new Set(names).size !== names.length;
  const [picked, setPicked] = useState<string | null>(null);

  return (
    <div className="w-full" data-screen="patient">
      <BookingProgress
        progress={props.progress}
        above={<BookingSummaryBar slot={props.slot} />}
        title={t('booking.patient.title')}
        lead={t('booking.patient.lead')}
      />
      <ErrorSummary props={props} />
      {ambiguous ? (
        <div className="grid gap-4">
          <p role="alert">{t('booking.mobile.help')}</p>
          {props.clinicPhone && <PhoneButtons props={props} />}
        </div>
      ) : (
        <div className="grid gap-3" aria-busy={pending ? 'true' : undefined} data-choices>
          {props.patients.map((patient) => (
            <button
              key={patient.id}
              type="button"
              className={bookingChoiceClass('min-h-20 items-center gap-3 p-4 text-start')}
              data-picked={picked === patient.id ? '' : undefined}
              disabled={pending}
              data-patient-choice
              onClick={() => {
                if (!pending) {
                  setPicked(patient.id);
                  void submit(`/book/${props.slug}/patient`, { patient: patient.id });
                }
              }}
            >
              <span className={bookingChoiceIconClass} aria-hidden="true">
                <CircleUserIcon className="size-6" />
              </span>
              <span className="min-w-0 text-lg font-bold">{patient.firstName}</span>
              <ChevronRightIcon className="ms-auto size-5 flex-none text-tl-muted rtl:rotate-180" aria-hidden="true" />
            </button>
          ))}
        </div>
      )}
    </div>
  );
}
