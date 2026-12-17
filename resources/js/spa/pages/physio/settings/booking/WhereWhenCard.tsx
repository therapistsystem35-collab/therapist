import { useState } from "react";
import { useSearchParams } from "react-router-dom";
import {
    BookingCard,
    BookingError,
} from "@/components/common/booking-settings/BookingCard";
import { BookingInlineSwitch } from "@/components/common/booking-settings/BookingControls";
import {
    BookingAddHours,
    BookingDayPill,
    BookingDayPills,
    BookingDayRow,
    BookingLocation,
    BookingRange,
    BookingTimezone,
} from "@/components/common/booking-settings/BookingHours";
import { BookingInfo } from "@/components/common/booking-settings/BookingInfo";
import {
    BOOKING_BTN,
    BOOKING_BTN_QUIET,
    BOOKING_BTN_SMALL,
} from "@/components/common/booking-settings/classes";
import { Button } from "@/components/common/Button";
import {
    DropdownMenu,
    DropdownMenuItem,
} from "@/components/common/DropdownMenu";
import { EmptyState } from "@/components/common/EmptyState";
import {
    ChevronDownIcon,
    ChevronUpIcon,
    Icon,
    MapPinIcon,
    ZapIcon,
} from "@/components/common/icons";
import { useLocale } from "@/lib/i18n/I18nProvider";
import { t } from "@/lib/i18n/t";
import { whenText } from "./TimeOffCard";
import type { BookingHourRange, BookingSettingsPayload } from "../../../../lib/api/physio/settings";
import {
    blockWhen,
    serverLocationAt,
    copyToAllDays,
    copyWeekFrom,
    MAX_RANGES_PER_DAY,
    needsAttention,
    nextFreeRange,
    rangeProblem,
    setDay,
    setLocation,
    setWeek,
    shortDayName,
    weekSummary,
    weekdayPreset,
    WEEKDAY_ORDER,
    type BookingDraft,
} from "./logic";

const problemKey = {
    both: "range_both",
    order: "range_order",
    overlap: "range_overlap",
} as const;

