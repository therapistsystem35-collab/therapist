// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { bodyOf, type Handler } from "@/test/api";
import {
    allByRole,
    byLabel,
    byRole,
    choose,
    hasText,
    key,
    press,
    submit,
    typeInto,
    waitFor,
    waitForGone,
} from "@/test/dom";
import { renderPage } from "@/test/renderPage";
import type { BookingSettingsPayload } from "../../../lib/api/physio/settings";
import { BookingPanel } from "./BookingTab";
import { bookingSettings, settingsPayload } from "./testing";

const renamed = (
    payload: BookingSettingsPayload,
    id: string,
): BookingSettingsPayload => ({
    ...payload,
    locations: payload.locations.map((row) => ({ ...row, id })),
    hours: { [id]: payload.hours.loc1 },
});

const BOOKING = "/physio/settings/booking";
const SECTION = "/settings?section=booking";

const open = (
    payload: BookingSettingsPayload = bookingSettings(),
    routes: Record<string, Handler> = {},
) =>
    renderPage(<BookingPanel />, {
        path: SECTION,
        routes: {
            [`GET ${BOOKING}`]: { data: payload },
            "GET /physio/settings": { data: settingsPayload() },
            [`PUT ${BOOKING}`]: { data: payload },
            [`POST ${BOOKING}/blocks`]: { data: { blocks: [] } },
            ...routes,
        },
    });

async function loaded(page: Awaited<ReturnType<typeof open>>) {
    await waitFor(
        () => hasText(page.root, "Hamra Clinic"),
        "the booking settings",
    );
    return page;
}

async function ready(page: Awaited<ReturnType<typeof open>>, text: string) {
    await waitFor(() => hasText(page.root, text), text);
    return page;
}

const saveBar = (root: HTMLElement) =>
    root.querySelector<HTMLElement>("#booking-savebar");
const saveButton = (root: HTMLElement) =>
    byRole(saveBar(root)!, "button", "Save changes");
/** Named by its `<label for>`, which the dom helpers do not read for buttons. */
const acceptSwitch = (root: HTMLElement) =>
    root.querySelector<HTMLElement>('[role="switch"]#booking-enabled');
const switchOf = (root: HTMLElement, id: string) =>
    root.querySelector<HTMLElement>(`[role="switch"]#${id}`);

async function openMenu(root: HTMLElement, trigger: string, menu: string) {
    await key(byRole(root, "button", trigger), "Enter");
    return waitFor(
        () => byRole(root, "menu", menu) ?? byRole(root, "menu"),
        `the ${trigger} menu`,
    );
}

/** A place with valid hours starts as one summary line; Edit opens its week. */
async function editHours(root: HTMLElement, name = "Hamra Clinic") {
    await press(byRole(root, "button", `Edit hours at ${name}`));
    await waitFor(
        () => byRole(root, "button", `Done editing hours at ${name}`),
        "the hours editor",
    );
}

async function quickFill(root: HTMLElement, item: string) {
    if (byRole(root, "button", "Quick fill") === null) await editHours(root);
    const menu = await openMenu(root, "Quick fill", "Quick fill");
    await press(byRole(menu, "menuitem", item));
}

async function openMore(root: HTMLElement) {
    for (const name of [/^Booking window/, /^Cancellation and rescheduling/, /^Capacity and limits/, /^Email notifications/]) {
        await press(byRole(root, "button", name));
    }
    await waitFor(() => byLabel(root, /^Booking closes/), "the more options");
}

let writeText: ReturnType<typeof vi.fn>;

beforeEach(() => {
    writeText = vi.fn(async () => undefined);
    Object.defineProperty(navigator, "clipboard", {
        value: { writeText },
        configurable: true,
    });
});

afterEach(() => {
    delete (navigator as { clipboard?: unknown }).clipboard;
});

