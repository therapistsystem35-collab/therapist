import { useId, type ReactNode } from "react";

export type StatTileTone = "neutral" | "info" | "success" | "primary";

/** Container and value classes per tone; the label and hint stay muted in every tone for contrast. */
const TONE: Record<StatTileTone, { container: string; value: string }> = {
    neutral: { container: "border-border bg-muted", value: "text-foreground" },
    info: {
        container: "border-info/20 bg-info/10",
        value: "text-info-soft-foreground",
    },
    success: {
        container: "border-success/20 bg-success/10",
        value: "text-success-soft-foreground",
    },
    primary: {
        container: "border-primary/20 bg-primary-soft",
        value: "text-primary",
    },
};

/**
 * One number with its label (and an optional muted hint), for a short row of stats. The group is named "label value"
 * (for example "Visits 38"), so a screen reader reads the two together. `value` is text, already formatted.
 */
export function StatTile({
    label,
    value,
    hint,
    tone = "neutral",
}: {
    label: string;
    value: ReactNode;
    hint?: ReactNode;
    tone?: StatTileTone;
}) {
    const labelId = useId();
    const valueId = useId();

    return (
        <div
            role="group"
            aria-labelledby={`${labelId} ${valueId}`}
            className={`flex min-w-0 flex-col gap-0.5 rounded-[0.625rem] border px-3 py-2.5 ${TONE[tone].container}`}
        >
            <span
                id={valueId}
                className={`text-[1.375rem] leading-[1.15] font-semibold tabular-nums [overflow-wrap:anywhere] ${TONE[tone].value}`}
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
