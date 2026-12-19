import { ButtonAnchor } from '@/components/common/Button';
import { Icon, MessageSquareMoreIcon, PhoneIcon } from '@/components/common/icons';
import { Ltr } from '@/components/common/Ltr';
import { Text } from '@/components/common/Text';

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
      <Text as="span" weight="medium" tabular><Ltr>{phone}</Ltr></Text>
      {whatsAppUrl || callUrl ? (
        <div className="flex w-full flex-wrap gap-2 sm:w-auto [&>a]:grow max-lg:[&>a]:min-h-11">
          {whatsAppUrl ? (
            <ButtonAnchor
              variant="secondary" size="sm" href={whatsAppUrl} target="_blank" rel="noopener noreferrer"
              icon={<span className="text-success"><Icon icon={MessageSquareMoreIcon} /></span>}
            >{whatsAppLabel}</ButtonAnchor>
          ) : null}
          {callUrl ? (
            <ButtonAnchor variant="secondary" size="sm" href={callUrl} icon={<Icon icon={PhoneIcon} />}>{callLabel}</ButtonAnchor>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}
