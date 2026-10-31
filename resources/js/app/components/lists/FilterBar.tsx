import type { ReactNode } from 'react';
import { Button } from '../ui';

type FilterBarProps = {
    children: ReactNode;
    onApply: () => void;
    onClear?: () => void;
    clearVisible?: boolean;
    busy?: boolean;
};

export function FilterBar({
    children,
    onApply,
    onClear,
    clearVisible = false,
    busy = false,
}: FilterBarProps) {
    return (
        <div className="mb-4 space-y-3">
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">{children}</div>
            <div className="flex flex-wrap gap-2">
                <Button type="button" onClick={onApply} busy={busy} busyLabel="Applying…">
                    Apply
                </Button>
                {clearVisible && onClear ? (
                    <Button type="button" variant="secondary" onClick={onClear}>
                        Clear
                    </Button>
                ) : null}
            </div>
        </div>
    );
}
