import * as React from "react";
import {
    Calendar,
    Columns2,
    CreditCard,
    Hash,
    Image as ImageIcon,
    MapPin,
    Minus,
    ReceiptText,
    Square,
    Store,
    Table2,
    Type,
    User,
    Users,
    Wallet,
} from "lucide-react";

import EmailTemplateRenderer from "@/designer/renderers/EmailTemplateRenderer";
import {
    EMAIL_BLOCK_LIBRARY,
    createEmailBlock,
    defaultEmailTemplate,
    normalizeEmailTemplate,
    sampleEmailData,
} from "@/lib/emailTemplate";
import EmailInspector from "./EmailInspector";
import EmailPageSettings from "./EmailPageSettings";
import { buildEmailPresets } from "./presets";

const icons = {
    logo: ImageIcon,
    shop_name: Store,
    shop_info: MapPin,
    receipt_number: Hash,
    receipt_date: Calendar,
    customer: Users,
    cashier: User,
    heading: Type,
    text: Type,
    button: CreditCard,
    items_table: Table2,
    totals: Wallet,
    divider: Minus,
    spacer: Square,
    columns: Columns2,
};

export const emailDefinition = {
    id: "email",
    title: "Sale receipt email designer",
    subtitle: "Design the email sent after a sale.",
    saveButtonLabel: "Save email",
    saveLabel: "Sale receipt email saved",
    previewTitle: "Sale receipt email preview",
    normalize: normalizeEmailTemplate,
    defaultTemplate: defaultEmailTemplate,
    createBlock: createEmailBlock,
    sampleData: sampleEmailData,

    pageWidthKey: "width_px",
    getPageWidth: (template) => Number(template.page.width_px) || 600,
    pageOptions: [
        { value: 560, label: "560 px" },
        { value: 600, label: "600 px" },
        { value: 640, label: "640 px" },
    ],

    storage: {
        endpoint: "/api/email-template/sale-receipt",
        payload: (template) => ({ template }),
        extract: (response) => response?.template,
    },

    blockMeta: Object.fromEntries(
        EMAIL_BLOCK_LIBRARY.map((block) => [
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
            id: "header",
            label: "Header",
            types: ["logo", "shop_name", "shop_info"],
        },
        {
            id: "receipt",
            label: "Receipt details",
            types: [
                "receipt_number",
                "receipt_date",
                "customer",
                "cashier",
            ],
        },
        {
            id: "content",
            label: "Content",
            types: ["heading", "text", "button"],
        },
        {
            id: "order",
            label: "Order summary",
            types: ["items_table", "totals"],
        },
        {
            id: "extras",
            label: "Extras",
            types: ["columns", "divider", "spacer"],
        },
    ],

    presets: buildEmailPresets(),

    renderTemplate: ({ template, data, renderBlockWrapper, onDropIntoColumn }) => (
        <EmailTemplateRenderer
            template={template}
            data={data}
            renderBlockWrapper={renderBlockWrapper}
            onDropIntoColumn={onDropIntoColumn}
        />
    ),

    renderBlockInspector: (props) => <EmailInspector {...props} />,
    renderPageSettings: (props) => <EmailPageSettings {...props} />,
};

export default emailDefinition;
