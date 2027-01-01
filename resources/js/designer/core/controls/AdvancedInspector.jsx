import * as React from "react";
import { MenuItem, TextField } from "@mui/material";
import InspectorSection from "./InspectorSection";
import ColorField from "./ColorField";
import SpacingControl from "./SpacingControl";

const fieldSx = {
    "& .MuiInputBase-root": { fontSize: 13 },
    "& .MuiInputLabel-root": { fontSize: 13 },
};

const toNumberOrEmpty = (event, min, max, fallback) => {
    if (event.target.value === "") return "";
    const value = Number(event.target.value);
    if (!Number.isFinite(value)) return fallback;
    return Math.min(max, Math.max(min, value));
};

export default function AdvancedInspector({
    element,
    template,
    updateElement,
    updateStyle,
}) {
    const style = element.style ?? {};
    const marginValues = {
        top: style.margin_top,
        right: style.margin_right,
        bottom: style.margin_bottom,
        left: style.margin_left,
    };
    const paddingValues = {
        top: style.padding_top,
        right: style.padding_right,
        bottom: style.padding_bottom,
        left: style.padding_left,
    };
    const setSpacing = (spacing, sides) => {
        updateElement?.(element.id, (current) => ({
            ...current,
            style: {
                ...current.style,
                [`${spacing}_top`]: sides.top,
                [`${spacing}_right`]: sides.right,
                [`${spacing}_bottom`]: sides.bottom,
                [`${spacing}_left`]: sides.left,
            },
        }));
    };
    const shadowEnabled = Boolean(style.box_shadow_enabled);
    const backgroundImage = style.background_image ?? "";

    return (
        <div className="space-y-5">
            <InspectorSection title="Spacing">
                <SpacingControl
                    key={`${element.id}-margin`}
                    label="Margin"
                    values={marginValues}
                    min={-200}
                    onChange={(sides) => setSpacing("margin", sides)}
                />
                <SpacingControl
                    key={`${element.id}-padding`}
                    label="Padding"
                    values={paddingValues}
                    min={0}
                    onChange={(sides) => setSpacing("padding", sides)}
                />
            </InspectorSection>

            <InspectorSection title="Layout">
                <div className="grid grid-cols-2 gap-x-3 gap-y-5">
                    <TextField
                        size="small"
                        type="number"
                        label="Width (px)"
                        value={style.width ?? ""}
                        placeholder="Auto"
                        onChange={(event) =>
                            updateStyle(
                                "width",
                                toNumberOrEmpty(event, 0, 2000, 0)
                            )
                        }
                        sx={fieldSx}
                    />
                    <TextField
                        size="small"
                        type="number"
                        label="Max width (px)"
                        value={style.max_width ?? ""}
                        placeholder="None"
                        onChange={(event) =>
                            updateStyle(
                                "max_width",
                                toNumberOrEmpty(event, 0, 2000, 0)
                            )
                        }
                        sx={fieldSx}
                    />
                    <TextField
                        size="small"
                        type="number"
                        label="Min height (px)"
                        value={style.min_height ?? ""}
                        placeholder="Auto"
                        onChange={(event) =>
                            updateStyle(
                                "min_height",
                                toNumberOrEmpty(event, 0, 2000, 0)
                            )
                        }
                        sx={fieldSx}
                    />
                    <TextField
                        size="small"
                        type="number"
                        label="Opacity (%)"
                        value={style.opacity ?? 100}
                        slotProps={{ htmlInput: { min: 0, max: 100, step: 5 } }}
                        onChange={(event) =>
                            updateStyle(
                                "opacity",
                                toNumberOrEmpty(event, 0, 100, 100)
                            )
                        }
                        sx={fieldSx}
                    />
                </div>
            </InspectorSection>

            <InspectorSection title="Border">
                <div className="grid grid-cols-[1fr_86px] gap-x-3 gap-y-5">
                    <TextField
                        select
                        size="small"
                        label="Border style"
                        value={style.border_style || "none"}
                        onChange={(event) =>
                            updateStyle("border_style", event.target.value)
                        }
                        sx={fieldSx}
                    >
                        <MenuItem value="none">None</MenuItem>
                        <MenuItem value="solid">Solid</MenuItem>
                        <MenuItem value="dashed">Dashed</MenuItem>
                        <MenuItem value="dotted">Dotted</MenuItem>
                    </TextField>
                    <TextField
                        size="small"
                        type="number"
                        label="Width"
                        value={style.border_width ?? 1}
                        onChange={(event) =>
                            updateStyle(
                                "border_width",
                                toNumberOrEmpty(event, 0, 200, 1)
                            )
                        }
                        sx={fieldSx}
                    />
                </div>
                <div className="grid grid-cols-2 gap-x-3 gap-y-5">
                    <ColorField
                        label="Border colour"
                        value={style.border_color || template.page.color || "#1f2937"}
                        fallback="#1f2937"
                        onChange={(value) => updateStyle("border_color", value)}
                    />
                    <TextField
                        size="small"
                        type="number"
                        label="Radius (px)"
                        value={style.border_radius ?? ""}
                        placeholder="0"
                        onChange={(event) =>
                            updateStyle(
                                "border_radius",
                                toNumberOrEmpty(event, 0, 500, 0)
                            )
                        }
                        sx={fieldSx}
                    />
                </div>
            </InspectorSection>

            <InspectorSection title="Box shadow">
                <label className="flex cursor-pointer items-center justify-between rounded-lg border border-[#ECE8E1] bg-[#FBFAF8] px-3 py-2.5">
                    <span className="text-xs text-[#20242B]">Enable shadow</span>
                    <input
                        type="checkbox"
                        checked={shadowEnabled}
                        onChange={(event) =>
                            updateStyle("box_shadow_enabled", event.target.checked)
                        }
                        className="h-4 w-4 rounded border-[#C9C3B8] text-blue-600 focus:ring-blue-500"
                    />
                </label>
                {shadowEnabled && (
                    <>
                        <div className="grid grid-cols-2 gap-x-3 gap-y-5">
                            <TextField
                                size="small"
                                type="number"
                                label="X offset"
                                value={style.box_shadow_x ?? 0}
                                onChange={(event) =>
                                    updateStyle(
                                        "box_shadow_x",
                                        toNumberOrEmpty(event, -200, 200, 0)
                                    )
                                }
                                sx={fieldSx}
                            />
                            <TextField
                                size="small"
                                type="number"
                                label="Y offset"
                                value={style.box_shadow_y ?? 2}
                                onChange={(event) =>
                                    updateStyle(
                                        "box_shadow_y",
                                        toNumberOrEmpty(event, -200, 200, 2)
                                    )
                                }
                                sx={fieldSx}
                            />
                            <TextField
                                size="small"
                                type="number"
                                label="Blur"
                                value={style.box_shadow_blur ?? 8}
                                onChange={(event) =>
                                    updateStyle(
                                        "box_shadow_blur",
                                        toNumberOrEmpty(event, 0, 200, 8)
                                    )
                                }
                                sx={fieldSx}
                            />
                            <TextField
                                size="small"
                                type="number"
                                label="Spread"
                                value={style.box_shadow_spread ?? 0}
                                onChange={(event) =>
                                    updateStyle(
                                        "box_shadow_spread",
                                        toNumberOrEmpty(event, -200, 200, 0)
                                    )
                                }
                                sx={fieldSx}
                            />
                        </div>
                        <ColorField
                            label="Shadow colour"
                            value={style.box_shadow_color || "#000000"}
                            fallback="#000000"
                            onChange={(value) =>
                                updateStyle("box_shadow_color", value)
                            }
                        />
                    </>
                )}
            </InspectorSection>

            <InspectorSection title="Background">
                <ColorField
                    label="Background colour"
                    value={style.background ?? ""}
                    fallback="#ffffff"
                    placeholder="transparent"
                    onChange={(value) => updateStyle("background", value)}
                />
                <TextField
                    fullWidth
                    size="small"
                    label="Background image URL"
                    placeholder="https://…"
                    value={backgroundImage}
                    onChange={(event) =>
                        updateStyle("background_image", event.target.value)
                    }
                    sx={fieldSx}
                />
                {backgroundImage.trim() !== "" && (
                    <div className="grid grid-cols-2 gap-x-3 gap-y-5">
                        <TextField
                            select
                            size="small"
                            label="Image size"
                            value={style.background_size || "cover"}
                            onChange={(event) =>
                                updateStyle("background_size", event.target.value)
                            }
                            sx={fieldSx}
                        >
                            <MenuItem value="cover">Cover</MenuItem>
                            <MenuItem value="contain">Contain</MenuItem>
                            <MenuItem value="auto">Auto</MenuItem>
                        </TextField>
                        <TextField
                            select
                            size="small"
                            label="Image position"
                            value={style.background_position || "center"}
                            onChange={(event) =>
                                updateStyle(
                                    "background_position",
                                    event.target.value
                                )
                            }
                            sx={fieldSx}
                        >
                            <MenuItem value="center">Center</MenuItem>
                            <MenuItem value="top">Top</MenuItem>
                            <MenuItem value="bottom">Bottom</MenuItem>
                            <MenuItem value="left">Left</MenuItem>
                            <MenuItem value="right">Right</MenuItem>
                            <MenuItem value="top left">Top left</MenuItem>
                            <MenuItem value="top right">Top right</MenuItem>
                            <MenuItem value="bottom left">Bottom left</MenuItem>
                            <MenuItem value="bottom right">Bottom right</MenuItem>
                        </TextField>
                    </div>
                )}
            </InspectorSection>
        </div>
    );
}
