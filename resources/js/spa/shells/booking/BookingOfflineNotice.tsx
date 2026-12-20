import { useEffect, useRef } from 'react';
import { BookingButton } from '@/components/common/BookingButton';
import { useT } from '@/lib/i18n/I18nProvider';
import { bookingAlertClass } from '@/lib/booking/classes';

/** Said when a step could not reach the server, or the server failed: focus moves here and one button tries again. */
export function BookingOfflineNotice({ retry, server = false }: { retry: () => void; server?: boolean }) {
  const { t } = useT();
  const card = useRef<HTMLDivElement>(null);

  useEffect(() => {
    card.current?.focus();
    card.current?.scrollIntoView?.({ block: 'nearest' });
  }, []);

  return (
    <div ref={card} className={bookingAlertClass('warn', 'mt-0 mb-5')} role="alert" tabIndex={-1} data-offline>
      <p className="m-0 font-semibold">{t(server ? 'booking.offline.server_title' : 'booking.offline.title')}</p>
      <p className="mt-1 mb-3">{t(server ? 'booking.offline.server_lead' : 'booking.offline.lead')}</p>
      <BookingButton variant="secondary" onClick={retry} data-retry>
        {t('booking.offline.retry')}
      </BookingButton>
    </div>
  );
}
