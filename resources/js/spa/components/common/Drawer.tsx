import type { ReactNode } from 'react';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { cn } from '@/lib/cn';
import { Button } from './Button';
import { XIcon } from './icons';
import { useT } from '@/lib/i18n/I18nProvider';

const SIDE = {
  right: 'w-full sm:max-w-md',
  bottom: 'max-h-[85vh] rounded-t-lg',
} as const;

/** Side panel (Radix: focus trap, scroll lock, Esc and overlay close). Props: open, title, onClose, side, children. */
export function Drawer({
  open,
  title,
  onClose,
  side = 'right',
  children,
}: {
  open: boolean;
  title: ReactNode;
  onClose: () => void;
  side?: keyof typeof SIDE;
  children?: ReactNode;
}) {
  const { t } = useT();

  return (
    <Sheet open={open} onOpenChange={(next) => { if (!next) onClose(); }}>
      <SheetContent side={side} showCloseButton={false} aria-describedby={undefined} className={cn('gap-0 bg-background p-0 shadow-overlay', SIDE[side])}>
        <SheetHeader className="flex-row items-center gap-3 border-b border-border px-4 py-3">
          <SheetTitle className="min-w-0 flex-1 text-base font-semibold">{title}</SheetTitle>
          <Button variant="ghost" iconOnly onClick={onClose} icon={<XIcon className="size-5" aria-hidden="true" />}>
            {t('kit.close')}
          </Button>
        </SheetHeader>
        <div className="min-h-0 flex-1 overflow-y-auto p-4">{children}</div>
      </SheetContent>
    </Sheet>
  );
}
