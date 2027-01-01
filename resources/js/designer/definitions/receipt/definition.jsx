import * as React from "react";
import {
    Calculator,
    Calendar,
    Columns2,
    CreditCard,
    Hash,
    Image as ImageIcon,
    MapPin,
    Minus,
    QrCode,
    ReceiptText,
    Square,
    Store,
    Table2,
    Tag,
    Type,
    User,
    Users,
    Wallet,
} from "lucide-react";

import ReceiptTemplateRenderer from "@/Components/ReceiptTemplateRenderer";
import {
    RECEIPT_BLOCK_LIBRARY,
    createReceiptBlock,
    defaultReceiptTemplate,
    normalizeReceiptTemplate,
    sampleReceiptData,
} from "@/lib/receiptTemplate";
import ReceiptInspector from "./ReceiptInspector";
import ReceiptPageSettings from "./ReceiptPageSettings";
import { buildReceiptPresets } from "./presets";

const icons = {
    logo: ImageIcon,
    shop_name: Store,
    shop_info: MapPin,
    receipt_number: Hash,
    receipt_date: Calendar,
    cashier: User,
    customer: Users,
    items_table: Table2,
    totals: Calculator,
    charges: Tag,
    payments: CreditCard,
    barcode: QrCode,
    divider: Minus,
    spacer: Square,
    text: Type,
    box: ReceiptText,
    columns: Columns2,
};

export const receiptDefinition = {
    id: "receipt",
    title: "Receipt designer",
    subtitle: "Design the receipt customers receive at checkout.",
    saveButtonLabel: "Save template",
    saveLabel: "Receipt template saved",
    previewTitle: "Receipt preview",
    normalize: normalizeReceiptTemplate,
    defaultTemplate: defaultReceiptTemplate,
    createBlock: createReceiptBlock,
    sampleData: sampleReceiptData,

    pageWidthKey: "width_mm",
    getPageWidth: (template) => template.page.width_mm,
    pageOptions: [
        { value: 58, label: "58 mm" },
        { value: 80, label: "80 mm" },
    ],

    storage: {
        endpoint: "/settings/receipt-template",
        payload: (template) => ({ template }),
        extract: (response) => response?.template,
    },

    blockMeta: Object.fromEntries(
        RECEIPT_BLOCK_LIBRARY.map((block) => [
            block.type,
            {
                label: block.label,
                hint: block.hint,
                icon: icons[block.type],
            },
        ])
    ),

    blockGroups: [
        {
            id: "identity",
            label: "Shop identity",
            types: ["logo", "shop_name", "shop_info"],
        },
        {
            id: "details",
            label: "Receipt details",
            types: [
                "receipt_number",
                "receipt_date",
                "cashier",
                "customer",
            ],
        },
        {
            id: "items",
            label: "Items and money",
            types: ["items_table", "totals", "charges", "payments"],
        },
        {
            id: "extras",
            label: "Extras",
            types: ["columns", "barcode", "divider", "spacer", "text", "box"],
        },
    ],

    presets: buildReceiptPresets(),

    renderTemplate: ({ template, data, renderBlockWrapper, onDropIntoColumn }) => (
        <ReceiptTemplateRenderer
            template={template}
            data={data}
            renderBlockWrapper={renderBlockWrapper}
            onDropIntoColumn={onDropIntoColumn}
        />
    ),

    renderBlockInspector: (props) => <ReceiptInspector {...props} />,
    renderPageSettings: (props) => <ReceiptPageSettings {...props} />,
};

export default receiptDefinition;
