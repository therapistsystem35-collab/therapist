import type { SVGProps } from 'react';

/*
 * Heroicons v2 outline (blade-heroicons 2.7.0, the set production's <x-heroicon-o-*> renders), with production's markup:
 * viewBox only, stroke 1.5, sized by the class that uses it. Add an icon here when a page needs one, copying its path
 * from production's HTML.
 */
function outline(d: string) {
  return function HeroIcon(props: SVGProps<SVGSVGElement>) {
    return (
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" strokeWidth={1.5} stroke="currentColor" aria-hidden="true" data-slot="icon" {...props}>
        <path strokeLinecap="round" strokeLinejoin="round" d={d} />
      </svg>
    );
  };
}

export const GlobeAltIcon = outline(
  'M12 21a9.004 9.004 0 0 0 8.716-6.747M12 21a9.004 9.004 0 0 1-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 0 1 7.843 4.582M12 3a8.997 8.997 0 0 0-7.843 4.582m15.686 0A11.953 11.953 0 0 1 12 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0 1 21 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0 1 12 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 0 1 3 12c0-1.605.42-3.113 1.157-4.418',
);

export const ChevronDownIcon = outline('m19.5 8.25-7.5 7.5-7.5-7.5');

export const CheckIcon = outline('m4.5 12.75 6 6 9-13.5');

export const ArrowUpIcon = outline('M12 20V4m-7 7 7-7 7 7');

export const PhoneIcon = outline(
  'M3 5.25A2.25 2.25 0 0 1 5.25 3H8l2 5-2.5 2a14 14 0 0 0 6.5 6.5l2-2.5 5 2v2.75A2.25 2.25 0 0 1 18.75 21 15.75 15.75 0 0 1 3 5.25Z',
);

export const InstagramIcon = outline(
  'M8 3h8a5 5 0 0 1 5 5v8a5 5 0 0 1-5 5H8a5 5 0 0 1-5-5V8a5 5 0 0 1 5-5Zm8 9a4 4 0 1 1-8 0 4 4 0 1 1 8 0Zm1.25-5.25h.01',
);

export const EnvelopeIcon = outline(
  'M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75',
);
