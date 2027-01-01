import { nanoid } from "nanoid";
import { TABLE_COLUMNS, sampleReceiptData } from "./receiptTemplate";
import defaultEmailTemplateJson from "../../email-templates/sale-receipt-default.json";

export const EMAIL_TEMPLATE_VERSION = 1;

export const EMAIL_BLOCK_LIBRARY = [
    { type: "logo", label: "Logo", hint: "Shop logo image" },
    { type: "shop_name", label: "Shop name", hint: "Shop name from settings" },
    { type: "shop_info", label: "Address & contact", hint: "Shop address and phone" },
    { type: "receipt_number", label: "Receipt number", hint: "Receipt / invoice number" },
    { type: "receipt_date", label: "Receipt date", hint: "Date and time of the sale" },
    { type: "customer", label: "Customer", hint: "Customer name" },
    { type: "cashier", label: "Cashier", hint: "Staff member who made the sale" },
    { type: "heading", label: "Heading", hint: "Section title" },
    { type: "text", label: "Text", hint: "Static text or a data field" },
    { type: "button", label: "Button", hint: "Call-to-action link" },
    { type: "items_table", label: "Items table", hint: "Repeatable product rows" },
    { type: "totals", label: "Totals", hint: "Subtotal, discount, total and payments" },
    { type: "divider", label: "Divider", hint: "Solid or dashed line" },
    { type: "spacer", label: "Spacer", hint: "Empty vertical space" },
    { type: "columns", label: "Columns", hint: "2 or 3 column layout" },
];

export const EMAIL_BINDINGS = [
    { value: "custom", label: "Custom text" },
    { value: "shop_name", label: "Shop name" },
    { value: "shop_address", label: "Shop address" },
    { value: "shop_contact", label: "Shop contact" },
    { value: "receipt_number", label: "Receipt number" },
    { value: "receipt_date", label: "Receipt date" },
    { value: "cashier", label: "Cashier" },
    { value: "customer", label: "Customer" },
    { value: "receipt_note", label: "Receipt note" },
    { value: "receipt_note2", label: "Second receipt note" },
    { value: "total", label: "Grand total" },
    { value: "paid", label: "Paid" },
    { value: "balance", label: "Balance" },
];

export const EMAIL_TABLE_COLUMNS = TABLE_COLUMNS.map((column) => ({ ...column }));

const DEFAULT_STYLE_BY_TYPE = {
    logo: { align: "center", logo_width: 120, margin_bottom: 10 },
    shop_name: { align: "center", font_size: 22, font_weight: 700, margin_bottom: 4 },
    shop_info: { align: "center", font_size: 12, margin_bottom: 8 },
    receipt_number: { align: "left", font_size: 13, font_weight: 600, margin_bottom: 3 },
    receipt_date: { align: "left", font_size: 13, font_weight: 400, margin_bottom: 3 },
    customer: { align: "left", font_size: 13, font_weight: 400, margin_bottom: 8 },
    cashier: { align: "left", font_size: 13, font_weight: 400, margin_bottom: 3 },
    heading: { align: "left", font_size: 20, font_weight: 700, margin_bottom: 8 },
    text: { align: "left", font_size: 14, font_weight: 400, margin_bottom: 8 },
    button: {
        align: "center",
        font_size: 14,
        font_weight: 600,
        color: "#ffffff",
        background: "#2563eb",
        border_radius: 8,
        padding_top: 10,
        padding_right: 18,
        padding_bottom: 10,
        padding_left: 18,
        margin_top: 8,
        margin_bottom: 12,
    },
    items_table: {
        align: "left",
        font_size: 13,
        font_weight: 400,
        margin_bottom: 8,
        cell_padding: 6,
    },
    totals: {
        align: "right",
        font_size: 13,
        font_weight: 700,
        margin_bottom: 12,
    },
    divider: {
        align: "left",
        line_style: "dashed",
        line_width: 1,
        color: "#e5e7eb",
        margin_top: 12,
        margin_bottom: 12,
    },
    spacer: { align: "left", height: 12 },
    columns: {
        column_count: 2,
        column_gap: 16,
        stack_on_mobile: true,
        margin_top: 8,
        margin_bottom: 10,
    },
};

const DEFAULT_ROWS = {
    subtotal: true,
    discount: true,
    total: true,
    paid: true,
    balance: true,
    change: false,
};

function defaultColumns() {
    return EMAIL_TABLE_COLUMNS.map((column) => ({ ...column }));
}

