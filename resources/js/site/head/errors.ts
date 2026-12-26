import { createTranslator } from '@/lib/i18n/translator';
import { fullCatalog } from '@/lib/i18n/server';
import type { RenderContextValue } from '@renderer/render/context';
import type { HeadTag } from '@renderer/render/head';
import { ERROR_KEYS, type ErrorPageProps } from '@site/errors/schema';
import type { NotFoundPageProps } from '@site/errors/notFound/schema';
import { ASSETS, favicons, meta } from './tags';

/**
 * The head of an error page, in the order of production's 404 (prod-head/404): robots, favicons, assets, title.
 * The viewport is the 404's too (`viewport-fit=cover`).
 */
export function errorsHead(props: ErrorPageProps, ctx: RenderContextValue): HeadTag[] {
  const { t } = createTranslator(ctx.locale, fullCatalog(ctx.locale));
  const heading = t(`errors.pages.${ERROR_KEYS[props.code]}.heading`);

  return [
    meta({ charset: 'utf-8' }),
    meta({ name: 'viewport', content: 'width=device-width, initial-scale=1.0, viewport-fit=cover' }),
    meta({ name: 'robots', content: 'noindex' }),
    ...favicons(props.icons ?? ''),
    ASSETS,
    { type: 'title', text: t('errors.page_title', { code: props.code, heading, app: props.appName }) },
  ];
}

/**
 * The head of the 404, in the order of production's (prod-head/404.head.html): charset, viewport (`viewport-fit=cover`), robots,
 * favicons, assets (production's manrope.css, errors-404.css and deferred script), title. The title is English in both languages.
 */
export function notFoundHead(props: NotFoundPageProps, ctx: RenderContextValue): HeadTag[] {
  const { t } = createTranslator(ctx.locale, fullCatalog(ctx.locale));

  return [
    meta({ charset: 'utf-8' }),
    meta({ name: 'viewport', content: 'width=device-width, initial-scale=1.0, viewport-fit=cover' }),
    meta({ name: 'robots', content: 'noindex' }),
    ...favicons(props.icons ?? ''),
    ASSETS,
    { type: 'title', text: t('errors.not_found.title', { app: props.appName }) },
  ];
}
