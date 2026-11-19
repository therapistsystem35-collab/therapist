import { FormModal } from '@/components/common/modal/FormModal';
import { ModalBodyPad } from '@/components/common/casepage/ModalBodyPad';
import { SoftButton } from '@/components/common/SoftButton';
import { Text } from '@/components/common/Text';
import { t } from '@/lib/i18n/t';

/** The read-only "view full" text of Notes, Discharge summary, Reason for Referral and Activities (Filament case-text-preview-modal). */
export function CaseTextPreviewModal({ preview, onClose }: { preview: { title: string; body: string } | null; onClose: () => void }) {
  return (
    <FormModal
      title={preview?.title ?? ''}
      dialogId="case-text-preview"
      size="form"
      frame="physio"
      mobileFullScreen
      open={preview !== null}
      onClose={onClose}
      confirmDiscard={false}
      footer={<SoftButton tone="neutral" size="modal" onClick={onClose}>{t('kit.close')}</SoftButton>}
    >
      <ModalBodyPad>
        <Text preWrap>{preview?.body ?? ''}</Text>
      </ModalBodyPad>
    </FormModal>
  );
}
