import {
    TABLE_COLUMNS,
    createReceiptBlock,
    defaultReceiptTemplate,
    normalizeReceiptTemplate,
} from "@/lib/receiptTemplate";

const clone = (value) => JSON.parse(JSON.stringify(value));

function block(type, id, { style = {}, ...rest } = {}) {
    const created = createReceiptBlock(type);
    return {
        ...created,
        ...rest,
        id,
        style: { ...created.style, ...style },
    };
}

function buildCompact() {
    const template = defaultReceiptTemplate();
    const removeIds = new Set([
        "logo",
        "footer-note-2",
        "divider-barcode-top",
        "divider-barcode-bottom",
    ]);
    const allowedColumns = new Set(["name", "qty", "price", "total"]);

    return {
        ...template,
        page: {
            ...template.page,
            padding_mm: 3,
            font_size: 11,
        },
        elements: template.elements
            .filter((element) => !removeIds.has(element.id))
            .map((element) => {
                if (element.id === "shop-name") {
                    return {
                        ...element,
                        style: { ...element.style, font_size: 18 },
                    };
                }
                if (element.type === "divider") {
                    return {
                        ...element,
                        style: {
                            ...element.style,
                            margin_top: 8,
                            margin_bottom: 8,
                        },
                    };
                }
                if (element.type === "items_table") {
                    return {
                        ...element,
                        layout: "single",
                        columns: TABLE_COLUMNS.filter((column) =>
                            allowedColumns.has(column.field)
                        ).map((column) => ({ ...column })),
                        style: { ...element.style, cell_padding: 1.5 },
                    };
                }
                if (element.type === "totals" || element.type === "payments") {
                    return {
                        ...element,
                        style: { ...element.style, font_size: 11 },
                    };
                }
                return element;
            }),
    };
}

function buildMinimal() {
    const elements = [
        block("shop_name", "minimal-shop-name", {
            style: {
                align: "center",
                font_size: 22,
                font_weight: 700,
                uppercase: true,
                letter_spacing: 1.5,
                margin_bottom: 2,
            },
        }),
        block("shop_info", "minimal-shop-info", {
            style: { align: "center", font_size: 11, margin_bottom: 0 },
        }),
        block("divider", "minimal-divider-top", {
            style: {
                line_style: "dashed",
                line_width: 1,
                margin_top: 12,
                margin_bottom: 12,
            },
        }),
        block("receipt_number", "minimal-receipt-number", {
            style: { align: "center", font_size: 12, font_weight: 700 },
        }),
        block("receipt_date", "minimal-receipt-date", {
            style: { align: "center", font_size: 11, font_weight: 400 },
        }),
        block("cashier", "minimal-cashier", {
            style: { align: "center", font_size: 11, font_weight: 400 },
        }),
        block("divider", "minimal-divider-mid", {
            style: {
                line_style: "solid",
                line_width: 1,
                margin_top: 12,
                margin_bottom: 12,
            },
        }),
        block("items_table", "minimal-items", {
            layout: "single",
            columns: [
                { ...TABLE_COLUMNS.find((c) => c.field === "name") },
                { ...TABLE_COLUMNS.find((c) => c.field === "qty") },
                { ...TABLE_COLUMNS.find((c) => c.field === "total") },
            ],
            style: { align: "left", font_size: 11, cell_padding: 2 },
        }),
        block("totals", "minimal-totals", {
            rows: { subtotal: true, discount: false, total: true },
            style: { align: "right", font_size: 11, margin_bottom: 2 },
        }),
        block("payments", "minimal-payments", {
            rows: { paid: true, balance: true, change: false },
            style: { align: "right", font_size: 11, margin_bottom: 2 },
        }),
        block("divider", "minimal-divider-bottom", {
            style: {
                line_style: "dashed",
                line_width: 1,
                margin_top: 12,
                margin_bottom: 12,
            },
        }),
        block("text", "minimal-footer-note", {
            binding: "receipt_note",
            style: {
                align: "center",
                font_size: 11,
                font_weight: 600,
                margin_bottom: 0,
            },
        }),
    ];

    return {
        version: 1,
        page: {
            width_mm: 80,
            padding_mm: 5,
            font_family: "Arial, sans-serif",
            font_size: 11,
            color: "#111111",
            background: "#ffffff",
        },
        elements,
    };
}

export function buildReceiptPresets() {
    const classic = defaultReceiptTemplate();
    return [
        {
            id: "classic",
            name: "Classic",
            description: "Logo, two-line items, totals, payments and barcode.",
            template: normalizeReceiptTemplate(classic),
        },
        {
            id: "compact",
            name: "Compact",
            description: "Tighter spacing and single-row items for busy tills.",
            template: normalizeReceiptTemplate(buildCompact()),
        },
        {
            id: "minimal",
            name: "Minimal",
            description: "Centered header with a clean single-column layout.",
            template: normalizeReceiptTemplate(buildMinimal()),
        },
    ];
}
