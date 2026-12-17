import { useImperativeHandle, useState, type Ref } from "react";
import {
    BookingCard,
    BookingNote,
} from "@/components/common/booking-settings/BookingCard";
import {
    BookingTimeOffList,
    BookingTimeOffRow,
} from "@/components/common/booking-settings/BookingTimeOff";
import { Alert } from "@/components/common/Alert";
import { BookingInfo } from "@/components/common/booking-settings/BookingInfo";
import {
    BOOKING_BTN,
    BOOKING_BTN_QUIET,
    BOOKING_BTN_SMALL,
} from "@/components/common/booking-settings/classes";
import { Button } from "@/components/common/Button";
import { DatePicker } from "@/components/common/DatePicker";
import { Field } from "@/components/common/Field";
import { Icon, PlusIcon } from "@/components/common/icons";
import { Input } from "@/components/common/Input";
import { Stack } from "@/components/common/layout/layout";
import { ConfirmModal } from "@/components/common/modal/ConfirmModal";
import { FormModal } from "@/components/common/modal/FormModal";
import { Select } from "@/components/common/Select";
import { Text } from "@/components/common/Text";
import { useFormModal } from "@/lib/hooks/useFormModal";
import { useLocale } from "@/lib/i18n/I18nProvider";
import { t } from "@/lib/i18n/t";
import {
    useAddBlockAndRejectRequests,
    useAddBookingBlock,
    usePreviewBookingBlock,
    useRemoveBookingBlock,
    type BookingBlock,
    type BookingBlockFields,
    type BookingBlockPreview,
    type BookingLocation,
} from "../../../../lib/api/physio/settings";
import { blockWhen, type BlockWhen } from "./logic";

const BLANK_BLOCK: BookingBlockFields = {
    kind: "full_day",
    start_date: "",
    end_date: "",
    start_time: "",
    end_time: "",
    location_id: "",
    label: "",
};
const key = (name: string) => `physio.settings_booking_tab.${name}`;

function blockStartKey(kind: string): string {
    if (kind === "range") return "physio.booking_block.block_first_day";
    if (kind === "partial") return "physio.booking_block.blocks_start_date";

    return "physio.booking_block.block_date";
}

/** How a block reads in a row and in the remove question. */
export function whenText(when: BlockWhen): string {
    if (when.kind === "span") {
        return t(key("block_span"), {
            start: t(key("block_when_time"), {
                date: when.start.date,
                time: when.start.time,
            }),
            end: t(key("block_when_time"), {
                date: when.end.date,
                time: when.end.time,
            }),
        });
    }
    if (when.kind === "timed")
        return t(key("block_when_time"), {
            date: when.date,
            time: t(key("block_span"), { start: when.start, end: when.end }),
        });
    if (when.kind === "day") return when.date;

    return t(key("block_span"), { start: when.start, end: when.end });
}

