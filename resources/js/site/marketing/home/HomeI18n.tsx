import { useT } from '@/lib/i18n/I18nProvider';

/**
 * The strings enhance/home.ts and phonePicker.ts need, as a server-rendered JSON script: production's window.TL_I18N keys
 * (public-i18n-script.blade.php and home.blade.php:686-710) without the nav labels, which nav.ts keeps in English like production.
 * Placeholders (`:period`, `:name`, `:max`, `:n`) stay in the strings for the script to fill.
 */
export function HomeI18n({ plans, waitingList }: { plans: boolean; waitingList: boolean }) {
  const { t } = useT();
  const strings: Record<string, string> = {};

  if (plans) {
    Object.assign(strings, {
      billingOneMonth: t('marketing.features.billing_one_month'),
      billingMonths: t('marketing.features.billing_months'),
      contactUs: t('marketing.features.contact_us'),
      notOffered: t('marketing.features.not_offered'),
      planNotAvailable: t('marketing.features.plan_not_available', { period: ':period' }),
      pricePerMonth: t('marketing.features.price_per_month'),
      activeDiscount: t('marketing.features.active_discount_aria_label'),
    });
  }

  if (waitingList) {
    Object.assign(strings, {
      joinWaitingList: t('marketing.waitlist.join_cta'),
      closeConfirmation: t('marketing.waitlist.close_confirmation'),
      waitlistConfirmed: t('marketing.waitlist.confirmed_kicker'),
      waitlistConfirmedCopy: t('marketing.waitlist.confirmed_copy'),
      gotIt: t('marketing.waitlist.got_it'),
      successHeadlineNamed: t('marketing.waitlist.success_headline_named', { name: ':name' }),
      successHeadline: t('marketing.waitlist.success_headline'),
      submitting: t('marketing.waitlist.submitting'),
      validationFullNameRequired: t('marketing.waitlist.validation_full_name_required'),
      validationFullNameMax: t('marketing.waitlist.validation_full_name_max', { max: ':max' }),
      validationPhoneRequired: t('marketing.waitlist.validation_phone_required'),
      validationPhoneFormat: t('marketing.waitlist.validation_phone_format'),
      validationEmailFormat: t('marketing.waitlist.validation_email_format'),
      sessionExpired: t('marketing.waitlist.session_expired'),
      failureMessage: t('marketing.waitlist.failure_message'),
      countrySelectPlaceholder: t('marketing.waitlist.country_select_placeholder'),
      lebaneseDigitsError: t('marketing.waitlist.lebanese_digits_error'),
    });
  }

  return <script type="application/json" id="tl-i18n" dangerouslySetInnerHTML={{ __html: JSON.stringify(strings).replace(/</g, '\\u003c') }} />;
}
