import * as React from "react";
import DesignerStudio from "@/designer/core/DesignerStudio";
import receiptDefinition from "@/designer/definitions/receipt/definition";

export default function ReceiptTemplateDesigner({
    initialTemplate,
    settings,
    fontOptions = [],
}) {
    return (
        <DesignerStudio
            definition={receiptDefinition}
            initialTemplate={initialTemplate}
            settings={settings}
            fontOptions={fontOptions}
        />
    );
}
