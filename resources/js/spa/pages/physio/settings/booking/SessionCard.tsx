import { BookingCard } from "@/components/common/booking-settings/BookingCard";
import { BookingDuration } from "@/components/common/booking-settings/BookingControls";
import { t } from "@/lib/i18n/t";
import type { BookingSettingsForm } from "../../../../lib/api/physio/settings";
import { DURATION_PRESETS, type BookingDraft } from "./logic";

/** "Session length" for new and returning patients: pills, and Custom. */
export function SessionCard({
    draft,
    onForm,
}: {
    draft: BookingDraft;
    onForm: (patch: Partial<BookingSettingsForm>) => void;
}) {
    const fields = [
        ["new_duration_min", t("physio.settings_booking_tab.new_patients")],
        [
            "returning_duration_min",
            t("physio.settings_booking_tab.returning_patients"),
        ],
    ] as const;

    const custom = draft.locations.filter((location) => location.offered &&
        (location.new_duration_min != null || location.returning_duration_min != null));

    return (
        <BookingCard title={t("physio.settings_booking_tab.length_title")}>
            <div className="grid grid-cols-1 gap-4">
                {fields.map(([key, label]) => (
                    <BookingDuration
                        key={key}
                        id={`booking-${key}`}
                        label={label}
                        value={draft.form[key]}
                        presets={DURATION_PRESETS}
                        unit={t("physio.settings_booking_tab.minutes_unit")}
                        customLabel={t("physio.settings_booking_tab.custom")}
                        minutesLabel={t("physio.settings_booking_tab.minutes")}
                        rangeHint={t(
                            "physio.settings_booking_tab.length_range",
                        )}
                        lessLabel={t(
                            "physio.settings_booking_tab.less_minutes",
                        )}
                        moreLabel={t(
                            "physio.settings_booking_tab.more_minutes",
                        )}
                        inputLabel={t(
                            "physio.settings_booking_tab.length_input_label",
                            { label },
                        )}
                        onChange={(value) => onForm({ [key]: value })}
                    />
                ))}
            </div>
            {custom.length ? (
                <a className="text-sm font-semibold text-primary underline" href="#booking-overrides">
                    {t("physio.settings_booking_tab.overrides")} · {custom.map((location) => location.name).join(t("physio.settings_booking_tab.list_separator"))}
                </a>
            ) : null}
        </BookingCard>
    );
}