/** "Where and when": each place with its offered switch, Quick fill and, when offered, its week of hours. */
export function WhereWhenCard({
    draft,
    server,
    onTimeOff,
    timezone,
    onEdit,
}: {
    draft: BookingDraft;
    server: BookingSettingsPayload;
    onTimeOff: (locationId: string) => void;
    timezone: string | undefined;
    onEdit: (change: (current: BookingDraft) => BookingDraft) => void;
}) {
    const [, setParams] = useSearchParams();
    const [dayErrors, setDayErrors] = useState<Record<string, string>>({});
    const { locale } = useLocale();
    // A place starts open when it is offered and has no hours yet or a broken range; the rest start as one line.
    const [editing, setEditing] = useState<Record<string, boolean>>(() =>
        Object.fromEntries(
            draft.locations.map((location) => [
                location.id,
                needsAttention(draft, location.id),
            ]),
        ),
    );
    const dayName = (day: string) =>
        t(`physio.settings_booking_tab.day_${day}`);
    const hasProblems = (id: string) =>
        Object.values(draft.hours[id] ?? {}).some((day) =>
            day.some((_, index) => rangeProblem(day, index) !== null),
        );
    const summaryLabels = {
        dayName: (day: string) => shortDayName(day, locale),
        dayRange: (from: string, to: string) =>
            t("physio.settings_booking_tab.range_to", { from, to }),
        timeRange: (from: string, to: string) =>
            t("physio.settings_booking_tab.range_to", { from, to }),
        none: t("physio.settings_booking_tab.summary_none"),
        separator: t("physio.settings_booking_tab.summary_separator"),
        listSeparator: t("physio.settings_booking_tab.list_separator"),
    };

    const clearError = (key: string) =>
        setDayErrors((current) =>
            Object.fromEntries(
                Object.entries(current).filter(([name]) => name !== key),
            ),
        );

    function addRange(locationId: string, day: string) {
        const key = `${locationId}-${day}`;
        const ranges = draft.hours[locationId]?.[day] ?? [];
        if (ranges.length >= MAX_RANGES_PER_DAY) {
            setDayErrors((current) => ({
                ...current,
                [key]: t("physio.settings_booking_tab.error_max_ranges", {
                    day: dayName(day),
                    max: MAX_RANGES_PER_DAY,
                }),
            }));
            return;
        }
        const next = nextFreeRange(ranges);
        if (next === null) {
            setDayErrors((current) => ({
                ...current,
                [key]: t("physio.settings_booking_tab.error_no_room", {
                    day: dayName(day),
                }),
            }));
            return;
        }
        clearError(key);
        onEdit((current) =>
            setDay(current, locationId, day, [...ranges, next]),
        );
    }

    const changeRange = (
        locationId: string,
        day: string,
        index: number,
        patch: Partial<BookingHourRange>,
    ) =>
        onEdit((current) =>
            setDay(
                current,
                locationId,
                day,
                (current.hours[locationId]?.[day] ?? []).map((range, at) =>
                    at === index ? { ...range, ...patch } : range,
                ),
            ),
        );

    return (
        <BookingCard
            id="booking-where-and-when"
            title={t("physio.settings_booking_tab.where_title")}
            tip={
                <BookingInfo
                    label={t("physio.settings_booking_tab.info_label", {
                        label: t("physio.settings_booking_tab.where_title"),
                    })}
                >
                    {t("physio.settings_booking_tab.where_info")}
                </BookingInfo>
            }
            headerActions={
                timezone ? (
                    <BookingTimezone
                        zone={timezone}
                        title={t("physio.settings_booking_tab.timezone_title")}
                        srLabel={t("physio.settings_booking_tab.timezone_sr")}
                    />
                ) : undefined
            }
        >
            {draft.locations.length === 0 ? (
                <EmptyState
                    size="compact"
                    icon={MapPinIcon}
                    title={t("physio.settings_booking_tab.no_locations_title")}
                    description={t(
                        "physio.settings_booking_tab.no_locations_lead",
                    )}
                    action={
                        <Button
                            onClick={() =>
                                setParams(
                                    (current) =>
                                        new URLSearchParams({
                                            ...Object.fromEntries(current),
                                            section: "practice",
                                        }),
                                    { replace: true },
                                )
                            }
                        >
                            {t("physio.settings_booking_tab.go_practice")}
                        </Button>
                    }
                />
            ) : (
                draft.locations.map((location) => {
                    const problems = hasProblems(location.id);
                    const saved = serverLocationAt(draft, server, location);
                    const block = server.blocks.find((row) => !row.location_id || row.location_id === saved?.id);
                    const custom = location.new_duration_min != null || location.returning_duration_min != null || location.min_notice_hours != null || location.daily_cap != null;
                    // A broken range keeps its place open, so the red text is never hidden behind a summary.
                    const expanded =
                        location.offered &&
                        (problems || editing[location.id] === true);
                    const otherWeeks = draft.locations.filter(
                        (other) =>
                            other.id !== location.id &&
                            copyWeekFrom(draft.hours[other.id]) !== null,
                    );

                    return (
                        <BookingLocation
                            key={location.id}
                            id={location.id}
                            name={location.name}
                            address={location.address}
                            offered={location.offered}
                            control={
                                <BookingInlineSwitch
                                    id={`booking-offered-${location.id}`}
                                    label={t(
                                        "physio.settings_booking_tab.offered_online",
                                    )}
                                    infoLabel={t(
                                        "physio.settings_booking_tab.offered_info_label",
                                        { name: location.name },
                                    )}
                                    hint={t(
                                        "physio.settings_booking_tab.offered_info",
                                    )}
                                    checked={location.offered}
                                    onChange={(offered) => {
                                        if (offered)
                                            setEditing((current) => ({
                                                ...current,
                                                [location.id]: needsAttention(
                                                    {
                                                        ...draft,
                                                        locations: setLocation(
                                                            draft.locations,
                                                            location.id,
                                                            { offered },
                                                        ),
                                                    },
                                                    location.id,
                                                ),
                                            }));
                                        onEdit((current) => ({
                                            ...current,
                                            locations: setLocation(
                                                current.locations,
                                                location.id,
                                                { offered },
                                            ),
                                        }));
                                    }}
                                />
                            }
                            summary={
                                !location.offered ? (
                                    t(
                                        "physio.settings_booking_tab.summary_not_offered",
                                    )
                                ) : problems ? (
                                    <span className="text-destructive">
                                        {t(
                                            "physio.settings_booking_tab.summary_problem",
                                        )}
                                    </span>
                                ) : (
                                    weekSummary(
                                        draft.hours[location.id],
                                        summaryLabels,
                                    )
                                )
                            }
                            toggle={
                                location.offered ? (
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button
                                            variant="secondary"
                                            disabled={expanded && problems}
                                            aria-expanded={expanded}
                                            aria-label={t(
                                                expanded
                                                    ? "physio.settings_booking_tab.done_hours_label"
                                                    : "physio.settings_booking_tab.edit_hours_label",
                                                { name: location.name },
                                            )}
                                            faceClassName={`${BOOKING_BTN} ${BOOKING_BTN_QUIET} ${BOOKING_BTN_SMALL}`}
                                            onClick={() =>
                                                setEditing((current) => ({
                                                    ...current,
                                                    [location.id]: !expanded,
                                                }))
                                            }
                                        >
                                            {t(
                                                expanded
                                                    ? "physio.settings_booking_tab.done_hours"
                                                    : "physio.settings_booking_tab.edit_hours",
                                            )}
                                            <Icon
                                                icon={
                                                    expanded
                                                        ? ChevronUpIcon
                                                        : ChevronDownIcon
                                                }
                                            />
                                        </Button>
                                        {saved ? (
                                            <Button
                                                variant="secondary"
                                                faceClassName={`${BOOKING_BTN} ${BOOKING_BTN_QUIET} ${BOOKING_BTN_SMALL}`}
                                                aria-label={t("physio.settings_booking_tab.add_at", { name: location.name })}
                                                onClick={() => onTimeOff(saved.id)}
                                            >
                                                {t("physio.settings_booking_tab.add_time_off")}
                                            </Button>
                                        ) : null}
                                    </div>
                                ) : undefined
                            }
                        >
                            {location.offered ? (
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-2 text-small text-muted-foreground">
                                    <span>{t("physio.settings_booking_tab.location_times", {
                                        first: location.new_duration_min ?? draft.form.new_duration_min,
                                        repeat: location.returning_duration_min ?? draft.form.returning_duration_min,
                                    })}</span>
                                    {custom ? (
                                        <a href="#booking-overrides" className="font-semibold text-primary underline">
                                            {t("physio.settings_booking_tab.overrides")}
                                        </a>
                                    ) : null}
                                    {block ? (
                                        <a href="#booking-time-off" className="basis-full rounded-lg bg-muted px-3 py-2 text-foreground hover:underline">
                                            <strong>{t("physio.settings_booking_tab.time_off")}</strong> · {whenText(blockWhen(block, locale))}
                                        </a>
                                    ) : null}
                                </div>
                            ) : null}
                            {expanded ? (
                                <>
                                    <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2.5">
                                        <BookingDayPills
                                            label={t(
                                                "physio.settings_booking_tab.days_label",
                                                { name: location.name },
                                            )}
                                            help={t(
                                                "physio.settings_booking_tab.days_help",
                                            )}
                                        >
                                            {WEEKDAY_ORDER.map((day) => {
                                                const ranges =
                                                    draft.hours[location.id]?.[
                                                        day
                                                    ] ?? [];
                                                const key = `${location.id}-${day}`;

                                                return (
                                                    <BookingDayPill
                                                        key={day}
                                                        id={`booking-day-${key}`}
                                                        name={dayName(day)}
                                                        short={shortDayName(
                                                            day,
                                                            locale,
                                                        )}
                                                        pressed={
                                                            ranges.length > 0
                                                        }
                                                        onToggle={() => {
                                                            clearError(key);
                                                            onEdit((current) =>
                                                                setDay(
                                                                    current,
                                                                    location.id,
                                                                    day,
                                                                    ranges.length >
                                                                        0
                                                                        ? []
                                                                        : [
                                                                              {
                                                                                  start: "09:00",
                                                                                  end: "17:00",
                                                                              },
                                                                          ],
                                                                ),
                                                            );
                                                        }}
                                                    />
                                                );
                                            })}
                                        </BookingDayPills>
                                        <DropdownMenu
                                            appearance="physio"
                                            trigger={
                                                <Button
                                                    variant="secondary"
                                                    icon={
                                                        <Icon icon={ZapIcon} />
                                                    }
                                                    faceClassName={`${BOOKING_BTN} ${BOOKING_BTN_QUIET} ${BOOKING_BTN_SMALL} [&_svg]:size-[1.0625rem] [&_svg:last-child]:size-3.5`}
                                                >
                                                    {t(
                                                        "physio.settings_booking_tab.quick_fill",
                                                    )}
                                                    <Icon
                                                        icon={ChevronDownIcon}
                                                    />
                                                </Button>
                                            }
                                        >
                                            <DropdownMenuItem
                                                onSelect={() => {
                                                    const week = copyToAllDays(
                                                        draft.hours[
                                                            location.id
                                                        ],
                                                    );
                                                    if (week !== null)
                                                        onEdit((current) =>
                                                            setWeek(
                                                                current,
                                                                location.id,
                                                                week,
                                                            ),
                                                        );
                                                }}
                                            >
                                                {t(
                                                    "physio.booking_block.copy_all_days",
                                                )}
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                onSelect={() =>
                                                    onEdit((current) =>
                                                        setWeek(
                                                            current,
                                                            location.id,
                                                            weekdayPreset(),
                                                        ),
                                                    )
                                                }
                                            >
                                                {t(
                                                    "physio.booking_block.weekday_preset",
                                                )}
                                            </DropdownMenuItem>
                                            {otherWeeks.map((other) => (
                                                <DropdownMenuItem
                                                    key={other.id}
                                                    onSelect={() => {
                                                        const week =
                                                            copyWeekFrom(
                                                                draft.hours[
                                                                    other.id
                                                                ],
                                                            );
                                                        if (week !== null)
                                                            onEdit((current) =>
                                                                setWeek(
                                                                    current,
                                                                    location.id,
                                                                    week,
                                                                ),
                                                            );
                                                    }}
                                                >
                                                    {t(
                                                        "physio.settings_booking_tab.copy_hours_from",
                                                        { name: other.name },
                                                    )}
                                                </DropdownMenuItem>
                                            ))}
                                        </DropdownMenu>
                                    </div>
                                    <div className="flex min-w-0 flex-col">
                                        {WEEKDAY_ORDER.map((day) => {
                                            const ranges =
                                                draft.hours[location.id]?.[
                                                    day
                                                ] ?? [];
                                            const key = `${location.id}-${day}`;
                                            if (ranges.length === 0)
                                                return null;

                                            return (
                                                <BookingDayRow
                                                    key={day}
                                                    name={dayName(day)}
                                                >
                                                    {ranges.map(
                                                        (range, index) => {
                                                            const problem =
                                                                rangeProblem(
                                                                    ranges,
                                                                    index,
                                                                );

                                                            return (
                                                                <BookingRange
                                                                    key={index}
                                                                    startLabel={t(
                                                                        "physio.settings_booking_tab.start_time_label",
                                                                        {
                                                                            day: dayName(
                                                                                day,
                                                                            ),
                                                                        },
                                                                    )}
                                                                    endLabel={t(
                                                                        "physio.settings_booking_tab.end_time_label",
                                                                        {
                                                                            day: dayName(
                                                                                day,
                                                                            ),
                                                                        },
                                                                    )}
                                                                    start={
                                                                        range.start
                                                                    }
                                                                    end={
                                                                        range.end
                                                                    }
                                                                    onStart={(
                                                                        start,
                                                                    ) =>
                                                                        changeRange(
                                                                            location.id,
                                                                            day,
                                                                            index,
                                                                            {
                                                                                start,
                                                                            },
                                                                        )
                                                                    }
                                                                    onEnd={(
                                                                        end,
                                                                    ) =>
                                                                        changeRange(
                                                                            location.id,
                                                                            day,
                                                                            index,
                                                                            {
                                                                                end,
                                                                            },
                                                                        )
                                                                    }
                                                                    removeLabel={
                                                                        ranges.length >
                                                                        1
                                                                            ? t(
                                                                                  "physio.settings_booking_tab.remove_hours_range",
                                                                                  {
                                                                                      day: dayName(
                                                                                          day,
                                                                                      ),
                                                                                      number:
                                                                                          index +
                                                                                          1,
                                                                                  },
                                                                              )
                                                                            : t(
                                                                                  "physio.settings_booking_tab.remove_hours",
                                                                                  {
                                                                                      day: dayName(
                                                                                          day,
                                                                                      ),
                                                                                  },
                                                                              )
                                                                    }
                                                                    onRemove={() =>
                                                                        onEdit(
                                                                            (
                                                                                current,
                                                                            ) =>
                                                                                setDay(
                                                                                    current,
                                                                                    location.id,
                                                                                    day,
                                                                                    ranges.filter(
                                                                                        (
                                                                                            _,
                                                                                            at,
                                                                                        ) =>
                                                                                            at !==
                                                                                            index,
                                                                                    ),
                                                                                ),
                                                                        )
                                                                    }
                                                                    problem={
                                                                        problem ===
                                                                        null
                                                                            ? undefined
                                                                            : t(
                                                                                  `physio.settings_booking_tab.${problemKey[problem]}`,
                                                                              )
                                                                    }
                                                                />
                                                            );
                                                        },
                                                    )}
                                                    <BookingAddHours
                                                        label={t(
                                                            "physio.settings_booking_tab.add_hours",
                                                        )}
                                                        ariaLabel={t(
                                                            "physio.settings_booking_tab.add_hours_label",
                                                            {
                                                                day: dayName(
                                                                    day,
                                                                ),
                                                            },
                                                        )}
                                                        onClick={() =>
                                                            addRange(
                                                                location.id,
                                                                day,
                                                            )
                                                        }
                                                    />
                                                    {dayErrors[key] !==
                                                    undefined ? (
                                                        <BookingError>
                                                            {dayErrors[key]}
                                                        </BookingError>
                                                    ) : null}
                                                </BookingDayRow>
                                            );
                                        })}
                                    </div>
                                </>
                            ) : null}
                        </BookingLocation>
                    );
                })
            )}
        </BookingCard>
    );
}
