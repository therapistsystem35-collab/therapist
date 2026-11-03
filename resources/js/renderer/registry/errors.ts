import { z } from 'zod';
import { ERROR_CODES, errorPageSchema, guestErrorProps, type ErrorCode, type ErrorPageProps } from '@site/errors/schema';
import { ErrorPage } from '@site/pages/ErrorPage';
import { defineEntry, type Registry } from './types';

/**
 * Prerendered at build to public/build/errors/{code}.html with no script and the CSS inlined:
 * nginx serves them while PHP is down, Laravel for its own 5xx and maintenance mode.
 */
const STATIC_CODES: readonly ErrorCode[] = ['500', '502', '503'];

/** Track D: one page template per HTTP status, `errors.{code}`. */
export const registry: Registry = Object.fromEntries(
    ERROR_CODES.map((code) => {
        const schema = errorPageSchema.extend({ code: z.literal(code) }) as z.ZodType<ErrorPageProps>;
        const prerendered = STATIC_CODES.includes(code);

        return [
            `errors.${code}`,
            defineEntry<ErrorPageProps>({
                component: ErrorPage,
                schema,
                fixture: guestErrorProps(code),
                ...(prerendered
                    ? {
                        static: true,
                        locales: ['en'],
                        output: () => `errors/${code}`,
                        hydrate: false,
                        staticProps: () => guestErrorProps(code),
                    }
                    : {}),
            }),
        ];
    }),
);
