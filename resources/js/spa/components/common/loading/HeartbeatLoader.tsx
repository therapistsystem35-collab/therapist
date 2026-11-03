import { useT } from '@/lib/i18n/I18nProvider';
const TRACE = 'M0 30 H160 L190 30 L215 8 L240 52 L275 2 L310 40 L335 30 H600';

const SIZE = {
  sm: 'h-12 w-[6.5rem]',
  md: 'mx-auto h-7 w-[min(18rem,100%)]',
  lg: 'mx-auto h-8 w-[min(22rem,100%)]',
} as const;

/** ECG trace used on auth and submit waits. */
export function HeartbeatLoader({ size = 'md', variant }: { size?: 'sm' | 'md' | 'lg'; variant?: 'on-primary' }) {
  const { t } = useT();
  const sizeKey = size === 'sm' || size === 'lg' ? size : 'md';
  const color = variant === 'on-primary' ? 'text-primary-foreground' : 'text-success';

  return (
    <div className={`inline-flex items-center justify-center ${SIZE[sizeKey]} ${color}`} role="status">
      <span className="sr-only">{t('kit.loading')}</span>
      <svg className="h-full w-full overflow-visible" viewBox="-16 2 632 56" preserveAspectRatio="xMidYMid meet" aria-hidden="true" focusable="false">
        <path d={TRACE} fill="none" stroke="currentColor" strokeWidth="3.5" strokeLinecap="round" strokeLinejoin="round" opacity="0.35" />
        <path
          d={TRACE}
          pathLength={100}
          fill="none"
          stroke="currentColor"
          strokeWidth="4.75"
          strokeLinecap="round"
          strokeLinejoin="round"
          className="[stroke-dasharray:100] animate-[heartbeat-draw_1.4s_linear_infinite] motion-reduce:animate-none motion-reduce:[stroke-dashoffset:0]"
        />
      </svg>
    </div>
  );
}
