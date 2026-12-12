import {
    BookingFields,
    BookingGroup,
    BookingNumber,
    BookingSelect,
    BookingSwitchRow,
    type BookingChoice,
} from "@/components/common/booking-settings/BookingControls";
import {
    BookingDisclosure,
    BookingSubsection,
} from "@/components/common/booking-settings/BookingTimeOff";
import { t, tChoice } from "@/lib/i18n/t";
import type {
    BookingSettingsForm,
    BookingSettingsPayload,
} from "../../../../lib/api/physio/settings";
import {
    BUFFER_MINUTES,
    CANCEL_HOURS,
    CAPACITIES,
    HORIZON_DAYS,
    NOTICE_HOURS,
    serverLocationAt,
    setLocation,
    withExtras,
    type BookingDraft,
} from "./logic";

const hours = (count: number) =>
    tChoice("physio.settings_booking_tab.value_hours", count, { count });
const days = (count: number) =>
    tChoice("physio.settings_booking_tab.value_days", count, { count });
const minutes = (count: number) =>
    count === 0
        ? t("physio.settings_booking_tab.value_none")
        : t("physio.settings_booking_tab.value_minutes", { count });
const plain = (count: number) => String(count);

type Setting = {
    key:
        | "min_notice_hours"
        | "horizon_days"
        | "cancel_cutoff_hours"
        | "buffer_min";
    label: string;
    base: number[];
    describe: (count: number) => string;
    suffix?: string;
    hint: string;
};

/** "More options": a card that starts closed, with the booking window, the session rules and the email switch. */
export function MoreOptionsCard({
    draft,
    server,
    onForm,
    onEdit,
}: {
    draft: BookingDraft;
    server: BookingSettingsPayload;
    onForm: (patch: Partial<BookingSettingsForm>) => void;
    onEdit: (change: (current: BookingDraft) => BookingDraft) => void;
}) {
    const info = (label: string) =>
        t("physio.settings_booking_tab.info_label", { label });
    const choices = (
        base: number[],
        describe: (count: number) => string,
        ...current: number[]
    ): BookingChoice[] =>
        withExtras(base, ...current).map((value) => ({
            value: String(value),
            label: describe(value),
        }));
    const select = ({ key, label, base, describe, suffix, hint }: Setting) => (
        <BookingSelect
            key={key}
            id={`booking-${key}`}
            label={label}
            hint={hint}
            infoLabel={info(label)}
            suffix={suffix}
            value={String(draft.form[key])}
            choices={choices(base, describe, draft.form[key], server.form[key])}
            onChange={(value) => onForm({ [key]: Number(value) })}
        />
    );
    const offered = draft.locations.filter((location) => location.offered);
    const capacity = (
        location: (typeof offered)[number],
        label: string,
        hint?: string,
    ) => (
        <BookingSelect
            key={location.id}
            id={`booking-capacity-${location.id}`}
            label={label}
            hint={hint}
            infoLabel={info(label)}
            value={String(location.capacity)}
            choices={choices(
                CAPACITIES,
                plain,
                location.capacity,
                serverLocationAt(draft, server, location)
                    ?.capacity ?? location.capacity,
            )}
            onChange={(value) =>
                onEdit((current) => ({
                    ...current,
                    locations: setLocation(current.locations, location.id, {
                        capacity: Number(value),
                    }),
                }))
            }
        />
    );

    return (
        <BookingDisclosure
            title={t("physio.settings_booking_tab.more_options")}
            hint={t("physio.settings_booking_tab.more_hint")}
        >
            <BookingSubsection
                title={t("physio.settings_booking_tab.window_title")}
                help={t("physio.settings_booking_tab.window_help")}
            >
                <BookingFields cols3>
                    {select({
                        key: "min_notice_hours",
                        label: t("physio.settings_booking_tab.notice_label"),
                        base: NOTICE_HOURS,
                        describe: hours,
                        suffix: t("physio.settings_booking_tab.notice_suffix"),
                        hint: t("physio.settings_booking_tab.notice_hint"),
                    })}
                    {select({
                        key: "horizon_days",
                        label: t("physio.settings_booking_tab.horizon_label"),
                        base: HORIZON_DAYS,
                        describe: days,
                        suffix: t("physio.settings_booking_tab.horizon_suffix"),
                        hint: t("physio.settings_booking_tab.horizon_hint"),
                    })}
                    {select({
                        key: "cancel_cutoff_hours",
                        label: t("physio.settings_booking_tab.cutoff_label"),
                        base: CANCEL_HOURS,
                        describe: hours,
                        suffix: t("physio.settings_booking_tab.cutoff_suffix"),
                        hint: t("physio.settings_booking_tab.cutoff_hint"),
                    })}
                </BookingFields>
            </BookingSubsection>
            <BookingSubsection
                title={t("physio.settings_booking_tab.sessions_title")}
                help={t("physio.settings_booking_tab.sessions_help")}
            >
                <BookingFields cols3>
                    {select({
                        key: "buffer_min",
                        label: t("physio.settings_booking_tab.buffer_label"),
                        base: BUFFER_MINUTES,
                        describe: minutes,
                        hint: t("physio.settings_booking_tab.buffer_hint"),
                    })}
                    <BookingNumber
                        id="booking-max_upcoming_per_phone"
                        label={t("physio.settings_booking_tab.upcoming_label")}
                        hint={t("physio.settings_booking_tab.upcoming_hint")}
                        infoLabel={info(
                            t("physio.settings_booking_tab.upcoming_label"),
                        )}
                        min={1}
                        max={10}
                        value={draft.form.max_upcoming_per_phone}
                        onChange={(value) =>
                            onForm({ max_upcoming_per_phone: value })
                        }
                    />
                    {offered.length > 1 ? (
                        <BookingGroup
                            label={t(
                                "physio.settings_booking_tab.capacity_label",
                            )}
                            hint={t(
                                "physio.settings_booking_tab.capacity_hint",
                            )}
                            infoLabel={info(
                                t("physio.settings_booking_tab.capacity_label"),
                            )}
                        >
                            {offered.map((location) =>
                                capacity(location, location.name),
                            )}
                        </BookingGroup>
                    ) : (
                        offered.map((location) =>
                            capacity(
                                location,
                                t("physio.settings_booking_tab.capacity_label"),
                                t("physio.settings_booking_tab.capacity_hint"),
                            ),
                        )
                    )}
                </BookingFields>
            </BookingSubsection>
            <BookingSubsection
                title={t("physio.settings_booking_tab.emails_title")}
                help={t("physio.settings_booking_tab.emails_help")}
            >
                <BookingSwitchRow
                    id="booking-notify-email"
                    label={t("physio.settings_booking_tab.notify_label")}
                    hint={t("physio.settings_booking_tab.notify_info")}
                    infoLabel={info(
                        t("physio.settings_booking_tab.notify_label"),
                    )}
                    checked={draft.form.notify_email}
                    onChange={(notify_email) => onForm({ notify_email })}
                />
            </BookingSubsection>
        </BookingDisclosure>
    );
}
