import type { ReactNode } from 'react';

/**
 * A left-to-right run kept in reading order inside right-to-left text: phone numbers, emails, URLs, file numbers,
 * signed amounts ("+$40.00"), time ranges. `<bdi dir="ltr">` isolates it (unicode-bidi: isolate), so neutral
 * characters such as "+", "-" and spaces stay with the run. Renders the same in an English page.
 */
export function Ltr({ children, className }: { children: ReactNode; className?: string }) {
  return (
    <bdi dir="ltr" className={className}>
      {children}
    </bdi>
  );
}

/** The same isolation for a value interpolated into a translated sentence string (LRI … PDI). */
export const ltrText = (value: string): string => (value === '' ? '' : `⁦${value}⁩`);
