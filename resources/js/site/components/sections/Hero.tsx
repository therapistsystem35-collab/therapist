import type { ReactNode } from 'react';

export interface HeroImage {
  src: string;
  width: number;
  height: number;
}

/**
 * The page-top hero (`.tl-ph-hero`): eyebrow, a two-line heading (the second line in the accent),
 * support copy and actions over the hero gradient, with an optional photo and a side `scene`
 * (the home page's feature cards). Exactly one per page: it holds the page's <h1>.
 */
export function Hero({
  id = 'hero',
  eyebrow,
  heading,
  headingAccent,
  support,
  actions,
  image,
  scene,
}: {
  id?: string;
  eyebrow?: ReactNode;
  heading: ReactNode;
  headingAccent?: ReactNode;
  support?: ReactNode;
  actions?: ReactNode;
  image?: HeroImage;
  scene?: ReactNode;
}) {
  const headingId = `${id}-heading`;

  return (
    <section aria-labelledby={headingId} className="relative isolate overflow-hidden bg-hero-gradient text-site-on-solid">
      {image !== undefined ? (
        <img
          className="absolute inset-0 -z-10 size-full object-cover opacity-30"
          src={image.src}
          alt=""
          width={image.width}
          height={image.height}
          decoding="async"
          fetchPriority="high"
        />
      ) : null}

      <div className="mx-auto grid w-[min(100%_-_2.5rem,72rem)] items-center gap-10 py-section lg:grid-cols-2">
        <div className="grid gap-6">
          {eyebrow !== undefined ? <p className="text-label font-semibold uppercase tracking-widest text-site-accent-bright">{eyebrow}</p> : null}
          <h1 id={headingId} className="grid text-display font-extrabold tracking-tight">
            <span>{heading}</span>
            {headingAccent !== undefined ? <span className="text-site-accent-bright">{headingAccent}</span> : null}
          </h1>
          {support !== undefined ? <p className="max-w-xl text-lead text-site-on-solid/85">{support}</p> : null}
          {actions !== undefined ? <div className="flex flex-wrap gap-3">{actions}</div> : null}
        </div>
        {scene !== undefined ? <div aria-hidden="true">{scene}</div> : null}
      </div>
    </section>
  );
}
