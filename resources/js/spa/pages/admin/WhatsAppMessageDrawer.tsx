import { FormModal } from '@/components/common/modal/FormModal';
import { useWhatsAppMessage } from '@/lib/api/admin/whatsappMessages';
import { MessageDetails } from './whatsapp-messages/MessageDetails';

const ROOT = 'whatsapp-reminders-page';

/**
 * One WhatsApp message in full, in main's two column "Message details" modal (width min(68rem, 100vw - 2rem)): the chat
 * preview, who it was from and to, what went wrong, the timeline, taps and clicks. The message loads when the modal opens.
 */
export function WhatsAppMessageDrawer({ id, onClose }: { id: string | null; onClose: () => void }) {
  const detail = useWhatsAppMessage(id);

  return (
    <FormModal
      title="Message details"
      subtitle="Who it went to, what it was, and everything WhatsApp reported about it."
      dialogId="whatsapp-message-details"
      open={id !== null}
      onClose={onClose}
      size="xl"
      frame="physio"
      contentClassName="w-[min(68rem,calc(100vw-2rem))] sm:max-w-none"
    >
      {id === null ? null : detail.isPending ? (
        <div className={ROOT}><div className={`${ROOT}__detail-state`} role="status">Loading message…</div></div>
      ) : detail.isError || detail.data === undefined ? (
        <div className={ROOT}><div className={`${ROOT}__detail-state`} role="status">This message could not be loaded.</div></div>
      ) : (
        <MessageDetails message={detail.data} />
      )}
    </FormModal>
  );
}
