import { ChevronDownIcon } from '@/components/common/icons';
import { useEffect, useRef, type ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { profileFieldErrorClass, profileLabelClass, profileSubmitClass } from './profileClasses';
import { pageSpinnerClass } from './profileModalClasses';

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
  subtitle?: string;
  open: boolean;
  onToggle: () => void;
  children: ReactNode;
}) {
  const toggle = useRef<HTMLButtonElement>(null);
  const previous = useRef(open);
  useEffect(() => {
    if (previous.current === open) return;
    previous.current = open;
    if (!open) toggle.current?.focus({ preventScroll: true });
    toggle.current?.scrollIntoView?.({ block: open ? 'start' : 'nearest' });
  }, [open]);

  return (
    <div>
      <button ref={toggle} type="button" className="pt-setting" aria-expanded={open} aria-controls={bodyId} onClick={onToggle}>
        <span className="pt-setting-icon" aria-hidden="true">
          {icon}
        </span>
        <span>
          <strong>{title}</strong>
          {subtitle && <small>{subtitle}</small>}
        </span>
        <ChevronDownIcon className="pt-setting-chevron" size={20} aria-hidden="true" />
      </button>
      <div id={bodyId} hidden={!open}>
        {children}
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