export function createEmailBlock(type) {
    const block = {
        id: `email-${type}-${nanoid(7)}`,
        type,
        style: { ...(DEFAULT_STYLE_BY_TYPE[type] ?? {}) },
    };

    if (type === "items_table") {
        block.columns = defaultColumns();
        block.show_header = true;
    }

    if (type === "totals") {
        block.rows = { ...DEFAULT_ROWS };
    }

    if (type === "text") {
        block.binding = "custom";
        block.text = "Thank you for your business!";
    }

    if (type === "heading") {
        block.text = "Your receipt";
    }

    if (type === "button") {
        block.label = "View receipt";
        block.url_binding = "receipt_url";
    }

    if (type === "columns") {
        block.columns = [[], []];
    }

    return block;
}

export function defaultEmailTemplate() {
    return normalizeEmailTemplate(JSON.parse(JSON.stringify(defaultEmailTemplateJson)));
}

export function normalizeEmailTemplate(raw) {
    let source = raw;

    if (typeof raw === "string") {
        try {
            source = raw.trim() ? JSON.parse(raw) : null;
        } catch {
            source = null;
        }
    }

    if (!source || typeof source !== "object" || Array.isArray(source)) {
        source = defaultEmailTemplateJson;
    }

    const fallbackPage = defaultEmailTemplateJson.page;
    const page = {
        ...fallbackPage,
        ...(source.page && typeof source.page === "object" ? source.page : {}),
    };
    page.width_px = clampNumber(page.width_px, 480, 720, 600);
    page.padding_px = clampNumber(page.padding_px, 0, 64, 28);
    page.font_size = clampNumber(page.font_size, 8, 32, 14);
    page.card_radius = clampNumber(page.card_radius, 0, 40, 12);
    page.font_family = String(page.font_family || fallbackPage.font_family);
    page.color = String(page.color || fallbackPage.color);
    page.background = String(page.background || fallbackPage.background);
    page.card_background = String(
        page.card_background || fallbackPage.card_background
    );

    const allowedTypes = EMAIL_BLOCK_LIBRARY.map((item) => item.type);
    const elements = Array.isArray(source.elements)
        ? source.elements
              .filter(
                  (element) =>
                      element &&
                      typeof element === "object" &&
                      allowedTypes.includes(element.type)
              )
              .map((element) => normalizeEmailElement(element))
        : defaultEmailTemplateJson.elements.map((element) =>
              normalizeEmailElement(element)
          );

    return {
        version: EMAIL_TEMPLATE_VERSION,
        page,
        elements,
    };
}

function normalizeEmailElement(element) {
    const template = createEmailBlock(element.type);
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

    if (element.type === "items_table") {
        const savedColumns = Array.isArray(element.columns) ? element.columns : null;
        normalized.columns = savedColumns?.length
            ? savedColumns
                  .filter((column) =>
                      EMAIL_TABLE_COLUMNS.some(
                          (item) => item.field === column.field
                      )
                  )
                  .map((column) => ({
                      ...EMAIL_TABLE_COLUMNS.find(
                          (item) => item.field === column.field
                      ),
                      ...column,
                  }))
            : defaultColumns();
        normalized.show_header = element.show_header !== false;
    }

    if (element.type === "totals") {
        normalized.rows = {
            ...DEFAULT_ROWS,
            ...(element.rows && typeof element.rows === "object"
                ? element.rows
                : {}),
        };
    }

    if (["text", "heading"].includes(element.type)) {
        normalized.binding = element.binding || "custom";
        normalized.text = element.text ?? template.text ?? "";
    }

    if (element.type === "button") {
        normalized.label = element.label ?? template.label ?? "View receipt";
        normalized.url_binding = element.url_binding || "receipt_url";
        normalized.url = element.url ?? "";
    }

    if (element.type === "columns") {
        const count = Number(normalized.style?.column_count) === 3 ? 3 : 2;
        normalized.style = {
            ...normalized.style,
            column_count: count,
            column_gap: clampNumber(normalized.style?.column_gap, 0, 100, 16),
            stack_on_mobile:
                normalized.style?.stack_on_mobile === undefined
                    ? true
                    : Boolean(normalized.style.stack_on_mobile),
        };
        const sourceColumns = Array.isArray(element.columns)
            ? element.columns
            : [];
        const childTypes = EMAIL_BLOCK_LIBRARY.map((item) => item.type).filter(
            (type) => type !== "columns"
        );
        normalized.columns = Array.from({ length: count }, (_, columnIndex) =>
            (sourceColumns[columnIndex] || [])
                .filter(
                    (child) =>
                        child &&
                        typeof child === "object" &&
                        childTypes.includes(child.type)
                )
                .map((child) => normalizeEmailElement(child))
        );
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

export function sampleEmailData(settings = {}) {
    return {
        ...sampleReceiptData(settings),
        receipt_url: "https://example.com/receipt/demo-token",
    };
}

export function resolveEmailBinding(binding, data) {
    if (!binding || binding === "custom") return "";
    return data?.[binding] ?? "";
}
