import { Button } from '../ui';
import type { ListMeta } from '../../lib/lists/types';

type ListPagerProps = {
    meta: ListMeta | undefined;
    rowCount: number;
    noun: string;
    busy?: boolean;
    onPrev: () => void;
    onNext: () => void;
};

export function ListPager({ meta, rowCount, noun, busy = false, onPrev, onNext }: ListPagerProps) {
    const total = meta?.total;
    const totalLabel = total == null ? rowCount : total;
    const pageMode = meta?.page != null && meta?.last_page != null;
    const canPrev = pageMode
        ? (meta?.page ?? 1) > 1
        : Boolean(meta?.prev_cursor);
    const canNext = pageMode
        ? (meta?.page ?? 1) < (meta?.last_page ?? 1)
        : Boolean(meta?.next_cursor);

    return (
        <div className="flex items-center justify-between gap-3 border-t border-zinc-200 px-3 py-2 text-xs text-zinc-500">
            <span>
                {totalLabel} {noun}
                {totalLabel === 1 ? '' : 's'}
                {pageMode ? ` · page ${meta?.page} of ${meta?.last_page}` : null}
            </span>
            <div className="flex gap-2">
                <Button variant="secondary" disabled={!canPrev || busy} onClick={onPrev}>
                    Previous
                </Button>
                <Button variant="secondary" disabled={!canNext || busy} onClick={onNext}>
                    Next
                </Button>
            </div>
        </div>
    );
}
