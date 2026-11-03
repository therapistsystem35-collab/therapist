import { describe, expect, it } from 'vitest';
import { z } from 'zod';
import { Health } from '../templates/Health';
import { assertRegistries, registries, registryFiles } from './index';
import { defineEntry } from './types';

const entry = defineEntry({ component: Health, schema: z.object({ message: z.string() }), fixture: { message: 'x' } });

describe('registry/index.ts', () => {
    it('the committed registry files have unique names and mail subjects', () => {
        expect(() => assertRegistries(registryFiles, ['mail', '_internal'])).not.toThrow();
    });

    it('rejects a template name registered in two files', () => {
        expect(() => assertRegistries({ marketing: { home: entry }, blog: { home: entry } }, [])).toThrow(
            'Template "home" is registered in both registry/marketing.ts and registry/blog.ts.',
        );
    });

    it('rejects a mail template without a subject', () => {
        expect(() => assertRegistries({ mail: { welcome: entry } }, ['mail'])).toThrow('has no subject');
    });

    it('requires page templates to be named after their file', () => {
        expect(() => assertRegistries({ blog: { article: entry } }, [], ['blog'])).toThrow('must be named "blog.<page>"');
        expect(() => assertRegistries({ blog: { 'blog.article': entry } }, [], ['blog'])).not.toThrow();
    });

    it('serves each track file from the right endpoint only', () => {
        expect(Object.keys(registries.page)).toContain('_health');
        expect(Object.keys(registries.mail)).toContain('_health');
        expect(Object.keys(registries.pdf)).toContain('_health');

        for (const name of Object.keys(registryFiles.mail)) {
            expect(registries.page[name]).toBeUndefined();
        }
        for (const name of Object.keys(registryFiles.print)) {
            expect(registries.page[name]).toBeUndefined();
        }
    });
});
