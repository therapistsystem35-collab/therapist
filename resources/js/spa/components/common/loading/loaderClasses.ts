/*
 * Class strings of the page loader and the brand mark (CssGate, ContentLoader, BrandMark). They were page-loader.css; the
 * critical documents/critical/css-gate.css repeats the loader for the first paint, in the `tl-critical` layer, so these
 * utilities win wherever both apply. The brand mark's width and logo come from custom properties BrandMark sets inline.
 * `is-active` and `is-leaving` stay as state hooks: React sets them and boot.ts's 4 s fallback removes them.
 */

/** Fade between hidden and shown; the dark theme uses the --tl-page-loader-dark surface. */
const LOADER =
  'm-0 box-border flex items-center justify-center bg-background p-[1.5rem] text-primary opacity-0 invisible pointer-events-none [transition:opacity_0.18s_ease,visibility_0.18s_ease] motion-reduce:[transition:none] dark:bg-tl-page-loader-dark [&.is-active]:visible [&.is-active]:opacity-100 [&.is-active]:pointer-events-auto [&.is-leaving]:invisible! [&.is-leaving]:opacity-0! [&.is-leaving]:pointer-events-none!';

/** The first-paint gate: over the whole viewport, and shown while `html.tl-css-pending` is set (the CSS gate frame). */
export const GATE =
  `fixed inset-0 z-[100000] ${LOADER} [html.tl-css-pending_&]:visible [html.tl-css-pending_&]:opacity-100 [html.tl-css-pending_&]:pointer-events-auto`;

/** The route loader: over the shell body only (the parent is `relative`). */
export const ROUTE_LOADER = `absolute inset-0 z-20 ${LOADER}`;

export const LOADER_INNER = 'flex flex-col items-center justify-center gap-[1rem]';

/** Visually hidden label (clip, not the kit's sr-only, to keep the exact old box). */
export const LOADER_LABEL = 'absolute size-px -m-px overflow-hidden border-0 p-0 whitespace-nowrap [clip:rect(0,0,0,0)]';

export const BRAND_MARK = 'inline-flex items-center justify-center align-middle leading-[0]';

/** The faded logo behind the wipe is the frame's ::before, drawn from the same cached image. */
export const BRAND_MARK_FRAME =
  "relative aspect-[1400/371] w-(--tl-brand-mark-width) overflow-hidden before:pointer-events-none before:absolute before:inset-0 before:bg-(image:--tl-brand-mark-src) before:bg-contain before:bg-center before:bg-no-repeat before:opacity-[0.14] before:content-[''] motion-reduce:before:opacity-0";

export const BRAND_MARK_IMAGE =
  'pointer-events-none absolute inset-0 block size-full max-w-none object-contain object-center opacity-100 select-none [clip-path:inset(0_100%_0_0)] animate-[tl-brand-mark-wipe_2.1s_ease-in-out_infinite] motion-reduce:animate-none motion-reduce:[clip-path:inset(0_0_0_0)]';
