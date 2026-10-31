/** Shared list meta — page lists and cursor lists both fit. */
export type ListMeta = {
    per_page: number;
    total: number | null;
    page?: number;
    last_page?: number;
    next_cursor?: string | null;
    prev_cursor?: string | null;
    has_more?: boolean;
};

export type ListResponse<T> = {
    data: T[];
    meta: ListMeta;
};
