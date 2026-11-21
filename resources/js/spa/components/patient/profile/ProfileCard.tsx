import type { ReactNode } from 'react';
import { ChevronRightGlyph } from '@/components/common/icons/custom/PatientProfileIcons';

/** A collapsible card: toggle header (icon, title, subtitle, chevron) over a 0fr to 1fr grid-rows body, inert while closed. */
export function ProfileCard({
  bodyId,
  icon,
  title,
  subtitle,
  open,
  onToggle,
  iconClassName = '',
  children,
}: {
  bodyId: string;
  icon: ReactNode;
  title: string;
  subtitle: string;
  open: boolean;
  onToggle: () => void;
  iconClassName?: string;
  children: ReactNode;
}) {
  return (
    <div className="pt-prof-main">
      <button type="button" className="pt-prof-card-header pt-prof-card-header--toggle" aria-expanded={open} aria-controls={bodyId} onClick={onToggle}>
        <div className={`pt-prof-header-icon ${iconClassName}`.trim()}>{icon}</div>
        <div className="pt-prof-header-copy">
          <h2 className="pt-prof-title" data-pt="section-title">
            {title}
          </h2>
          <p className="pt-prof-subtitle">{subtitle}</p>
        </div>
        <span className={`pt-prof-chevron${open ? ' pt-prof-chevron--open' : ''}`} aria-hidden="true">
          <ChevronRightGlyph />
        </span>
      </button>
      <div id={bodyId} className={`pt-prof-collapse${open ? ' pt-prof-collapse--open' : ''}`} inert={!open}>
        <div className="pt-prof-collapse__inner">{children}</div>
      </div>
    </div>
  );
}

/** A form field: label, control, error. */
export function ProfileField({
  htmlFor,
  label,
  extra,
  error,
  errorId,
  full = false,
  children,
}: {
  htmlFor: string;
  label: string;
  extra?: ReactNode;
  error?: string;
  errorId: string;
  full?: boolean;
  children: ReactNode;
}) {
  return (
    <div className={`pt-field${full ? ' pt-field--full' : ''}`}>
      <label htmlFor={htmlFor} className="pt-label" data-pt="field-label">
        {label}
        {extra ? ' ' : null}
        {extra}
      </label>
      {children}
      {error ? (
        <p id={errorId} className="pt-field-error">
          {error}
        </p>
      ) : null}
    </div>
  );
}

/** The submit button: primary pt-prof-btn with the production busy label (spinner plus "Saving…"). */
export function SubmitButton({ busy, label, busyLabel, dataPt }: { busy: boolean; label: string; busyLabel: string; dataPt?: string }) {
  return (
    <button type="submit" className="pt-prof-btn pt-prof-btn--primary" disabled={busy} aria-busy={busy} data-pt={dataPt}>
      <span className="pt-prof-busy">
        {busy ? <span className="pt-prof-spinner" aria-hidden="true" /> : null}
        <span>{busy ? busyLabel : label}</span>
      </span>
    </button>
  );
}
