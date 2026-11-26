import { useState } from "react";
import {
    BookingCard,
    BookingNote,
} from "@/components/common/booking-settings/BookingCard";
import { BookingInfo } from "@/components/common/booking-settings/BookingInfo";
import { BookingQuietButton } from "@/components/common/booking-settings/BookingQuietButton";
import { ConfirmModal } from "@/components/common/modal/ConfirmModal";
import { Text } from "@/components/common/Text";
import { t } from "@/lib/i18n/t";
import {
    useUnblockBookingNumber,
    type BookingBlockedNumber,
} from "../../../../lib/api/physio/settings";

const key = (name: string) => `physio.settings_booking_tab.${name}`;

/** "Blocked numbers": the phones the therapist blocked from online booking, each with Unblock. Minimal on purpose. */
export function BlockedNumbersCard({
    numbers,
}: {
    numbers: BookingBlockedNumber[];
}) {
    const [unblocking, setUnblocking] = useState<BookingBlockedNumber | null>(
        null,
    );
    const unblock = useUnblockBookingNumber();
    const label = (row: BookingBlockedNumber) =>
        t(key("blocked_number_label"), { hint: row.hint || "…" });

    return (
        <BookingCard
            title={t(key("blocked_numbers"))}
            tip={
                <BookingInfo
                    label={t(key("info_label"), {
                        label: t(key("blocked_numbers")),
                    })}
                >
                    {t(key("blocked_numbers_info"))}
                </BookingInfo>
            }
        >
            {numbers.length === 0 ? (
                <BookingNote>{t(key("no_blocked_numbers"))}</BookingNote>
            ) : (
                <ul
                    aria-label={t(key("blocked_numbers"))}
                    className="m-0 flex list-none flex-col gap-2 p-0"
                >
                    {numbers.map((row) => (
                        <li
                            key={row.id}
                            className="flex flex-wrap items-center justify-between gap-2"
                        >
                            <span>
                                {label(row)} · {row.blocked_on}
                            </span>
                            <BookingQuietButton
                                disabled={unblock.isPending}
                                aria-label={t(key("unblock_label"), {
                                    number: label(row),
                                })}
                                onClick={() => setUnblocking(row)}
                            >
                                {t(key("unblock"))}
                            </BookingQuietButton>
                        </li>
                    ))}
                </ul>
            )}

            <ConfirmModal
                title={t(key("unblock_title"))}
                subtitle={t(key("unblock_subtitle"))}
                dialogId="booking-number-unblock"
                open={unblocking !== null}
                locked={unblock.isPending}
                onClose={() => setUnblocking(null)}
                onConfirm={() => {
                    if (unblocking)
                        unblock.mutate(unblocking.id, {
                            onSuccess: () => setUnblocking(null),
                        });
                }}
                confirmLabel={t(key("unblock"))}
                cancelLabel={t(key("keep_blocked"))}
                busy={unblock.isPending}
                busyLabel={t(key("unblocking"))}
            >
                <Text weight="semibold">
                    {unblocking ? label(unblocking) : ""}
                </Text>
            </ConfirmModal>
        </BookingCard>
    );
}
