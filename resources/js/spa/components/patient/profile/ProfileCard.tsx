import type { ReactNode } from 'react';
import { ChevronRightGlyph } from '@/components/common/icons/custom/PatientProfileIcons';
import { cn } from '@/lib/cn';
import {
  profileCardClass,
  profileCardIconClass,
  profileCardSubtitleClass,
  profileCardTitleClass,
  profileCardToggleClass,
  profileChevronClass,
  profileChevronOpenClass,
  profileFieldErrorClass,
  profileLabelClass,
  profileSubmitClass,
} from './profileClasses';
import { pageSpinnerClass } from './profileModalClasses';

/** A collapsible card: toggle header (icon, title, subtitle, chevron) over a 0fr to 1fr grid-rows body, inert while closed. */
export function ProfileCard({
  bodyId,
  icon,
  title,
  subtitle,
  open,
  onToggle,
  children,
}: {
  bodyId: string;
  icon: ReactNode;
  title: string;
  subtitle: string;
  open: boolean;
  onToggle: () => void;
  children: ReactNode;
}) {
  return (
    <div className={profileCardClass}>
      <button type="button" className={profileCardToggleClass} aria-expanded={open} aria-controls={bodyId} onClick={onToggle}>
        <div className={profileCardIconClass}>{icon}</div>
        <div className="flex-1 min-w-0">
          <h2 className={profileCardTitleClass} data-pt="section-title">
            {title}
          </h2>
          <p className={profileCardSubtitleClass}>{subtitle}</p>
        </div>
        <span className={cn(profileChevronClass, open && profileChevronOpenClass)} aria-hidden="true">
          <ChevronRightGlyph />
        </span>
      </button>
      <div id={bodyId} className={cn('grid grid-rows-[0fr] [transition:grid-template-rows_220ms_ease]', open && 'grid-rows-[1fr]')} inert={!open}>
        <div className="min-h-0 overflow-hidden">{children}</div>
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
    <div className={cn('flex flex-col gap-1.5', full && 'col-span-full')}>
      <label htmlFor={htmlFor} className={profileLabelClass} data-pt="field-label">
        {label}
        {extra ? ' ' : null}
        {extra}
      </label>
      {children}
      {error ? (
        <p id={errorId} className={profileFieldErrorClass}>
          {error}
        </p>
      ) : null}
    </div>
  );
}

/** The submit button: production's primary button with its busy label (spinner plus "Saving…"). */
export function SubmitButton({ busy, label, busyLabel, dataPt }: { busy: boolean; label: string; busyLabel: string; dataPt?: string }) {
  return (
    <button type="submit" className={profileSubmitClass} disabled={busy} aria-busy={busy} data-pt={dataPt}>
      <span className="inline-flex items-center justify-center gap-2 whitespace-nowrap">
        {busy ? <span className={pageSpinnerClass} aria-hidden="true" /> : null}
        <span>{busy ? busyLabel : label}</span>
      </span>
    </button>
  );
}