/** "Time off": the list, "Add time off" and its modal (with what the block runs into), and the remove question. */
export function TimeOffCard({
    ref,
    blocks,
    locations,
}: {
    ref?: Ref<{ addAt: (locationId: string) => void }>;
    blocks: BookingBlock[];
    locations: BookingLocation[];
}) {
    const { locale } = useLocale();
    const [removing, setRemoving] = useState<BookingBlock | null>(null);
    const [preview, setPreview] = useState<BookingBlockPreview | null>(null);
    const block = useFormModal(useAddBookingBlock(), {
        empty: () => BLANK_BLOCK,
        variables: (fields) => fields,
    });
    const form = block.fields;
    const previewBlock = usePreviewBookingBlock();
    const rejectAll = useAddBlockAndRejectRequests();
    const removeBlock = useRemoveBookingBlock();
    const busy = previewBlock.isPending || block.pending || rejectAll.isPending;
    const whenOf = (row: BookingBlock) => whenText(blockWhen(row, locale));

    const check = () =>
        previewBlock.mutate(form, {
            onSuccess: (found) => {
                if (
                    found.appointments.length === 0 &&
                    found.requests.length === 0
                )
                    block.submit();
                else setPreview(found);
            },
        });

    const addAt = (locationId: string) => {
        setPreview(null);
        block.openWith({ ...BLANK_BLOCK, location_id: locationId });
    };
    useImperativeHandle(ref, () => ({ addAt }));

    const addButton = (
        <Button
            variant="secondary"
            faceClassName={`${BOOKING_BTN} ${BOOKING_BTN_QUIET} ${BOOKING_BTN_SMALL} [&_svg]:size-[1.0625rem]`}
            icon={<Icon icon={PlusIcon} />}
            onClick={() => addAt("")}
        >
            {t(key("add_time_off"))}
        </Button>
    );

    return (
        <BookingCard
            id="booking-time-off"
            description={t(key("time_off_save"))}
            title={t(key("time_off"))}
            tip={
                <BookingInfo
                    label={t(key("info_label"), { label: t(key("time_off")) })}
                >
                    {t(key("time_off_info"))}
                </BookingInfo>
            }
            headerActions={blocks.length === 0 ? undefined : addButton}
        >
            {blocks.length === 0 ? (
                <div className="flex flex-wrap items-center gap-x-4 gap-y-2.5">
                    <BookingNote>{t(key("no_time_off"))}</BookingNote>
                    {addButton}
                </div>
            ) : (
                <BookingTimeOffList label={t(key("time_off"))}>
                    {blocks.map((row) => (
                        <BookingTimeOffRow
                            key={row.id}
                            when={whenOf(row)}
                            where={
                                row.location_id
                                    ? (locations.find(
                                          (location) =>
                                              location.id === row.location_id,
                                      )?.name ?? t(key("a_location")))
                                    : t(key("all_locations"))
                            }
                            note={row.label}
                            removeLabel={t(key("remove_time_off_label"), {
                                when: whenOf(row),
                            })}
                            disabled={removeBlock.isPending}
                            onRemove={() => setRemoving(row)}
                        />
                    ))}
                </BookingTimeOffList>
            )}

            <ConfirmModal
                title={t(key("delete_title"))}
                subtitle={t(key("delete_subtitle"))}
                dialogId="booking-block-remove"
                open={removing !== null}
                locked={removeBlock.isPending}
                onClose={() => setRemoving(null)}
                onConfirm={() => {
                    if (removing)
                        removeBlock.mutate(removing.id, {
                            onSuccess: () => setRemoving(null),
                        });
                }}
                confirmLabel={t(key("remove_time_off"))}
                cancelLabel={t(key("keep_it"))}
                busy={removeBlock.isPending}
                busyLabel={t(key("removing"))}
                variant="danger"
            >
                <Text weight="semibold">
                    {removing ? whenOf(removing) : ""}
                </Text>
            </ConfirmModal>

            <FormModal
                title={t(key("add_time_off"))}
                subtitle={t("physio.booking_block.block_subtitle")}
                dialogId="booking-block"
                {...block.modal}
                locked={busy}
                busy={busy}
                submitLabel={t(key("add_time_off"))}
                busyLabel={t(key("checking"))}
                footer={
                    preview === null ? undefined : (
                        <>
                            <Button
                                variant="secondary"
                                disabled={busy}
                                onClick={() => setPreview(null)}
                            >
                                {t("physio.booking_block.go_back")}
                            </Button>
                            {preview.requests.length > 0 ? (
                                <Button
                                    variant="danger"
                                    disabled={busy}
                                    busy={rejectAll.isPending}
                                    onClick={() =>
                                        rejectAll.mutate(form, {
                                            onSuccess: block.close,
                                        })
                                    }
                                >
                                    {t("physio.booking_block.reject_all")}
                                </Button>
                            ) : null}
                            <Button
                                busy={block.pending}
                                disabled={busy}
                                onClick={block.submit}
                            >
                                {t(
                                    preview.requests.length > 0
                                        ? "physio.booking_block.keep_and_add"
                                        : "physio.booking_block.add_anyway",
                                )}
                            </Button>
                        </>
                    )
                }
                formId={preview === null ? "booking-block-form" : undefined}
            >
                <form
                    id="booking-block-form"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!event.currentTarget.reportValidity()) return;
                        setPreview(null);
                        check();
                    }}
                >
                    <fieldset disabled={busy}>
                        <Field
                            id="block-kind"
                            label={t("physio.booking_block.block_type")}
                        >
                            <Select
                                id="block-kind"
                                value={form.kind}
                                onChange={(event) =>
                                    block.set({
                                        kind: event.target.value,
                                        end_date: "",
                                        start_time: "",
                                        end_time: "",
                                    })
                                }
                            >
                                <option value="full_day">
                                    {t("physio.booking_block.kind_full_day")}
                                </option>
                                <option value="range">
                                    {t("physio.booking_block.kind_range")}
                                </option>
                                <option value="partial">
                                    {t(
                                        "physio.booking_block.blocks_kind_timed",
                                    )}
                                </option>
                            </Select>
                        </Field>
                        <Field
                            id="block-location"
                            label={t("physio.booking_block.block_where")}
                        >
                            <Select
                                id="block-location"
                                value={form.location_id}
                                onChange={(event) =>
                                    block.set({
                                        location_id: event.target.value,
                                    })
                                }
                            >
                                <option value="">
                                    {t("physio.booking_block.all_locations")}
                                </option>
                                {locations.map((location) => (
                                    <option
                                        key={location.id}
                                        value={location.id}
                                    >
                                        {location.name}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                        <Field
                            id="block-start"
                            label={t(blockStartKey(form.kind))}
                            required
                        >
                            <DatePicker
                                id="block-start"
                                required
                                value={form.start_date}
                                onChange={(value) =>
                                    block.set({ start_date: value })
                                }
                            />
                        </Field>
                        {form.kind === "partial" ? (
                            <Field
                                id="block-from"
                                label={t("physio.booking_block.block_from")}
                                required
                            >
                                <Input
                                    id="block-from"
                                    type="time"
                                    dir="ltr"
                                    required
                                    value={form.start_time}
                                    onChange={(event) =>
                                        block.set({
                                            start_time: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                        ) : null}
                        {form.kind !== "full_day" ? (
                            <Field
                                id="block-end"
                                label={t(
                                    form.kind === "range"
                                        ? "physio.booking_block.block_last_day"
                                        : "physio.booking_block.blocks_end_date",
                                )}
                                hint={
                                    form.kind === "partial"
                                        ? t(
                                              "physio.booking_block.blocks_end_date_hint",
                                          )
                                        : undefined
                                }
                            >
                                <DatePicker
                                    id="block-end"
                                    value={form.end_date}
                                    onChange={(value) =>
                                        block.set({ end_date: value })
                                    }
                                />
                            </Field>
                        ) : null}
                        {form.kind === "partial" ? (
                            <Field
                                id="block-until"
                                label={t("physio.booking_block.block_until")}
                                required
                            >
                                <Input
                                    id="block-until"
                                    type="time"
                                    dir="ltr"
                                    required
                                    value={form.end_time}
                                    onChange={(event) =>
                                        block.set({
                                            end_time: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                        ) : null}
                        <Field
                            id="block-label"
                            label={t("physio.booking_block.block_note")}
                        >
                            <Input
                                id="block-label"
                                maxLength={100}
                                placeholder={t(
                                    "physio.booking_block.block_note_placeholder",
                                )}
                                value={form.label}
                                onChange={(event) =>
                                    block.set({ label: event.target.value })
                                }
                            />
                        </Field>
                    </fieldset>
                    {preview !== null ? (
                        <Stack gap="2">
                            {preview.appointments.length > 0 ? (
                                <Alert
                                    tone="warning"
                                    title={t(
                                        "physio.booking_block.preview_appointments",
                                    )}
                                >
                                    {t(
                                        "physio.booking_block.preview_appointments_hint",
                                    )}
                                    <ul>
                                        {preview.appointments.map((row) => (
                                            <li
                                                key={`${row.date}-${row.time}-${row.patient}`}
                                            >
                                                {t(
                                                    "physio.booking_block.preview_item",
                                                    {
                                                        patient: row.patient,
                                                        date: row.date,
                                                        time: row.time,
                                                    },
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                </Alert>
                            ) : null}
                            {preview.requests.length > 0 ? (
                                <Alert
                                    tone="warning"
                                    title={t(
                                        "physio.booking_block.preview_requests",
                                    )}
                                >
                                    {t(
                                        "physio.booking_block.preview_requests_hint",
                                    )}
                                    <ul>
                                        {preview.requests.map((row) => (
                                            <li key={row.id}>
                                                {t(
                                                    "physio.booking_block.preview_item",
                                                    {
                                                        patient: row.patient,
                                                        date: row.date,
                                                        time: row.time,
                                                    },
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                </Alert>
                            ) : null}
                        </Stack>
                    ) : null}
                </form>
            </FormModal>
        </BookingCard>
    );
}
