import type { ReactNode } from "react";
import { Button } from "@/components/common/Button";
import { useT } from "@/lib/i18n/I18nProvider";
import { BOOKING_BTN } from "./classes";

/**
 * The floating save card of the Booking tab (Filament .bkset__savebar): pinned 0.75rem above the bottom of the page area, a
 * 0.875rem radius and a deep shadow, an amber dot and "You have unsaved changes." on the start side, Discard and Save on the end.
 * On a phone the buttons take their own row.
 */
export function BookingSaveBar({
    id,
    message,
    error = false,
    busy,
    busyLabel,
    saveLabel,
    cancelLabel,
    onSave,
    onCancel,
}: {
    id: string;
    message: ReactNode;
    /** The message is a problem, not the plain note: no dot. */
    error?: boolean;
    busy: boolean;
    busyLabel: ReactNode;
    saveLabel: ReactNode;
    cancelLabel: ReactNode;
    onSave: () => void;
    onCancel: () => void;
}) {
    const { t } = useT();

    return (
        <section
            id={id}
            aria-label={t("kit.sticky_save_bar.label")}
            className="sticky bottom-3 z-30 flex flex-wrap items-center justify-between gap-3 rounded-[0.875rem] border border-border bg-card py-2.5 ps-4 pe-3 shadow-[0_12px_32px_rgba(15,23,42,0.16)] max-md:bottom-[calc(var(--shell-bottom-nav-h,4rem)+env(safe-area-inset-bottom)+0.5rem)] max-[480px]:gap-y-3"
        >
            <div className="min-w-0 flex-[1_1_12rem]">
                <p className="flex items-center gap-2 text-sm font-medium text-foreground">
                    {error ? null : (
                        <span
                            aria-hidden="true"
                            className="size-2 shrink-0 rounded-full bg-[#d99a06]"
                        />
                    )}
                    {message}
                </p>
            </div>
            <div className="flex flex-wrap gap-2 max-[480px]:flex-[1_1_100%] max-[480px]:[&>*]:flex-1">
                <Button
                    variant="secondary"
                    disabled={busy}
                    onClick={onCancel}
                    faceClassName={`${BOOKING_BTN} max-sm:px-3 border border-control-border bg-card text-control-foreground shadow-none hover:bg-muted`}
                >
                    {cancelLabel}
                </Button>
                <Button
                    variant="primary"
                    busy={busy}
                    busyLabel={busyLabel}
                    onClick={onSave}
                    faceClassName={`${BOOKING_BTN} max-sm:px-3 border border-primary`}
                >
                    {saveLabel}
                </Button>
            </div>
        </section>
    );
}
