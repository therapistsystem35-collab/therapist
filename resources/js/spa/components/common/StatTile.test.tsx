// @vitest-environment jsdom
import { describe, expect, it } from "vitest";
import { byRole, hasText } from "@/test/dom";
import { renderPage } from "@/test/renderPage";
import { StatTile } from "./StatTile";

describe("StatTile", () => {
    it("is one group named by its label and its value, so they are read together", async () => {
        const page = await renderPage(<StatTile label="Visits" value="38" />, {
            panel: null,
        });

        expect(byRole(page.root, "group", "Visits 38")).not.toBeNull();
    });

    it("shows the optional hint under the label, and nothing when there is none", async () => {
        const page = await renderPage(
            <>
                <StatTile label="Bookings" value="3" hint="From your link" />
                <StatTile label="Visits" value="0" />
            </>,
            { panel: null },
        );

        expect(hasText(page.root, "From your link")).toBe(true);
        expect(byRole(page.root, "group", "Visits 0")?.children).toHaveLength(
            2,
        );
    });
});
