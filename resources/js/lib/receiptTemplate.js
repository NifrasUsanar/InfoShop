import { nanoid } from "nanoid";
import dayjs from "dayjs";
import { normalizeAdjustmentCharge } from "./charges";

export const RECEIPT_TEMPLATE_VERSION = 2;

export const RECEIPT_BLOCK_LIBRARY = [
    { type: "logo", label: "Logo", hint: "Shop logo image" },
    { type: "shop_name", label: "Shop name", hint: "Shop name from settings" },
    { type: "shop_info", label: "Address & contact", hint: "Shop address and phone" },
    { type: "receipt_number", label: "Receipt number", hint: "Receipt / invoice number" },
    { type: "receipt_date", label: "Receipt date", hint: "Date and time of the sale" },
    { type: "cashier", label: "Cashier", hint: "Staff member who made the sale" },
    { type: "customer", label: "Customer", hint: "Customer name" },
    { type: "items_table", label: "Items table", hint: "Repeatable product rows" },
    { type: "totals", label: "Totals", hint: "Subtotal, discount and total" },
    { type: "charges", label: "Charges / Tax", hint: "Service charge and tax rows" },
    { type: "payments", label: "Payments", hint: "Paid, balance and change" },
    { type: "barcode", label: "Barcode", hint: "Invoice barcode" },
    { type: "divider", label: "Divider", hint: "Solid or dashed line" },
    { type: "spacer", label: "Spacer", hint: "Empty vertical space" },
    { type: "text", label: "Text", hint: "Static text or a data field" },
    { type: "box", label: "Box", hint: "Bordered or shaded text box" },
    { type: "columns", label: "Columns", hint: "2 or 3 column layout" },
];

export const RECEIPT_BINDINGS = [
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
    { value: "total_discount_message", label: "Total savings message" },
    { value: "total", label: "Grand total" },
    { value: "paid", label: "Paid" },
    { value: "balance", label: "Balance" },
];

export const TABLE_COLUMNS = [
    { field: "name", label: "Item", width: "40%", align: "left" },
    { field: "qty", label: "Qty.", width: "12%", align: "right" },
    { field: "price", label: "U.Price", width: "18%", align: "right" },
    { field: "discount", label: "Disc.", width: "14%", align: "right" },
    { field: "total", label: "Total", width: "16%", align: "right" },
];

const DEFAULT_STYLE_BY_TYPE = {
    logo: { align: "center", logo_width: 160, margin_bottom: 0 },
    shop_name: {
        align: "center",
        font_size: 20,
        font_weight: 700,
        margin_bottom: 2,
    },
    shop_info: {
        align: "center",
        font_size: 15,
        margin_bottom: 0,
    },
    meta: {
        align: "left",
        font_size: 13,
        font_weight: 700,
        margin_bottom: 0,
    },
    receipt_number: {
        align: "left",
        font_size: 13,
        font_weight: 700,
        margin_bottom: 0,
    },
    receipt_date: {
        align: "left",
        font_size: 13,
        font_weight: 700,
        margin_bottom: 0,
    },
    cashier: {
        align: "left",
        font_size: 13,
        font_weight: 700,
        margin_bottom: 0,
    },
    customer: {
        align: "left",
        font_size: 13,
        font_weight: 700,
        margin_bottom: 0,
    },
    items_table: {
        align: "left",
        font_size: 13,
        font_weight: 700,
        margin_bottom: 7,
        cell_padding: 2,
    },
    totals: {
        align: "right",
        font_size: 13,
        font_weight: 700,
        margin_bottom: 2,
    },
    charges: {
        align: "left",
        font_size: 13,
        font_weight: 700,
        margin_bottom: 2,
    },
    payments: {
        align: "right",
        font_size: 13,
        font_weight: 700,
        margin_bottom: 4,
    },
    barcode: {
        align: "center",
        barcode_width: 1.5,
        barcode_height: 30,
        margin_bottom: 4,
    },
    divider: {
        align: "left",
        line_style: "dashed",
        line_width: 1,
        margin_top: 16,
        margin_bottom: 16,
    },
    spacer: { align: "left", height: 10 },
    text: {
        align: "center",
        font_size: 13,
        font_weight: 700,
        margin_bottom: 2,
    },
    box: {
        align: "center",
        font_size: 13,
        padding: 6,
        border_style: "solid",
        border_width: 1,
        border_color: "#000000",
        background: "transparent",
        margin_bottom: 4,
    },
    columns: {
        column_count: 2,
        column_gap: 10,
        stack_on_mobile: false,
        margin_top: 4,
        margin_bottom: 6,
    },
};

