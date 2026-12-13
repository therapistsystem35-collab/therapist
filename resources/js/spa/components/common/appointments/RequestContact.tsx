import { InlineLink } from '@/components/common/InlineLink';
import { Cluster } from '@/components/common/layout/layout';
import { Ltr } from '@/components/common/Ltr';

/** The number on a booking request, with WhatsApp and call links when the number can be read. */
export function RequestContact({ phone, whatsAppUrl, callUrl, whatsAppLabel, callLabel }: {
  phone: string;
  whatsAppUrl: string | null;
  callUrl: string | null;
  whatsAppLabel: string;
  callLabel: string;
}) {
  return (
    <div data-request-contact>
      <Cluster>
        <Ltr>{phone}</Ltr>
        {whatsAppUrl ? <InlineLink href={whatsAppUrl} newTab>{whatsAppLabel}</InlineLink> : null}
        {callUrl ? <InlineLink href={callUrl}>{callLabel}</InlineLink> : null}
      </Cluster>
    </div>
  );
}
