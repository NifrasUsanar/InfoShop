import * as React from "react";
import DesignerStudio from "@/designer/core/DesignerStudio";
import barcodeDefinition from "@/designer/definitions/barcode/definition";

export default function BarcodeTemplateDesigner({
    initialTemplate,
    settings,
    fontOptions = [],
}) {
    return (
        <DesignerStudio
            definition={barcodeDefinition}
            initialTemplate={initialTemplate}
            settings={settings}
            fontOptions={fontOptions}
        />
    );
}
