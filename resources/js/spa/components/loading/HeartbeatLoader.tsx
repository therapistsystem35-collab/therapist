import { cn } from '../../lib/cn';
import '../../../../../public/css/heartbeat-loader.css';

/**
 * HeartbeatLoader — React port of resources/views/components/heartbeat-loader.blade.php.
 * The Blade pushes css/heartbeat-loader.css once (@once); the import above does the same.
 */
const TRACE = 'M0 30 H160 L190 30 L215 8 L240 52 L275 2 L310 40 L335 30 H600';

export function HeartbeatLoader({
  size = 'md',
  variant,
  className,
}: {
  size?: 'sm' | 'md' | 'lg';
  variant?: 'on-primary';
  className?: string;
}) {
  const sizeKey = size === 'sm' || size === 'lg' ? size : 'md';

  return (
    <div
      className={cn('tl-heartbeat-loader', `tl-heartbeat-loader--${sizeKey}`, variant === 'on-primary' && 'tl-heartbeat-loader--on-primary', className)}
      role="status"
    >
      <span className="tl-heartbeat-loader__sr-only">Loading</span>
      <svg className="tl-heartbeat-loader__svg" viewBox="-16 2 632 56" preserveAspectRatio="xMidYMid meet" aria-hidden="true" focusable="false">
        <path
          className="tl-heartbeat-loader__underlay"
          d={TRACE}
          fill="none"
          stroke="currentColor"
          strokeWidth="3.5"
          strokeLinecap="round"
          strokeLinejoin="round"
        />
        <path
          className="tl-heartbeat-loader__trace"
          pathLength={100}
          d={TRACE}
          fill="none"
          stroke="currentColor"
          strokeWidth="4.75"
          strokeLinecap="round"
          strokeLinejoin="round"
        />
      </svg>
    </div>
  );
}
