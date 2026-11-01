import type { ReactNode } from 'react';

/**
 * Card — `section.tm-settings-card` (radius, border, surface, and shadow from form-modal.css).
 * Case-detail cards stay `pcd-card` on those pages; pass that class when porting one.
 */
export function Card({
  title,
  subtitle,
  actions,
  children,
}: { title?: ReactNode; subtitle?: ReactNode; actions?: ReactNode; children?: ReactNode }) {
  return (
    <section className="tm-settings-card">
      {(title !== undefined || subtitle !== undefined) && (
        <div className="tm-settings-card__head">
          {title !== undefined && <h2 className="tm-settings-card__title">{title}</h2>}
          {subtitle !== undefined && <p className="tm-settings-card__subtitle">{subtitle}</p>}
        </div>
      )}
      <div className="tm-settings-card__body">{children}</div>
      {actions !== undefined && <div className="tm-settings-card__actions">{actions}</div>}
    </section>
  );
}
