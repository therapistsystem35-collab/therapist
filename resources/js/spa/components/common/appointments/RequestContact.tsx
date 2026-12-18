import { ButtonAnchor } from '@/components/common/Button';
import { Icon, MessageSquareMoreIcon, PhoneIcon } from '@/components/common/icons';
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
    <div className="flex flex-wrap items-center justify-between gap-2" data-request-contact>
      <Ltr>{phone}</Ltr>
      <Cluster>
        {whatsAppUrl ? <ButtonAnchor variant="secondary" size="sm" href={whatsAppUrl} target="_blank" rel="noopener noreferrer" icon={<Icon icon={MessageSquareMoreIcon} />}>{whatsAppLabel}</ButtonAnchor> : null}
        {callUrl ? <ButtonAnchor variant="secondary" size="sm" href={callUrl} icon={<Icon icon={PhoneIcon} />}>{callLabel}</ButtonAnchor> : null}
      </Cluster>
    </div>
  );
}
