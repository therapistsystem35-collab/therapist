import type { SVGProps } from 'react';

/* The three of main's heroicons the icon set has no match for. */
function Outline({ d, ...props }: SVGProps<SVGSVGElement> & { d: string }) {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.5} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
      <path d={d} />
    </svg>
  );
}

export const CameraIcon = (props: SVGProps<SVGSVGElement>) => (
  <Outline d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3zM15 13a3 3 0 1 1-6 0 3 3 0 0 1 6 0z" {...props} />
);
export const SortAscendingIcon = (props: SVGProps<SVGSVGElement>) => <Outline d="M3 4.5h14.25M3 9h9.75M3 13.5h5.25m5.25-.75L17.25 9m0 0L21 12.75M17.25 9v12" {...props} />;
export const SortDescendingIcon = (props: SVGProps<SVGSVGElement>) => <Outline d="M3 4.5h14.25M3 9h9.75M3 13.5h9.75m4.5-4.5v12m0 0-3.75-3.75M17.25 21 21 17.25" {...props} />;
