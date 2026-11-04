import { useEffect, useRef, useState } from 'react';
import { CalendarDaysIcon, ChartColumnIcon, ClipboardListIcon, Icon, UsersIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { RichText } from '../RichText';
import { CtaLink } from '../ui';
import { smoothPathThrough, threadPoints } from './heroThread';

type IconComponent = Parameters<typeof Icon>[0]['icon'];

export const HP_PAD = 'px-[clamp(1.25rem,5vw,4rem)] max-[600px]:px-5 max-[380px]:px-4';

const ASSET_FALLBACK_MS = 2000;
const CHAIN_START_MS = 900;
const WALK_MS = 2800;

interface HeroCard {
  slug: string;
  tone: 'blue' | 'green';
  icon?: IconComponent;
  position: string;
  float: { duration: number; desktopDelay: number; stackedDelay: number };
}

const CARDS: HeroCard[] = [
  {
    slug: 'appointments',
    tone: 'blue',
    icon: CalendarDaysIcon,
    position: 'min-[961px]:top-[2%] min-[961px]:right-[2%] max-[960px]:top-[54.5%] max-[960px]:left-[5.25%] max-[768px]:top-[57.8%] max-[768px]:left-[3.6%] max-[600px]:top-[60.3%] max-[600px]:left-[2.8%] max-[430px]:top-[61.8%] max-[430px]:left-[2.4%] max-[380px]:top-[62.9%] max-[380px]:left-[1.8%]',
    float: { duration: 6, desktopDelay: 1.05, stackedDelay: 0 },
  },
  {
    slug: 'whatsapp',
    tone: 'green',
    position: 'border-site-accent/25 min-[961px]:top-[18%] min-[961px]:right-[34%] max-[960px]:top-[63.8%] max-[960px]:left-[14.2%] max-[768px]:top-[66.6%] max-[768px]:left-[9.4%] max-[600px]:top-[69%] max-[600px]:left-[8%] max-[430px]:top-[70.4%] max-[430px]:left-[6.6%] max-[380px]:top-[70.95%] max-[380px]:left-[6.2%]',
    float: { duration: 6.8, desktopDelay: 2.15, stackedDelay: 1.2 },
  },
  {
    slug: 'session_notes',
    tone: 'blue',
    icon: ClipboardListIcon,
    position: 'min-[961px]:top-[36%] min-[961px]:right-[3%] max-[960px]:top-[73.1%] max-[960px]:left-[8.1%] max-[768px]:top-[75.25%] max-[768px]:left-[4.8%] max-[600px]:top-[77.5%] max-[600px]:left-[3.9%] max-[430px]:top-[78.95%] max-[430px]:left-[3%] max-[380px]:top-[79.35%] max-[380px]:left-[2.7%]',
    float: { duration: 7.5, desktopDelay: 2.85, stackedDelay: 0.6 },
  },
  {
    slug: 'patient_records',
    tone: 'green',
    icon: UsersIcon,
    position: 'min-[961px]:top-[55%] min-[961px]:right-[30%] max-[960px]:top-[82.6%] max-[960px]:left-[16.4%] max-[768px]:top-[84%] max-[768px]:left-[10.6%] max-[600px]:top-[86.05%] max-[600px]:left-[8.1%] max-[430px]:top-[87.45%] max-[430px]:left-[6.9%] max-[380px]:top-[87.85%] max-[380px]:left-[6.1%]',
    float: { duration: 8, desktopDelay: 3.55, stackedDelay: 0.3 },
  },
  {
    slug: 'progress',
    tone: 'blue',
    icon: ChartColumnIcon,
    position: 'min-[961px]:top-[78%] min-[961px]:right-[2%] max-[960px]:top-[92.1%] max-[960px]:left-[10.1%] max-[768px]:top-[92.4%] max-[768px]:left-[5.6%] max-[600px]:top-[94%] max-[600px]:left-[4.9%] max-[430px]:top-[95.15%] max-[430px]:left-[4%] max-[380px]:top-[95.45%] max-[380px]:left-[3.4%]',
    float: { duration: 7, desktopDelay: 4.25, stackedDelay: 1.5 },
  },
];

const CARD_CLASS = [
  'absolute z-[2] flex w-(--fcard-w) min-h-(--fcard-h) items-start gap-2 rounded-2xl border border-background/70 bg-background/95 px-[0.6875rem] py-[0.5625rem] shadow-elevated-soft backdrop-blur-md backdrop-saturate-150 transition duration-300 hover:-translate-y-1 hover:scale-[1.015] hover:shadow-elevated',
  '[--fcard-w:clamp(10.75rem,12.5vw,12rem)] [--fcard-h:4.875rem] max-[1120px]:[--fcard-w:clamp(10rem,17vw,11.25rem)] max-[1120px]:[--fcard-h:4.625rem]',
  'max-[960px]:w-fit max-[960px]:max-w-[min(calc(100%_-_2rem),16rem)] max-[960px]:min-h-0 max-[960px]:items-center max-[960px]:gap-[0.45rem] max-[960px]:px-[0.72rem] max-[960px]:py-[0.52rem]',
  'max-[768px]:max-w-[min(calc(100%_-_1.75rem),14.5rem)] max-[600px]:max-w-[min(calc(100%_-_1.7rem),12.75rem)] max-[600px]:rounded-[0.875rem] max-[600px]:px-[0.6rem] max-[600px]:py-[0.45rem] max-[430px]:max-w-[min(calc(100%_-_1.4rem),11.75rem)] max-[380px]:px-[0.52rem] max-[380px]:py-[0.42rem]',
].join(' ');

function whenImageReady(image: HTMLImageElement | null): Promise<void> {
  return new Promise((resolve) => {
    if (image === null) {
      resolve();

      return;
    }

    const finish = () => {
      if (typeof image.decode === 'function') {
        image.decode().then(() => resolve(), () => resolve());

        return;
      }
      resolve();
    };

    if (image.complete && image.naturalWidth > 0) {
      finish();

      return;
    }

    image.addEventListener('load', finish, { once: true });
    image.addEventListener('error', finish, { once: true });
  });
}

function reducedMotion(): boolean {
  return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/**
 * The thread through the cards: drawn once the hero image is decoded (2 s fallback), redrawn
 * without animation on resize. The cards float once their thread junction is reached.
 */
function useHeroScene() {
  const visualRef = useRef<HTMLDivElement>(null);
  const backgroundRef = useRef<HTMLImageElement>(null);
  const pathRef = useRef<SVGPathElement>(null);
  const cardRefs = useRef<(HTMLElement | null)[]>([]);
  const [thread, setThread] = useState<{ d: string; width: number; height: number } | null>(null);
  const [walking, setWalking] = useState(false);
  const threaded = thread !== null;

  useEffect(() => {
    const visual = visualRef.current;
    if (visual === null) {
      return;
    }

    const reduce = reducedMotion();
    const desktop = () => window.matchMedia('(min-width: 961px)').matches;
    const timers: number[] = [];
    const animations: Animation[] = [];

    const layout = (): void => {
      const cards = cardRefs.current.filter((card): card is HTMLElement => card !== null);
      const points = threadPoints(
        cards.map((card) => ({ left: card.offsetLeft, top: card.offsetTop, width: card.offsetWidth, height: card.offsetHeight })),
        desktop(),
      );
      setThread({ d: smoothPathThrough(points), width: Math.max(1, visual.clientWidth), height: Math.max(1, visual.clientHeight) });
    };

    const float = (): void => {
      if (reduce) {
        return;
      }

      cardRefs.current.forEach((card, index) => {
        if (card === null || typeof card.animate !== 'function') {
          return;
        }

        const { duration, desktopDelay, stackedDelay } = CARDS[index].float;
        animations.push(
          card.animate([{ transform: 'translateY(0)' }, { transform: 'translateY(-7px)' }, { transform: 'translateY(0)' }], {
            duration: duration * 1000,
            delay: (desktop() ? desktopDelay : stackedDelay) * 1000,
            easing: 'ease-in-out',
            iterations: Number.POSITIVE_INFINITY,
          }),
        );
      });
    };

    let ready = false;
    const markReady = (): void => {
      if (ready) {
        return;
      }
      ready = true;
      float();

      if (reduce) {
        layout();
        setWalking(true);

        return;
      }

      timers.push(
        window.setTimeout(() => {
          layout();
          setWalking(true);
        }, CHAIN_START_MS),
      );
    };

    timers.push(window.setTimeout(markReady, ASSET_FALLBACK_MS));
    void whenImageReady(backgroundRef.current).then(markReady);

    let resizeTimer = 0;
    const onResize = (): void => {
      window.clearTimeout(resizeTimer);
      resizeTimer = window.setTimeout(() => {
        if (ready) {
          layout();
        }
      }, 160);
    };
    window.addEventListener('resize', onResize);

    return () => {
      timers.forEach((timer) => window.clearTimeout(timer));
      window.clearTimeout(resizeTimer);
      window.removeEventListener('resize', onResize);
      animations.forEach((animation) => animation.cancel());
    };
  }, []);

  useEffect(() => {
    const path = pathRef.current;
    if (!walking || !threaded || path === null || reducedMotion() || typeof path.animate !== 'function') {
      return;
    }

    let length = 0;
    try {
      length = path.getTotalLength();
    } catch {
      return;
    }

    if (!(length > 0)) {
      return;
    }

    const draw = path.animate([{ strokeDasharray: `${length}`, strokeDashoffset: `${length}` }, { strokeDasharray: `${length}`, strokeDashoffset: '0' }], {
      duration: WALK_MS,
      easing: 'linear',
    });

    return () => draw.cancel();
    // The walk plays once; later layouts (resize) only move the path.
  }, [walking, threaded]);

  return { visualRef, backgroundRef, pathRef, cardRefs, thread, walking };
}

/** `.tl-ph-hero`: the lifestyle photo with the copy over its left side and five feature cards on a thread. */
export function HomeHero({ contactUrl }: { contactUrl: string }) {
  const { t } = useT();
  const { visualRef, backgroundRef, pathRef, cardRefs, thread, walking } = useHeroScene();

  return (
    <section
      aria-labelledby="tl-ph-hero-heading"
      className="relative isolate flex min-h-[clamp(620px,52vw,720px)] items-center overflow-hidden bg-background pt-8 pb-10 max-[960px]:min-h-0 max-[960px]:items-stretch max-[960px]:pt-7 max-[960px]:pb-8 max-[600px]:pt-5 max-[600px]:pb-5"
    >
      <div aria-hidden="true" className="absolute inset-0 z-0 overflow-hidden">
        <img
          ref={backgroundRef}
          className="block size-full object-cover object-[72%_center] max-[1120px]:object-[74%_center] max-[960px]:object-[68%_38%] max-[600px]:object-[62%_32%] max-[380px]:object-[58%_28%]"
          src="/Images/homepage.webp"
          alt=""
          width={1672}
          height={941}
          decoding="async"
          fetchPriority="high"
        />
      </div>

      <div
        className={`relative z-[1] mx-auto grid min-h-[clamp(520px,38vw,600px)] w-full max-w-[min(97.5rem,100vw)] grid-cols-[minmax(0,0.95fr)_minmax(0,1.35fr)] items-center gap-[clamp(1rem,2.5vw,2.5rem)] max-[1120px]:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)] max-[1120px]:gap-[clamp(1.25rem,3vw,2rem)] max-[960px]:z-[2] max-[960px]:block max-[960px]:min-h-[clamp(42rem,92vw,50rem)] ${HP_PAD}`}
      >
        <div className="relative z-[2] flex min-w-0 max-w-[min(32rem,100%)] flex-col items-start [overflow-wrap:break-word] max-[960px]:isolate max-[960px]:mx-auto max-[960px]:max-w-[min(42rem,100%)] max-[960px]:items-center max-[960px]:pt-[clamp(0.4rem,2vw,1rem)] max-[960px]:text-center max-[960px]:before:pointer-events-none max-[960px]:before:absolute max-[960px]:before:-inset-x-4 max-[960px]:before:-top-4 max-[960px]:before:-bottom-[1.15rem] max-[960px]:before:-z-10 max-[960px]:before:bg-linear-to-b max-[960px]:before:from-background/90 max-[960px]:before:via-background/70 max-[960px]:before:via-68% max-[960px]:before:to-transparent max-[960px]:before:content-['']">
          <p className="m-0 mb-[1.35rem] flex max-w-full min-w-0 flex-col gap-[0.2rem] text-[0.6875rem] font-bold uppercase leading-[1.55] tracking-[0.14em] max-[960px]:block max-[600px]:mb-4 max-[600px]:text-xs">
            <span className="text-site-accent brightness-75">{t('marketing.hero.eyebrow_line_1')}</span>{' '}
            <span className="text-foreground max-[960px]:text-site-accent max-[960px]:brightness-75">{t('marketing.hero.eyebrow_line_2')}</span>
          </p>

          <h1
            id="tl-ph-hero-heading"
            className="m-0 mb-5 flex w-full max-w-[min(650px,100%)] min-w-0 flex-col gap-[0.05rem] text-balance text-[clamp(1.75rem,3.1vw,2.625rem)] font-medium leading-[1.08] tracking-[-0.02em] max-[1120px]:text-[clamp(1.625rem,3.2vw,2.375rem)] max-[960px]:items-center max-[600px]:mb-[1.125rem] max-[600px]:text-[clamp(1.75rem,7.5vw,2.125rem)]"
          >
            <span className="min-w-0 max-w-full text-foreground">{t('marketing.hero.heading_line_1')}</span>{' '}
            <span className="min-w-0 max-w-full text-site-accent brightness-75">{t('marketing.hero.heading_line_2')}</span>
          </h1>

          <p className="m-0 mb-8 max-w-[min(48ch,100%)] min-w-0 text-[clamp(0.875rem,1.4vw,1rem)] leading-[1.65] text-foreground/75 max-[960px]:text-foreground/80 max-[600px]:mb-6 max-[600px]:text-[0.9375rem] max-[600px]:leading-[1.7]">
            <RichText text={t('marketing.hero.support')} />
          </p>

          <div className="mb-8 flex flex-wrap items-center gap-3.5 max-[960px]:mb-0 max-[960px]:justify-center max-[600px]:w-full max-[600px]:max-w-[22rem] max-[600px]:flex-col max-[600px]:items-stretch">
            <CtaLink href={contactUrl} variant="green" arrow>{t('marketing.hero.primary_cta')}</CtaLink>
            <CtaLink href="#features" variant="ghost-light">{t('marketing.hero.secondary_cta')}</CtaLink>
          </div>
        </div>

        <div aria-hidden="true" className="relative z-[1] min-h-[clamp(480px,32vw,560px)] min-w-0 overflow-visible max-[960px]:pointer-events-none max-[960px]:absolute max-[960px]:inset-0 max-[960px]:min-h-0 max-[960px]:w-full max-[600px]:min-h-0">
          <div ref={visualRef} className="relative isolate size-full min-h-[inherit] max-[960px]:absolute max-[960px]:inset-0 max-[960px]:min-h-0">
            <svg
              focusable="false"
              aria-hidden="true"
              className="pointer-events-none absolute inset-0 z-[1] size-full overflow-visible"
              viewBox={thread ? `0 0 ${thread.width} ${thread.height}` : undefined}
              width={thread?.width}
              height={thread?.height}
            >
              <path
                ref={pathRef}
                d={thread?.d ?? ''}
                fill="none"
                strokeWidth={2}
                strokeLinecap="round"
                strokeLinejoin="round"
                className={`stroke-primary/60 transition-opacity duration-300 ${walking ? 'opacity-100' : 'opacity-0'}`}
              />
            </svg>

            {CARDS.map((card, index) => (
              <article
                key={card.slug}
                ref={(element) => {
                  cardRefs.current[index] = element;
                }}
                className={`${CARD_CLASS} ${card.position}`}
              >
                <span aria-hidden="true" className={`inline-flex size-[1.625rem] shrink-0 items-center justify-center rounded-[0.4375rem] max-[600px]:size-[1.3rem] ${card.tone === 'blue' ? 'bg-primary/15 text-primary' : 'bg-site-accent/15 text-site-accent'}`}>
                  {card.icon ? <Icon icon={card.icon} size="sm" /> : <img className="block size-[0.9375rem]" src="/Images/icons/whatsapp.svg" alt="" width={15} height={15} />}
                </span>
                <div className="min-w-0 max-[960px]:flex max-[960px]:items-center">
                  <p className="m-0 mb-[0.15rem] line-clamp-2 text-[0.8125rem] font-bold leading-[1.25] text-foreground max-[960px]:m-0 max-[960px]:line-clamp-none max-[960px]:whitespace-nowrap max-[960px]:text-[0.72rem] max-[960px]:leading-[1.18] max-[600px]:text-[0.68rem] max-[380px]:text-[0.63rem]">
                    {t(`marketing.hero.card_${card.slug}_title`)}
                  </p>
                  <p className="m-0 line-clamp-2 text-[0.625rem] leading-[1.4] text-muted-foreground max-[1120px]:text-[0.6rem] max-[960px]:hidden">{t(`marketing.hero.card_${card.slug}_copy`)}</p>
                </div>
              </article>
            ))}
          </div>
        </div>
      </div>
    </section>
  );
}
