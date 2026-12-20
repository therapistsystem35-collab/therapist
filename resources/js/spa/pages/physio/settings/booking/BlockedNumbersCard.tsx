import {
    BookingCard,
    BookingNote,
} from "@/components/common/booking-settings/BookingCard";
import { BookingInfo } from "@/components/common/booking-settings/BookingInfo";
import { PlainList } from "@/components/common/layout/layout";
import { t } from "@/lib/i18n/t";
import { type BookingBlockedNumber } from "../../../../lib/api/physio/settings";

const key = (name: string) => `physio.settings_booking_tab.${name}`;

/** "Blocked numbers": read only. Only the platform administrator blocks and unblocks. */
export function BlockedNumbersCard({
    numbers,
}: {
    numbers: BookingBlockedNumber[];
}) {
    return (
        <BookingCard
            id="booking-blocked-numbers"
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
            <BookingNote>{t(key("block_contact_admin"))}</BookingNote>
            {numbers.length === 0 ? (
                <BookingNote>{t(key("no_blocked_numbers"))}</BookingNote>
            ) : (
                <PlainList label={t(key("blocked_numbers"))}>
                    {numbers.map((row) => (
                        <li key={row.id}>
                            {t(key("blocked_number_label"), {
                                hint: row.hint || "…",
                            })}{" "}
                            · {row.blocked_on}
                            {row.everyone ? ` · ${t(key("blocked_everyone"))}` : ""}
                        </li>
                    ))}
                </PlainList>
            )}
        </BookingCard>
    );
}
