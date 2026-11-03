import { useEffect, useRef, useState } from 'react';
import { CalendarDaysIcon, ChartColumnIcon, CircleUserIcon, ClipboardListIcon, FileTextIcon, Icon, UsersIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { box, layoutArms, type Arm, type Box } from './connectionMap';

const DRAW_MS = 720;
const STAGGER_MS = 90;

type IconComponent = Parameters<typeof Icon>[0]['icon'];

interface MapNode {
  key: string;
  label: string;
  icon: IconComponent;
  person: boolean;
  position: string;
}

const NODES: MapNode[] = [
  { key: 'patient', label: 'marketing.about.map_patient', icon: CircleUserIcon, person: true, position: 'top-[9%] left-[4%] max-[480px]:top-[8%] max-[480px]:left-[2%]' },
  { key: 'therapist', label: 'marketing.about.map_therapist', icon: UsersIcon, person: true, position: 'right-[4%] bottom-[9%] max-[480px]:right-[2%] max-[480px]:bottom-[8%]' },
  { key: 'appointments', label: 'marketing.about.map_appointments', icon: CalendarDaysIcon, person: false, position: 'top-[9.5%] left-1/2 -translate-x-1/2' },
  { key: 'records', label: 'marketing.about.map_records', icon: FileTextIcon, person: false, position: 'top-1/2 right-[2%] -translate-y-1/2 max-[480px]:right-[1%]' },
  { key: 'sessions', label: 'marketing.about.map_sessions', icon: ClipboardListIcon, person: false, position: 'bottom-[7.5%] left-1/2 -translate-x-1/2' },
  { key: 'reports', label: 'marketing.about.map_reports', icon: ChartColumnIcon, person: false, position: 'top-1/2 left-[2%] -translate-y-1/2 max-[480px]:left-[1%]' },
];

const MAP_VARS = [
  '[--map-hub:clamp(92px,23vw,142px)] [--map-node-h:clamp(38px,6vw,46px)] [--map-pad-y:clamp(6px,1.4vw,9px)] [--map-pad-x:clamp(8px,1.8vw,12px)]',
  '[--map-radius:clamp(9px,1.6vw,12px)] [--map-font:clamp(0.68rem,1.55vw,0.8125rem)] [--map-gap:clamp(4px,1vw,7px)]',
  'max-[1080px]:mx-auto max-[1080px]:w-[min(100%,620px)] max-[1080px]:[--map-hub:clamp(118px,20vw,136px)] max-[1080px]:[--map-font:clamp(0.75rem,1.45vw,0.8125rem)] max-[1080px]:[--map-node-h:clamp(42px,5.4vw,46px)]',
  'max-[768px]:w-[min(100%,560px)] max-[768px]:[--map-hub:clamp(98px,25vw,122px)] max-[768px]:[--map-node-h:clamp(38px,6vw,44px)] max-[768px]:[--map-font:clamp(0.68rem,1.8vw,0.76rem)] max-[768px]:[--map-pad-y:clamp(6px,1.4vw,8px)] max-[768px]:[--map-pad-x:clamp(7px,1.6vw,10px)]',
  'max-[480px]:[--map-hub:clamp(90px,27vw,104px)] max-[480px]:[--map-node-h:38px] max-[480px]:[--map-font:clamp(0.625rem,2.8vw,0.7rem)] max-[480px]:[--map-pad-y:5px] max-[480px]:[--map-pad-x:6px] max-[480px]:[--map-gap:3px]',
  'max-[380px]:[--map-hub:88px] max-[380px]:[--map-font:0.62rem] max-[380px]:[--map-pad-x:5px]',
].join(' ');

const NODE_CLASS =
  'absolute z-[2] flex min-h-(--map-node-h) min-w-0 items-center justify-center gap-(--map-gap) whitespace-normal rounded-(--map-radius) border border-foreground/10 bg-background px-(--map-pad-x) py-(--map-pad-y) text-center text-(length:--map-font) font-[750] leading-[1.15] shadow-elevated-soft max-[768px]:max-w-[clamp(76px,20vw,108px)] max-[480px]:max-w-[clamp(70px,25vw,86px)] max-[380px]:max-w-[78px]';

const PERSON_CLASS = 'min-w-[clamp(82px,20vw,112px)] text-foreground max-[768px]:min-w-[clamp(76px,20vw,102px)] max-[480px]:min-w-[clamp(72px,25vw,86px)] max-[380px]:min-w-[74px]';

interface Layout {
  width: number;
  height: number;
  arms: Arm[];
  animate: boolean;
  traced: boolean;
  generation: number;
}

function reducedMotion(): boolean {
  return typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/** One arm: traced with a dash mask, then the dashed stroke; its endpoint fades in and pulses. */
function ConnectorArm({ arm, index, animate, pulse }: { arm: Arm; index: number; animate: boolean; pulse: boolean }) {
  const pathRef = useRef<SVGPathElement>(null);
  const endRef = useRef<SVGCircleElement>(null);
  const [drawn, setDrawn] = useState(!animate);
  const [visible, setVisible] = useState(!animate);

  useEffect(() => {
    const path = pathRef.current;
    if (!animate || path === null || typeof path.animate !== 'function') {
      setDrawn(true);
      setVisible(true);

      return;
    }

    let length = 0;
    try {
      length = path.getTotalLength();
    } catch {
      length = 0;
    }

    if (!(length > 0)) {
      setDrawn(true);
      setVisible(true);

      return;
    }

    const draw = path.animate([{ strokeDasharray: `${length}`, strokeDashoffset: `${length}` }, { strokeDasharray: `${length}`, strokeDashoffset: '0' }], {
      duration: DRAW_MS,
      delay: index * STAGGER_MS,
      easing: 'ease-out',
      fill: 'backwards',
    });
    draw.onfinish = () => setDrawn(true);
    const reveal = window.setTimeout(() => setVisible(true), index * STAGGER_MS + DRAW_MS * 0.72);

    return () => {
      draw.cancel();
      window.clearTimeout(reveal);
    };
  }, [animate, arm.d, index]);

  useEffect(() => {
    const end = endRef.current;
    if (!visible || !pulse || end === null || typeof end.animate !== 'function') {
      return;
    }

    const animation = end.animate(
      [
        { opacity: 0.72, transform: 'scale(0.86)' },
        { opacity: 1, transform: 'scale(1.18)' },
        { opacity: 0.72, transform: 'scale(0.86)' },
      ],
      { duration: 2800, delay: 400, easing: 'ease-in-out', iterations: Number.POSITIVE_INFINITY },
    );

    return () => animation.cancel();
  }, [visible, pulse]);

  return (
    <>
      <path
        ref={pathRef}
        d={arm.d}
        fill="none"
        stroke="url(#about-connection-gradient)"
        strokeDasharray={drawn ? '7 9' : undefined}
        strokeLinecap="round"
        strokeLinejoin="round"
        vectorEffect="non-scaling-stroke"
        className="opacity-90 [stroke-width:clamp(1.8px,0.45vw,2.75px)]"
      />
      <circle
        ref={endRef}
        cx={arm.end.x}
        cy={arm.end.y}
        r={4.5}
        strokeWidth={2.5}
        className={`fill-site-accent stroke-background drop-shadow-[0_0_5px_var(--site-accent)] transition-opacity duration-[250ms] ease-out [transform-box:fill-box] [transform-origin:center] ${visible ? 'opacity-90' : 'opacity-0'}`}
      />
    </>
  );
}

/** About hero visual (`.tl-connection-map`): the hub, six nodes, and the arms between them. */
export function ConnectionMap() {
  const { t } = useT();
  const mapRef = useRef<HTMLDivElement>(null);
  const hubRef = useRef<HTMLDivElement>(null);
  const nodeRefs = useRef<(HTMLDivElement | null)[]>([]);
  const [layout, setLayout] = useState<Layout | null>(null);

  useEffect(() => {
    const map = mapRef.current;
    const hub = hubRef.current;
    if (map === null || hub === null) {
      return;
    }

    const reduce = reducedMotion();
    let traced = false;

    if (!reduce && typeof map.animate === 'function') {
      map.animate([{ opacity: 0, transform: 'translateY(14px)' }, { opacity: 1, transform: 'translateY(0)' }], {
        duration: 700,
        easing: 'cubic-bezier(0.2, 0.75, 0.25, 1)',
        fill: 'both',
      });
    }

    const measure = (animate: boolean) => {
      const root = map.getBoundingClientRect();
      const relative = (element: Element): Box => {
        const rect = element.getBoundingClientRect();

        return box(rect.left - root.left, rect.top - root.top, rect.width, rect.height);
      };
      const nodes = nodeRefs.current.filter((node): node is HTMLDivElement => node !== null).map(relative);
      const shouldAnimate = animate && !reduce && !traced;
      traced = traced || shouldAnimate;

      setLayout((previous) => ({
        width: Math.max(1, map.clientWidth),
        height: Math.max(1, map.clientHeight),
        arms: layoutArms(relative(hub), nodes),
        animate: shouldAnimate,
        traced,
        generation: (previous?.generation ?? 0) + 1,
      }));
    };

    let observer: IntersectionObserver | null = null;
    let frame = 0;

    if (typeof IntersectionObserver === 'function') {
      observer = new IntersectionObserver(
        (entries) => {
          if (!entries.some((entry) => entry.isIntersecting)) {
            return;
          }

          observer?.disconnect();
          frame = window.requestAnimationFrame(() => {
            frame = window.requestAnimationFrame(() => measure(true));
          });
        },
        { threshold: 0.25 },
      );
      observer.observe(map);
    } else {
      measure(true);
    }

    let resizeTimer = 0;
    const onResize = () => {
      window.clearTimeout(resizeTimer);
      resizeTimer = window.setTimeout(() => measure(false), 160);
    };
    window.addEventListener('resize', onResize);

    return () => {
      observer?.disconnect();
      window.cancelAnimationFrame(frame);
      window.clearTimeout(resizeTimer);
      window.removeEventListener('resize', onResize);
    };
  }, []);

  const pulse = layout !== null && layout.traced && !reducedMotion();

  return (
    <div
      ref={mapRef}
      role="img"
      aria-label={t('marketing.about.connection_map_aria_label')}
      className={`relative isolate aspect-[1.12] w-full min-w-0 overflow-visible before:absolute before:inset-[18%] before:-z-10 before:rounded-full before:bg-radial before:from-site-accent/15 before:via-primary/5 before:via-48% before:to-transparent before:to-72% before:content-[''] ${MAP_VARS}`}
    >
      <svg
        aria-hidden="true"
        focusable="false"
        className="pointer-events-none absolute inset-0 size-full overflow-visible"
        viewBox={layout ? `0 0 ${layout.width} ${layout.height}` : undefined}
        width={layout?.width}
        height={layout?.height}
      >
        <defs>
          <linearGradient id="about-connection-gradient" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" className="[stop-color:var(--primary)]" />
            <stop offset="1" className="[stop-color:var(--site-accent)]" />
          </linearGradient>
        </defs>
        {layout?.arms.map((arm, index) => (
          <ConnectorArm key={`${layout.generation}-${index}`} arm={arm} index={index} animate={layout.animate} pulse={pulse} />
        ))}
      </svg>

      {NODES.slice(0, 2).map((node, index) => (
        <div
          key={node.key}
          ref={(element) => {
            nodeRefs.current[index] = element;
          }}
          aria-hidden="true"
          className={`${NODE_CLASS} ${PERSON_CLASS} ${node.position}`}
        >
          <MapIcon icon={node.icon} />
          <span>{t(node.label)}</span>
        </div>
      ))}

      <div
        ref={hubRef}
        aria-hidden="true"
        className="absolute top-1/2 left-1/2 z-[2] flex size-(--map-hub) -translate-x-1/2 -translate-y-1/2 flex-col items-center justify-center rounded-full border border-site-accent/35 bg-background shadow-lg ring-12 shadow-primary/20 ring-background/70"
      >
        <img className="size-[clamp(78px,calc(var(--map-hub)*0.76),112px)] object-contain" src="/Images/Logo-dashboards.webp" alt={t('site.nav.logo_alt')} decoding="async" />
      </div>

      {NODES.slice(2).map((node, index) => (
        <div
          key={node.key}
          ref={(element) => {
            nodeRefs.current[index + 2] = element;
          }}
          aria-hidden="true"
          className={`${NODE_CLASS} text-muted-foreground ${node.position}`}
        >
          <MapIcon icon={node.icon} />
          <span>{t(node.label)}</span>
        </div>
      ))}
    </div>
  );
}

function MapIcon({ icon }: { icon: IconComponent }) {
  return (
    <span className="inline-flex text-primary">
      <Icon icon={icon} size="md" />
    </span>
  );
}
