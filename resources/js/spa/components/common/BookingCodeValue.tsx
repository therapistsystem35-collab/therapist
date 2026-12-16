import { useEffect, useRef, useState } from 'react';
import { CheckIcon, CopyIcon, Icon } from '@/components/common/icons';
import { IconButton } from '@/components/common/IconButton';
import { Ltr } from '@/components/common/Ltr';
import { copyText } from '@/lib/clipboard';
import { cn } from '@/lib/cn';

/**
 * A patient's booking code (HUS-90) with a copy button: what the patient types with the phone on the public
 * booking page. Left to right in both languages, in a monospace face so 4/A/7 read apart. For two seconds the
 * button reads its `copiedLabel`.
 */
export function BookingCodeValue({ code, copyLabel, copiedLabel, className }: { code: string; copyLabel: string; copiedLabel: string; className?: string }) {
  const [copied, setCopied] = useState(false);
  const timer = useRef<number | undefined>(undefined);

  useEffect(() => () => window.clearTimeout(timer.current), []);

  async function copy() {
    await copyText(code);
    setCopied(true);
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(() => setCopied(false), 2000);
  }

  return (
    <span className={cn('inline-flex items-center gap-1.5', className)} data-booking-code>
      <span className="font-mono font-semibold tracking-[0.08em]">
        <Ltr>{code}</Ltr>
      </span>
      <IconButton size="sm" label={copied ? copiedLabel : copyLabel} icon={<Icon icon={copied ? CheckIcon : CopyIcon} />} onClick={() => void copy()} />
    </span>
  );
}
