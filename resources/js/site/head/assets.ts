/** Vite input paths of the site pages (vite.config.js lists every one). SiteDocument turns them into tags. */
export type SiteAssets = { css: string; js: string[] };

const css = (name: string): string => `resources/js/spa/styles/site/${name}.css`;

const js = (name: string): string => `resources/js/site/enhance/${name}.ts`;

export const SITE_ASSETS = {
  home: { css: css('home'), js: [js('nav'), js('home')] },
  about: { css: css('about'), js: [js('nav'), js('about')] },
  policies: { css: css('policies'), js: [js('nav')] },
  contact: { css: css('contact'), js: [js('nav'), js('contact')] },
  blog: { css: css('blog'), js: [js('nav'), js('blog')] },
  /** Every error page but the 404. */
  errors: { css: css('errors'), js: [] },
  /** The 404: production's standalone page with the spine puzzle (no nav). */
  notFound: { css: css('not-found'), js: [js('not-found')] },
} satisfies Record<string, SiteAssets>;
