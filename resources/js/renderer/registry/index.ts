import { registry as internal } from './_internal';
import { registry as blog } from './blog';
import { registry as errors } from './errors';
import { registry as mail } from './mail';
import { registry as marketing } from './marketing';
import { registry as print } from './print';
import type { Registry, RenderKind } from './types';

/** Each track's registry file, by file name. */
export const registryFiles: Record<string, Registry> = { marketing, blog, errors, mail, print, _internal: internal };

/** Throws when two files register the same template name, or a mail entry has no subject. */
export function assertRegistries(files: Record<string, Registry>, mailFiles: readonly string[]): void {
    const owner = new Map<string, string>();

    for (const [file, entries] of Object.entries(files)) {
        for (const [name, entry] of Object.entries(entries)) {
            const first = owner.get(name);
            if (first !== undefined) {
                throw new Error(`Template "${name}" is registered in both registry/${first}.ts and registry/${file}.ts.`);
            }
            owner.set(name, file);

            if (mailFiles.includes(file) && entry.subject === undefined) {
                throw new Error(`Mail template "${name}" in registry/${file}.ts has no subject.`);
            }
        }
    }
}

assertRegistries(registryFiles, ['mail', '_internal']);

/** What each endpoint may render. */
export const registries: Record<RenderKind, Registry> = {
    page: { ...marketing, ...blog, ...errors, ...internal },
    mail: { ...mail, ...internal },
    pdf: { ...print, ...internal },
};
