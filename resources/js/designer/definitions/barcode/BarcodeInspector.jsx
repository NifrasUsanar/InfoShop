import * as React from "react";
import { MenuItem, TextField } from "@mui/material";
import InspectorSection from "../../core/controls/InspectorSection";
import SegmentedControl from "../../core/controls/SegmentedControl";
import ColorField from "../../core/controls/ColorField";
import SpacingControl from "../../core/controls/SpacingControl";
import AdvancedInspector from "../../core/controls/AdvancedInspector";
import ColumnsInspector from "../../core/controls/ColumnsInspector";
import LabelField from "../../core/controls/LabelField";
import {
    BARCODE_BINDINGS,
    BARCODE_BLOCK_LIBRARY,
    clampNumber,
    createBarcodeBlock,
} from "@/lib/barcodeTemplate";

const BLOCK_LABELS = Object.fromEntries(
    BARCODE_BLOCK_LIBRARY.map((block) => [block.type, block.label])
);
const CHILD_BLOCKS = BARCODE_BLOCK_LIBRARY.filter(
    (block) => block.type !== "columns"
);

const numberValue = (event, fallback) => {
    const value = event.target.value;
    return value === "" ? "" : clampNumber(value, -200, 500, fallback);
};

const fieldSx = {
    "& .MuiInputBase-root": { fontSize: 13 },
    "& .MuiInputLabel-root": { fontSize: 13 },
};

const TABS = [
    { value: "content", label: "Content" },
    { value: "style", label: "Style" },
    { value: "advanced", label: "Advanced" },
];

