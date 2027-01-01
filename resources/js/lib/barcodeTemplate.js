import { nanoid } from "nanoid";
import dayjs from "dayjs";

export const BARCODE_TEMPLATE_VERSION = 1;

export const BARCODE_BLOCK_LIBRARY = [
    { type: "barcode", label: "Barcode", hint: "Scannable product barcode" },
    { type: "product_name", label: "Product name", hint: "Product name from the item" },
    { type: "price", label: "Price", hint: "Selling price of the item" },
    { type: "store_name", label: "Store name", hint: "Shop name from settings" },
    { type: "barcode_code", label: "Barcode number", hint: "The code printed under the bars" },
    { type: "date", label: "Date", hint: "Current date" },
    { type: "divider", label: "Divider", hint: "Solid or dashed line" },
    { type: "spacer", label: "Spacer", hint: "Empty vertical space" },
    { type: "text", label: "Text", hint: "Static text or a data field" },
    { type: "box", label: "Box", hint: "Bordered or shaded text box" },
    { type: "columns", label: "Columns", hint: "2 or 3 column layout" },
];

export const BARCODE_BINDINGS = [
    { value: "custom", label: "Custom text" },
    { value: "product_name", label: "Product name" },
    { value: "price", label: "Price" },
    { value: "barcode_code", label: "Barcode code" },
    { value: "store_name", label: "Store name" },
    { value: "date", label: "Date" },
];

const DEFAULT_STYLE_BY_TYPE = {
    barcode: {
        align: "center",
        barcode_format: "CODE128",
        barcode_width: 1.5,
        barcode_height: 35,
        barcode_font_size: 14,
        barcode_show_value: true,
        margin_bottom: 4,
    },
    product_name: {
        align: "center",
        font_size: 12,
        font_weight: 700,
        margin_bottom: 2,
    },
    price: {
        align: "center",
        font_size: 11,
        font_weight: 700,
        margin_bottom: 0,
    },
    store_name: {
        align: "center",
        font_size: 11,
        font_weight: 700,
        margin_bottom: 2,
    },
    barcode_code: {
        align: "center",
        font_size: 10,
        font_weight: 400,
        margin_bottom: 2,
    },
    date: {
        align: "center",
        font_size: 9,
        font_weight: 400,
        margin_bottom: 2,
    },
    divider: {
        align: "left",
        line_style: "dashed",
        line_width: 1,
        margin_top: 6,
        margin_bottom: 6,
    },
    spacer: { align: "left", height: 8 },
    text: {
        align: "center",
        font_size: 10,
        font_weight: 400,
        margin_bottom: 0,
    },
    box: {
        align: "center",
        font_size: 10,
        padding: 5,
        border_style: "solid",
        border_width: 1,
        border_color: "#000000",
        background: "transparent",
        margin_bottom: 2,
    },
    columns: {
        column_count: 2,
        column_gap: 6,
        stack_on_mobile: false,
        margin_top: 2,
        margin_bottom: 4,
    },
};

const DEFAULT_TEMPLATE = {
    version: BARCODE_TEMPLATE_VERSION,
    page: {
        width_mm: 40,
        padding_mm: 2,
        font_family: "Arial, sans-serif",
        font_size: 11,
        color: "#000000",
        background: "#ffffff",
    },
    elements: [
        {
            id: "label-store-name",
            type: "store_name",
            style: { ...DEFAULT_STYLE_BY_TYPE.store_name },
        },
        {
            id: "label-barcode",
            type: "barcode",
            style: { ...DEFAULT_STYLE_BY_TYPE.barcode },
        },
        {
            id: "label-product-name",
            type: "product_name",
            style: { ...DEFAULT_STYLE_BY_TYPE.product_name },
        },
        {
            id: "label-divider",
            type: "divider",
            style: { ...DEFAULT_STYLE_BY_TYPE.divider },
        },
        {
            id: "label-price",
            type: "price",
            style: { ...DEFAULT_STYLE_BY_TYPE.price },
        },
    ],
};

export function createBarcodeBlock(type) {
    const block = {
        id: `${type}-${nanoid(7)}`,
        type,
        style: { ...(DEFAULT_STYLE_BY_TYPE[type] ?? {}) },
    };

    if (type === "text" || type === "box") {
        block.binding = "custom";
        block.text =
            type === "box" ? "Special offer" : "Thank you for your purchase!";
    }

    if (type === "columns") {
        block.columns = [[], []];
    }

    return block;
}

