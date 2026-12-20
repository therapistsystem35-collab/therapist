import type { ReactNode } from 'react';

/**
 * The inline Heroicons (outline) of the Filament Patient case page, path for path (case-detail.blade.php).
 * Stroke and size are the production ones; currentColor, so the page CSS colours them.
 */
type IconProps = { size?: number; strokeWidth?: number; className?: string };

function Svg({ children, size, strokeWidth = 1.5, className }: IconProps & { children: ReactNode }) {
  return (
    <svg
      width={size}
      height={size}
      className={className}
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth={strokeWidth}
      aria-hidden="true"
    >
      {children}
    </svg>
  );
}

const round = { strokeLinecap: 'round', strokeLinejoin: 'round' } as const;

export const DownloadTrayIcon = (props: IconProps) => (
  <Svg {...props}>
    <path {...round} d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
  </Svg>
);

export const CalendarDaysOutlineIcon = (props: IconProps) => (
  <Svg {...props}>
    <path {...round} d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
  </Svg>
);

export const EyeOutlineIcon = (props: IconProps) => (
  <Svg {...props}>
    <path {...round} d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
    <path {...round} d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
  </Svg>
);

export const Bars3OutlineIcon = (props: IconProps) => (
  <Svg {...props}>
    <path {...round} d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
  </Svg>
);

export const HeartOutlineIcon = (props: IconProps) => (
  <Svg {...props}>
    <path {...round} d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.099 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z" />
  </Svg>
);

/* Exercise stat chips and attachments (stroke 1.8, case-detail.blade.php:420-540). */
export const SetsIcon = (props: IconProps) => (
  <Svg strokeWidth={1.8} {...props}>
    <path {...round} d="m5 7 7-3 7 3-7 3-7-3Z" />
    <path {...round} d="m5 12 7 3 7-3M5 17l7 3 7-3" />
  </Svg>
);

export const RepsIcon = (props: IconProps) => (
  <Svg strokeWidth={1.8} {...props}>
    <path {...round} d="M17 7H7a4 4 0 0 0-4 4" />
    <path {...round} d="m14 4 3 3-3 3M7 17h10a4 4 0 0 0 4-4" />
    <path {...round} d="m10 20-3-3 3-3" />
  </Svg>
);

export const TimerIcon = (props: IconProps) => (
  <Svg strokeWidth={1.8} {...props}>
    <circle cx="12" cy="13" r="7" />
    <path {...round} d="M12 10v3l2 2M9 3h6" />
  </Svg>
);

export const WeightIcon = (props: IconProps) => (
  <Svg strokeWidth={1.8} {...props}>
    <path {...round} d="M6 9v6M3.5 10.5v3M18 9v6m2.5-4.5v3M6 12h12" />
  </Svg>
);

export const EquipmentIcon = (props: IconProps) => (
  <Svg strokeWidth={1.8} {...props}>
    <path {...round} d="M4 8h16M6 8v8m12-8v8M4 16h16" />
  </Svg>
);

export const PlayCircleIcon = (props: IconProps) => (
  <Svg strokeWidth={1.8} {...props}>
    <circle cx="12" cy="12" r="9" />
    <path {...round} d="m10 8 6 4-6 4V8Z" />
  </Svg>
);

export const PhotoIcon = (props: IconProps) => (
  <Svg strokeWidth={1.8} {...props}>
    <rect x="3" y="4" width="18" height="16" rx="2" />
    <circle cx="9" cy="10" r="2" />
    <path {...round} d="m5 18 5-5 3 3 2-2 4 4" />
  </Svg>
);

export const DocumentIcon = (props: IconProps) => (
  <Svg strokeWidth={1.8} {...props}>
    <path {...round} d="M6 3h8l4 4v14H6V3Z" />
    <path {...round} d="M14 3v5h5M9 13h6M9 17h6" />
  </Svg>
);