const DEFAULT_ROWS = {
    totals: { subtotal: true, discount: true, total: true },
    payments: { paid: true, balance: true, change: true },
};

function defaultColumns() {
    return TABLE_COLUMNS.map((column) => ({ ...column }));
}

export function createReceiptBlock(type) {
    const block = {
        id: `${type}-${nanoid(7)}`,
        type,
        style: { ...(DEFAULT_STYLE_BY_TYPE[type] ?? {}) },
    };

    if (type === "items_table") {
        block.columns = defaultColumns();
        block.show_header = true;
        block.layout = "legacy";
    }

    if (type === "totals" || type === "payments") {
        block.rows = { ...DEFAULT_ROWS[type] };
    }

    if (type === "text") {
        block.binding = "custom";
        block.text = "Thank you for your business!";
        block.style.align = "center";
    }

    if (type === "box") {
        block.binding = "custom";
        block.text = "Important notice";
    }

    if (type === "logo") {
        block.binding = "shop_logo";
    }

    if (type === "columns") {
        block.columns = [[], []];
    }

    return block;
}

const DEFAULT_TEMPLATE = {
    version: RECEIPT_TEMPLATE_VERSION,
    page: {
        width_mm: 80,
        padding_mm: 4,
        font_family: "Arial, sans-serif",
        font_size: 12,
        color: "#000000",
        background: "#ffffff",
    },
    elements: [
        {
            id: "logo",
            type: "logo",
            binding: "shop_logo",
            style: { ...DEFAULT_STYLE_BY_TYPE.logo },
        },
        {
            id: "shop-name",
            type: "shop_name",
            style: { ...DEFAULT_STYLE_BY_TYPE.shop_name },
        },
        {
            id: "shop-info",
            type: "shop_info",
            style: { ...DEFAULT_STYLE_BY_TYPE.shop_info },
        },
        {
            id: "divider-top",
            type: "divider",
            style: { ...DEFAULT_STYLE_BY_TYPE.divider },
        },
        {
            id: "receipt-number",
            type: "receipt_number",
            style: { ...DEFAULT_STYLE_BY_TYPE.receipt_number },
        },
        {
            id: "receipt-date",
            type: "receipt_date",
            style: { ...DEFAULT_STYLE_BY_TYPE.receipt_date },
        },
        {
            id: "cashier",
            type: "cashier",
            style: { ...DEFAULT_STYLE_BY_TYPE.cashier },
        },
        {
            id: "customer",
            type: "customer",
            style: { ...DEFAULT_STYLE_BY_TYPE.customer },
        },
        {
            id: "divider-items",
            type: "divider",
            style: { ...DEFAULT_STYLE_BY_TYPE.divider },
        },
        {
            id: "items",
            type: "items_table",
            columns: defaultColumns(),
            show_header: true,
            layout: "legacy",
            style: { ...DEFAULT_STYLE_BY_TYPE.items_table },
        },
        {
            id: "totals",
            type: "totals",
            rows: { ...DEFAULT_ROWS.totals },
            style: { ...DEFAULT_STYLE_BY_TYPE.totals },
        },
        {
            id: "charges",
            type: "charges",
            style: { ...DEFAULT_STYLE_BY_TYPE.charges },
        },
        {
            id: "payments",
            type: "payments",
            rows: { ...DEFAULT_ROWS.payments },
            style: { ...DEFAULT_STYLE_BY_TYPE.payments },
        },
        {
            id: "savings-message",
            type: "text",
            binding: "total_discount_message",
            text: "You saved Rs. 200.00 on this bill!",
            style: {
                ...DEFAULT_STYLE_BY_TYPE.text,
                font_size: 13,
                font_weight: 700,
                margin_top: 4,
                margin_bottom: 4,
            },
        },
        {
            id: "divider-barcode-top",
            type: "divider",
            style: { ...DEFAULT_STYLE_BY_TYPE.divider },
        },
        {
            id: "barcode",
            type: "barcode",
            style: { ...DEFAULT_STYLE_BY_TYPE.barcode },
        },
        {
            id: "divider-barcode-bottom",
            type: "divider",
            style: { ...DEFAULT_STYLE_BY_TYPE.divider },
        },
        {
            id: "footer-note",
            type: "text",
            binding: "receipt_note",
            text: "Thank you for your business!",
            style: { ...DEFAULT_STYLE_BY_TYPE.text },
        },
        {
            id: "footer-note-2",
            type: "text",
            binding: "receipt_note2",
            text: "",
            style: { ...DEFAULT_STYLE_BY_TYPE.text, margin_bottom: 0 },
        },
    ],
};

