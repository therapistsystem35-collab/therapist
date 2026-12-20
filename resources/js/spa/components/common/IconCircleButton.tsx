import { useWriteLock } from '@/components/common/readOnly';
import { cn } from '@/lib/cn';
import type { IconComponent } from './icons';

/**
 * The quiet icon button of the Filament record pages (.pp-icon-btn, patientCaseDetail.css). Despite the name it is a
 * 28x28 rounded square, as Filament draws it. `tone="danger"` turns the hover red (delete); `pressed` marks a toggle.
 */
export function IconCircleButton({
  label,
  icon: Glyph,
  onClick,
  disabled = false,
  tone = 'default',
  pressed,
  writes = false,
}: {
  label: string;
  icon: IconComponent;
  onClick?: () => void;
  disabled?: boolean;
  tone?: 'default' | 'danger';
  pressed?: boolean;
  writes?: boolean;
}) {
  const lock = useWriteLock(writes, disabled, label);

  return (
    <button
      type="button"
      aria-label={label}
      aria-pressed={pressed}
      {...lock}
      onClick={onClick}
      className={cn(
        'inline-flex size-7 shrink-0 items-center justify-center rounded-sm border border-control-quiet-border bg-background text-control-quiet-foreground transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-55',
        tone === 'danger'
          ? 'hover:border-soft-danger-border hover:bg-soft-danger hover:text-soft-danger-foreground'
          : 'hover:border-control-quiet-hover-border hover:bg-control-quiet-hover hover:text-control-quiet-hover-foreground',
      )}
    >
      <Glyph aria-hidden="true" className="size-3.5" />
    </button>
  );
}
