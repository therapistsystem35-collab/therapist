import { useSearchParams } from "react-router-dom";
import { BookingCard } from "@/components/common/booking-settings/BookingCard";
import { BookingMasterSwitch } from "@/components/common/booking-settings/BookingControls";
import {
    BOOKING_LINK_ACTION,
    BookingCopyButton,
    BookingLinkAction,
    BookingLinkBlock,
    BookingLinkBox,
    BookingReason,
    BookingSteps,
    BookingStatusLine,
    type BookingStatusLink,
} from "@/components/common/booking-settings/BookingStatus";
import {
    ArrowUpRightIcon,
    DownloadIcon,
    Icon,
    MessageSquareMoreIcon,
    QrCodeIcon,
} from "@/components/common/icons";
import { Popover } from "@/components/common/Popover";
import { InfoTip } from "@/components/common/InfoTip";
import { StatTile } from "@/components/common/StatTile";
import { intlLocale, formatPercent } from "@/lib/dates/format";
import { useLocale } from "@/lib/i18n/I18nProvider";
import { t } from "@/lib/i18n/t";
import {
    BOOKING_QR_PNG_URL,
    BOOKING_QR_SVG_URL,
    type BookingMonthStats,
    type BookingSettingsPayload,
} from "../../../../lib/api/physio/settings";
import { setupStatus, truncateLink, type BookingDraft } from "./logic";

const SUBSCRIPTION_URL = "/physio-dashboard/subscription";
const SAVE_FIRST_ID = "booking-link-save-first";
const key = (name: string) => `physio.settings_booking_tab.${name}`;

/** Where the status line's link goes: the live page in a new tab, or the place on this page (or the subscription, or the Practice tab) that fixes the state. */
function statusLink(
    server: BookingSettingsPayload,
    goPractice: () => void,
): BookingStatusLink | undefined {
    const { state, link_label: label } = server.page_status;
    if (state === "no_location")
        return {
            label: t(key("fix_location")),
            href: "?section=practice",
            onClick: (event) => {
                event.preventDefault();
                goPractice();
            },
        };
    if (state === "no_hours")
        return { label: t(key("fix_hours")), href: "#booking-where-and-when" };
    if (label === null) return undefined;
    if (state === "switched_off") return { label, href: "#booking-enabled" };
    if (state === "subscription_ended")
        return { label, href: SUBSCRIPTION_URL };

    return undefined;
}

/** "Direct 38, WhatsApp 7", or null when no visit carried a source. */
function sourcesLine(
    month: BookingMonthStats,
    number: (value: number) => string,
): string {
    if (month.sources.length === 0) return t(key("stats_month"));
    const shown = month.sources.filter((source) => source.visits > 0);
    if (shown.length === 0) return t(key("stats_month"));
    const items = shown
        .map((source) =>
            t(key("src_item"), {
                source: t(key(`src_${source.key}`)),
                count: number(source.visits),
            }),
        )
        .join(t(key("list_separator")));

    return t(key("stats_month_line"), { items });
}

/** "2 waiting for you, 1 declined": zero parts are left out, and null when nothing is waiting or declined. */
function bookingsHint(
    month: BookingMonthStats,
    number: (value: number) => string,
): string | null {
    const parts = [
        month.waiting > 0
            ? t(key("stat_waiting"), { count: number(month.waiting) })
            : null,
        month.declined > 0
            ? t(key("stat_declined"), { count: number(month.declined) })
            : null,
    ].filter((part): part is string => part !== null);

    return parts.length === 0 ? null : parts.join(t(key("list_separator")));
}