export function defaultReceiptTemplate() {
    return JSON.parse(JSON.stringify(DEFAULT_TEMPLATE));
}

export function normalizeReceiptTemplate(raw) {
    let source = raw;

    if (typeof raw === "string") {
        try {
            source = raw.trim() ? JSON.parse(raw) : null;
        } catch {
            source = null;
        }
    }

    if (!source || typeof source !== "object" || Array.isArray(source)) {
        return defaultReceiptTemplate();
    }

    const fallback = defaultReceiptTemplate();
    const page = {
        ...fallback.page,
        ...(source.page && typeof source.page === "object" ? source.page : {}),
    };
    page.width_mm = Number(page.width_mm) === 58 ? 58 : 80;
    page.padding_mm = clampNumber(page.padding_mm, 0, 20, 4);
    page.font_size = clampNumber(page.font_size, 8, 30, 12);
    page.font_family = String(page.font_family || fallback.page.font_family);
    page.color = String(page.color || "#000000");
    page.background = String(page.background || "#ffffff");

    const allowedTypes = [
        ...RECEIPT_BLOCK_LIBRARY.map((item) => item.type),
        "meta",
    ];

    let elements = Array.isArray(source.elements)
        ? source.elements
              .filter((element) => element && allowedTypes.includes(element.type))
              .flatMap((element) => {
                  if (element.type === "meta") {
                      const baseStyle = {
                          ...(DEFAULT_STYLE_BY_TYPE.meta),
                          ...(element.style && typeof element.style === "object"
                              ? element.style
                              : {}),
                      };
                      const baseId = element.id || "meta";

                      return [
                          {
                              id: `${baseId}-number`,
                              type: "receipt_number",
                              style: {
                                  ...DEFAULT_STYLE_BY_TYPE.receipt_number,
                                  color: baseStyle.color,
                                  font_family: baseStyle.font_family,
                                  font_size: baseStyle.font_size,
                                  align: baseStyle.align,
                              },
                          },
                          {
                              id: `${baseId}-date`,
                              type: "receipt_date",
                              style: {
                                  ...DEFAULT_STYLE_BY_TYPE.receipt_date,
                                  color: baseStyle.color,
                                  font_family: baseStyle.font_family,
                                  font_size: baseStyle.font_size,
                                  align: baseStyle.align,
                              },
                          },
                          {
                              id: `${baseId}-cashier`,
                              type: "cashier",
                              style: {
                                  ...DEFAULT_STYLE_BY_TYPE.cashier,
                                  color: baseStyle.color,
                                  font_family: baseStyle.font_family,
                                  font_size: baseStyle.font_size,
                                  align: baseStyle.align,
                              },
                          },
                      ];
                  }

                  return [normalizeReceiptElement(element)];
              })
        : fallback.elements;

    // Version 1 templates predate the total savings message. Add it once
    // above the footer note, then mark the template current so removing it
    // later is not undone on the next render.
    if (Number(source.version ?? 1) < RECEIPT_TEMPLATE_VERSION) {
        const hasSavingsMessage = elements.some(
            (element) => element.binding === "total_discount_message"
        );

        if (!hasSavingsMessage) {
            const savingsBlock = {
                ...createReceiptBlock("text"),
                id: "savings-message",
                binding: "total_discount_message",
                text: "You saved Rs. 200.00 on this bill!",
                style: {
                    ...DEFAULT_STYLE_BY_TYPE.text,
                    font_size: 13,
                    font_weight: 700,
                    margin_top: 4,
                    margin_bottom: 4,
                },
            };
            const footerIndex = elements.findIndex(
                (element) =>
                    element.binding === "receipt_note" ||
                    element.binding === "receipt_note2"
            );

            if (footerIndex >= 0) {
                elements.splice(footerIndex, 0, savingsBlock);
            } else {
                elements.push(savingsBlock);
            }
        }
    }

    return {
        version: RECEIPT_TEMPLATE_VERSION,
        page,
        elements,
    };
}