describe("BookingPanel", () => {
    it("shows a skeleton while it loads, and Try again when it fails", async () => {
        const page = await renderPage(<BookingPanel />, {
            path: SECTION,
            routes: {
                [`GET ${BOOKING}`]: () => new Promise(() => undefined),
                "GET /physio/settings": { data: settingsPayload() },
            },
        });
        expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
        page.unmount();

        const failed = await renderPage(<BookingPanel />, {
            path: SECTION,
            routes: {
                [`GET ${BOOKING}`]: { status: 500, data: {} },
                "GET /physio/settings": { data: settingsPayload() },
            },
        });
        await waitFor(
            () => byRole(failed.root, "button", "Try again"),
            "the error state",
        );
    });

    it("shows the page status, the link, the zone and the hours of each location", async () => {
        const page = await loaded(await open());

        expect(hasText(page.root, "Your booking page")).toBe(true);
        expect(hasText(page.root, "Patients can book you online.")).toBe(true);
        const live = byRole(page.root, "link", "Open page");
        expect(live?.getAttribute("href")).toBe(
            "https://theralink.test/book/maya?preview=1",
        );
        expect(live?.getAttribute("target")).toBe("_blank");
        expect(hasText(page.root, "theralink.test/book/maya")).toBe(true);
        await press(byRole(page.root, "button", /^Booking statistics/));
        expect(byRole(page.root, "group", "People who visited 38")).not.toBeNull();
        expect(byRole(page.root, "group", "Bookings 12")).not.toBeNull();
        expect(byRole(page.root, "group", "Booking rate 32%")).not.toBeNull();
        expect(hasText(page.root, "Each person counted once this month")).toBe(true);
        expect(hasText(page.root, "2 waiting for you, 1 declined")).toBe(true);
        expect(
            hasText(page.root, "From Instagram 20, Facebook 3, Direct or WhatsApp 12"),
        ).toBe(true);
        expect(byRole(page.root, "button", "How visits are counted")).not.toBeNull();
        expect(hasText(page.root, "Asia/Beirut")).toBe(true);
        expect(acceptSwitch(page.root)?.getAttribute("aria-checked")).toBe(
            "true",
        );
        expect(byRole(page.root, "list", "Setup steps")).toBeNull();
    });

    it("offers manual copying when clipboard access fails", async () => {
        const page = await loaded(await open());
        writeText.mockRejectedValueOnce(new Error("denied"));
        await press(byRole(page.root, "button", "Copy link"));
        expect(hasText(page.root, "Copy failed")).toBe(true);
        expect(byRole(page.root, "button", "Copied")).toBeNull();
    });

    it("shares the link on WhatsApp", async () => {
        const page = await loaded(await open());

        await press(byRole(page.root, "button", "Share"));
        expect(
            byRole(document.body, "link", "Share on WhatsApp")?.getAttribute(
                "href",
            ),
        ).toBe(
            `https://wa.me/?text=${encodeURIComponent("https://theralink.test/book/maya")}`,
        );
    });

    it("copies the plain link and has no Instagram link button", async () => {
        const page = await loaded(await open());

        await press(byRole(page.root, "button", "Copy link"));
        expect(writeText).toHaveBeenLastCalledWith(
            "https://theralink.test/book/maya",
        );
        expect(byRole(page.root, "button", "Copy Instagram link")).toBeNull();
    });

    it("shows the bookings hint only for what is waiting or declined, and a dash instead of a percent when there are too few visits", async () => {
        const month = (extra: object) => {
            const payload = bookingSettings();
            payload.page_status = {
                ...payload.page_status,
                month: { ...payload.page_status.month, ...extra },
            };
            return payload;
        };

        const none = await loaded(await open(month({ waiting: 0, declined: 0 })));
        await press(byRole(none.root, "button", /^Booking statistics/));
        expect(hasText(none.root, "waiting for you")).toBe(false);
        expect(hasText(none.root, "declined")).toBe(false);
        none.unmount();

        const declined = await loaded(
            await open(month({ waiting: 0, declined: 1 })),
        );
        await press(byRole(declined.root, "button", /^Booking statistics/));
        expect(hasText(declined.root, "1 declined")).toBe(true);
        expect(hasText(declined.root, "waiting for you")).toBe(false);
        declined.unmount();

        const few = await loaded(
            await open(
                month({
                    conversion: null,
                    sources: [
                        { key: "instagram", visits: 0 },
                        { key: "facebook", visits: 0 },
                        { key: "direct", visits: 5 },
                    ],
                }),
            ),
        );
        await press(byRole(few.root, "button", /^Booking statistics/));
        expect(byRole(few.root, "group", "Booking rate \u2014")).not.toBeNull();
        expect(hasText(few.root, "Not enough visits yet")).toBe(true);
        expect(hasText(few.root, "%")).toBe(false);
        expect(hasText(few.root, "From Direct or WhatsApp 5")).toBe(true);
    });

    it("reads in Arabic with Western digits", async () => {
        const page = await loaded(
            await renderPage(<BookingPanel />, {
                path: SECTION,
                locale: "ar",
                numerals: "latn",
                routes: {
                    [`GET ${BOOKING}`]: { data: bookingSettings() },
                    "GET /physio/settings": { data: settingsPayload() },
                },
            }),
        );

        await press(byRole(page.root, "button", /^إحصاءات الحجز/));
        expect(hasText(page.root, "زوار الصفحة")).toBe(true);
        expect(hasText(page.root, "الحجوزات")).toBe(true);
        expect(hasText(page.root, "نسبة الحجز")).toBe(true);
        expect(hasText(page.root, "2 بانتظارك، 1 مرفوضة")).toBe(true);
        expect(
            hasText(page.root, "من إنستغرام 20، فيسبوك 3، مباشر أو واتساب 12"),
        ).toBe(true);
    });

    it("keeps the QR code closed, then shows a 96px preview and the PNG and SVG downloads behind Share", async () => {
        const page = await loaded(await open());

        expect(document.querySelector('img[src*="/booking/qr"]')).toBeNull();
        await press(byRole(page.root, "button", "Share"));
        const panel = await waitFor(
            () =>
                byRole(
                    document.body,
                    "dialog",
                    "Share",
                ),
            "the QR panel",
        );

        const image = panel.querySelector("img");
        expect(image?.getAttribute("src")).toBe(
            "/api/physio/settings/booking/qr?format=svg",
        );
        expect(image?.getAttribute("src")).not.toContain("src=");
        expect(image?.getAttribute("width")).toBe("96");
        expect(image?.getAttribute("height")).toBe("96");
        expect(image?.getAttribute("loading")).toBe("lazy");
        expect(
            byRole(panel, "link", "Download PNG")?.getAttribute("href"),
        ).toBe("/api/physio/settings/booking/qr?format=png");
        expect(
            byRole(panel, "link", "Download SVG")?.getAttribute("href"),
        ).toBe("/api/physio/settings/booking/qr?format=svg");
    });

    it("has no way to reset the link", async () => {
        const page = await loaded(await open());

        expect(byRole(page.root, "button", "More link actions")).toBeNull();
        expect(hasText(page.root, "Reset link")).toBe(false);
    });

    it("displays and copies the full selectable URL", async () => {
        const url =
            "https://theralink.test/book/dr-maya-haddad-physiotherapy-q5fngsb";
        const page = await loaded(
            await open(
                bookingSettings({
                    link: {
                        url,
                        display:
                            "theralink.test/book/dr-maya-haddad-physiotherapy-q5fngsb",
                    },
                }),
            ),
        );

        const shown = page.root.querySelector<HTMLElement>(
            '#booking-public-link',
        );
        expect(shown?.textContent).toBe(url);
        expect(shown?.className).toContain("select-all");
        await press(byRole(page.root, "button", "Copy link"));

        expect(writeText).toHaveBeenCalledWith(url);
    });

    it("disables Copy, WhatsApp, QR and Open page while there are unsaved changes, and says why once", async () => {
        const page = await loaded(await open());
        await quickFill(page.root, "Weekdays 9 to 5");

        for (const name of [
            "Copy link",
            "Share",
            "Open page",
        ]) {
            const control = byRole(page.root, "button", name);
            expect(control, name).not.toBeNull();
            expect((control as HTMLButtonElement).disabled, name).toBe(true);
        }
        expect(allByRole(page.root, "link", "Share on WhatsApp")).toHaveLength(
            0,
        );
        expect(
            page.root.textContent?.split("Save your changes first").length,
        ).toBe(2);

        await press(byRole(saveBar(page.root)!, "button", "Discard"));
        expect(
            (byRole(page.root, "button", "Copy link") as HTMLButtonElement)
                .disabled,
        ).toBe(false);
        expect(hasText(page.root, "Save your changes first")).toBe(false);
    });

    it("shows the month as three tiles, and says there are no visits yet instead of a conversion", async () => {
        const empty = bookingSettings();
        empty.page_status = {
            ...empty.page_status,
            month: { visits: 0, bookings: 0, waiting: 0, declined: 0, conversion: null, sources: [] },
        };
        const page = await loaded(await open(empty));

        await press(byRole(page.root, "button", /^Booking statistics/));
        expect(byRole(page.root, "group", "People who visited 0")).not.toBeNull();
        expect(byRole(page.root, "group", "Bookings 0")).not.toBeNull();
        expect(byRole(page.root, "group", /^Booking rate/)).not.toBeNull();
        expect(hasText(page.root, "Not enough visits yet")).toBe(true);
        expect(hasText(page.root, "%")).toBe(false);
        expect(hasText(page.root, "This month")).toBe(true);
        page.unmount();

        const busy = bookingSettings();
        busy.page_status = {
            ...busy.page_status,
            month: {
                visits: 1245,
                bookings: 3,
                waiting: 0,
                declined: 0,
                conversion: 0,
                sources: [
                    { key: "facebook", visits: 7 },
                    { key: "direct", visits: 1238 },
                ],
            },
        };
        const next = await loaded(await open(busy));
        await press(byRole(next.root, "button", /^Booking statistics/));
        expect(byRole(next.root, "group", "People who visited 1,245")).not.toBeNull();
        expect(hasText(next.root, "From Facebook 7, Direct or WhatsApp 1,238")).toBe(
            true,
        );
    });

    it("points a state with nothing to show to the place that fixes it, and shows a paused link as its own amber state", async () => {
        const base = bookingSettings();
        const none = await ready(
            await open({
                ...base,
                locations: [],
                hours: {},
                page_status: {
                    ...base.page_status,
                    state: "no_location",
                    tone: "warning",
                    text: "No location yet.",
                    link_label: "Go",
                },
            }),
            "No locations yet",
        );
        await press(byRole(none.root, "link", "Add a location"));
        expect(none.location().search).toBe("?section=practice");
        none.unmount();

        const paused = await loaded(
            await open({
                ...base,
                page_status: { ...base.page_status, paused: true },
            }),
        );
        const line = byRole(paused.root, "status");
        expect(line?.getAttribute("data-state")).toBe("paused");
        expect(line?.getAttribute("data-tone")).toBe("warning");
        expect(hasText(line!, "Paused.")).toBe(true);
    });

    it("names every hours box, and says when there is no time off", async () => {
        const page = await loaded(await open());
        await editHours(page.root);

        expect(
            (byLabel(page.root, "Monday start time") as HTMLInputElement).value,
        ).toBe("10:00");
        expect(
            (byLabel(page.root, "Monday end time") as HTMLInputElement).value,
        ).toBe("14:00");
        expect(
            byRole(page.root, "button", "Remove Monday hours"),
        ).not.toBeNull();
        expect(
            byRole(page.root, "button", "Tuesday")?.getAttribute(
                "aria-pressed",
            ),
        ).toBe("false");
        expect(
            hasText(
                page.root,
                "No time off planned. Add days off or a few hours so patients cannot book them.",
            ),
        ).toBe(true);
        const add = byRole(page.root, "button", "Add time off");
        expect(allByRole(page.root, "button", "Add time off")).toHaveLength(1);
        expect(add?.parentElement?.textContent).toContain(
            "No time off planned.",
        );
    });

    it("shows the save bar only once something changed, and the status says so without a second save control", async () => {
        const page = await loaded(await open());

        expect(saveBar(page.root)).toBeNull();
        await quickFill(page.root, "Weekdays 9 to 5");

        expect(hasText(saveBar(page.root)!, "You have unsaved changes.")).toBe(
            true,
        );
        expect(hasText(page.root, "Changes not saved yet.")).toBe(true);
        expect(byRole(page.root, "link", "Save changes")).toBeFalsy();
    });

    it("copies the booking link", async () => {
        const page = await loaded(await open());

        await press(byRole(page.root, "button", "Copy link"));

        expect(writeText).toHaveBeenCalledWith(
            "https://theralink.test/book/maya",
        );
        expect(byRole(page.root, "button", "Copied")).not.toBeNull();
    });

    it("flags unsaved changes, then saves the form, the locations and the hours", async () => {
        const page = await loaded(await open());

        await press(acceptSwitch(page.root));
        await quickFill(page.root, "Weekdays 9 to 5");
        await press(saveButton(page.root));

        await waitFor(() => page.api.calls(`PUT ${BOOKING}`).length === 1);
        const body = bodyOf<
            Pick<BookingSettingsPayload, "form" | "locations" | "hours">
        >(page.api.last(`PUT ${BOOKING}`));
        expect(body.form.enabled).toBe(false);
        expect(body.locations).toEqual([
            {
                id: "loc1",
                name: "Hamra Clinic",
                address: "Hamra Street",
                offered: true,
                capacity: 1,
                new_duration_min: null,
                returning_duration_min: null,
                min_notice_hours: null,
                daily_cap: null,
            },
        ]);
        expect(body.hours.loc1).toEqual({
            "1": [{ start: "09:00", end: "17:00" }],
            "2": [{ start: "09:00", end: "17:00" }],
            "3": [{ start: "09:00", end: "17:00" }],
            "4": [{ start: "09:00", end: "17:00" }],
            "5": [{ start: "09:00", end: "17:00" }],
            "6": [],
            "0": [],
        });
    });

    it("copies Monday's hours to every day", async () => {
        const page = await loaded(await open());

        await quickFill(page.root, "Copy to all days");
        await press(saveButton(page.root));

        await waitFor(() => page.api.calls(`PUT ${BOOKING}`).length === 1);
        const hours = bodyOf<Pick<BookingSettingsPayload, "hours">>(
            page.api.last(`PUT ${BOOKING}`),
        ).hours.loc1;
        expect(Object.values(hours)).toEqual(
            Array(7).fill([{ start: "10:00", end: "14:00" }]),
        );
    });

    it("opens a day with 9 to 5, adds the next free range, and caps a day at six", async () => {
        const page = await loaded(await open());
        await editHours(page.root);

        await press(
            page.root.querySelector<HTMLElement>("#booking-day-loc1-2"),
        );
        expect(
            (byLabel(page.root, "Tuesday start time") as HTMLInputElement)
                .value,
        ).toBe("09:00");
        expect(
            (byLabel(page.root, "Tuesday end time") as HTMLInputElement).value,
        ).toBe("17:00");

        await press(byRole(page.root, "button", "Add hours on Tuesday"));
        expect(
            allByRole(page.root, "textbox", "Tuesday start time"),
        ).toHaveLength(0);
        const starts = Array.from(
            page.root.querySelectorAll<HTMLInputElement>('input[type="time"]'),
        ).filter(
            (box) => box.getAttribute("aria-label") === "Tuesday start time",
        );
        expect(starts.map((box) => box.value)).toEqual(["09:00", "18:00"]);
        expect(starts[0].getAttribute("step")).toBe("900");

        // 18:00 to 20:00, 21:00 to 23:00, 23:00 to 23:45, then the day has no room left.
        for (let added = 0; added < 3; added += 1)
            await press(byRole(page.root, "button", "Add hours on Tuesday"));
        expect(
            hasText(
                page.root,
                "Tuesday: there is no time left after the last range.",
            ),
        ).toBe(true);
    });

    it("allows at most six ranges on a day", async () => {
        const six = Array.from({ length: 6 }, (_, at) => ({
            start: `${String(at * 2).padStart(2, "0")}:00`,
            end: `${String(at * 2).padStart(2, "0")}:30`,
        }));
        const page = await loaded(
            await open(bookingSettings({ hours: { loc1: { "1": six } } })),
        );
        await editHours(page.root);

        await press(byRole(page.root, "button", "Add hours on Monday"));

        expect(
            hasText(page.root, "Monday: at most 6 time ranges per day."),
        ).toBe(true);
        expect(
            allByRole(page.root, "button", /^Remove Monday hours, range/),
        ).toHaveLength(6);
    });

    it("marks a broken range and does not save until it is fixed", async () => {
        const page = await loaded(await open());
        await editHours(page.root);

        await typeInto(byLabel(page.root, "Monday end time"), "09:00");
        expect(
            hasText(page.root, "The end time must be after the start time."),
        ).toBe(true);
        await press(saveButton(page.root));

        expect(document.activeElement?.getAttribute("aria-invalid")).toBe("true");
        expect(page.api.calls(`PUT ${BOOKING}`)).toHaveLength(0);
        expect(
            hasText(
                saveBar(page.root)!,
                "Fix the times marked in red, then save again.",
            ),
        ).toBe(true);
    });

    it("opens the per-location settings from the custom session link", async () => {
        const page = await loaded(await open(bookingSettings({
            locations: [{ ...bookingSettings().locations[0], new_duration_min: 30 }],
        })));
        const trigger = page.root.querySelector("#booking-overrides button");
        expect(trigger?.getAttribute("aria-expanded")).toBe("false");
        const links = allByRole(page.root, "link", /Custom settings/);
        expect(links).toHaveLength(2);
        for (const link of links) {
            await press(link);
            expect(trigger?.getAttribute("aria-expanded")).toBe("true");
            expect(byLabel(page.root, /^New patient session/)).not.toBeNull();
            await press(trigger);
        }
    });

    it("puts the session lengths in pills, with Custom and a stepper", async () => {
        const page = await loaded(await open());

        expect(allByRole(page.root, "radio").length).toBeGreaterThanOrEqual(14);
        await press(allByRole(page.root, "radio", /^75/)[0]);
        await press(allByRole(page.root, "radio", /Custom/)[1]);
        expect(hasText(page.root, "15 to 180, in steps of 5")).toBe(true);
        const box = byLabel(
            page.root,
            "Returning patients session length in minutes",
        ) as HTMLInputElement;
        expect(box.value).toBe("45");
        await press(byRole(page.root, "button", "5 minutes more"));
        await press(saveButton(page.root));

        await waitFor(() => page.api.calls(`PUT ${BOOKING}`).length === 1);
        const form = bodyOf<Pick<BookingSettingsPayload, "form">>(
            page.api.last(`PUT ${BOOKING}`),
        ).form;
        expect(form.new_duration_min).toBe(75);
        expect(form.returning_duration_min).toBe(50);
    });

    it("keeps a saved value that is not one of the choices, shows it, and saves it unchanged", async () => {
        const odd = bookingSettings();
        odd.form = {
            ...odd.form,
            buffer_min: 20,
            new_duration_min: 50,
            horizon_days: 45,
        };
        const page = await loaded(await open(odd));

        // Nothing changed on load.
        expect(saveBar(page.root)).toBeNull();
        // The length 50 is not a pill: Custom is chosen with 50 in the stepper.
        expect(
            (
                byLabel(
                    page.root,
                    "New patients session length in minutes",
                ) as HTMLInputElement
            ).value,
        ).toBe("50");
        await openMore(page.root);
        const buffer = byLabel(
            page.root,
            /^Break between sessions/,
        ) as HTMLSelectElement;
        expect(buffer.value).toBe("20");
        expect(
            Array.from(buffer.options).map((option) => option.value),
        ).toEqual(["0", "5", "10", "15", "20", "30", "45", "60"]);
        expect(
            Array.from(
                (
                    byLabel(
                        page.root,
                        /^Patients can book up to/,
                    ) as HTMLSelectElement
                ).options,
            ).map((option) => option.value),
        ).toContain("45");

        await press(acceptSwitch(page.root));
        await press(saveButton(page.root));
        await waitFor(() => page.api.calls(`PUT ${BOOKING}`).length === 1);
        const form = bodyOf<Pick<BookingSettingsPayload, "form">>(
            page.api.last(`PUT ${BOOKING}`),
        ).form;
        expect(form).toMatchObject({
            buffer_min: 20,
            new_duration_min: 50,
            horizon_days: 45,
            enabled: false,
        });
    });

    it("keeps booking rules hidden until opened, then saves a changed option", async () => {
        const page = await loaded(await open());

        expect(byLabel(page.root, /^Booking closes/)).toBeNull();
        await openMore(page.root);
        expect(
            (byLabel(page.root, /^Booking closes/) as HTMLSelectElement).value,
        ).toBe("12");
        expect(
            (
                byLabel(
                    page.root,
                    /^Upcoming bookings per patient/,
                ) as HTMLSelectElement
            ).value,
        ).toBe("2");
        expect(
            byLabel(page.root, /^Email me about online bookings/)?.getAttribute(
                "aria-checked",
            ),
        ).toBe("true");

        const changes = byLabel(page.root, /^Changes a patient can make/) as HTMLSelectElement;
        const upcoming = byLabel(page.root, /^Upcoming bookings per patient/) as HTMLSelectElement;
        expect(Array.from(changes.options, (option) => Number(option.value))).toEqual([0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10]);
        expect(Array.from(upcoming.options, (option) => Number(option.value))).toEqual([1, 2, 3, 4, 5, 6, 7, 8, 9, 10]);
        await choose(changes, "0");
        await choose(byLabel(page.root, /^Booking closes/), "24");
        await choose(
            byLabel(page.root, /^Upcoming bookings per patient/),
            "4",
        );
        await press(saveButton(page.root));

        await waitFor(() => page.api.calls(`PUT ${BOOKING}`).length === 1);
        expect(
            bodyOf<Pick<BookingSettingsPayload, "form">>(
                page.api.last(`PUT ${BOOKING}`),
            ).form,
        ).toMatchObject({ min_notice_hours: 24, max_upcoming_per_phone: 4, max_patient_changes: 0 });
    });

    it("Discard puts the form back to the server copy at once, without asking", async () => {
        const page = await loaded(await open());

        await press(acceptSwitch(page.root));
        expect(acceptSwitch(page.root)?.getAttribute("aria-checked")).toBe(
            "false",
        );
        await press(byRole(saveBar(page.root)!, "button", "Discard"));

        expect(acceptSwitch(page.root)?.getAttribute("aria-checked")).toBe(
            "true",
        );
        expect(saveBar(page.root)).toBeNull();
        expect(byRole(page.root, "dialog")).toBeNull();
        expect(page.api.calls(`PUT ${BOOKING}`)).toHaveLength(0);
    });

    it("is not dirty when a refetch returns the same data with new location ids", async () => {
        const page = await loaded(await open());
        page.api.on(`GET ${BOOKING}`, {
            data: renamed(bookingSettings(), "loc-new"),
        });
        await page.client.invalidateQueries({
            queryKey: ["physio", "settings", "booking"],
        });
        await waitFor(
            () => page.api.calls(`GET ${BOOKING}`).length >= 2,
            "the refetch",
        );
        await new Promise((done) => setTimeout(done, 50));

        expect(saveBar(page.root)).toBeNull();
        expect(hasText(page.root, "Changes not saved yet.")).toBe(false);
    });

    it("is not dirty after a save whose refetch returns new location ids", async () => {
        const page = await loaded(await open());
        await quickFill(page.root, "Weekdays 9 to 5");
        expect(saveBar(page.root)).not.toBeNull();
        const saved = bookingSettings({
            hours: {
                loc1: Object.fromEntries(
                    ["1", "2", "3", "4", "5"].map((day) => [
                        day,
                        [{ start: "09:00", end: "17:00" }],
                    ]),
                ),
            },
        });
        const fresh = renamed(saved, "loc-new");
        page.api.on(`PUT ${BOOKING}`, { data: fresh });
        page.api.on(`GET ${BOOKING}`, { data: fresh });
        await press(saveButton(page.root));

        await waitFor(() => saveBar(page.root) === null, "the save bar gone");
        expect(hasText(page.root, "Changes not saved yet.")).toBe(false);
    });

    it("refreshes a clean form without inventing unsaved edits", async () => {
        const page = await loaded(await open());
        const fresh = bookingSettings();
        fresh.form.enabled = false;
        page.api.on(`GET ${BOOKING}`, { data: fresh });
        await page.client.invalidateQueries({ queryKey: ["physio", "settings", "booking"] });
        await waitFor(() => acceptSwitch(page.root)?.getAttribute("aria-checked") === "false");
        expect(saveBar(page.root)).toBeNull();
    });

    it("does not wipe unsaved edits when the server copy refreshes", async () => {
        const page = await loaded(await open());

        await press(acceptSwitch(page.root));
        const block = {
            id: "b9",
            label: "Conference",
            start_date: "2026-12-01",
            end_date: "2026-12-01",
            start_time: null,
            end_time: null,
            location_id: null,
        };
        page.api.on(`GET ${BOOKING}`, {
            data: bookingSettings({ blocks: [block] }),
        });
        await page.client.invalidateQueries({
            queryKey: ["physio", "settings", "booking"],
        });

        await waitFor(
            () => hasText(page.root, "Conference"),
            "the refreshed time off",
        );
        expect(acceptSwitch(page.root)?.getAttribute("aria-checked")).toBe(
            "false",
        );
        expect(saveBar(page.root)).not.toBeNull();
    });

    it("says why the switch is off, and what is missing", async () => {
        const base = bookingSettings();
        const off = { ...base.form, enabled: false };
        const status = {
            ...base.page_status,
            state: "switched_off",
            tone: "warning" as const,
            text: "Off, turn on Accept online bookings.",
            link_label: "Go to the switch",
            month_line: "",
        };
        const none = await ready(
            await open({
                ...base,
                form: off,
                locations: [],
                hours: {},
                page_status: status,
            }),
            "No locations yet",
        );
        expect(acceptSwitch(none.root)?.hasAttribute("disabled")).toBe(true);
        expect(
            hasText(none.root, "Add a location under the Practice tab first."),
        ).toBe(true);
        expect(
            byRole(none.root, "link", "Go to the switch")?.getAttribute("href"),
        ).toBe("#booking-enabled");
        none.unmount();

        const idle = await loaded(
            await open({
                ...base,
                form: off,
                locations: [{ ...base.locations[0], offered: false }],
                page_status: status,
            }),
        );
        expect(acceptSwitch(idle.root)?.hasAttribute("disabled")).toBe(true);
        expect(
            hasText(
                idle.root,
                'Turn on "Offered online" for a location below first.',
            ),
        ).toBe(true);
        idle.unmount();

        const unhoused = await loaded(
            await open({
                ...base,
                form: off,
                hours: {},
                page_status: {
                    ...status,
                    state: "no_hours",
                    text: "No hours set for any offered location.",
                    link_label: "Set your hours",
                },
            }),
        );
        expect(acceptSwitch(unhoused.root)?.hasAttribute("disabled")).toBe(
            true,
        );
        expect(
            hasText(unhoused.root, "Set hours for Hamra Clinic below first."),
        ).toBe(true);
        expect(byRole(unhoused.root, "list", "Setup steps")).not.toBeNull();
        expect(
            byRole(unhoused.root, "link", "Set your hours")?.getAttribute(
                "href",
            ),
        ).toBe("#booking-where-and-when");

        await quickFill(unhoused.root, "Weekdays 9 to 5");
        expect(acceptSwitch(unhoused.root)?.hasAttribute("disabled")).toBe(
            false,
        );
        expect(
            hasText(unhoused.root, "Set hours for Hamra Clinic below first."),
        ).toBe(false);
    });

    it("goes to the Practice tab from the empty state", async () => {
        const page = await ready(
            await open(bookingSettings({ locations: [], hours: {} })),
            "No locations yet",
        );

        await press(byRole(page.root, "button", "Go to Practice"));
        expect(page.location().search).toBe("?section=practice");
    });

    it("prefills the chosen location when adding time off from its hours", async () => {
        const page = await loaded(await open());
        await press(byRole(page.root, "button", "Add time off at Hamra Clinic"));
        const location = await waitFor(
            () => document.querySelector<HTMLSelectElement>("#block-location"),
            "the location selector",
        );
        expect(location.value).toBe("loc1");
    });

    it("adds time off at once when it runs into nothing", async () => {
        const page = await loaded(
            await open(bookingSettings(), {
                [`POST ${BOOKING}/blocks/preview`]: {
                    data: { appointments: [], requests: [] },
                },
            }),
        );

        await press(byRole(page.root, "button", "Add time off"));
        const dialog = await waitFor(() => byRole(page.root, "dialog"));
        await submit(dialog.querySelector("form"));

        await waitFor(
            () => page.api.calls(`POST ${BOOKING}/blocks`).length === 1,
        );
        expect(
            bodyOf(page.api.last(`POST ${BOOKING}/blocks/preview`)),
        ).toMatchObject({ kind: "full_day", location_id: "" });
        await waitForGone(
            () => byRole(page.root, "dialog"),
            "the time-off form",
        );
    });

    it("lists what time off runs into, and can reject the waiting requests with it", async () => {
        const page = await loaded(
            await open(bookingSettings(), {
                [`POST ${BOOKING}/blocks/preview`]: {
                    data: {
                        appointments: [
                            {
                                date: "Mon 9 Nov",
                                time: "10:00",
                                patient: "Rana Haddad",
                            },
                        ],
                        requests: [
                            {
                                id: "r1",
                                date: "Mon 9 Nov",
                                time: "11:00",
                                patient: "Omar Khalil",
                            },
                        ],
                    },
                },
                [`POST ${BOOKING}/blocks/reject-all`]: {
                    data: { rejected: 1 },
                },
            }),
        );

        await press(byRole(page.root, "button", "Add time off"));
        const dialog = await waitFor(() => byRole(page.root, "dialog"));
        await submit(dialog.querySelector("form"));

        await waitFor(() => hasText(dialog, "Omar Khalil, Mon 9 Nov at 11:00"));
        expect(hasText(dialog, "Rana Haddad, Mon 9 Nov at 10:00")).toBe(true);
        expect(page.api.calls(`POST ${BOOKING}/blocks`)).toHaveLength(0);

        await press(byRole(dialog, "button", "Reject all"));
        await waitFor(
            () =>
                page.api.calls(`POST ${BOOKING}/blocks/reject-all`).length ===
                1,
        );
        expect(page.api.calls(`POST ${BOOKING}/blocks`)).toHaveLength(0);
    });

    it("removes time off after confirming", async () => {
        const block = {
            id: "b1",
            label: "Summer holiday",
            start_date: "2026-08-01",
            end_date: "2026-08-15",
            start_time: null,
            end_time: null,
            location_id: null,
        };
        const page = await loaded(
            await open(bookingSettings({ blocks: [block] }), {
                [`DELETE ${BOOKING}/blocks/:id`]: { data: { blocks: [] } },
            }),
        );
        const row = byRole(byRole(page.root, "list", "Time off")!, "listitem");
        expect(hasText(row!, "Summer holiday")).toBe(true);
        expect(hasText(row!, /Sat 1 Aug 2026 to Sat 15 Aug 2026/)).toBe(true);

        await press(byRole(row!, "button", /^Remove time off /));
        const dialog = await waitFor(() => byRole(page.root, "alertdialog"));
        expect(hasText(dialog, "Remove this time off?")).toBe(true);
        expect(
            hasText(dialog, "Patients will be able to book this time again."),
        ).toBe(true);
        await press(byRole(dialog, "button", "Remove time off"));

        await waitFor(
            () => page.api.calls(`DELETE ${BOOKING}/blocks/:id`).length === 1,
        );
        expect(page.api.last(`DELETE ${BOOKING}/blocks/:id`)?.url).toBe(
            `${BOOKING}/blocks/b1`,
        );
    });

    it("asks before leaving the section with unsaved changes: Keep editing stays, Discard leaves", async () => {
        const page = await loaded(await open());

        await press(acceptSwitch(page.root));
        await page.visit("/settings?section=practice");
        const ask = await waitFor(
            () => byRole(page.root, "alertdialog"),
            "the leave question",
        );
        expect(hasText(ask, "Leave without saving?")).toBe(true);
        expect(page.location().search).toBe("?section=booking");

        await press(byRole(ask, "button", "Keep editing"));
        await waitForGone(() => byRole(page.root, "alertdialog"));
        expect(page.location().search).toBe("?section=booking");
        expect(acceptSwitch(page.root)?.getAttribute("aria-checked")).toBe(
            "false",
        );

        await page.visit("/settings?section=practice");
        await press(
            byRole(
                await waitFor(() => byRole(page.root, "alertdialog")),
                "button",
                "Discard",
            ),
        );
        await waitFor(() => page.location().search === "?section=practice");
    });

    it("leaves without asking when nothing changed", async () => {
        const page = await loaded(await open());

        await page.visit("/settings?section=practice");

        expect(byRole(page.root, "alertdialog")).toBeNull();
        expect(page.location().search).toBe("?section=practice");
    });

    it("shows a day with saved hours as open with its times, and a day without ranges as Closed", async () => {
        const base = bookingSettings();
        const page = await loaded(
            await open({
                ...base,
                hours: {
                    [base.locations[0].id]: {
                        "1": [{ start: "09:00", end: "17:00" }],
                    },
                },
            }),
        );
        await editHours(page.root);

        expect(
            (byLabel(page.root, "Monday start time") as HTMLInputElement).value,
        ).toBe("09:00");
        expect(
            (byLabel(page.root, "Monday end time") as HTMLInputElement).value,
        ).toBe("17:00");
        expect(byLabel(page.root, "Tuesday start time")).toBeNull();
        expect(
            byRole(page.root, "button", "Monday")?.getAttribute("aria-pressed"),
        ).toBe("true");
        expect(
            byRole(page.root, "button", "Tuesday")?.getAttribute(
                "aria-pressed",
            ),
        ).toBe("false");
    });

    it("asks before saving with booking on and every offered place closed, and turns booking off on confirm", async () => {
        const page = await loaded(await open());
        await editHours(page.root);

        await press(byRole(page.root, "button", "Remove Monday hours"));
        await press(saveButton(page.root));

        const ask = await waitFor(
            () => byRole(page.root, "alertdialog"),
            "the all closed question",
        );
        expect(hasText(ask, "Every day is closed")).toBe(true);
        expect(
            hasText(
                ask,
                "This turns off online booking at all locations. Continue?",
            ),
        ).toBe(true);
        expect(page.api.calls(`PUT ${BOOKING}`)).toHaveLength(0);

        await press(byRole(ask, "button", "Keep editing"));
        await waitForGone(() => byRole(page.root, "alertdialog"));
        expect(page.api.calls(`PUT ${BOOKING}`)).toHaveLength(0);

        await press(saveButton(page.root));
        await press(
            byRole(
                await waitFor(() => byRole(page.root, "alertdialog")),
                "button",
                "Turn off and save",
            ),
        );
        await waitFor(() => page.api.calls(`PUT ${BOOKING}`).length === 1);
        const body = bodyOf<
            Pick<BookingSettingsPayload, "form" | "locations" | "hours">
        >(page.api.last(`PUT ${BOOKING}`));
        expect(body.form.enabled).toBe(false);
        expect(
            Object.values(body.hours.loc1).every((day) => day.length === 0),
        ).toBe(true);
    });

    it("shows each place as one summary line with its offered switch, and Edit opens the week", async () => {
        const page = await loaded(await open());

        expect(hasText(page.root, "Mon, 10:00 to 14:00")).toBe(true);
        expect(byLabel(page.root, "Monday start time")).toBeNull();
        expect(byRole(page.root, "button", "Quick fill")).toBeNull();
        expect(
            switchOf(page.root, "booking-offered-loc1")?.getAttribute(
                "aria-checked",
            ),
        ).toBe("true");
        expect(
            byRole(
                page.root,
                "button",
                "Edit hours at Hamra Clinic",
            )?.getAttribute("aria-expanded"),
        ).toBe("false");

        await editHours(page.root);
        expect(
            (byLabel(page.root, "Monday start time") as HTMLInputElement).value,
        ).toBe("10:00");
        expect(
            byRole(
                page.root,
                "button",
                "Done editing hours at Hamra Clinic",
            )?.getAttribute("aria-expanded"),
        ).toBe("true");

        await press(
            byRole(page.root, "button", "Done editing hours at Hamra Clinic"),
        );
        expect(byLabel(page.root, "Monday start time")).toBeNull();
    });

    it("opens and closes days with pills (aria-pressed), and the summary follows", async () => {
        const page = await loaded(await open());
        await editHours(page.root);
        const group = byRole(page.root, "group", "Days open at Hamra Clinic")!;

        expect(allByRole(group, "button")).toHaveLength(7);
        expect(
            byRole(group, "button", "Monday")?.getAttribute("aria-pressed"),
        ).toBe("true");
        expect(
            byRole(group, "button", "Wednesday")?.getAttribute("aria-pressed"),
        ).toBe("false");
        expect(group.querySelector('[role="switch"]')).toBeNull();

        await press(byRole(group, "button", "Wednesday"));
        expect(
            byRole(group, "button", "Wednesday")?.getAttribute("aria-pressed"),
        ).toBe("true");
        expect(
            (byLabel(page.root, "Wednesday start time") as HTMLInputElement)
                .value,
        ).toBe("09:00");
        await press(byRole(group, "button", "Monday"));
        expect(byLabel(page.root, "Monday start time")).toBeNull();
        await press(
            byRole(page.root, "button", "Done editing hours at Hamra Clinic"),
        );
        expect(hasText(page.root, "Wed, 9:00 to 17:00")).toBe(true);
    });

    it("starts a place without hours open, says Not offered online for a place that is off, and opens one on switching it on", async () => {
        const base = bookingSettings();
        const two = [
            ...base.locations,
            {
                id: "loc2",
                name: "Jounieh Clinic",
                address: "Main road",
                offered: false,
                capacity: 1,
                new_duration_min: null,
                returning_duration_min: null,
                min_notice_hours: null,
                daily_cap: null,
            },
        ];
        const page = await loaded(
            await open({ ...base, locations: two, hours: { loc1: {} } }),
        );

        expect(
            byRole(page.root, "button", "Done editing hours at Hamra Clinic"),
        ).not.toBeNull();
        expect(hasText(page.root, "No hours set")).toBe(true);
        expect(hasText(page.root, "Not offered online")).toBe(true);
        expect(
            byRole(page.root, "button", "Edit hours at Jounieh Clinic"),
        ).toBeNull();

        await press(switchOf(page.root, "booking-offered-loc2"));
        expect(
            byRole(page.root, "button", "Done editing hours at Jounieh Clinic"),
        ).not.toBeNull();
    });

    it("keeps a place with a broken range open, and does not let it be closed", async () => {
        const page = await loaded(
            await open(
                bookingSettings({
                    hours: {
                        loc1: { "1": [{ start: "12:00", end: "10:00" }] },
                    },
                }),
            ),
        );

        expect(
            byRole(
                page.root,
                "button",
                "Done editing hours at Hamra Clinic",
            )?.hasAttribute("disabled"),
        ).toBe(true);
        expect(hasText(page.root, "Some times need fixing")).toBe(true);
    });

    it("copies the hours of another place from Quick fill", async () => {
        const base = bookingSettings();
        const two = [
            ...base.locations,
            {
                id: "loc2",
                name: "Jounieh Clinic",
                address: "Main road",
                offered: true,
                capacity: 1,
                new_duration_min: null,
                returning_duration_min: null,
                min_notice_hours: null,
                daily_cap: null,
            },
        ];
        const hours = {
            loc1: { "1": [{ start: "10:00", end: "14:00" }] },
            loc2: {
                "2": [{ start: "08:00", end: "12:00" }],
                "4": [{ start: "08:00", end: "12:00" }],
            },
        };
        const page = await loaded(
            await open({ ...base, locations: two, hours }),
        );
        await editHours(page.root, "Hamra Clinic");

        const menu = await openMenu(page.root, "Quick fill", "Quick fill");
        expect(
            allByRole(menu, "menuitem", /^Copy hours from/).map(
                (item) => item.textContent,
            ),
        ).toEqual(["Copy hours from Jounieh Clinic"]);
        await press(byRole(menu, "menuitem", "Copy hours from Jounieh Clinic"));
        await press(saveButton(page.root));

        await waitFor(() => page.api.calls(`PUT ${BOOKING}`).length === 1);
        const saved = bodyOf<Pick<BookingSettingsPayload, "hours">>(
            page.api.last(`PUT ${BOOKING}`),
        ).hours;
        expect(saved.loc1["2"]).toEqual([{ start: "08:00", end: "12:00" }]);
        expect(saved.loc1["4"]).toEqual([{ start: "08:00", end: "12:00" }]);
        expect(saved.loc1["1"]).toEqual([]);
        expect(saved.loc2["2"]).toEqual([{ start: "08:00", end: "12:00" }]);
    });

    it("titles the settings groups in the kit style, with a helper line each", async () => {
        const page = await loaded(await open());
        await openMore(page.root);

        for (const [title, help] of [
            ["Booking window", "When patients can book and how far ahead."],
            [
                "Capacity and limits",
                "Breaks, limits and how many patients fit in one slot.",
            ],
            ["Email notifications", "Choose whether we email you about new bookings."],
        ]) {
            const heading = byRole(page.root, "button", new RegExp("^" + title));
            expect(heading, title).not.toBeNull();
            expect(heading?.className).not.toContain("uppercase");
            expect(
                hasText(heading!.closest("section")!, help),
                help,
            ).toBe(true);
        }
    });

    describe("the switch is changed but not saved", () => {
        const banner = (root: HTMLElement) =>
            root.querySelector<HTMLElement>("#booking-status [role='status']");
        const offFixture = () => {
            const base = bookingSettings();
            return {
                ...base,
                form: { ...base.form, enabled: false },
                page_status: {
                    ...base.page_status,
                    state: "switched_off",
                    tone: "warning" as const,
                    text: "Off, turn on Accept online bookings.",
                },
            };
        };

        it("says online booking is still on, keeps the saved Live state, and goes back to normal when toggled back", async () => {
            const page = await loaded(await open());
            await press(acceptSwitch(page.root));

            expect(
                hasText(
                    page.root,
                    "Online booking is still on. Save to turn it off.",
                ),
            ).toBe(true);
            expect(hasText(page.root, "Changes not saved yet.")).toBe(false);
            expect(banner(page.root)?.getAttribute("data-state")).toBe("live");

            await press(acceptSwitch(page.root));
            expect(hasText(page.root, "Save to turn it off")).toBe(false);
            expect(hasText(page.root, "Patients can book you online.")).toBe(
                true,
            );
        });

        it("says online booking is still off when the saved page is off", async () => {
            const page = await loaded(await open(offFixture()));
            await press(acceptSwitch(page.root));

            expect(
                hasText(
                    page.root,
                    "Online booking is still off. Save to turn it on.",
                ),
            ).toBe(true);
            expect(banner(page.root)?.getAttribute("data-state")).toBe(
                "switched_off",
            );
        });

        it("keeps the generic text for other unsaved edits", async () => {
            const page = await loaded(await open());
            await quickFill(page.root, "Weekdays 9 to 5");

            expect(hasText(page.root, "Changes not saved yet.")).toBe(true);
            expect(hasText(page.root, "Save to turn it off")).toBe(false);
        });

        it("renders in Arabic", async () => {
            const page = await renderPage(<BookingPanel />, {
                path: SECTION,
                locale: "ar",
                routes: {
                    [`GET ${BOOKING}`]: { data: bookingSettings() },
                    "GET /physio/settings": { data: settingsPayload() },
                },
            });
            await waitFor(
                () => acceptSwitch(page.root) !== null,
                "the booking settings",
            );
            await press(acceptSwitch(page.root));

            expect(
                hasText(
                    page.root,
                    "الحجز عبر الإنترنت لا يزال مفعّلاً. احفظ لإيقافه.",
                ),
            ).toBe(true);
        });
    });
});

