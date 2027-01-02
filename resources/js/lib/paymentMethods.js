import {
    IconBuildingBank,
    IconCash,
    IconCoin,
    IconCreditCard,
    IconDeviceMobile,
    IconNotes,
    IconQrcode,
    IconUserDollar,
    IconWallet,
} from "@tabler/icons-react";

export const PAYMENT_ICONS = {
    cash: IconCash,
    card: IconCreditCard,
    cheque: IconNotes,
    bank: IconBuildingBank,
    credit: IconUserDollar,
    account: IconWallet,
    wallet: IconWallet,
    mobile: IconDeviceMobile,
    qr: IconQrcode,
    other: IconCoin,
};

export const PAYMENT_ICON_OPTIONS = [
    { value: "cash", label: "Cash" },
    { value: "card", label: "Card" },
    { value: "cheque", label: "Cheque" },
    { value: "bank", label: "Bank" },
    { value: "credit", label: "Credit" },
    { value: "account", label: "Account" },
    { value: "wallet", label: "Wallet" },
    { value: "mobile", label: "Mobile money" },
    { value: "qr", label: "QR code" },
    { value: "other", label: "Other" },
];

export const PAYMENT_BEHAVIORS = {
    cash: "Cash drawer",
    standard: "Standard payment",
    credit: "Customer credit",
    account: "Account balance",
};

const LEGACY_ALIASES = {
    cash: "cash",
    card: "card",
    cheque: "cheque",
    check: "cheque",
    credit: "credit",
    account: "account",
    "account balance": "account",
    bank: "bank",
};

export function paymentMethodKey(value) {
    const raw = String(value ?? "").trim();
    const needle = raw.toLowerCase();

    return LEGACY_ALIASES[needle] ?? needle;
}

export function findPaymentMethod(value, methods = []) {
    const raw = String(value ?? "").trim();

    if (!raw) return null;

    const needle = raw.toLowerCase();

    return (
        methods.find((method) => String(method.key).toLowerCase() === needle) ||
        methods.find((method) => String(method.name).toLowerCase() === needle) ||
        methods.find(
            (method) =>
                String(method.key).toLowerCase() === paymentMethodKey(raw)
        ) ||
        null
    );
}

export function paymentMethodLabel(value, methods = [], fallback = null) {
    if (fallback) return fallback;

    const method = findPaymentMethod(value, methods);

    if (method) return method.name;

    const raw = String(value ?? "").trim();

    return raw ? raw.charAt(0).toUpperCase() + raw.slice(1) : "";
}

export function paymentMethodBehavior(value, methods = []) {
    const method = findPaymentMethod(value, methods);

    if (method) return method.behavior;

    return LEGACY_ALIASES[String(value ?? "").trim().toLowerCase()] ?? "standard";
}

export function paymentMethodIcon(methodOrValue, methods = []) {
    const method =
        methodOrValue && typeof methodOrValue === "object"
            ? methodOrValue
            : findPaymentMethod(methodOrValue, methods);

    return PAYMENT_ICONS[method?.icon] || PAYMENT_ICONS[method?.behavior] || IconCoin;
}