function normalizeReceiptElement(element) {
    const template = createReceiptBlock(element.type);
    const style = {
        ...template.style,
        ...(element.style && typeof element.style === "object" ? element.style : {}),
    };
    const normalized = {
        ...template,
        ...element,
        id: element.id ? String(element.id) : template.id,
        style,
    };

    if (element.type === "items_table") {
        const savedColumns = Array.isArray(element.columns) ? element.columns : null;
        const columns = savedColumns?.length
            ? savedColumns
                  .filter((column) => TABLE_COLUMNS.some((item) => item.field === column.field))
                  .map((column) => ({
                      ...TABLE_COLUMNS.find((item) => item.field === column.field),
                      ...column,
                  }))
            : defaultColumns();
        normalized.columns = columns;
        normalized.show_header = element.show_header !== false;
        normalized.layout = element.layout === "single" ? "single" : "legacy";
    }

    if (element.type === "totals" || element.type === "payments") {
        normalized.rows = {
            ...DEFAULT_ROWS[element.type],
            ...(element.rows && typeof element.rows === "object" ? element.rows : {}),
        };
    }

    if (element.type === "text" || element.type === "box") {
        normalized.binding = element.binding || "custom";
        normalized.text = element.text ?? template.text ?? "";
    }

    if (element.type === "columns") {
        const count = Number(normalized.style?.column_count) === 3 ? 3 : 2;
        normalized.style = {
            ...normalized.style,
            column_count: count,
            column_gap: clampNumber(normalized.style?.column_gap, 0, 100, 10),
            stack_on_mobile: Boolean(normalized.style?.stack_on_mobile),
        };
        const sourceColumns = Array.isArray(element.columns)
            ? element.columns
            : [];
        const childTypes = RECEIPT_BLOCK_LIBRARY.map((item) => item.type).filter(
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
                .map((child) => normalizeReceiptElement(child))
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

export function sampleReceiptData(settings = {}) {
    const logoPath = settings.shop_logo || "";
    const logo = logoPath
        ? logoPath.startsWith("data:") || logoPath.startsWith("http")
            ? logoPath
            : `${window.location.origin}${logoPath.startsWith("/") ? "" : "/"}${logoPath}`
        : null;

    const items = [
        { name: "Sample Product A", qty: 2, price: 500, discount: 100, total: 900 },
        { name: "Sample Product B", qty: 1, price: 250, discount: 50, total: 200 },
    ];
    const subtotal = 1100;
    const discount = 50;
    const itemDiscount = 150;
    const totalDiscount = itemDiscount + discount;
    const total = subtotal - discount;
    const paid = 1100;

    return {
        shop_logo: logo,
        shop_name: settings.shop_name || "InfoShop Demo",
        shop_address: "123 Main Street, City",
        shop_contact: "+94 77 123 4567",
        receipt_number: "INV-0001",
        receipt_date: "30 Dec 2026, 3:45 PM",
        cashier: "Cashier",
        customer: "Walk-in Customer",
        items,
        charges: [],
        subtotal,
        discount,
        item_discount: itemDiscount,
        bill_discount: discount,
        loyalty_discount: 0,
        total_discount: totalDiscount,
        total,
        paid,
        balance: Math.max(0, total - paid),
        change: Math.max(0, paid - total),
        receipt_note: settings.sale_receipt_note || "Thank you for your business!",
        receipt_note2: settings.sale_receipt_second_note || "",
    };
}

export function buildReceiptTemplateData({ sale, salesItems, adjustments = [], settings = {}, userName }) {
    const logoPath = settings.shop_logo || "";
    const shopLogo = logoPath
        ? logoPath.startsWith("data:") || logoPath.startsWith("http")
            ? logoPath
            : `${window.location.origin}${logoPath.startsWith("/") ? "" : "/"}${logoPath}`
        : null;

    const rawItems = Array.isArray(salesItems) ? salesItems : [];
    const productItems = rawItems.filter(
        (item) => !item.charge_id && item.item_type !== "charge"
    );
    const adjustmentItems = Array.isArray(adjustments) ? adjustments : [];
    const chargeItems = adjustmentItems.map(normalizeAdjustmentCharge);

    const items = productItems.map((item) => {
        const quantity = Number(item.quantity ?? 0);
        const price = Number(item.unit_price ?? 0);
        const unitDiscount = Number(item.discount ?? 0);
        const flatDiscount = Number(item.flat_discount ?? 0);
        const discountTotal = unitDiscount * quantity + flatDiscount;
        const total = quantity * (price - unitDiscount) - flatDiscount;

        return {
            name: item.name || item.description || "Item",
            qty: quantity,
            price,
            discount: discountTotal,
            total,
            free_quantity: Number(item.free_quantity ?? 0),
            account_number: item.account_number || null,
        };
    });

    const subtotal = items.reduce((sum, item) => sum + item.total, 0);
    const itemDiscount = items.reduce((sum, item) => sum + item.discount, 0);
    const discount = Number(sale?.discount ?? 0);
    const loyaltyDiscount = Number(sale?.loyalty_discount ?? 0);
    const totalDiscount = itemDiscount + discount + loyaltyDiscount;
    const total = Number(sale?.total_amount ?? 0);
    const paid = Number(sale?.amount_received ?? 0);

    let receiptDate = "";

    if (sale?.created_at) {
        const parsed = dayjs(sale.created_at);
        receiptDate = parsed.isValid()
            ? parsed.format("DD MMM YYYY, h:mm A")
            : String(sale.created_at);
    }

    return {
        shop_logo: shopLogo,
        shop_name: settings.shop_name || "",
        shop_address: sale?.address || "",
        shop_contact: sale?.contact_number || "",
        receipt_number: sale?.invoice_number || sale?.sale_prefix || "",
        receipt_date: receiptDate,
        cashier: userName || "",
        customer: sale?.name || "Walk-in Customer",
        items,
        charges: chargeItems,
        subtotal,
        discount,
        item_discount: itemDiscount,
        bill_discount: discount,
        loyalty_discount: loyaltyDiscount,
        total_discount: totalDiscount,
        total,
        paid,
        balance: paid - total,
        change: Math.max(0, paid - total),
        receipt_note: settings.sale_receipt_note || "",
        receipt_note2: settings.sale_receipt_second_note || "",
    };
}

export function resolveReceiptBinding(binding, data) {
    if (!binding || binding === "custom") {
        return "";
    }

    return data?.[binding] ?? "";
}
