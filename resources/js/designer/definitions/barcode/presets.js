import {
    createBarcodeBlock,
    defaultBarcodeTemplate,
    normalizeBarcodeTemplate,
} from "@/lib/barcodeTemplate";

function block(type, id, { style = {}, ...rest } = {}) {
    const created = createBarcodeBlock(type);
    return {
        ...created,
        ...rest,
        id,
        style: { ...created.style, ...style },
    };
}

function buildCompact() {
    const template = defaultBarcodeTemplate();
    return {
        ...template,
        page: { ...template.page, padding_mm: 1, font_size: 10 },
        elements: [
            block("product_name", "compact-product-name", {
                style: { align: "center", font_size: 11, font_weight: 700 },
            }),
            block("barcode", "compact-barcode", {
                style: {
                    align: "center",
                    barcode_width: 1.3,
                    barcode_height: 30,
                    barcode_font_size: 12,
                    barcode_show_value: true,
                    margin_bottom: 2,
                },
            }),
            block("price", "compact-price", {
                style: { align: "center", font_size: 10, font_weight: 700 },
            }),
        ],
    };
}

function buildWide() {
    const template = defaultBarcodeTemplate();
    return {
        ...template,
        page: { ...template.page, width_mm: 60, padding_mm: 3, font_size: 12 },
        elements: [
            block("store_name", "wide-store-name", {
                style: { align: "center", font_size: 13, font_weight: 700 },
            }),
            block("product_name", "wide-product-name", {
                style: { align: "center", font_size: 13, font_weight: 700 },
            }),
            block("barcode", "wide-barcode", {
                style: {
                    align: "center",
                    barcode_width: 2,
                    barcode_height: 42,
                    barcode_font_size: 15,
                    barcode_show_value: true,
                    margin_bottom: 4,
                },
            }),
            block("divider", "wide-divider", {
                style: {
                    line_style: "solid",
                    line_width: 1,
                    margin_top: 4,
                    margin_bottom: 4,
                },
            }),
            block("price", "wide-price", {
                style: { align: "right", font_size: 13, font_weight: 700 },
            }),
        ],
    };
}

export function buildBarcodePresets() {
    return [
        {
            id: "standard-label",
            name: "Standard",
            description: "Store name, barcode, product name and price on a 40mm label.",
            template: normalizeBarcodeTemplate(defaultBarcodeTemplate()),
        },
        {
            id: "compact-label",
            name: "Compact",
            description: "Three-block label with tighter spacing for small rolls.",
            template: normalizeBarcodeTemplate(buildCompact()),
        },
        {
            id: "wide-label",
            name: "Wide",
            description: "A larger 60mm label with bolder text and barcode.",
            template: normalizeBarcodeTemplate(buildWide()),
        },
    ];
}
