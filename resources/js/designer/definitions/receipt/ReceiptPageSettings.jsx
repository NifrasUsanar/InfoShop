import * as React from "react";
import { MenuItem, TextField } from "@mui/material";
import InspectorSection from "../../core/controls/InspectorSection";
import ColorField from "../../core/controls/ColorField";
import { clampNumber } from "@/lib/receiptTemplate";

const fieldSx = {
    "& .MuiInputBase-root": { fontSize: 13 },
    "& .MuiInputLabel-root": { fontSize: 13 },
};

export default function ReceiptPageSettings({ page, fonts, updatePage }) {
    return (
        <div className="space-y-5">
            <InspectorSection title="Paper">
                <div className="grid grid-cols-2 gap-x-3 gap-y-5">
                    <TextField
                        size="small"
                        type="number"
                        label="Padding (mm)"
                        value={page.padding_mm ?? 4}
                        slotProps={{ htmlInput: { min: 0, max: 20 } }}
                        onChange={(event) =>
                            updatePage(
                                "padding_mm",
                                clampNumber(event.target.value, 0, 20, 4)
                            )
                        }
                        sx={fieldSx}
                    />
                    <TextField
                        size="small"
                        type="number"
                        label="Base size (px)"
                        value={page.font_size ?? 12}
                        slotProps={{ htmlInput: { min: 8, max: 30 } }}
                        onChange={(event) =>
                            updatePage(
                                "font_size",
                                clampNumber(event.target.value, 8, 30, 12)
                            )
                        }
                        sx={fieldSx}
                    />
                </div>
            </InspectorSection>

            <InspectorSection title="Page typography">
                <TextField
                    select
                    fullWidth
                    size="small"
                    label="Base font"
                    value={page.font_family}
                    onChange={(event) =>
                        updatePage("font_family", event.target.value)
                    }
                    sx={fieldSx}
                >
                    {fonts.map((font) => (
                        <MenuItem
                            key={font.fontFamily}
                            value={font.fontFamily}
                            sx={{ fontFamily: font.fontFamily }}
                        >
                            {font.label}
                        </MenuItem>
                    ))}
                </TextField>
                <ColorField
                    label="Text colour"
                    value={page.color}
                    fallback="#000000"
                    onChange={(value) => updatePage("color", value)}
                />
                <ColorField
                    label="Paper background"
                    value={page.background}
                    fallback="#ffffff"
                    onChange={(value) => updatePage("background", value)}
                />
            </InspectorSection>
        </div>
    );
}
