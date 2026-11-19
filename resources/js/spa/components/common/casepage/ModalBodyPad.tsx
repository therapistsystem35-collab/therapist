import type { ReactNode } from 'react';

/** A physio modal body with no form around it (a preview, the template survey): the 1.5rem sides and the space under the content. */
export function ModalBodyPad({ children }: { children?: ReactNode }) {
  return <div className="px-6 pt-[1.1rem] pb-6">{children}</div>;
}

/** The space under the last section of a modal body that is made of ModalSections. */
export function ModalBodyEnd() {
  return <div aria-hidden="true" className="h-6" />;
}
