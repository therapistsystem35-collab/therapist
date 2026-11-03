import { BookingTherapistMail, bookingLine, bookingTherapistFixture, bookingTherapistSchema } from '@mail/BookingTherapistMail';
import { mailTranslator } from '@mail/translate';
import { defineEntry, type Registry } from './types';

/** Track E: React Email templates. Every entry needs `subject`; a Mailable's envelope subject wins. */
export const registry: Registry = {
    'booking-therapist': defineEntry({
        component: BookingTherapistMail,
        schema: bookingTherapistSchema,
        fixture: bookingTherapistFixture,
        subject: (props, locale) => mailTranslator(locale).t(`booking_mail.${props.kind}.subject`, bookingLine(props)),
    }),
};
