import * as React from "react";
import {
    Calendar,
    Columns2,
    Hash,
    Minus,
    QrCode,
    ReceiptText,
    Square,
    Store,
    Tag,
    Type,
    Wallet,
} from "lucide-react";

import BarcodeLabelRenderer from "@/designer/renderers/BarcodeLabelRenderer";
import {
    BARCODE_BLOCK_LIBRARY,
    createBarcodeBlock,
    defaultBarcodeTemplate,
    normalizeBarcodeTemplate,
    sampleBarcodeData,
} from "@/lib/barcodeTemplate";
import BarcodeInspector from "./BarcodeInspector";
import BarcodePageSettings from "./BarcodePageSettings";
import { buildBarcodePresets } from "./presets";

const icons = {
    barcode: QrCode,
    product_name: Tag,
    price: Wallet,
    store_name: Store,
    barcode_code: Hash,
    date: Calendar,
    divider: Minus,
    spacer: Square,
    text: Type,
    box: ReceiptText,
    columns: Columns2,
};

export const barcodeDefinition = {
    id: "barcode",
    title: "Barcode label designer",
    subtitle: "Design the shelf label printed for a product batch.",
    saveButtonLabel: "Save label",
    saveLabel: "Barcode label saved",
    previewTitle: "Barcode label preview",
    normalize: normalizeBarcodeTemplate,
    defaultTemplate: defaultBarcodeTemplate,
    createBlock: createBarcodeBlock,
    sampleData: sampleBarcodeData,

    pageWidthKey: "width_mm",
    getPageWidth: (template) => Number(template.page.width_mm) || 40,
    pageOptions: [
        { value: 40, label: "40 mm" },
        { value: 50, label: "50 mm" },
        { value: 60, label: "60 mm" },
    ],

    storage: {
        endpoint: "/api/barcode-template/designer",
        payload: (template) => ({ template }),
        extract: (response) => response?.template,
    },

    blockMeta: Object.fromEntries(
        BARCODE_BLOCK_LIBRARY.map((block) => [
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
            id: "label",
            label: "Label content",
            types: ["barcode", "product_name", "price"],
        },
        {
            id: "details",
            label: "Store and code",
            types: ["store_name", "barcode_code", "date"],
        },
        {
            id: "extras",
            label: "Extras",
            types: ["columns", "divider", "spacer", "text", "box"],
        },
    ],

    presets: buildBarcodePresets(),

    renderTemplate: ({ template, data, renderBlockWrapper, onDropIntoColumn }) => (
        <BarcodeLabelRenderer
            template={template}
            data={data}
            renderBlockWrapper={renderBlockWrapper}
            onDropIntoColumn={onDropIntoColumn}
        />
    ),

    renderBlockInspector: (props) => <BarcodeInspector {...props} />,
    renderPageSettings: (props) => <BarcodePageSettings {...props} />,
};

export default barcodeDefinition;
