import type { SVGProps } from 'react';

/* Heroicons v2 outline, with the markup production's <x-heroicon-o-*> renders: viewBox only, width and height as attributes. */
function outline(d: string) {
  return function HeroIcon(props: SVGProps<SVGSVGElement>) {
    return (
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" strokeWidth={1.5} stroke="currentColor" aria-hidden="true" data-slot="icon" {...props}>
        <path strokeLinecap="round" strokeLinejoin="round" d={d} />
      </svg>
    );
  };
}

export const CheckCircleIcon = outline('M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z');

export const ExclamationTriangleIcon = outline(
  'M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z',
);

export { EnvelopeIcon } from '@site/ui/icons';

export const UserPlusIcon = outline(
  'M18 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0ZM3 19.235v-.11a6.375 6.375 0 0 1 12.75 0v.109A12.318 12.318 0 0 1 9.374 21c-2.331 0-4.512-.645-6.374-1.766Z',
);

export const ClockIcon = outline('M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z');

export const ShieldCheckIcon = outline('M12 3 4 6v5c0 4.8 3.5 8.2 8 10 4.5-1.8 8-5.2 8-10V6L12 3Zm-3.5 8.5 2.5 2.5 4.5-5');