export function defaultBarcodeTemplate() {
    return JSON.parse(JSON.stringify(DEFAULT_TEMPLATE));
}

export function normalizeBarcodeTemplate(raw) {
    let source = raw;

    if (typeof raw === "string") {
        try {
            source = raw.trim() ? JSON.parse(raw) : null;
        } catch {
            source = null;
        }
    }

    if (!source || typeof source !== "object" || Array.isArray(source)) {
        return defaultBarcodeTemplate();
    }

    const fallback = defaultBarcodeTemplate();
    const page = {
        ...fallback.page,
        ...(source.page && typeof source.page === "object" ? source.page : {}),
    };
    page.width_mm = clampNumber(page.width_mm, 20, 120, 40);
    page.padding_mm = clampNumber(page.padding_mm, 0, 20, 2);
    page.font_size = clampNumber(page.font_size, 8, 30, 11);
    page.font_family = String(page.font_family || fallback.page.font_family);
    page.color = String(page.color || "#000000");
    page.background = String(page.background || "#ffffff");

    const allowedTypes = BARCODE_BLOCK_LIBRARY.map((item) => item.type);
    const elements = Array.isArray(source.elements)
        ? source.elements
              .filter(
                  (element) =>
                      element &&
                      typeof element === "object" &&
                      allowedTypes.includes(element.type)
              )
              .map((element) => {
                  const template = createBarcodeBlock(element.type);
                  const normalized = {
                      ...template,
                      ...element,
                      id: element.id ? String(element.id) : template.id,
                      style: {
                          ...template.style,
                          ...(element.style && typeof element.style === "object"
                              ? element.style
                              : {}),
                      },
                  };

                  if (element.type === "text" || element.type === "box") {
                      normalized.binding = element.binding || "custom";
                      normalized.text =
                          element.text ?? template.text ?? "";
                  }

                  if (element.type === "columns") {
                      const count =
                          Number(normalized.style?.column_count) === 3
                              ? 3
                              : 2;
                      normalized.style = {
                          ...normalized.style,
                          column_count: count,
                          column_gap: clampNumber(
                              normalized.style?.column_gap,
                              0,
                              100,
                              6
                          ),
                          stack_on_mobile: Boolean(
                              normalized.style?.stack_on_mobile
                          ),
                      };
                      const sourceColumns = Array.isArray(element.columns)
                          ? element.columns
                          : [];
                      const childTypes = BARCODE_BLOCK_LIBRARY.map(
                          (item) => item.type
                      ).filter((type) => type !== "columns");
                      normalized.columns = Array.from(
                          { length: count },
                          (_, columnIndex) =>
                              (sourceColumns[columnIndex] || [])
                                  .filter(
                                      (child) =>
                                          child &&
                                          typeof child === "object" &&
                                          childTypes.includes(child.type)
                                  )
                                  .map((child) => normalizeBarcodeElement(child))
                      );
                  }

                  return normalized;
              })
        : fallback.elements;

    return {
        version: BARCODE_TEMPLATE_VERSION,
        page,
        elements,
    };
}

function normalizeBarcodeElement(element) {
    const template = createBarcodeBlock(element.type);
    const normalized = {
        ...template,
        ...element,
        id: element.id ? String(element.id) : template.id,
        style: {
            ...template.style,
            ...(element.style && typeof element.style === "object"
                ? element.style
                : {}),
        },
    };

    if (element.type === "text" || element.type === "box") {
        normalized.binding = element.binding || "custom";
        normalized.text = element.text ?? template.text ?? "";
    }

    return normalized;
}

export function clampNumber(value, min, max, fallback) {
    const parsed = Number.parseFloat(value);
    if (Number.isNaN(parsed)) {
        return fallback;
    }
    return Math.min(max, Math.max(min, parsed));
}

export function sampleBarcodeData(settings = {}) {
    return {
        product_name: "Sample Product",
        price: "1,000.00",
        barcode_code: "8718719850268",
        store_name: settings.shop_name || "Main Store",
        date: dayjs().format("DD MMM YYYY"),
    };
}

export function resolveBarcodeBinding(binding, data) {
    if (!binding || binding === "custom") return "";
    return data?.[binding] ?? "";
}
