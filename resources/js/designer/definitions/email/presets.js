import {
    defaultEmailTemplate,
    normalizeEmailTemplate,
} from "@/lib/emailTemplate";

function buildMinimal() {
    const template = defaultEmailTemplate();
    template.page = {
        ...template.page,
        padding_px: 24,
        card_radius: 8,
    };
    template.elements = template.elements
        .filter((element) =>
            ["email-logo", "email-shop-info", "email-customer", "email-button"].includes(
                element.id
            )
        )
        .map((element) => {
            if (element.id === "email-shop-info") {
                return {
                    ...element,
                    style: { ...element.style, margin_bottom: 12 },
                };
            }
            return element;
        });
    return template;
}

function buildBold() {
    const template = defaultEmailTemplate();
    template.page = {
        ...template.page,
        padding_px: 0,
        card_radius: 16,
        color: "#111827",
    };
    template.elements = template.elements.map((element) => {
        if (element.id === "email-logo") {
            return {
                ...element,
                style: {
                    ...element.style,
                    margin_top: 24,
                    margin_bottom: 12,
                },
            };
        }
        if (element.id === "email-shop-name") {
            return {
                ...element,
                style: {
                    ...element.style,
                    align: "center",
                    font_size: 26,
                    font_weight: 700,
                    color: "#ffffff",
                    background: "#111827",
                    padding_top: 18,
                    padding_right: 20,
                    padding_bottom: 18,
                    padding_left: 20,
                    margin_bottom: 0,
                },
            };
        }
        if (element.id === "email-shop-info") {
            return {
                ...element,
                style: {
                    ...element.style,
                    margin_top: 16,
                    padding_left: 24,
                    padding_right: 24,
                },
            };
        }
        if (
            ["email-divider-top", "email-totals", "email-button"].includes(
                element.id
            )
        ) {
            return {
                ...element,
                style: {
                    ...element.style,
                    margin_left: 24,
                    margin_right: 24,
                },
            };
        }
        if (
            [
                "email-receipt-number",
                "email-receipt-date",
                "email-customer",
                "email-items",
                "email-footer-note",
            ].includes(element.id)
        ) {
            return {
                ...element,
                style: {
                    ...element.style,
                    margin_left: 24,
                    margin_right: 24,
                },
            };
        }
        return element;
    });
    return template;
}

export function buildEmailPresets() {
    return [
        {
            id: "receipt-email",
            name: "Receipt",
            description: "Logo, receipt details, itemised table, totals and view button.",
            template: defaultEmailTemplate(),
        },
        {
            id: "minimal-email",
            name: "Minimal",
            description: "A short email with just the essentials and a receipt link.",
            template: normalizeEmailTemplate(buildMinimal()),
        },
        {
            id: "bold-email",
            name: "Bold header",
            description: "A dark shop header with a clean white receipt card.",
            template: normalizeEmailTemplate(buildBold()),
        },
    ];
}
