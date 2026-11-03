import { useCallback, useEffect, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { BanknoteIcon, BellRingIcon, CalendarDaysIcon, ChartColumnIcon, ClipboardListIcon, FileTextIcon, HeartIcon, Icon, UsersIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { INERTIA_DECAY, INERTIA_STOP, nearestIndex, shortestDelta, spokeTransform, targetRotation, wrapIndex } from './wheelMath';

type IconComponent = Parameters<typeof Icon>[0]['icon'];

interface Feature {
  slug: string;
  key: string;
  icon: IconComponent;
  image: string;
}

const FEATURES: Feature[] = [
  { slug: 'patients', key: 'patient_records', icon: UsersIcon, image: 'patient records.webp' },
  { slug: 'appointments', key: 'appointment_calendar', icon: CalendarDaysIcon, image: 'appointment.webp' },
  { slug: 'cases-sessions', key: 'cases_sessions', icon: ClipboardListIcon, image: 'cases and sessions.webp' },
  { slug: 'exercises', key: 'exercise_library', icon: HeartIcon, image: 'exercises.webp' },
  { slug: 'templates', key: 'clinical_templates', icon: FileTextIcon, image: 'patient-file.webp' },
  { slug: 'reminders', key: 'whatsapp_reminders', icon: BellRingIcon, image: 'whatsapp.webp' },
  { slug: 'analytics', key: 'practice_analytics', icon: ChartColumnIcon, image: 'analysis.webp' },
  { slug: 'income', key: 'income_tracking', icon: BanknoteIcon, image: 'income.webp' },
];

const COUNT = FEATURES.length;
const RADIUS = 'max(96px, calc(var(--wheel) * 0.335))';
const ANIMATION_MS = 750;

function reducedMotion(): boolean {
  return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function pointerAngle(viewport: HTMLElement, clientX: number, clientY: number): number {
  const rect = viewport.getBoundingClientRect();

  return Math.atan2(clientY - (rect.top + rect.height / 2), clientX - (rect.left + rect.width / 2)) * (180 / Math.PI);
}

/** One preview: a skeleton shimmer until the screenshot is decoded. */
function FeatureMedia({ feature, title, active, eager }: { feature: Feature; title: string; active: boolean; eager: boolean }) {
  const { t } = useT();
  const mediaRef = useRef<HTMLElement>(null);
  const imageRef = useRef<HTMLImageElement>(null);
  const skeletonRef = useRef<HTMLSpanElement>(null);
  const [ready, setReady] = useState(false);

  useEffect(() => {
    const image = imageRef.current;
    if (image === null) {
      return;
    }

    const done = () => setReady(true);
    const finish = () => (typeof image.decode === 'function' ? image.decode().then(done, done) : done());

    if (image.complete && image.naturalWidth > 0) {
      void finish();

      return;
    }

    image.addEventListener('load', finish, { once: true });
    image.addEventListener('error', done, { once: true });

    return () => {
      image.removeEventListener('load', finish);
      image.removeEventListener('error', done);
    };
  }, []);

  useEffect(() => {
    const skeleton = skeletonRef.current;
    if (ready || skeleton === null || reducedMotion() || typeof skeleton.animate !== 'function') {
      return;
    }

    const shimmer = skeleton.animate([{ backgroundPosition: '100% 0' }, { backgroundPosition: '-100% 0' }], { duration: 1150, easing: 'ease-in-out', iterations: Number.POSITIVE_INFINITY });

    return () => shimmer.cancel();
  }, [ready]);

  useEffect(() => {
    const media = mediaRef.current;
    if (!active || media === null || reducedMotion() || typeof media.animate !== 'function') {
      return;
    }

    media.animate([{ opacity: 0.35, transform: 'translateY(6px)' }, { opacity: 1, transform: 'translateY(0)' }], { duration: 280, easing: 'ease-out' });
  }, [active]);

  return (
    <figure
      ref={mediaRef}
      className="relative m-0 aspect-[16/10] w-full flex-none overflow-hidden rounded-3xl border border-foreground/10 bg-muted bg-linear-160 from-primary/10 to-site-accent/10 shadow-elevated-soft"
    >
      <span
        ref={skeletonRef}
        aria-hidden="true"
        className={`absolute inset-0 z-[1] bg-linear-110 from-muted from-35% via-background via-50% to-muted to-65% bg-[length:200%_100%] transition-opacity duration-200 ${ready ? 'pointer-events-none opacity-0' : ''}`}
      />
      <img
        ref={imageRef}
        className={`block size-full object-cover object-top transition-opacity duration-200 motion-reduce:transition-none ${ready ? 'opacity-100' : 'opacity-0'}`}
        src={`/Images/spin-images/${feature.image}`}
        alt={t('marketing.features.screenshot_alt', { title })}
        width={895}
        height={560}
        loading={eager ? 'eager' : 'lazy'}
        decoding="async"
      />
    </figure>
  );
}

/**
 * `.tl-feature-showcase`: the eight-spoke wheel and its preview. Click a spoke, drag the wheel
 * (it keeps spinning and settles on the nearest spoke), press the hub to spin, or use the arrow,
 * Home and End keys. The spoke under the right-hand pointer is the one shown.
 */
export function FeatureWheel() {
  const { t } = useT();
  const viewportRef = useRef<HTMLDivElement>(null);
  const [active, setActive] = useState(0);
  const [rotation, setRotation] = useState(0);
  const [animating, setAnimating] = useState(false);
  const rotationRef = useRef(0);
  const activeRef = useRef(0);
  const drag = useRef({ dragging: false, moved: false, lastAngle: 0, lastTime: 0, velocity: 0 });
  const inertiaFrame = useRef(0);
  const animationTimer = useRef(0);

  const title = (index: number): string => t(`marketing.features.${FEATURES[index].key}_title`);
  const copy = (index: number): string => t(`marketing.features.${FEATURES[index].key}_copy`);

  const paint = useCallback((next: number) => {
    rotationRef.current = next;
    setRotation(next);
  }, []);

  const animate = useCallback((on: boolean) => {
    window.clearTimeout(animationTimer.current);
    const enabled = on && !reducedMotion();
    setAnimating(enabled);
    if (enabled) {
      animationTimer.current = window.setTimeout(() => setAnimating(false), ANIMATION_MS);
    }
  }, []);

  const select = useCallback(
    (index: number, options: { animate?: boolean; spins?: number } = {}) => {
      const next = wrapIndex(index, COUNT);
      activeRef.current = next;
      setActive(next);
      animate(options.animate !== false);
      paint(targetRotation(rotationRef.current, next, COUNT, options.spins ?? 0));
    },
    [animate, paint],
  );

  const stopInertia = useCallback(() => {
    window.cancelAnimationFrame(inertiaFrame.current);
    inertiaFrame.current = 0;
  }, []);

  const settle = useCallback(() => select(nearestIndex(rotationRef.current, COUNT)), [select]);

  useEffect(() => {
    const onMove = (event: globalThis.PointerEvent) => {
      const state = drag.current;
      const viewport = viewportRef.current;
      if (!state.dragging || viewport === null) {
        return;
      }

      const angle = pointerAngle(viewport, event.clientX, event.clientY);
      const delta = shortestDelta(state.lastAngle, angle);
      const now = performance.now();
      const elapsed = Math.max(16, now - state.lastTime);

      if (Math.abs(delta) > 0.35) {
        state.moved = true;
      }

      paint(rotationRef.current + delta);
      state.velocity = delta / (elapsed / 16);
      state.lastAngle = angle;
      state.lastTime = now;
    };

    const onUp = () => {
      const state = drag.current;
      if (!state.dragging) {
        return;
      }

      state.dragging = false;

      if (!state.moved || reducedMotion() || Math.abs(state.velocity) < INERTIA_STOP) {
        settle();

        return;
      }

      const frame = () => {
        state.velocity *= INERTIA_DECAY;
        setAnimating(false);
        paint(rotationRef.current + state.velocity);

        if (Math.abs(state.velocity) < INERTIA_STOP) {
          inertiaFrame.current = 0;
          settle();

          return;
        }

        inertiaFrame.current = window.requestAnimationFrame(frame);
      };
      inertiaFrame.current = window.requestAnimationFrame(frame);
    };

    window.addEventListener('pointermove', onMove);
    window.addEventListener('pointerup', onUp);
    window.addEventListener('pointercancel', onUp);

    return () => {
      window.removeEventListener('pointermove', onMove);
      window.removeEventListener('pointerup', onUp);
      window.removeEventListener('pointercancel', onUp);
      window.cancelAnimationFrame(inertiaFrame.current);
      window.clearTimeout(animationTimer.current);
    };
  }, [paint, settle]);

  const onPointerDown = (event: PointerEvent<HTMLDivElement>) => {
    if (event.button !== 0) {
      return;
    }

    const target = event.target as HTMLElement;
    const spoke = target.closest<HTMLElement>('[data-feature-index]');
    if (spoke !== null) {
      stopInertia();
      select(Number(spoke.dataset.featureIndex));
      event.preventDefault();

      return;
    }

    if (target.closest('[data-wheel-spin]') !== null) {
      return;
    }

    stopInertia();
    drag.current = { dragging: true, moved: false, lastAngle: pointerAngle(event.currentTarget, event.clientX, event.clientY), lastTime: performance.now(), velocity: 0 };
    setAnimating(false);
    try {
      event.currentTarget.setPointerCapture(event.pointerId);
    } catch {
      // The pointer can already be gone.
    }
    event.preventDefault();
  };

  const spin = () => {
    stopInertia();
    select(activeRef.current + 2 + Math.floor(Math.random() * (COUNT - 1)), { spins: 2 });
  };

  const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
    const moves: Record<string, () => number> = {
      ArrowRight: () => activeRef.current + 1,
      ArrowDown: () => activeRef.current + 1,
      ArrowLeft: () => activeRef.current - 1,
      ArrowUp: () => activeRef.current - 1,
      Home: () => 0,
      End: () => COUNT - 1,
    };

    if (event.target instanceof HTMLElement && event.target.dataset.wheelSpin !== undefined && (event.key === 'Enter' || event.key === ' ')) {
      event.preventDefault();
      spin();

      return;
    }

    if (event.target instanceof HTMLElement && event.target.dataset.featureIndex !== undefined && (event.key === 'Enter' || event.key === ' ')) {
      event.preventDefault();
      select(Number(event.target.dataset.featureIndex));

      return;
    }

    const move = moves[event.key];
    if (move === undefined) {
      return;
    }

    event.preventDefault();
    stopInertia();
    select(move());
  };

  const motion = animating ? 'transition-transform duration-700 ease-[cubic-bezier(0.16,1,0.3,1)]' : '';

  return (
    <div
      onKeyDown={onKeyDown}
      className="mx-auto flex w-full max-w-[72rem] flex-nowrap items-center justify-center gap-[clamp(4.5rem,10vw,8rem)] [--stage:min(100%,28rem)] [--wheel:min(22rem,86vw)] max-[960px]:flex-wrap max-[960px]:gap-4 max-[600px]:[--wheel:min(19.5rem,92vw)]"
    >
      <div className="relative w-(--wheel) flex-none max-[960px]:w-[min(100%,var(--wheel))]">
        <span aria-hidden="true" className="pointer-events-none absolute top-1/2 -right-[0.15rem] z-[6] size-0 -translate-y-1/2 border-y-[0.55rem] border-e-[0.85rem] border-y-transparent border-e-site-accent drop-shadow-sm" />

        <div
          ref={viewportRef}
          role="listbox"
          aria-label={t('marketing.features.spinner_aria_label')}
          aria-activedescendant={`tl-feature-tab-${FEATURES[active].slug}`}
          onPointerDown={onPointerDown}
          className="relative size-(--wheel) touch-none rounded-full select-none"
        >
          <div
            aria-hidden="true"
            style={{ transform: `rotate(${rotation}deg)` }}
            className={`pointer-events-none absolute inset-0 rounded-full border border-foreground/10 bg-conic from-primary/15 via-site-accent/20 to-primary/15 shadow-elevated ring-10 ring-background/55 ring-inset will-change-transform ${motion}`}
          >
            <span className="absolute inset-0 rounded-full bg-radial-[circle_at_50%_42%] from-background/95 from-0% via-background/70 via-38% to-transparent to-39%" />
            <span className="absolute inset-[12%] rounded-full border border-dashed border-primary/20" />
            <span className="absolute inset-[28%] rounded-full border border-site-accent/20" />
          </div>

          <div className="pointer-events-none absolute inset-[34%] z-[4] grid place-items-center rounded-full border border-foreground/10 bg-radial-[circle_at_35%_30%] from-background via-muted via-55% to-border shadow-overlay">
            <div
              role="button"
              tabIndex={0}
              data-wheel-spin=""
              aria-label={t('marketing.features.spin_aria_label')}
              onClick={spin}
              className="pointer-events-auto flex size-full cursor-pointer flex-col items-center justify-center gap-[0.2rem] rounded-full p-3 focus-visible:outline-2 focus-visible:outline-offset-3 focus-visible:outline-primary"
            >
              <span className="text-[0.625rem] font-extrabold uppercase tracking-[0.14em] text-primary">{t('marketing.features.spin_label')}</span>
              <span className="max-w-[7ch] text-center text-xs font-bold leading-[1.25] text-foreground">{title(active)}</span>
            </div>
          </div>

          {FEATURES.map((feature, index) => {
            const selected = index === active;

            return (
              <div
                key={feature.slug}
                id={`tl-feature-tab-${feature.slug}`}
                role="option"
                aria-selected={selected}
                aria-controls={`tl-feature-panel-${feature.slug}`}
                tabIndex={selected ? 0 : -1}
                data-feature-index={index}
                style={{ transform: spokeTransform(index, COUNT, rotation, RADIUS) }}
                className={`absolute top-1/2 left-1/2 flex min-h-[4.35rem] w-[4.75rem] cursor-pointer flex-col items-center justify-center gap-[0.3rem] rounded-[0.9rem] border px-[0.35rem] py-[0.45rem] will-change-transform focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary max-[600px]:min-h-[3.9rem] max-[600px]:w-[4.2rem] ${motion} ${
                  selected ? 'z-[7] border-site-accent/45 bg-linear-160 from-site-accent/15 to-background to-60% shadow-lg ring-3 shadow-site-accent/20 ring-site-accent/15' : 'z-[5] border-foreground/10 bg-muted shadow-card'
                }`}
              >
                <span aria-hidden="true" className={`pointer-events-none inline-flex size-[1.85rem] items-center justify-center rounded-[0.55rem] ${selected ? 'bg-site-accent/20 text-site-accent brightness-75' : 'bg-primary/12 text-primary'}`}>
                  <Icon icon={feature.icon} size="sm" />
                </span>
                <span className="pointer-events-none block max-w-[4.4rem] text-center text-[0.625rem] font-bold leading-[1.2] tracking-[0.01em] text-foreground">{title(index)}</span>
              </div>
            );
          })}
        </div>

        <div className="mt-4 hidden rounded-2xl border border-foreground/10 bg-linear-165 from-site-accent/10 to-background/90 to-60% px-4 pt-[0.95rem] pb-4 shadow-card max-[960px]:block">
          <p className="m-0 mb-[0.45rem] text-[0.625rem] font-extrabold uppercase tracking-[0.12em] text-primary">{t('marketing.features.selected_feature_kicker')}</p>
          <h3 className="m-0 mb-[0.3rem] text-[0.95rem] font-bold leading-[1.25] text-foreground">{title(active)}</h3>
          <p className="m-0 text-control leading-[1.55] text-muted-foreground">{copy(active)}</p>
        </div>

        <p className="mt-[0.85rem] mb-0 text-center text-xs text-muted-foreground">{t('marketing.features.wheel_hint')}</p>
      </div>

      <div aria-live="polite" className="relative min-h-80 w-(--stage) min-w-0 flex-none max-[960px]:min-h-0">
        {FEATURES.map((feature, index) => (
          <div key={feature.slug} id={`tl-feature-panel-${feature.slug}`} hidden={index !== active} className="flex size-full flex-col items-stretch gap-4">
            <FeatureMedia feature={feature} title={title(index)} active={index === active} eager={index === 0} />
            <div className="w-full">
              <h3 className="m-0 mb-[0.35rem] text-lg font-bold tracking-[-0.02em] text-foreground">{title(index)}</h3>
              <p className="m-0 text-[0.9375rem] leading-[1.6] text-muted-foreground">{copy(index)}</p>
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}
