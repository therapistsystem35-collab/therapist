import { useState } from "react";
import type { BookingSettingsPayload } from "../../../../lib/api/physio/settings";
import { pickDraft, snapshot, type BookingDraft } from "./logic";

/**
 * The tab's working copy of the server's form, places and hours. It is re-seeded from the server only while it has no
 * edits, so a write that refreshes the server copy (time off, a new link) never wipes what the user typed.
 */
export function useBookingDraft(server: BookingSettingsPayload | undefined) {
    const [draft, setDraft] = useState<BookingDraft | null>(null);
    const [seen, setSeen] = useState<BookingSettingsPayload | undefined>(
        undefined,
    );
    const dirty =
        draft !== null &&
        server !== undefined &&
        snapshot(draft) !== snapshot(pickDraft(server));

    if (server !== seen) {
        // Compare to the previous response first. A changed server value alone is not a local edit.
        const wasClean = !seen || !draft || snapshot(draft) === snapshot(pickDraft(seen));
        setSeen(server);
        if (server !== undefined && (wasClean || !dirty)) setDraft(pickDraft(server));
    }

    return {
        draft,
        dirty,
        edit: (change: (current: BookingDraft) => BookingDraft) =>
            setDraft((current) =>
                current === null ? current : change(current),
            ),
        discard: () => {
            if (server !== undefined) setDraft(pickDraft(server));
        },
    };
}