/** Visits, bookings and conversion this month, and where the visits came from. */
function MonthStats({ month }: { month: BookingMonthStats }) {
    const { locale } = useLocale();
    const number = (value: number) =>
        new Intl.NumberFormat(intlLocale(locale)).format(value);

    return (
        <div className="flex flex-col gap-2">
            <div className="grid grid-cols-3 gap-2">
                <StatTile
                    label={t(key("stat_visits"))}
                    value={number(month.visits)}
                    hint={t(key("stat_visits_hint"))}
                    tone="info"
                />
                <StatTile
                    label={t(key("stat_bookings"))}
                    value={number(month.bookings)}
                    hint={bookingsHint(month, number)}
                    tone="success"
                />
                <StatTile
                    label={t(key("stat_conversion"))}
                    tone="primary"
                    value={
                        month.conversion === null
                            ? "\u2014"
                            : formatPercent(month.conversion, locale)
                    }
                    hint={
                        month.conversion === null
                            ? t(key("stat_conversion_empty"))
                            : undefined
                    }
                />
            </div>
            <div className="flex items-center gap-1">
                <p className="text-small text-muted-foreground">
                    {sourcesLine(month, number)}
                </p>
                <InfoTip label={t(key("stats_info_label"))} appearance="card">
                    {t(key("stats_info_text"))}
                </InfoTip>
            </div>
        </div>
    );
}

