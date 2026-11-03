/** Hairline divider. Vertical is the short header rule. */
export function Separator({ orientation = 'horizontal' }: { orientation?: 'horizontal' | 'vertical' }) {
  const base = orientation === 'vertical' ? 'mx-1 h-4 w-px' : 'h-px w-full';

  return <div role="separator" aria-orientation={orientation} className={`shrink-0 bg-border ${base}`} />;
}
