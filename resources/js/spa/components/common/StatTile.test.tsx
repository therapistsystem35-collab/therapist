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

    it("is neutral by default and takes each tone's container and value classes", async () => {
        const page = await renderPage(
            <>
                <StatTile label="Plain" value="1" />
                <StatTile label="Info" value="2" tone="info" />
                <StatTile label="Success" value="3" tone="success" />
                <StatTile label="Primary" value="4" tone="primary" />
            </>,
            { panel: null },
        );
        const classes = (name: string) => {
            const group = byRole(page.root, "group", name);
            return [group?.className ?? "", group?.firstElementChild?.className ?? ""];
        };

        expect(classes("Plain 1")[0]).toContain("border-border bg-muted");
        expect(classes("Plain 1")[1]).toContain("text-foreground");
        expect(classes("Info 2")[0]).toContain("border-info/20 bg-info/10");
        expect(classes("Info 2")[1]).toContain("text-info-soft-foreground");
        expect(classes("Success 3")[0]).toContain("border-success/20 bg-success/10");
        expect(classes("Success 3")[1]).toContain("text-success-soft-foreground");
        expect(classes("Primary 4")[0]).toContain("border-primary/20 bg-primary-soft");
        expect(classes("Primary 4")[1]).toContain("text-primary");
    });
});
