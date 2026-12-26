import { Separator as UiSeparator } from '@/components/ui/separator';

/** Hairline divider, on shadcn's Separator. Vertical is the short header rule. */
export function Separator({ orientation = 'horizontal' }: { orientation?: 'horizontal' | 'vertical' }) {
  return <UiSeparator orientation={orientation} className={orientation === 'vertical' ? 'mx-1 data-[orientation=vertical]:h-4' : undefined} />;
}