export default function BarcodeInspector({
    element,
    template,
    fonts,
    updateElement,
    updateStyle,
}) {
    const [tab, setTab] = React.useState("content");
    const style = element.style ?? {};
    const type = element.type;

    const setSpacing = (prefix, sides) => {
        updateElement(element.id, (current) => ({
            ...current,
            style: {
                ...current.style,
                [`${prefix}_top`]: sides.top,
                [`${prefix}_right`]: sides.right,
                [`${prefix}_bottom`]: sides.bottom,
                [`${prefix}_left`]: sides.left,
            },
        }));
    };

    const paddingFallback = type === "box" ? style.padding ?? 5 : style.padding ?? "";
    const marginValues = {
        top: style.margin_top,
        right: style.margin_right,
        bottom: style.margin_bottom,
        left: style.margin_left,
    };
    const paddingValues = {
        top: style.padding_top ?? paddingFallback,
        right: style.padding_right ?? paddingFallback,
        bottom: style.padding_bottom ?? paddingFallback,
        left: style.padding_left ?? paddingFallback,
    };

    const isText = ["text", "box", "product_name", "price", "store_name", "barcode_code", "date"].includes(type);
    const isBarcode = type === "barcode";
    const isColumns = type === "columns";
    const isDataBlock = [
        "product_name",
        "price",
        "store_name",
        "barcode_code",
        "date",
    ].includes(type);

    const updateLabel = (value) => {
        updateElement(element.id, (current) => ({
            ...current,
            label: value,
        }));
    };

    return (
        <div className="flex flex-col gap-5">
            <SegmentedControl
                options={TABS}
                value={tab}
                onChange={setTab}
                ariaLabel="Inspector sections"
            />

            {tab === "content" && (
                <div className="space-y-5">
                    {isColumns && (
                        <ColumnsInspector
                            element={element}
                            updateElement={updateElement}
                            updateStyle={updateStyle}
                            childBlocks={CHILD_BLOCKS}
                            createChild={createBarcodeBlock}
                            labels={BLOCK_LABELS}
                        />
                    )}

                    {(isDataBlock || type === "text" || type === "box") && (
                        <InspectorSection title="Label">
                            <LabelField
                                label="Label"
                                placeholder="Optional label"
                                value={element.label ?? ""}
                                onChange={updateLabel}
                            />
                        </InspectorSection>
                    )}

                    {(type === "text" || type === "box") && (
                        <InspectorSection title="Content">
                            <TextField
                                select
                                fullWidth
                                size="small"
                                label="Content source"
                                value={element.binding || "custom"}
                                onChange={(event) =>
                                    updateElement(element.id, (current) => ({
                                        ...current,
                                        binding: event.target.value,
                                    }))
                                }
                                sx={fieldSx}
                            >
                                {BARCODE_BINDINGS.map((binding) => (
                                    <MenuItem key={binding.value} value={binding.value}>
                                        {binding.label}
                                    </MenuItem>
                                ))}
                            </TextField>
                            {(element.binding || "custom") === "custom" && (
                                <TextField
                                    fullWidth
                                    multiline
                                    minRows={2}
                                    size="small"
                                    label="Text"
                                    value={element.text ?? ""}
                                    onChange={(event) =>
                                        updateElement(element.id, (current) => ({
                                            ...current,
                                            text: event.target.value,
                                        }))
                                    }
                                    sx={fieldSx}
                                />
                            )}
                        </InspectorSection>
                    )}

                    {isBarcode && (
                        <InspectorSection title="Barcode">
                            <TextField
                                select
                                fullWidth
                                size="small"
                                label="Format"
                                value={style.barcode_format || "CODE128"}
                                onChange={(event) =>
                                    updateStyle("barcode_format", event.target.value)
                                }
                                sx={fieldSx}
                            >
                                <MenuItem value="CODE128">CODE128</MenuItem>
                                <MenuItem value="EAN13">EAN13</MenuItem>
                                <MenuItem value="CODE39">CODE39</MenuItem>
                                <MenuItem value="UPC">UPC</MenuItem>
                            </TextField>
                            <div className="grid grid-cols-2 gap-x-3 gap-y-5">
                                <TextField
                                    size="small"
                                    type="number"
                                    label="Line width"
                                    slotProps={{ htmlInput: { step: 0.1, min: 0.5, max: 5 } }}
                                    value={style.barcode_width ?? 1.5}
                                    onChange={(event) =>
                                        updateStyle(
                                            "barcode_width",
                                            clampNumber(event.target.value, 0.5, 5, 1.5)
                                        )
                                    }
                                    sx={fieldSx}
                                />
                                <TextField
                                    size="small"
                                    type="number"
                                    label="Height"
                                    value={style.barcode_height ?? 35}
                                    onChange={(event) =>
                                        updateStyle("barcode_height", numberValue(event, 35))
                                    }
                                    sx={fieldSx}
                                />
                                <TextField
                                    size="small"
                                    type="number"
                                    label="Font size"
                                    value={style.barcode_font_size ?? 14}
                                    onChange={(event) =>
                                        updateStyle(
                                            "barcode_font_size",
                                            clampNumber(event.target.value, 8, 32, 14)
                                        )
                                    }
                                    sx={fieldSx}
                                />
                            </div>
                            <label className="flex cursor-pointer items-center justify-between rounded-lg border border-[#ECE8E1] bg-[#FBFAF8] px-3 py-2.5">
                                <span className="text-xs text-[#20242B]">
                                    Show barcode value
                                </span>
                                <input
                                    type="checkbox"
                                    checked={style.barcode_show_value !== false}
                                    onChange={(event) =>
                                        updateStyle(
                                            "barcode_show_value",
                                            event.target.checked
                                        )
                                    }
                                    className="h-4 w-4 rounded border-[#C9C3B8] text-blue-600 focus:ring-blue-500"
                                />
                            </label>
                        </InspectorSection>
                    )}
                </div>
            )}

            {tab === "style" && (
                <div className="space-y-5">
                    {type === "divider" && (
                        <InspectorSection title="Colour">
                            <ColorField
                                label="Divider colour"
                                value={style.color || template.page.color}
                                fallback="#000000"
                                onChange={(value) =>
                                    updateStyle("color", value)
                                }
                            />
                        </InspectorSection>
                    )}

                    {type === "spacer" && (
                        <p className="m-0 rounded-lg bg-[#FBFAF8] px-3 py-4 text-xs leading-relaxed text-[#6B6F76]">
                            Spacer has no style options. Change its height in the
                            Content tab.
                        </p>
                    )}

                    {isColumns && (
                        <InspectorSection title="Columns">
                            <div>
                                <p className="mb-2 text-xs font-medium text-[#59606B]">
                                    Vertical alignment
                                </p>
                                <SegmentedControl
                                    ariaLabel="Column vertical alignment"
                                    value={style.column_valign || "top"}
                                    onChange={(value) =>
                                        updateStyle("column_valign", value)
                                    }
                                    options={[
                                        { value: "top", label: "Top" },
                                        { value: "middle", label: "Middle" },
                                        { value: "bottom", label: "Bottom" },
                                    ]}
                                />
                            </div>
                        </InspectorSection>
                    )}

                    {isBarcode && (
                        <InspectorSection title="Alignment">
                            <SegmentedControl
                                ariaLabel="Barcode alignment"
                                value={style.align || "center"}
                                onChange={(value) => updateStyle("align", value)}
                                options={[
                                    { value: "left", label: "Left" },
                                    { value: "center", label: "Center" },
                                    { value: "right", label: "Right" },
                                ]}
                            />
                        </InspectorSection>
                    )}

                    {isText && (
                        <InspectorSection title="Typography">
                            <div>
                                <p className="mb-2 text-xs font-medium text-[#59606B]">
                                    Alignment
                                </p>
                                <SegmentedControl
                                    ariaLabel="Text alignment"
                                    value={style.align || "center"}
                                    onChange={(value) =>
                                        updateStyle("align", value)
                                    }
                                    options={[
                                        { value: "left", label: "Left" },
                                        { value: "center", label: "Center" },
                                        { value: "right", label: "Right" },
                                    ]}
                                />
                            </div>
                            <TextField
                                select
                                fullWidth
                                size="small"
                                label="Font"
                                value={style.font_family || template.page.font_family}
                                onChange={(event) =>
                                    updateStyle("font_family", event.target.value)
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
                            <div className="grid grid-cols-2 gap-x-3 gap-y-5">
                                <TextField
                                    size="small"
                                    type="number"
                                    label="Size (px)"
                                    value={style.font_size ?? template.page.font_size}
                                    onChange={(event) =>
                                        updateStyle("font_size", numberValue(event, 11))
                                    }
                                    sx={fieldSx}
                                />
                                <TextField
                                    select
                                    size="small"
                                    label="Weight"
                                    value={style.font_weight ?? 400}
                                    onChange={(event) =>
                                        updateStyle("font_weight", Number(event.target.value))
                                    }
                                    sx={fieldSx}
                                >
                                    <MenuItem value={300}>Light</MenuItem>
                                    <MenuItem value={400}>Regular</MenuItem>
                                    <MenuItem value={500}>Medium</MenuItem>
                                    <MenuItem value={600}>Semibold</MenuItem>
                                    <MenuItem value={700}>Bold</MenuItem>
                                    <MenuItem value={800}>Extra bold</MenuItem>
                                </TextField>
                            </div>
                            <ColorField
                                label="Text colour"
                                value={style.color || template.page.color}
                                fallback="#000000"
                                onChange={(value) => updateStyle("color", value)}
                            />
                            <div className="grid grid-cols-2 gap-x-3 gap-y-5">
                                <TextField
                                    size="small"
                                    type="number"
                                    label="Line height"
                                    slotProps={{ htmlInput: { step: 0.05, min: 0.8, max: 3 } }}
                                    value={style.line_height ?? ""}
                                    placeholder="1.35"
                                    onChange={(event) =>
                                        updateStyle(
                                            "line_height",
                                            event.target.value === ""
                                                ? ""
                                                : clampNumber(event.target.value, 0.8, 3, 1.35)
                                        )
                                    }
                                    sx={fieldSx}
                                />
                                <TextField
                                    size="small"
                                    type="number"
                                    label="Letter spacing"
                                    value={style.letter_spacing ?? ""}
                                    placeholder="0"
                                    onChange={(event) =>
                                        updateStyle(
                                            "letter_spacing",
                                            event.target.value === ""
                                                ? ""
                                                : clampNumber(event.target.value, -5, 20, 0)
                                        )
                                    }
                                    sx={fieldSx}
                                />
                            </div>
                            <TextField
                                select
                                fullWidth
                                size="small"
                                label="Text transform"
                                value={
                                    style.text_transform ||
                                    (style.uppercase ? "uppercase" : "none")
                                }
                                onChange={(event) => {
                                    const value = event.target.value;
                                    updateElement(element.id, (current) => ({
                                        ...current,
                                        style: {
                                            ...current.style,
                                            text_transform: value,
                                            uppercase: value === "uppercase",
                                        },
                                    }));
                                }}
                                sx={fieldSx}
                            >
                                <MenuItem value="none">None</MenuItem>
                                <MenuItem value="uppercase">Uppercase</MenuItem>
                                <MenuItem value="lowercase">Lowercase</MenuItem>
                                <MenuItem value="capitalize">Capitalize</MenuItem>
                            </TextField>
                            <TextField
                                select
                                fullWidth
                                size="small"
                                label="Decoration"
                                value={style.text_decoration || "none"}
                                onChange={(event) =>
                                    updateStyle(
                                        "text_decoration",
                                        event.target.value
                                    )
                                }
                                sx={fieldSx}
                            >
                                <MenuItem value="none">None</MenuItem>
                                <MenuItem value="underline">Underline</MenuItem>
                                <MenuItem value="line-through">Line through</MenuItem>
                            </TextField>
                            <label className="flex cursor-pointer items-center justify-between rounded-lg border border-[#ECE8E1] bg-[#FBFAF8] px-3 py-2.5">
                                <span className="text-xs text-[#20242B]">
                                    Italic
                                </span>
                                <input
                                    type="checkbox"
                                    checked={Boolean(style.italic)}
                                    onChange={(event) =>
                                        updateStyle(
                                            "italic",
                                            event.target.checked
                                        )
                                    }
                                    className="h-4 w-4 rounded border-[#C9C3B8] text-blue-600 focus:ring-blue-500"
                                />
                            </label>
                        </InspectorSection>
                    )}
                </div>
            )}

            {tab === "advanced" && (
                <AdvancedInspector
                    element={element}
                    template={template}
                    updateElement={updateElement}
                    updateStyle={updateStyle}
                />
            )}
        </div>
    );
}
