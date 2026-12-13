import { useState } from 'react';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Button } from '@/components/common/Button';
import { InlineLink } from '@/components/common/InlineLink';
import { Ltr } from '@/components/common/Ltr';
import { Stack } from '@/components/common/layout/layout';

export type SavedBookingLabels = { title: string; hint: string; copy: string; copied: string; whatsApp: string; done: string };

/**
 * The popup after a confirmed booking: what was booked and the private link, kept by the patient
 * themselves (copy, or their own WhatsApp). Nothing is sent to them.
 */
export function SavedBookingDialog({ open, onClose, when, location, url, whatsAppUrl, labels }: {
  open: boolean;
  onClose: () => void;
  when: string;
  location: string;
  url: string;
  whatsAppUrl: string;
  labels: SavedBookingLabels;
}) {
  const [copied, setCopied] = useState(false);
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(url);
      setCopied(true);
    } catch {
      // No clipboard (an old or locked-down browser): the link is on screen to copy by hand.
    }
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
        <p><strong>{when}</strong><br />{location}</p>
        <p>{labels.hint}</p>
        <p data-saved-link className="break-all"><Ltr>{url}</Ltr></p>
        <Button variant="secondary" type="button" onClick={() => void copy()}>{copied ? labels.copied : labels.copy}</Button>
        <InlineLink href={whatsAppUrl} newTab>{labels.whatsApp}</InlineLink>
      </Stack>
    </ConfirmModal>
  );
}
