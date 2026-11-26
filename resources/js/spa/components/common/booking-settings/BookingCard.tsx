import type { ReactNode } from "react";
import { SettingsCard } from "@/components/common/SettingsCard";

/**
 * One full-width card of the Booking tab: the kit SettingsCard, stacked, so it has the same heading, border and shadow as Profile and Practice.
 * `id` is the anchor the page status links to (the card takes focus when the link is followed).
 */
export function BookingCard({
    id,
    title,
    description,
    tip,
    headerActions,
    children,
}: {
    id?: string;
    title: ReactNode;
    description?: ReactNode;
    tip?: ReactNode;
    headerActions?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <div
            id={id}
            tabIndex={id === undefined ? undefined : -1}
            className="min-w-0 scroll-mt-4 outline-none"
        >
            <SettingsCard
                title={title}
                description={description}
                tip={tip}
                headerActions={headerActions}
                layout="stacked"
            >
                {children}
            </SettingsCard>
        </div>
    );
}

/** A muted line (an empty list, a reason). */
export function BookingNote({ children }: { children?: ReactNode }) {
    return (
        <p className="text-small leading-[1.45] text-muted-foreground">
            {children}
        </p>
    );
}

/** An inline error under a control. */
export function BookingError({ children }: { children?: ReactNode }) {
    return (
        <p role="alert" className="text-small text-destructive">
            {children}
        </p>
    );
}
