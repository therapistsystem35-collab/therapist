import { describe, expect, it } from "vitest";
import {
    copyWeekFrom,
    needsAttention,
    shortDayName,
    snapshot,
    truncateLink,
    weekSummary,
    type BookingDraft,
    type WeekSummaryLabels,
} from "./logic";

const NAMES: Record<string, string> = {
    "0": "Sun",
    "1": "Mon",
    "2": "Tue",
    "3": "Wed",
    "4": "Thu",
    "5": "Fri",
    "6": "Sat",
};
const LABELS: WeekSummaryLabels = {
    dayName: (day) => NAMES[day],
    dayRange: (from, to) => `${from} to ${to}`,
    timeRange: (from, to) => `${from} to ${to}`,
    none: "No hours set",
    separator: "; ",
    listSeparator: ", ",
};
const nine = [{ start: "09:00", end: "17:00" }];
const week = (days: Record<string, { start: string; end: string }[]>) => days;

describe("weekSummary", () => {
    it("collapses consecutive days into a range, Monday first", () => {
        expect(
            weekSummary(
                week({ "1": nine, "2": nine, "3": nine, "4": nine, "5": nine }),
                LABELS,
            ),
        ).toBe("Mon to Fri, 9:00 to 17:00");
    });

    it("counts Sunday as the day before Monday, so Sunday to Thursday is one range", () => {
        expect(
            weekSummary(
                week({ "0": nine, "1": nine, "2": nine, "3": nine, "4": nine }),
                LABELS,
            ),
        ).toBe("Sun to Thu, 9:00 to 17:00");
    });

    it("lists one or two days, and groups days with the same ranges", () => {
        const summary = weekSummary(
            week({
                "1": [{ start: "09:00", end: "13:00" }],
                "3": [{ start: "09:00", end: "13:00" }],
                "5": [{ start: "14:00", end: "18:00" }],
            }),
            LABELS,
        );

        expect(summary).toBe("Mon, Wed 9:00 to 13:00; Fri 14:00 to 18:00");
    });

    it("puts the groups in week order, whatever order the days come in", () => {
        const early = [{ start: "08:00", end: "12:00" }];
        const summary = weekSummary(
            week({ "6": early, "2": nine, "1": nine }),
            LABELS,
        );

        expect(summary).toBe("Mon, Tue 9:00 to 17:00; Sat 8:00 to 12:00");
    });

    it("joins several ranges of one day, sorted by start", () => {
        const split = [
            { start: "14:00", end: "18:00" },
            { start: "09:00", end: "12:30" },
        ];

        expect(
            weekSummary(week({ "1": split, "2": split, "3": split }), LABELS),
        ).toBe("Mon to Wed, 9:00 to 12:30, 14:00 to 18:00");
    });

    it("says so when no day has hours, ignoring empty boxes", () => {
        expect(weekSummary(undefined, LABELS)).toBe("No hours set");
        expect(
            weekSummary(
                week({ "1": [], "2": [{ start: "", end: "" }] }),
                LABELS,
            ),
        ).toBe("No hours set");
    });

    it("reads a whole week as Monday to Sunday", () => {
        expect(
            weekSummary(
                Object.fromEntries(
                    ["0", "1", "2", "3", "4", "5", "6"].map((day) => [
                        day,
                        nine,
                    ]),
                ),
                LABELS,
            ),
        ).toBe("Mon to Sun, 9:00 to 17:00");
    });

    it("gets short day names in English and Arabic", () => {
        expect(shortDayName("1", "en")).toBe("Mon");
        expect(shortDayName("0", "ar")).toBe("الأحد");
    });
});

describe("truncateLink", () => {
    it("keeps a short link whole", () => {
        expect(truncateLink("theralink.test/book/maya")).toBe(
            "theralink.test/book/maya",
        );
    });

    it("shortens a long link to the host, the first path part and the last six characters", () => {
        expect(
            truncateLink(
                "localhost:8080/book/dr-maya-haddad-physiotherapy-q5fngsb",
            ),
        ).toBe("localhost:8080/book/…5fngsb");
    });

    it("leaves a scheme in place", () => {
        expect(
            truncateLink(
                "https://theralink.test/book/dr-maya-haddad-physiotherapy-q5fngsb",
            ),
        ).toBe("https://theralink.test/book/…5fngsb");
    });
});

describe("copyWeekFrom", () => {
    it("copies all seven days, as new objects", () => {
        const source = { "1": nine };
        const copy = copyWeekFrom(source);

        expect(Object.keys(copy ?? {})).toHaveLength(7);
        expect(copy?.["1"]).toEqual(nine);
        expect(copy?.["1"][0]).not.toBe(source["1"][0]);
        expect(copy?.["2"]).toEqual([]);
    });

    it("is null when the other place has no hours", () => {
        expect(copyWeekFrom({ "1": [] })).toBeNull();
        expect(copyWeekFrom(undefined)).toBeNull();
    });
});

describe("needsAttention", () => {
    const draft = (
        hours: BookingDraft["hours"],
        offered = true,
    ): BookingDraft => ({
        form: {} as BookingDraft["form"],
        locations: [{ id: "a", name: "A", address: "", offered, capacity: 1 }],
        hours,
    });

    it("is true for an offered place with no hours or a broken range, false otherwise", () => {
        expect(needsAttention(draft({}), "a")).toBe(true);
        expect(
            needsAttention(
                draft({ a: { "1": [{ start: "10:00", end: "09:00" }] } }),
                "a",
            ),
        ).toBe(true);
        expect(needsAttention(draft({ a: { "1": nine } }), "a")).toBe(false);
        expect(needsAttention(draft({}, false), "a")).toBe(false);
    });
});

describe("snapshot", () => {
    const draft = (id: string, hours: BookingDraft["hours"]): BookingDraft => ({
        form: { enabled: true } as BookingDraft["form"],
        locations: [{ id, name: "A", address: "", offered: true, capacity: 1 }],
        hours,
    });

    it("ignores location ids, but not a changed day", () => {
        const a = draft("enc-1", { "enc-1": { "1": nine } });
        expect(snapshot(a)).toBe(
            snapshot(draft("enc-2", { "enc-2": { "1": nine } })),
        );
        expect(snapshot(a)).not.toBe(
            snapshot(draft("enc-2", { "enc-2": { "2": nine } })),
        );
    });
});
