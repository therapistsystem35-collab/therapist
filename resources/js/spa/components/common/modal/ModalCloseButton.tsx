import { XIcon } from '@/components/common/icons';
import { cn } from '@/lib/cn';

const CLOSE =
  'inline-flex size-[2.2rem] items-center justify-center rounded-[0.6rem] text-modal-close hover:bg-modal-close-hover focus-visible:shadow-focus disabled:cursor-not-allowed disabled:opacity-45';

/** The × of a physio modal header (form-modal.css close button): 2.2rem square; `touch` makes it a 44px target. */
export function ModalCloseButton({ label, disabled, touch = false, onClick }: { label: string; disabled?: boolean; touch?: boolean; onClick: () => void }) {
  return (
    <button type="button" aria-label={label} disabled={disabled} onClick={onClick} className={cn(CLOSE, touch && 'max-lg:min-h-11 max-lg:min-w-11')}>
      <XIcon aria-hidden="true" size={18} />
    </button>
  );
}
