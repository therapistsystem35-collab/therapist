import type { AnyRegistryEntry } from './types';

/**
 * The registry files that hold page templates. A page template's name starts with its
 * file (`marketing.home`, `blog.article`, `errors.404`), so the browser loads only that
 * track's chunk to hydrate it (site/entry-client.tsx).
 */
export const PAGE_FILES = ['marketing', 'blog', 'errors'] as const;

export type PageFile = (typeof PAGE_FILES)[number];

export function pageFileOf(template: string): PageFile | null {
    const prefix = template.split('.', 1)[0];

    return (PAGE_FILES as readonly string[]).includes(prefix) && template.length > prefix.length + 1 ? (prefix as PageFile) : null;
}

/** Translation groups the browser needs before it hydrates a page. */
export function pageGroups(template: string, entry: Pick<AnyRegistryEntry, 'groups'>): string[] {
    if (entry.groups !== undefined) {
        return entry.groups;
    }

    const file = pageFileOf(template);

    return file === null ? ['site'] : ['site', file];
}
