import * as React from "react";
import { MenuItem, TextField } from "@mui/material";
import InspectorSection from "../../core/controls/InspectorSection";
import ColorField from "../../core/controls/ColorField";
import { clampNumber } from "@/lib/emailTemplate";

const fieldSx = {
    "& .MuiInputBase-root": { fontSize: 13 },
    "& .MuiInputLabel-root": { fontSize: 13 },
};

export default function EmailPageSettings({ page, fonts, updatePage }) {
    return (
        <div className="space-y-5">
            <InspectorSection title="Email layout">
                <div className="grid grid-cols-2 gap-x-3 gap-y-5">
                    <TextField
                        size="small"
                        type="number"
                        label="Padding (px)"
                        value={page.padding_px ?? 28}
                        slotProps={{ htmlInput: { min: 0, max: 64 } }}
                        onChange={(event) =>
                            updatePage(
                                "padding_px",
                                clampNumber(event.target.value, 0, 64, 28)
                            )
                        }
                        sx={fieldSx}
                    />
                    <TextField
                        size="small"
                        type="number"
                        label="Corner radius (px)"
                        value={page.card_radius ?? 12}
                        slotProps={{ htmlInput: { min: 0, max: 40 } }}
                        onChange={(event) =>
                            updatePage(
                                "card_radius",
                                clampNumber(event.target.value, 0, 40, 12)
                            )
                        }
                        sx={fieldSx}
                    />
                </div>
                <ColorField
                    label="Email background"
                    value={page.background}
                    fallback="#f3f4f6"
                    onChange={(value) => updatePage("background", value)}
                />
                <ColorField
                    label="Content card background"
                    value={page.card_background}
                    fallback="#ffffff"
                    onChange={(value) => updatePage("card_background", value)}
                />
            </InspectorSection>

            <InspectorSection title="Email typography">
                <TextField
                    select
                    fullWidth
                    size="small"
                    label="Base font"
                    value={page.font_family}
                    onChange={(event) => updatePage("font_family", event.target.value)}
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
                <div className="grid grid-cols-2 gap-x-3 gap-y-5">
                    <TextField
                        size="small"
                        type="number"
                        label="Base size (px)"
                        value={page.font_size ?? 14}
                        slotProps={{ htmlInput: { min: 8, max: 32 } }}
                        onChange={(event) =>
                            updatePage(
                                "font_size",
                                clampNumber(event.target.value, 8, 32, 14)
                            )
                        }
                        sx={fieldSx}
                    />
                </div>
                <ColorField
                    label="Text colour"
                    value={page.color}
                    fallback="#1f2937"
                    onChange={(value) => updatePage("color", value)}
                />
            </InspectorSection>
        </div>
    );
}
