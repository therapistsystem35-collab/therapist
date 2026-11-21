import { useEffect, useRef, useState, type ReactNode } from 'react';
import { ArrowUpRightIcon, ChartBarIcon, CheckIcon, ClipboardIcon, Icon, LinkIcon, QrCodeIcon } from '@/components/common/icons';
import { Button as UiButton } from '@/components/ui/button';
import { cn } from '@/lib/cn';
import { BOOKING_BTN } from './classes';

export type BookingTone = 'success' | 'warning' | 'danger';

const TONE: Record<BookingTone, { box: string; dot: string }> = {
  success: { box: 'border-soft-success-border bg-soft-success text-soft-success-foreground', dot: 'bg-success-dot' },
  warning: { box: 'border-soft-warning-border bg-soft-warning text-soft-warning-foreground', dot: 'bg-warning-dot' },
  danger: { box: 'border-soft-danger-border bg-soft-danger text-soft-danger-foreground', dot: 'bg-destructive' },
};

export type BookingStatusLink = { label: string; href: string; external?: boolean };

/** "Your booking page" with a coloured dot, what it is now, and the one link that fixes or opens it. */
export function BookingStatusLine({ tone, label, text, link }: { tone: BookingTone; label: string; text: string; link?: BookingStatusLink }) {
  return (
    <p role="status" data-tone={tone} className={`flex flex-wrap items-center gap-x-2.5 gap-y-1 rounded-[0.625rem] border px-3.5 py-2.5 text-sm leading-[1.4] ${TONE[tone].box}`}>
      <span aria-hidden="true" className={`size-2 shrink-0 rounded-full ${TONE[tone].dot}`} />
      <span className="font-semibold">{label}</span>
      <span className="min-w-0">{text}</span>
      {link !== undefined ? (
        <a
          href={link.href}
          {...(link.external ? { target: '_blank', rel: 'noopener noreferrer' } : {})}
          className="ms-auto inline-flex items-center gap-1 font-semibold underline underline-offset-2"
        >
          {link.label}
          {link.external ? <Icon icon={ArrowUpRightIcon} /> : null}
        </a>
      ) : null}
    </p>
  );
}

/** Why the switch is off. */
export function BookingReason({ id, children }: { id: string; children?: ReactNode }) {
  return (
    <p id={id} className="rounded-[0.625rem] bg-soft-warning px-3 py-2 text-small text-soft-warning-foreground">
      {children}
    </p>
  );
}

export type BookingStep = { label: string; done: boolean; status: string };

/** The setup checklist: a done tick or the step number, and the state in words for a screen reader. */
export function BookingSteps({ label, steps }: { label: string; steps: BookingStep[] }) {
  return (
    <ol aria-label={label} className="flex flex-wrap gap-x-6 gap-y-2">
      {steps.map((step, index) => (
        <li key={step.label} className={`flex items-center gap-2 text-small ${step.done ? 'text-foreground' : 'text-muted-foreground'}`}>
          <span
            aria-hidden="true"
            className={`inline-flex size-[1.375rem] shrink-0 items-center justify-center rounded-full border text-[0.6875rem] font-semibold ${step.done ? 'border-primary bg-primary text-primary-foreground' : 'border-input'}`}
          >
            {step.done ? <Icon icon={CheckIcon} /> : index + 1}
          </span>
          <span>{step.label}</span>
          <span className="sr-only">{step.status}</span>
        </li>
      ))}
    </ol>
  );
}

/** The link, read-only, always left to right. */
export function BookingLinkBox({ label, display }: { label: string; display: string }) {
  return (
    <div className="flex min-h-10 min-w-0 items-center gap-2 rounded-[0.625rem] border border-border bg-muted px-3 py-1.5 text-sm text-foreground @xl:flex-1">
      <span className="sr-only">{label}</span>
      <Icon icon={LinkIcon} />
      <span dir="ltr" className="min-w-0 [overflow-wrap:anywhere]">
        {display}
      </span>
    </div>
  );
}

/** The link box and its buttons (one row from a 36rem tab, the buttons below it before that), then the QR and month line. */
export function BookingLinkBlock({ box, foot, children }: { box: ReactNode; foot?: ReactNode; children?: ReactNode }) {
  return (
    <div className="flex flex-col gap-2.5">
      <div className="flex flex-col gap-2 @xl:flex-row @xl:items-stretch">
        {box}
        <div className="flex flex-wrap gap-2 max-sm:[&>*]:flex-[1_1_100%] max-sm:[&>[data-quiet]]:flex-[1_1_0] max-sm:[&>[data-menu]]:flex-none @xl:flex-nowrap">{children}</div>
      </div>
      {foot}
    </div>
  );
}

async function copyText(text: string): Promise<void> {
  try {
    await navigator.clipboard.writeText(text);
  } catch {
    const field = document.createElement('textarea');
    field.value = text;
    field.setAttribute('readonly', '');
    field.style.position = 'fixed';
    field.style.opacity = '0';
    document.body.appendChild(field);
    field.select();
    try {
      document.execCommand('copy');
    } catch {
      /* nothing more to try */
    }
    document.body.removeChild(field);
  }
}

/** Copies `text`; for two seconds it reads "Copied" in the success colour. */
export function BookingCopyButton({ text, label, copiedLabel }: { text: string; label: string; copiedLabel: string }) {
  const [copied, setCopied] = useState(false);
  const timer = useRef<number | undefined>(undefined);

  useEffect(() => () => window.clearTimeout(timer.current), []);

  async function copy() {
    await copyText(text);
    setCopied(true);
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(() => setCopied(false), 2000);
  }

  return (
    <UiButton
      type="button"
      onClick={() => void copy()}
      aria-live="polite"
      className={cn(BOOKING_BTN, 'border border-primary [&_svg]:size-[1.0625rem]', copied && 'border-[#15803d] bg-[#15803d] text-white hover:bg-[#15803d]')}
    >
      <Icon icon={copied ? CheckIcon : ClipboardIcon} />
      {copied ? copiedLabel : label}
    </UiButton>
  );
}

export type BookingQrLink = { label: string; ariaLabel: string; href: string };

/** The QR code downloads (text buttons) on the start side, and a line such as the month's numbers on the end side. */
export function BookingLinkFoot({ qrLabel, qrGroupLabel, qr, end }: { qrLabel: string; qrGroupLabel: string; qr: BookingQrLink[]; end?: ReactNode }) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-x-5 gap-y-1 text-[0.8125rem]">
      <span role="group" aria-label={qrGroupLabel} className="inline-flex flex-wrap items-center gap-2 text-muted-foreground">
        <Icon icon={QrCodeIcon} />
        <span className="me-1">{qrLabel}</span>
        {qr.map((item) => (
          <a
            key={item.label}
            href={item.href}
            download
            aria-label={item.ariaLabel}
            className="inline-flex min-h-8 items-center rounded-md px-1.5 py-1 font-medium text-primary hover:bg-primary-soft focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary max-lg:min-h-11"
          >
            {item.label}
          </a>
        ))}
      </span>
      {end !== undefined ? (
        <span className="inline-flex min-w-0 items-center gap-1.5 text-muted-foreground">
          <Icon icon={ChartBarIcon} />
          <span>{end}</span>
        </span>
      ) : null}
    </div>
  );
}