describe("BookingPanel: per-location daily limit and blocked numbers (Flow 1, HUS-174 E3, Phase 4.7)", () => {
    const twoPlaces = () =>
        bookingSettings({
            locations: [
                { id: "loc1", name: "Hamra Clinic", address: "Hamra Street", offered: true, capacity: 1, new_duration_min: null, returning_duration_min: null, min_notice_hours: null, daily_cap: null },
                { id: "loc2", name: "Verdun Clinic", address: "Verdun Street", offered: true, capacity: 1, new_duration_min: null, returning_duration_min: null, min_notice_hours: null, daily_cap: null },
            ],
            hours: { loc1: { "1": [{ start: "10:00", end: "14:00" }] }, loc2: { "2": [{ start: "10:00", end: "14:00" }] } },
        });

    it("E3: sets a daily online limit for one location only and saves it with that location", async () => {
        const page = await loaded(await open(twoPlaces()));
        await press(page.root.querySelector("#booking-overrides button"));

        const select = await waitFor(
            () => page.root.querySelector<HTMLSelectElement>("#booking-daily_cap-loc2"),
            "the Verdun daily limit",
        );
        expect(page.root.querySelector("#booking-daily_cap-loc1")).not.toBeNull();
        await choose(select, "5");
        await press(saveButton(page.root));

        await waitFor(() => page.api.calls(`PUT ${BOOKING}`).length === 1);
        const body = bodyOf<Pick<BookingSettingsPayload, "locations">>(page.api.last(`PUT ${BOOKING}`));
        const sent = Object.fromEntries(body.locations.map((row) => [row.id, row.daily_cap ?? null]));
        expect(sent).toEqual({ loc1: null, loc2: 5 });
    });

    it("lists the numbers the administrator blocked, read only, and says to contact the administrator", async () => {
        const page = await loaded(
            await open(
                bookingSettings({
                    blocked_numbers: [
                        { id: "b1", hint: "456", blocked_on: "Dec 12, 2026", everyone: true },
                        { id: "b2", hint: "789", blocked_on: "Dec 14, 2026", everyone: false },
                    ],
                }),
            ),
        );
        const card = await waitFor(
            () => page.root.querySelector<HTMLElement>("#booking-blocked-numbers"),
            "the blocked numbers card",
        );

        expect(hasText(card, "To block a number, contact your administrator.")).toBe(true);
        expect(hasText(card, "Number ending in 456 · Dec 12, 2026 · all clinics")).toBe(true);
        expect(hasText(card, "Number ending in 789 · Dec 14, 2026")).toBe(true);
        expect(card.querySelectorAll("input, select, textarea")).toHaveLength(0);
        const buttons = Array.from(card.querySelectorAll("button")).map((button) => button.textContent ?? "");
        expect(buttons.filter((label) => /block|unblock|remove|add/i.test(label))).toEqual([]);
    });

    it("says when no number is blocked, and reads in Arabic", async () => {
        const page = await renderPage(<BookingPanel />, {
            path: SECTION,
            locale: "ar",
            routes: {
                [`GET ${BOOKING}`]: { data: bookingSettings() },
                "GET /physio/settings": { data: settingsPayload() },
            },
        });
        const card = await waitFor(
            () => page.root.querySelector<HTMLElement>("#booking-blocked-numbers"),
            "the blocked numbers card",
        );

        expect(hasText(card, "لحظر رقم، تواصل مع المسؤول.")).toBe(true);
        expect(hasText(card, "لا توجد أرقام محظورة.")).toBe(true);
    });
});
