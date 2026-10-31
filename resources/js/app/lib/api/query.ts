/** Build a query string from a flat params object (skips empty / `all`). */
export function buildListQuery(
    params: Record<string, string | number | boolean | null | undefined>,
): string {
    const search = new URLSearchParams();

    for (const [key, value] of Object.entries(params)) {
        if (value === undefined || value === null || value === '' || value === 'all') {
            continue;
        }

        if (typeof value === 'boolean') {
            search.set(key, value ? '1' : '0');
            continue;
        }

        if (typeof value === 'number' && value <= 0 && key === 'page') {
            continue;
        }

        if (typeof value === 'number' && key === 'page' && value <= 1) {
            continue;
        }

        search.set(key, String(value));
    }

    const qs = search.toString();

    return qs ? `?${qs}` : '';
}
