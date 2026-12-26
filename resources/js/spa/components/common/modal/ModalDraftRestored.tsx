import type { ReactNode } from 'react';

/** The note at the top of a physio modal body after its draft was restored (form-modal.css, the draft-restored note). */
export function ModalDraftRestored({ children }: { children: ReactNode }) {
  return (
    <p role="status" className="mx-6 mt-4 rounded-[0.625rem] border border-primary/22 bg-primary/8 px-[0.875rem] py-[0.625rem] text-[0.8125rem] leading-[1.45] font-medium text-primary-ink">
      {children}
    </p>
  );
}
