import { BookingNoticeMail, bookingNoticeFixture, bookingNoticeSchema } from '@mail/BookingNoticeMail';
import { BookingTherapistMail, bookingLine, bookingTherapistFixture, bookingTherapistSchema } from '@mail/BookingTherapistMail';
import { ContactReceivedMail, contactReceivedFixture, contactReceivedSchema } from '@mail/ContactReceivedMail';
import { NeglectedReportMail, neglectedReportFixture, neglectedReportSchema } from '@mail/NeglectedReportMail';
import { CaseReportMail, caseReportFixture, caseReportSchema } from '@mail/CaseReportMail';
import { AccountLockedMail, ResetCodeMail, accountLockedFixture, accountLockedSchema, resetCodeFixture, resetCodeSchema } from '@mail/AuthMails';
import { SubscriptionReceiptMail, subscriptionReceiptFixture, subscriptionReceiptSchema } from '@mail/SubscriptionReceiptMail';
import { mailTranslator } from '@mail/translate';
import { defineEntry, type Registry } from './types';

/** React Email templates. Every entry needs `subject`; a Mailable's envelope subject wins. */
export const registry: Registry = {
    'booking-therapist': defineEntry({
        component: BookingTherapistMail,
        schema: bookingTherapistSchema,
        fixture: bookingTherapistFixture,
        subject: (props, locale) => mailTranslator(locale).t(`booking_mail.${props.kind}.subject`, bookingLine(props)),
    }),
    'booking-notice': defineEntry({
        component: BookingNoticeMail,
        schema: bookingNoticeSchema,
        fixture: bookingNoticeFixture,
        subject: (props) => props.title,
    }),
    'contact-received': defineEntry({
        component: ContactReceivedMail,
        schema: contactReceivedSchema,
        fixture: contactReceivedFixture,
        subject: (props, locale) => mailTranslator(locale).t('mail.contact_received.subject', { type: props.enquiryTypeLabel, subject: props.subject }),
    }),
    'neglected-report': defineEntry({
        component: NeglectedReportMail,
        schema: neglectedReportSchema,
        fixture: neglectedReportFixture,
        subject: (props, locale) => mailTranslator(locale).t('mail.neglected_report.subject', { month: props.monthLabel }),
    }),
    'case-report-email': defineEntry({
        component: CaseReportMail,
        schema: caseReportSchema,
        fixture: caseReportFixture,
        subject: (_props, locale) => mailTranslator(locale).t('mail.case_report.subject'),
    }),
    'subscription-receipt': defineEntry({
        component: SubscriptionReceiptMail,
        schema: subscriptionReceiptSchema,
        fixture: subscriptionReceiptFixture,
        subject: (_props, locale) => mailTranslator(locale).t('mail.subscription_receipt.title'),
    }),
    'reset-code': defineEntry({
        component: ResetCodeMail,
        schema: resetCodeSchema,
        fixture: resetCodeFixture,
        subject: (_props, locale) => mailTranslator(locale).t('mail.reset_code.subject'),
    }),
    'account-locked': defineEntry({
        component: AccountLockedMail,
        schema: accountLockedSchema,
        fixture: accountLockedFixture,
        subject: (_props, locale) => mailTranslator(locale).t('mail.account_locked.subject'),
    }),
};
