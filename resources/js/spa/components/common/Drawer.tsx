import type { ReactNode } from 'react';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { cn } from '@/lib/cn';
import { Button } from './Button';
import { XIcon } from './icons';
import { useT } from '@/lib/i18n/I18nProvider';

const SIDE = {
  right: 'w-full',
  bottom: 'max-h-[85vh] rounded-t-lg',
} as const;

/** Panel width on the right side; a bottom sheet is always full width. */
const SIZE = {
  md: 'sm:max-w-md',
  lg: 'sm:max-w-lg',
  xl: 'sm:max-w-2xl',
} as const;

/**
 * Side panel (Radix: focus trap, scroll lock, Esc and overlay close).
 * Props: open, title, subtitle, onClose, side, size, footer, locked, children.
 * `locked` (a save in flight) keeps it open: Esc, an overlay click and × do nothing.
 */
export function Drawer({
  open,
  title,
  subtitle,
  onClose,
  side = 'right',
  size = 'md',
  footer,
  locked = false,
  children,
}: {
  open: boolean;
  title: ReactNode;
  subtitle?: ReactNode;
  onClose: () => void;
  side?: keyof typeof SIDE;
  size?: keyof typeof SIZE;
  footer?: ReactNode;
  locked?: boolean;
  children?: ReactNode;
}) {
  const { t } = useT();
  const hasSubtitle = subtitle !== undefined && subtitle !== null && subtitle !== '';
  const requestClose = () => {
    if (!locked) {
      onClose();
    }
  };

  return (
    <Sheet open={open} onOpenChange={(next) => { if (!next) requestClose(); }}>
      <SheetContent
        side={side}
        showCloseButton={false}
        {...(hasSubtitle ? {} : { 'aria-describedby': undefined })}
        onEscapeKeyDown={(event) => { if (locked) event.preventDefault(); }}
        onInteractOutside={(event) => { if (locked) event.preventDefault(); }}
        className={cn('gap-0 bg-background p-0 shadow-overlay', SIDE[side], side === 'right' && SIZE[size])}
      >
        <SheetHeader className="flex-row items-start gap-3 border-b border-border px-4 py-3">
          <div className="grid min-w-0 flex-1 gap-1">
            <SheetTitle className="text-base font-semibold">{title}</SheetTitle>
            {hasSubtitle ? <SheetDescription>{subtitle}</SheetDescription> : null}
          </div>
          <Button variant="ghost" iconOnly disabled={locked} onClick={requestClose} icon={<XIcon className="size-5" aria-hidden="true" />}>
            {t('kit.close')}
          </Button>
        </SheetHeader>
        <div className="min-h-0 flex-1 overflow-y-auto p-4">{children}</div>
        {footer !== undefined && footer !== null ? (
          <SheetFooter className="mt-0 flex-row flex-wrap justify-end gap-2 border-t border-border px-4 py-3">{footer}</SheetFooter>
        ) : null}
      </SheetContent>
    </Sheet>
  );
}
