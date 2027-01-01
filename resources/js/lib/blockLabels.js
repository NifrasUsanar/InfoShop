export const FIELD_LABELS = {
    receipt_number: "Receipt No:",
    receipt_date: "Date:",
    cashier: "Cashier:",
    customer: "Customer:",
};

export const TOTAL_ROW_LABELS = {
    subtotal: "Subtotal",
    discount: "Discount",
    total: "Total",
    paid: "Paid",
    balance: "Balance",
    change: "Change",
};

export function resolveBlockLabel(element, fallback = "") {
    if (
        element &&
        Object.prototype.hasOwnProperty.call(element, "label") &&
        element.label !== undefined &&
        element.label !== null
    ) {
        return String(element.label);
    }
    return fallback;
}

export function resolveRowLabel(element, key, fallback) {
    const labels =
        element && element.labels && typeof element.labels === "object"
            ? element.labels
            : null;
    if (
        labels &&
        Object.prototype.hasOwnProperty.call(labels, key) &&
        labels[key] !== undefined &&
        labels[key] !== null
    ) {
        return String(labels[key]);
    }
    return fallback;
}

export function labeledValue(label, value) {
    const text = value === null || value === undefined ? "" : String(value);
    const cleanLabel = label === null || label === undefined ? "" : String(label);
    if (cleanLabel === "") return text;
    return `${cleanLabel} ${text}`.trimEnd();
}
