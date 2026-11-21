/**
 * The registry files that hold page templates. A page template's name starts with its
 * file (`marketing.home`, `blog.article`, `errors.404`).
 */
export const PAGE_FILES = ['marketing', 'blog', 'errors'] as const;

export type PageFile = (typeof PAGE_FILES)[number];

export function pageFileOf(template: string): PageFile | null {
    const prefix = template.split('.', 1)[0];

    return (PAGE_FILES as readonly string[]).includes(prefix) && template.length > prefix.length + 1 ? (prefix as PageFile) : null;
}