/** The first card: the booking switch, the page status, the setup steps, the link and what to do with it. */
export function StatusCard({
    server,
    draft,
    dirty,
    onEnabled,
}: {
    server: BookingSettingsPayload;
    draft: BookingDraft;
    dirty: boolean;
    onEnabled: (enabled: boolean) => void;
}) {
    const [, setParams] = useSearchParams();
    const status = setupStatus(draft);
    const locked = !status.canEnable && !draft.form.enabled;
    const reason =
        status.reason === "no_location"
            ? t("physio.settings_booking_tab.reason_no_location")
            : status.reason === "not_offered"
              ? t("physio.settings_booking_tab.reason_not_offered")
              : t("physio.settings_booking_tab.reason_no_hours", {
                    names: status.withoutHours.join(
                        t("physio.settings_booking_tab.list_separator"),
                    ),
                });
    const stepStatus = (done: boolean) =>
        done
            ? t("physio.settings_booking_tab.step_done")
            : t("physio.settings_booking_tab.step_todo");
    // The shared link carries ?src=whatsapp so the Booking tab can say how many visits came from WhatsApp.
    const whatsApp = `https://wa.me/?text=${encodeURIComponent(`${server.link.url}?src=whatsapp`)}`;
    const goPractice = () =>
        setParams(
            (current) =>
                new URLSearchParams({
                    ...Object.fromEntries(current),
                    section: "practice",
                }),
            { replace: true },
        );
    const paused = server.page_status.paused && !dirty;
    // The switch differs from what is saved: the banner says so, the state stays the saved one until Save.
    const switchChanged = draft.form.enabled !== server.form.enabled;

    return (
        <BookingCard
            id="booking-status"
            title={t("physio.settings_booking_tab.heading")}
            headerActions={
                <BookingMasterSwitch
                    id="booking-enabled"
                    label={t("physio.settings_booking_tab.enabled_label")}
                    hint={t("physio.settings_booking_tab.enabled_info")}
                    infoLabel={t("physio.settings_booking_tab.info_label", {
                        label: t("physio.settings_booking_tab.enabled_label"),
                    })}
                    describedBy={locked ? "booking-enabled-reason" : undefined}
                    checked={draft.form.enabled}
                    disabled={locked}
                    onChange={onEnabled}
                />
            }
        >
            {dirty ? (
                <BookingStatusLine
                    tone="warning"
                    state={switchChanged ? server.page_status.state : undefined}
                    label={t("physio.booking_block.page_label")}
                    text={
                        switchChanged
                            ? t(
                                  key(
                                      server.form.enabled
                                          ? "unsaved_turn_off"
                                          : "unsaved_turn_on",
                                  ),
                              )
                            : t("physio.booking_block.status_unsaved")
                    }
                />
            ) : paused ? (
                <BookingStatusLine
                    tone="warning"
                    state="paused"
                    label={t("physio.booking_block.page_label")}
                    text={t(key("paused_text"))}
                />
            ) : (
                <BookingStatusLine
                    tone={server.page_status.tone}
                    state={server.page_status.state}
                    label={t("physio.booking_block.page_label")}
                    text={server.page_status.text}
                    link={statusLink(server, goPractice)}
                />
            )}
            {locked ? (
                <BookingReason id="booking-enabled-reason">
                    {reason}
                </BookingReason>
            ) : null}
            {!server.form.enabled ? (
                <BookingSteps
                    label={t("physio.settings_booking_tab.steps_label")}
                    steps={[
                        {
                            label: t("physio.settings_booking_tab.step_places"),
                            done: status.steps.places,
                            status: stepStatus(status.steps.places),
                        },
                        {
                            label: t("physio.settings_booking_tab.step_hours"),
                            done: status.steps.hours,
                            status: stepStatus(status.steps.hours),
                        },
                        {
                            label: t("physio.settings_booking_tab.step_enable"),
                            done: status.steps.enabled,
                            status: stepStatus(status.steps.enabled),
                        },
                    ]}
                />
            ) : null}
            <BookingLinkBlock
                box={
                    <BookingLinkBox
                        label={t(key("link_label"))}
                        shown={truncateLink(server.link.display)}
                        full={server.link.display}
                    />
                }
                copy={
                    <BookingCopyButton
                        text={server.link.url}
                        label={t(key("copy_link"))}
                        copiedLabel={t(key("copied"))}
                        disabled={dirty}
                        describedBy={SAVE_FIRST_ID}
                    />
                }
                actions={
                    <>
                        <BookingCopyButton
                            quiet
                            text={`${server.link.url}?src=instagram`}
                            label={t(key("copy_instagram_link"))}
                            copiedLabel={t(key("copied"))}
                            disabled={dirty}
                            describedBy={SAVE_FIRST_ID}
                        />
                        <BookingLinkAction
                            label={t(key("share_whatsapp"))}
                            icon={MessageSquareMoreIcon}
                            href={whatsApp}
                            external
                            disabled={dirty}
                            describedBy={SAVE_FIRST_ID}
                        />
                        {dirty ? (
                            <BookingLinkAction
                                label={t(key("qr_button"))}
                                icon={QrCodeIcon}
                                disabled
                                describedBy={SAVE_FIRST_ID}
                            />
                        ) : (
                            <Popover
                                label={t(key("qr_title"))}
                                width="md"
                                align="start"
                                trigger={
                                    <button
                                        type="button"
                                        className={BOOKING_LINK_ACTION}
                                    >
                                        <Icon icon={QrCodeIcon} />
                                        <span>{t(key("qr_button"))}</span>
                                    </button>
                                }
                            >
                                <div className="flex items-center gap-3 max-sm:flex-col">
                                    <img
                                        src={BOOKING_QR_SVG_URL}
                                        width={96}
                                        height={96}
                                        loading="lazy"
                                        alt={t(key("qr_alt"))}
                                        className="size-24 shrink-0 rounded-md border border-border bg-white"
                                    />
                                    <div className="flex min-w-0 flex-col gap-2 max-sm:w-full">
                                        <p className="text-small text-muted-foreground">
                                            {t(key("qr_help"))}
                                        </p>
                                        <a
                                            href={BOOKING_QR_PNG_URL}
                                            download
                                            className={BOOKING_LINK_ACTION}
                                        >
                                            <Icon icon={DownloadIcon} />
                                            <span>
                                                {t(key("qr_download_png"))}
                                            </span>
                                        </a>
                                        <a
                                            href={BOOKING_QR_SVG_URL}
                                            download
                                            className={BOOKING_LINK_ACTION}
                                        >
                                            <Icon icon={DownloadIcon} />
                                            <span>
                                                {t(key("qr_download_svg"))}
                                            </span>
                                        </a>
                                    </div>
                                </div>
                            </Popover>
                        )}
                        <BookingLinkAction
                            label={t(key("open_page"))}
                            icon={ArrowUpRightIcon}
                            href={`${server.link.url}?preview=1`}
                            external
                            disabled={dirty}
                            describedBy={SAVE_FIRST_ID}
                        />
                    </>
                }
                hint={
                    dirty ? (
                        <p
                            id={SAVE_FIRST_ID}
                            className="text-small text-muted-foreground"
                        >
                            {t(key("save_first"))}
                        </p>
                    ) : undefined
                }
            >
                <MonthStats month={server.page_status.month} />
            </BookingLinkBlock>
        </BookingCard>
    );
}
