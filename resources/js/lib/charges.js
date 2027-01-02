export const DEFAULT_CHARGE_KIND = "custom";
export const DEFAULT_RATE_TYPE = "fixed";

export const CHARGE_KIND_LABELS = {
    tax: "Tax",
    service_charge: "Service charge",
    delivery_fee: "Delivery fee",
    discount: "Discount",
    gratuity: "Gratuity",
    rounding: "Rounding",
    custom: "Custom",
};

export const RATE_TYPE_LABELS = {
    percentage: "Percentage (%)",
    fixed: "Fixed Amount",
};

export const RATE_TYPE_SHORT_LABELS = {
    percentage: "Percentage",
    fixed: "Fixed",
};

const fallbackLabel = (value) =>
    String(value ?? "")
        .replace(/_/g, " ")
        .replace(/\b\w/g, (char) => char.toUpperCase());

export function chargeKindLabel(value) {
    return CHARGE_KIND_LABELS[value] || fallbackLabel(value);
}

export function rateTypeLabel(value) {
    return RATE_TYPE_LABELS[value] || fallbackLabel(value);
}

export function rateTypeShortLabel(value) {
    return RATE_TYPE_SHORT_LABELS[value] || fallbackLabel(value);
}

export function enumOptionValue(option) {
    return typeof option === "string" ? option : option?.value ?? "";
}

export function enumOptionLabel(option, labeler) {
    if (typeof option === "string") {
        return labeler(option);
    }

    return option?.label || labeler(option?.value);
}

export function chargeRateText(charge, { fixed = "Fixed", amountFormatter } = {}) {
    if (charge?.rate_type === "percentage") {
        return `${charge.rate_value ?? 0}%`;
    }

    if (amountFormatter) {
        return amountFormatter(charge?.rate_value ?? 0);
    }

    return fixed;
}

export function chargeRateSuffix(charge, options = {}) {
    const text = chargeRateText(charge, options);
    return text ? ` (${text})` : "";
}

export function chargeOptionDisplay(charge, currencySymbol) {
    const rate = chargeRateText(charge, {
        fixed: `${currencySymbol}${charge.rate_value ?? 0}`,
    });

    return `${charge.name} (${rate})`;
}

export function normalizeDefaultCharges(charges, isReturn = false) {
    const list = Array.isArray(charges) ? charges : [];

    return list.map((charge) => ({
        ...charge,
        id: charge.id || `charge_${Math.random()}`,
        rate_value: isReturn
            ? -Math.abs(Number(charge.rate_value ?? 0))
            : Number(charge.rate_value ?? 0),
    }));
}

export function normalizeAdjustmentCharge(adjustment) {
    return {
        description: adjustment.name || adjustment.description || "Charge",
        kind: adjustment.kind || DEFAULT_CHARGE_KIND,
        rate_type: adjustment.rate_type || DEFAULT_RATE_TYPE,
        rate_value: Number(adjustment.rate_value ?? 0),
        amount: Number(adjustment.amount ?? 0),
    };
}

export function chargeBaseAfterDiscount(cartTotal, discount = 0) {
    return Math.max(Math.abs(Number(cartTotal ?? 0)) - Number(discount ?? 0), 0);
}

export function calculateChargeAmount(charge, baseAmount) {
    const rateValue = Number(charge?.rate_value ?? 0);

    if (charge?.rate_type === "percentage") {
        return (Number(baseAmount ?? 0) * rateValue) / 100;
    }

    return rateValue;
}

export function sumChargeAmounts(charges, baseAmount) {
    return (Array.isArray(charges) ? charges : []).reduce(
        (sum, charge) => sum + calculateChargeAmount(charge, baseAmount),
        0
    );
}
