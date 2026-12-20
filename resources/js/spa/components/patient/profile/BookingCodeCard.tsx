import { TicketIcon } from '@/components/common/icons';
import { useEffect, useId, useState } from 'react';
import { BookingCodeValue } from '@/components/common/BookingCodeValue';
import { t } from '@/lib/i18n/t';
import type { PatientProfile } from '@/lib/api/patient/profile';

const contactLinkClass = 'font-semibold text-pt-primary underline underline-offset-2';

/** The patient's booking code (one per account) with its copy button, and where to ask when it is lost. */
export function BookingCodeCard({ code, support }: { code: string; support: PatientProfile['support'] }) {
  const [revealed, setRevealed] = useState(false);
  useEffect(() => {
    if (window.location.hash === '#booking-code') document.getElementById('booking-code')?.scrollIntoView?.({ block: 'center' });
  }, []);
  const titleId = useId();
  const whatsapp = support.whatsapp ? support.whatsapp.replace(/\D/g, '') : '';

  return (
    <div id="booking-code" data-pt="booking-code-card">
      <button
        type="button"
        className="pt-setting"
        aria-label={t(revealed ? 'patient.mobile.hide' : 'patient.mobile.reveal')}
        aria-describedby={titleId}
        aria-expanded={revealed}
        onClick={() => setRevealed(!revealed)}
      >
        <span className="pt-setting-icon">
          <TicketIcon aria-hidden="true" />
        </span>
        <strong id={titleId}>{t('patient.profile_page.booking_code_title')}</strong>
        <span className="pt-setting-value">{t(revealed ? 'patient.mobile.hide' : 'patient.mobile.reveal')}</span>
      </button>
      {revealed && (
        <div className="pt-code-details">
          <span data-pt="booking-code">
            <BookingCodeValue
              code={code}
              copyLabel={t('patient.profile_page.copy_booking_code')}
              copiedLabel={t('patient.profile_page.booking_code_copied')}
            />
          </span>
          <p>{t('patient.profile_page.booking_code_hint')}</p>
          {whatsapp || support.email ? (
            <p data-pt="booking-code-support">
              <span>{t('patient.profile_page.lost_code')}</span>
              {whatsapp ? (
                <>
                  <a className={contactLinkClass} href={`https://wa.me/${whatsapp}`} target="_blank" rel="noopener noreferrer">
                    {t('patient.profile_page.contact_whatsapp')}
                  </a>
                </>
              ) : null}
              {support.email ? (
                <>
                  <a className={contactLinkClass} href={`mailto:${support.email}`}>
                    {t('patient.profile_page.contact_email')}
                  </a>
                </>
              ) : null}
            </p>
          ) : null}
        </div>
      )}
    </div>
  );
}
