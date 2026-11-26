import { useId, type ReactNode } from "react";

/**
 * One number with its label (and an optional muted hint), for a short row of stats. The group is named "label value"
 * (for example "Visits 38"), so a screen reader reads the two together. `value` is text, already formatted.
 */
export function StatTile({
    label,
    value,
    hint,
}: {
    label: string;
    value: ReactNode;
    hint?: ReactNode;
}) {
    const labelId = useId();
    const valueId = useId();

    return (
        <div
            role="group"
            aria-labelledby={`${labelId} ${valueId}`}
            className="flex min-w-0 flex-col gap-0.5 rounded-[0.625rem] border border-border bg-muted px-3 py-2.5"
        >
            <span
                id={valueId}
                className="text-[1.375rem] leading-[1.15] font-semibold text-foreground tabular-nums [overflow-wrap:anywhere]"
            >
                {value}
            </span>
            <span id={labelId} className="text-small text-muted-foreground">
                {label}
            </span>
            {hint !== undefined && hint !== null ? (
                <span className="text-xs leading-[1.35] text-muted-foreground">
                    {hint}
                </span>
            ) : null}
        </div>
    );
}
