import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from '../../lib/cn';

/**
 * Card — `section.tm-settings-card` (radius, border, surface, and shadow from form-modal.css).
 * Case-detail cards stay `pcd-card` on those pages; pass that class when porting one.
 */
export function Card({
  title,
  subtitle,
  actions,
  className,
  children,
  ...rest
}: HTMLAttributes<HTMLElement> & { title?: ReactNode; subtitle?: ReactNode; actions?: ReactNode }) {
  return (
    <section className={cn('tm-settings-card', className)} {...rest}>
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
