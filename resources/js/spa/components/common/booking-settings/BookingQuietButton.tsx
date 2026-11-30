import type { ComponentProps } from "react";
import { Button } from "@/components/common/Button";
import { BOOKING_BTN, BOOKING_BTN_QUIET, BOOKING_BTN_SMALL } from "./classes";

/** The compact white outlined button of the Booking tab (Filament .bkset__btn-quiet + .bkset__btn-small). */
export function BookingQuietButton(props: Omit<ComponentProps<typeof Button>, "variant" | "faceClassName">) {
    return <Button variant="secondary" faceClassName={`${BOOKING_BTN} ${BOOKING_BTN_QUIET} ${BOOKING_BTN_SMALL}`} {...props} />;
}
