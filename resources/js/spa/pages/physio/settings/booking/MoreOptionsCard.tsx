import {
    BookingFields,
    BookingGroup,
    BookingSelect,
    BookingSwitchRow,
    type BookingChoice,
} from "@/components/common/booking-settings/BookingControls";
import {
    BookingDisclosure,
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
    DAILY_CAPS,
    DURATION_PRESETS,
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
        | "buffer_min"
        | "max_upcoming_per_phone"
        | "max_patient_changes";
    label: string;
    base: number[];
    describe: (count: number) => string;
    suffix?: string;
    hint: string;
};

/** Both links open the disclosure before the browser follows the anchor. */
export function OverridesLink({ locations }: { locations?: string[] }) {
    return (
        <a
            className="text-sm font-semibold text-primary underline [overflow-wrap:anywhere] dark:text-primary-ink"
            href="#booking-overrides"
            onClick={() => {
                const trigger = document.querySelector<HTMLButtonElement>("#booking-overrides button[aria-expanded]");
                if (trigger?.getAttribute("aria-expanded") === "false") trigger.click();
                trigger?.focus({ preventScroll: true });
            }}
        >
            {t("physio.settings_booking_tab.overrides")}
            {locations && ` · ${locations.join(t("physio.settings_booking_tab.list_separator"))}`}
        </a>
    );
}

/** Each settings group can be reviewed and edited independently. */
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
    /** A location's own value, or the clinic-wide one (null). */
    const own = (
        location: (typeof offered)[number],
        key:
            | "new_duration_min"
            | "returning_duration_min"
            | "min_notice_hours"
            | "daily_cap",
        label: string,
        emptyLabel: string,
        base: number[],
        describe: (count: number) => string,
    ) => {
        const value = location[key] ?? null;
        const inherited = key === "daily_cap" ? emptyLabel : `${emptyLabel} · ${describe(draft.form[key])}`;

        return (
            <BookingSelect
                id={`booking-${key}-${location.id}`}
                label={label}
                infoLabel={info(label)}
                value={value === null ? "" : String(value)}
                choices={[
                    { value: "", label: inherited },
                    ...choices(base, describe, ...(value === null ? [] : [value])),
                ]}
                onChange={(next) =>
                    onEdit((current) => ({
                        ...current,
                        locations: setLocation(current.locations, location.id, {
                            [key]: next === "" ? null : Number(next),
                        }),
                    }))
                }
            />
        );
    };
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
        <>
            <BookingDisclosure
                title={t("physio.settings_booking_tab.window_title")}
                hint={t("physio.settings_booking_tab.window_summary", {
                    notice: hours(draft.form.min_notice_hours),
                    days: days(draft.form.horizon_days),
                })}
            >
                <p className="text-small text-muted-foreground">{t("physio.settings_booking_tab.window_help")}</p>
                <BookingFields>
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
                </BookingFields>
            </BookingDisclosure>
            <BookingDisclosure
                title={t("physio.settings_booking_tab.changes_title")}
                hint={t(draft.form.cancel_cutoff_hours ? "physio.settings_booking_tab.changes_summary" : "physio.settings_booking_tab.changes_anytime", {
                    cutoff: hours(draft.form.cancel_cutoff_hours),
                    changes: draft.form.max_patient_changes,
                })}
            >
                <BookingFields>
                    {select({
                        key: "cancel_cutoff_hours",
                        label: t("physio.settings_booking_tab.cutoff_label"),
                        base: CANCEL_HOURS,
                        describe: hours,
                        suffix: t("physio.settings_booking_tab.cutoff_suffix"),
                        hint: t("physio.settings_booking_tab.cutoff_hint"),
                    })}
                    {select({
                        key: "max_patient_changes",
                        label: t("physio.settings_booking_tab.changes_label"),
                        base: [0, ...CAPACITIES],
                        describe: plain,
                        hint: t("physio.settings_booking_tab.changes_hint"),
                    })}
                </BookingFields>
            </BookingDisclosure>
            <BookingDisclosure
                title={t("physio.settings_booking_tab.sessions_title")}
                hint={t("physio.settings_booking_tab.limits_summary", {
                    buffer: minutes(draft.form.buffer_min),
                    visits: draft.form.max_upcoming_per_phone,
                })}
            >
                <p className="text-small text-muted-foreground">{t("physio.settings_booking_tab.sessions_help")}</p>
                <BookingFields cols3>
                    {select({
                        key: "buffer_min",
                        label: t("physio.settings_booking_tab.buffer_label"),
                        base: BUFFER_MINUTES,
                        describe: minutes,
                        hint: t("physio.settings_booking_tab.buffer_hint"),
                    })}
                    {select({
                        key: "max_upcoming_per_phone",
                        label: t("physio.settings_booking_tab.upcoming_label"),
                        base: CAPACITIES,
                        describe: plain,
                        hint: t("physio.settings_booking_tab.upcoming_hint"),
                    })}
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
            </BookingDisclosure>
            {offered.length > 0 ? (
                <BookingDisclosure
                    id="booking-overrides"
                    title={t("physio.settings_booking_tab.per_location_title")}
                    hint={offered.map((location) => location.name).join(t("physio.settings_booking_tab.list_separator"))}
                >
                    <p className="text-small text-muted-foreground">{t("physio.settings_booking_tab.per_location_help")}</p>
                    {offered.map((location) => (
                        <BookingGroup
                            key={location.id}
                            label={location.name}
                            infoLabel={info(location.name)}
                            hint={t("physio.settings_booking_tab.per_location_hint")}
                        >
                            {own(location, "new_duration_min", t("physio.settings_booking_tab.location_new_length"), t("physio.settings_booking_tab.same_as_clinic"), DURATION_PRESETS, minutes)}
                            {own(location, "returning_duration_min", t("physio.settings_booking_tab.location_returning_length"), t("physio.settings_booking_tab.same_as_clinic"), DURATION_PRESETS, minutes)}
                            {own(location, "min_notice_hours", t("physio.settings_booking_tab.notice_label"), t("physio.settings_booking_tab.same_as_clinic"), NOTICE_HOURS, hours)}
                            {own(location, "daily_cap", t("physio.settings_booking_tab.daily_cap_label"), t("physio.settings_booking_tab.daily_cap_none"), DAILY_CAPS, plain)}
                        </BookingGroup>
                    ))}
                </BookingDisclosure>
            ) : null}
            <BookingDisclosure
                title={t("physio.settings_booking_tab.emails_title")}
                hint={t(draft.form.notify_email ? "physio.settings_booking_tab.notify_on" : "physio.settings_booking_tab.notify_off")}
            >
                <p className="text-small text-muted-foreground">{t("physio.settings_booking_tab.emails_help")}</p>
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
            </BookingDisclosure>
        </>
    );
}
