import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

/*
 * The small caps labels of the Filament physio screens, in three sizes:
 * `modal` (form-modal.css .form-modal-section-label), `page` (patientCaseDetail.css) and `card` (patientMedicalHistory.css).
 */
const VARIANT = {
  modal: 'mb-[0.8rem] text-[0.63rem] font-bold uppercase tracking-[0.13em] text-label-section',
  page: 'text-[11px] font-semibold uppercase tracking-[0.07em] text-label-heading',
  card: 'text-sm font-semibold uppercase tracking-[0.02em] text-label-heading',
} as const;

export function SectionLabel({
  as: Tag = 'h3',
  variant = 'modal',
  id,
  children,
}: {
  as?: 'h2' | 'h3' | 'h4' | 'p' | 'span';
  variant?: keyof typeof VARIANT;
  id?: string;
  children?: ReactNode;
}) {
  return (
    <Tag id={id} className={cn(VARIANT[variant])}>
      {children}
    </Tag>
  );
}

/** The hairline between two sections of a physio modal body (.form-modal-section-divider). */
export function SectionDivider() {
  return <div role="separator" className="mx-6 mt-[1.1rem] h-px bg-modal-divider" />;
}

/** One section of a physio modal body (.form-modal-section): 1.5rem side padding, with an optional label. */
export function ModalSection({ label, labelId, children }: { label?: ReactNode; labelId?: string; children?: ReactNode }) {
  const hasLabel = label !== undefined && label !== null && label !== '';

  return (
    <section aria-labelledby={hasLabel ? labelId : undefined} className="px-6 pt-[1.1rem]">
      {hasLabel ? (
        <SectionLabel variant="modal" id={labelId}>
          {label}
        </SectionLabel>
      ) : null}
      {children}
    </section>
  );
}
