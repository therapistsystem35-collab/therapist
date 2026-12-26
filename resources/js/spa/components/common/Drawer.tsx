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

/** `physio` is the Physio phone "More" sheet: 20px top radius, sticky header, 44px close (--shell-more-* sizes). */
export type DrawerAppearance = 'default' | 'physio';

const PHYSIO_CONTENT = 'max-h-[calc(100dvh-1.5rem-env(safe-area-inset-top))] overscroll-contain rounded-t-modal';
const PHYSIO_HEADER = 'sticky top-0 z-10 border-b-0 bg-background px-(--shell-more-pad) py-(--shell-more-link-pad) [&>button]:size-(--shell-more-close) [&>button]:rounded-(--shell-bottom-nav-radius) [&>button]:bg-tile [&>button]:text-foreground';
const PHYSIO_BODY = 'px-(--shell-more-pad) pt-0 pb-[calc(var(--shell-more-pad)+env(safe-area-inset-bottom))]';

/** Panel width on the right side; a bottom sheet is always full width. */
const SIZE = {
  md: 'sm:max-w-md',
  lg: 'sm:max-w-lg',
  xl: 'sm:max-w-2xl',
} as const;

/**
 * Side panel (Radix: focus trap, scroll lock, Esc and overlay close).
 * Props: open, title, subtitle, onClose, side, size, footer, locked, children.
 * `appearance="physio"` restyles a bottom sheet for the Physio shell.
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
  appearance = 'default',
  contentClassName,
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
  appearance?: DrawerAppearance;
  /** Extra classes on the sheet, merged last (a page's own face). */
  contentClassName?: string;
  children?: ReactNode;
}) {
  const { t } = useT();
  const physio = appearance === 'physio';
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
        className={cn('gap-0 bg-background p-0 shadow-overlay', SIDE[side], side === 'right' && SIZE[size], physio && PHYSIO_CONTENT, contentClassName)}
      >
        <SheetHeader className={cn('flex-row items-start gap-3 border-b border-border px-4 py-3', physio && PHYSIO_HEADER)}>
          <div className="grid min-w-0 flex-1 gap-1">
            <SheetTitle className={physio ? 'text-(length:--shell-more-title-font) font-semibold' : 'text-base font-semibold'}>{title}</SheetTitle>
            {hasSubtitle ? <SheetDescription>{subtitle}</SheetDescription> : null}
          </div>
          <Button variant="ghost" iconOnly disabled={locked} onClick={requestClose} icon={<XIcon aria-hidden="true" />}>
            {t('kit.close')}
          </Button>
        </SheetHeader>
        <div className={cn('min-h-0 flex-1 overflow-y-auto p-4', physio && PHYSIO_BODY)}>{children}</div>
        {footer !== undefined && footer !== null ? (
          <SheetFooter className="mt-0 flex-row flex-wrap justify-end gap-2 border-t border-border px-4 py-3">{footer}</SheetFooter>
        ) : null}
      </SheetContent>
    </Sheet>
  );
}
