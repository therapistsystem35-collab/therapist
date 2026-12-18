import { useState } from 'react';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Button } from '@/components/common/Button';
import { InlineLink } from '@/components/common/InlineLink';
import { t } from '@/lib/i18n/t';
import { copyText } from '@/lib/clipboard';
import { Stack } from '@/components/common/layout/layout';

export type SavedBookingLabels = { title: string; hint: string; copy: string; copied: string; whatsApp: string; done: string };

/**
 * The popup after a confirmed booking: what was booked and the private link, kept by the patient
 * themselves (copy, or their own WhatsApp). Nothing is sent to them.
 */
export function SavedBookingDialog({
  open,
  onClose,
  when,
  location,
  url,
  whatsAppUrl,
  labels,
}: {
  open: boolean;
  onClose: () => void;
  when: string;
  location: string;
  url: string;
  whatsAppUrl: string;
  labels: SavedBookingLabels;
}) {
  const [copied, setCopied] = useState(false);
  const [failed, setFailed] = useState(false);
  const copy = async () => {
    const ok = await copyText(url);
    setCopied(ok);
    setFailed(!ok);
  };

  return (
    <ConfirmModal
      title={labels.title}
      dialogId="saved-booking"
      open={open}
      onClose={onClose}
      onConfirm={onClose}
      confirmLabel={labels.done}
      hideCancel
      variant="celebration"
    >
      <Stack>
        <p>
          <strong>{when}</strong>
          <br />
          {location}
        </p>
        <p>{labels.hint}</p>
        <p>{t('account.mobile.private')}</p>
        <input
          data-saved-link
          dir="ltr"
          className="w-full min-h-12 rounded-lg border p-2 text-base"
          aria-label={labels.hint}
          readOnly
          value={url}
          onFocus={(event) => event.target.select()}
        />
        <span role="status">{failed ? t('account.mobile.manual') : copied ? labels.copied : ''}</span>
        <Button variant="secondary" type="button" onClick={() => void copy()}>
          {copied ? labels.copied : labels.copy}
        </Button>
        <InlineLink href={whatsAppUrl} newTab>
          {labels.whatsApp}
        </InlineLink>
      </Stack>
    </ConfirmModal>
  );
}
