import * as React from "react";
import DesignerStudio from "@/designer/core/DesignerStudio";
import emailDefinition from "@/designer/definitions/email/definition";

export default function EmailTemplateDesigner({
    initialTemplate,
    settings,
    fontOptions = [],
}) {
    return (
        <DesignerStudio
            definition={emailDefinition}
            initialTemplate={initialTemplate}
            settings={settings}
            fontOptions={fontOptions}
        />
    );
}
