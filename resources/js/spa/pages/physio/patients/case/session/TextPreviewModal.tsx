import { PreviewText } from '@/components/common/session/SessionText';
import { FormModal } from '@/components/common/modal/FormModal';
import { SoftButton } from '@/components/common/SoftButton';
import { panelText } from './sessionFormat';

export type TextPreview = { title: string; body: string; empty: boolean };

/** The read-only preview of a clamped text (Filament session-text-preview-modal.blade.php). */
export function TextPreviewModal({ preview, onClose }: { preview: TextPreview | null; onClose: () => void }) {
  return (
    <FormModal
      title={preview?.title ?? panelText('preview')}
      dialogId="session-text-preview"
      size="md"
      frame="physio"
      open={preview !== null}
      onClose={onClose}
      footer={<SoftButton tone="neutral" size="modal" onClick={onClose}>{panelText('close')}</SoftButton>}
    >
      <PreviewText empty={preview?.empty ?? false}>{preview?.body ?? ''}</PreviewText>
    </FormModal>
  );
}
