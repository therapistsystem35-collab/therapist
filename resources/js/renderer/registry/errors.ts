import { z } from 'zod';
import { ERROR_CODES, errorPageSchema, guestErrorProps, type ErrorCode, type ErrorPageProps } from '@site/errors/schema';
import { guestNotFoundProps, notFoundPageSchema, type NotFoundPageProps } from '@site/errors/notFound/schema';
import { NotFoundPage } from '@site/errors/notFound/NotFoundPage';
import { SITE_ASSETS } from '@site/head/assets';
import { errorsHead, notFoundHead } from '@site/head/errors';
import { ErrorPage } from '@site/pages/ErrorPage';
import { defineEntry, type Registry } from './types';

/**
 * Prerendered at build to public/build/errors/{code}.html with no script and the CSS inlined:
 * nginx serves them while PHP is down, Laravel (as they are) for its own 5xx and maintenance mode.
 */
const STATIC_CODES: readonly ErrorCode[] = ['500', '502', '503'];

/** The 404 is production's standalone page (no nav, English in both languages, no `dir`), prerendered too (guest props). */
const notFound = defineEntry<NotFoundPageProps>({
    component: NotFoundPage,
    schema: notFoundPageSchema,
    fixture: guestNotFoundProps(),
    head: notFoundHead,
    assets: SITE_ASSETS.notFound,
    document: { htmlDir: false, bodyClass: 'nf-body' },
    static: true,
    staticProps: guestNotFoundProps,
});

/** One page template per HTTP status, `errors.{code}`. */
export const registry: Registry = Object.fromEntries([
    ['errors.404', notFound],
    ...ERROR_CODES.map((code) => {
        const schema = errorPageSchema.extend({ code: z.literal(code) }) as z.ZodType<ErrorPageProps>;
        const prerendered = STATIC_CODES.includes(code);

        return [
            `errors.${code}`,
            defineEntry<ErrorPageProps>({
                component: ErrorPage,
                schema,
                fixture: guestErrorProps(code),
                head: errorsHead,
                assets: SITE_ASSETS.errors,
                ...(prerendered
                    ? {
                        static: true,
                        staticProps: () => guestErrorProps(code),
                    }
                    : {}),
            }),
        ];
    }),
]);
