import * as React from "react";
import {
    FormControlLabel,
    MenuItem,
    Switch,
    TextField,
} from "@mui/material";
import InspectorSection from "../../core/controls/InspectorSection";
import SegmentedControl from "../../core/controls/SegmentedControl";
import ColorField from "../../core/controls/ColorField";
import SpacingControl from "../../core/controls/SpacingControl";
import AdvancedInspector from "../../core/controls/AdvancedInspector";
import ColumnsInspector from "../../core/controls/ColumnsInspector";
import LabelField from "../../core/controls/LabelField";
import { FIELD_LABELS, resolveRowLabel } from "@/lib/blockLabels";
import {
    RECEIPT_BINDINGS,
    RECEIPT_BLOCK_LIBRARY,
    TABLE_COLUMNS,
    clampNumber,
    createReceiptBlock,
} from "@/lib/receiptTemplate";

const BLOCK_LABELS = Object.fromEntries(
    RECEIPT_BLOCK_LIBRARY.map((block) => [block.type, block.label])
);
const CHILD_BLOCKS = RECEIPT_BLOCK_LIBRARY.filter(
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

export default function ReceiptInspector({
    element,
    template,
    fonts,
    updateElement,
    updateStyle,
}) {
    const [tab, setTab] = React.useState("content");
    const style = element.style ?? {};
    const type = element.type;

    const toggleColumn = (field, checked) => {
        updateElement(element.id, (current) => {
            const currentColumns = current.columns || [];
            let columns = checked
                ? TABLE_COLUMNS.filter(
                      (column) =>
                          currentColumns.some(
                              (item) => item.field === column.field
                          ) || column.field === field
                  ).map(
                      (column) =>
                          currentColumns.find(
                              (item) => item.field === column.field
                          ) ?? { ...column }
                  )
                : currentColumns.filter((column) => column.field !== field);

            if (columns.length === 0) {
                columns = [{ ...TABLE_COLUMNS[0] }];
            }
            return { ...current, columns };
        });
    };

    const toggleRow = (key, checked) => {
        updateElement(element.id, (current) => ({
            ...current,
            rows: { ...current.rows, [key]: checked },
        }));
    };

    const updateLabel = (value) => {
        updateElement(element.id, (current) => ({
            ...current,
            label: value,
        }));
    };

    const updateRowLabel = (key, value) => {
        updateElement(element.id, (current) => ({
            ...current,
            labels: { ...(current.labels || {}), [key]: value },
        }));
    };

    const updateColumnLabel = (field, value) => {
        updateElement(element.id, (current) => ({
            ...current,
            columns: (current.columns || []).map((column) =>
                column.field === field ? { ...column, label: value } : column
            ),
        }));
    };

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

    const paddingFallback =
        type === "box" ? style.padding ?? 6 : style.padding ?? "";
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

    const hasContent =
        ["text", "box", "items_table", "totals", "payments", "logo", "barcode", "divider", "spacer", "columns"].includes(
            type
        );
    const hasTypography = ![
        "divider",
        "spacer",
        "logo",
        "barcode",
        "columns",
    ].includes(type);
    const hasAlignmentOnly = ["logo", "barcode"].includes(type);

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
                    {!hasContent && type !== "columns" && (
                        <p className="m-0 rounded-lg bg-[#FBFAF8] px-3 py-4 text-xs leading-relaxed text-[#6B6F76]">
                            This block uses shop data automatically. Use the
                            Style tab to change its appearance.
                        </p>
                    )}

                    {type === "columns" && (
                        <ColumnsInspector
                            element={element}
                            updateElement={updateElement}
                            updateStyle={updateStyle}
                            childBlocks={CHILD_BLOCKS}
                            createChild={createReceiptBlock}
                            labels={BLOCK_LABELS}
                        />
                    )}

                    {["shop_name", "shop_info"].includes(type) && (
                        <InspectorSection title="Label">
                            <LabelField
                                label="Custom label"
                                placeholder="Optional label"
                                value={element.label ?? ""}
                                onChange={updateLabel}
                            />
                        </InspectorSection>
                    )}

                    {["receipt_number", "receipt_date", "cashier", "customer"].includes(type) && (
                        <InspectorSection title="Label">
                            <LabelField
                                label="Label"
                                value={element.label ?? FIELD_LABELS[type]}
                                onChange={updateLabel}
                            />
                        </InspectorSection>
                    )}

                    {type === "meta" && (
                        <InspectorSection title="Labels">
                            <LabelField
                                label="Receipt number label"
                                value={resolveRowLabel(element, "receipt_number", FIELD_LABELS.receipt_number)}
                                onChange={(value) => updateRowLabel("receipt_number", value)}
                            />
                            <LabelField
                                label="Date label"
                                value={resolveRowLabel(element, "receipt_date", FIELD_LABELS.receipt_date)}
                                onChange={(value) => updateRowLabel("receipt_date", value)}
                            />
                            <LabelField
                                label="Cashier label"
                                value={resolveRowLabel(element, "cashier", FIELD_LABELS.cashier)}
                                onChange={(value) => updateRowLabel("cashier", value)}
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
                                {RECEIPT_BINDINGS.map((binding) => (
                                    <MenuItem
                                        key={binding.value}
                                        value={binding.value}
                                    >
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
                                        updateElement(
                                            element.id,
                                            (current) => ({
                                                ...current,
                                                text: event.target.value,
                                            })
                                        )
                                    }
                                    sx={fieldSx}
                                />
                            )}
                        </InspectorSection>
                    )}

                    {type === "items_table" && (
                        <InspectorSection title="Table">
                            <TextField
                                select
                                fullWidth
                                size="small"
                                label="Row style"
                                value={
                                    element.layout === "single"
                                        ? "single"
                                        : "legacy"
                                }
                                onChange={(event) =>
                                    updateElement(element.id, (current) => ({
                                        ...current,
                                        layout: event.target.value,
                                    }))
                                }
                                sx={fieldSx}
                            >
                                <MenuItem value="legacy">
                                    Two-line rows
                                </MenuItem>
                                <MenuItem value="single">Single row</MenuItem>
                            </TextField>

                            <FormControlLabel
                                control={
                                    <Switch
                                        size="small"
                                        checked={element.show_header !== false}
                                        onChange={(event) =>
                                            updateElement(
                                                element.id,
                                                (current) => ({
                                                    ...current,
                                                    show_header:
                                                        event.target.checked,
                                                })
                                            )
                                        }
                                    />
                                }
                                label={
                                    <span className="text-xs text-[#20242B]">
                                        Show column headings
                                    </span>
                                }
                                sx={{ m: 0 }}
                            />

                            <div>
                                <p className="mb-2 text-xs font-medium text-[#59606B]">
                                    Visible columns
                                </p>
                                <div className="grid grid-cols-2 gap-x-2 gap-y-1.5">
                                    {TABLE_COLUMNS.map((column) => {
                                        const currentColumns =
                                            element.columns || [];
                                        const checked = currentColumns.some(
                                            (item) =>
                                                item.field === column.field
                                        );
                                        const lastOne =
                                            currentColumns.length === 1;
                                        return (
                                            <label
                                                key={column.field}
                                                className="flex cursor-pointer items-center gap-2 rounded-md px-1.5 py-1 text-xs text-[#20242B] hover:bg-[#F4F2EE]"
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={checked}
                                                    disabled={
                                                        checked && lastOne
                                                    }
                                                    onChange={(event) =>
                                                        toggleColumn(
                                                            column.field,
                                                            event.target.checked
                                                        )
                                                    }
                                                    className="h-3.5 w-3.5 rounded border-[#C9C3B8] text-blue-600 focus:ring-blue-500"
                                                />
                                                {column.label}
                                            </label>
                                        );
                                    })}
                                </div>
                            </div>
                            {(element.columns || []).length > 0 && (
                                <div>
                                    <p className="mb-2 text-xs font-medium text-[#59606B]">
                                        Column labels
                                    </p>
                                    <div className="flex flex-col gap-4">
                                        {(element.columns || []).map((column) => (
                                            <LabelField
                                                key={column.field}
                                                label={`${
                                                    TABLE_COLUMNS.find(
                                                        (item) => item.field === column.field
                                                    )?.label ?? column.field
                                                } heading`}
                                                value={column.label ?? ""}
                                                onChange={(value) =>
                                                    updateColumnLabel(column.field, value)
                                                }
                                            />
                                        ))}
                                    </div>
                                </div>
                            )}
                        </InspectorSection>
                    )}

                    {(type === "totals" || type === "payments") && (
                        <InspectorSection title="Rows">
                            <div className="space-y-1">
                                {(type === "totals"
                                    ? [
                                          ["subtotal", "Subtotal"],
                                          ["discount", "Discount"],
                                          ["total", "Total"],
                                      ]
                                    : [
                                          ["paid", "Paid"],
                                          ["balance", "Balance"],
                                          ["change", "Change"],
                                      ]
                                ).map(([key, label]) => (
                                    <label
                                        key={key}
                                        className="flex cursor-pointer items-center gap-2 rounded-md px-1.5 py-1.5 text-xs text-[#20242B] hover:bg-[#F4F2EE]"
                                    >
                                        <input
                                            type="checkbox"
                                            checked={Boolean(
                                                element.rows?.[key]
                                            )}
                                            onChange={(event) =>
                                                toggleRow(
                                                    key,
                                                    event.target.checked
                                                )
                                            }
                                            className="h-3.5 w-3.5 rounded border-[#C9C3B8] text-blue-600 focus:ring-blue-500"
                                        />
                                        {label}
                                    </label>
                                ))}
                            </div>
                            {(type === "totals"
                                ? [["subtotal", "Subtotal"], ["discount", "Discount"], ["total", "Total"]]
                                : [["paid", "Paid"], ["balance", "Balance"], ["change", "Change"]]
                            ).some(([key]) => Boolean(element.rows?.[key])) && (
                                <div>
                                    <p className="mb-2 text-xs font-medium text-[#59606B]">
                                        Row labels
                                    </p>
                                    <div className="flex flex-col gap-4">
                                        {(type === "totals"
                                            ? [["subtotal", "Subtotal"], ["discount", "Discount"], ["total", "Total"]]
                                            : [["paid", "Paid"], ["balance", "Balance"], ["change", "Change"]]
                                        )
                                            .filter(([key]) => Boolean(element.rows?.[key]))
                                            .map(([key, defaultLabel]) => (
                                                <LabelField
                                                    key={key}
                                                    label={`${defaultLabel} label`}
                                                    value={resolveRowLabel(element, key, defaultLabel)}
                                                    onChange={(value) =>
                                                        updateRowLabel(key, value)
                                                    }
                                                />
                                            ))}
                                    </div>
                                </div>
                            )}
                        </InspectorSection>
                    )}

                    {type === "logo" && (
                        <InspectorSection title="Logo size">
                            <TextField
                                fullWidth
                                size="small"
                                type="number"
                                label="Width (px)"
                                value={style.logo_width ?? 120}
                                onChange={(event) =>
                                    updateStyle(
                                        "logo_width",
                                        numberValue(event, 120)
                                    )
                                }
                                sx={fieldSx}
                            />
                        </InspectorSection>
                    )}

                    {type === "barcode" && (
                        <InspectorSection title="Barcode">
                            <div className="grid grid-cols-2 gap-x-3 gap-y-5">
                                <TextField
                                    size="small"
                                    type="number"
                                    label="Line width"
                                    slotProps={{
                                        htmlInput: {
                                            step: 0.1,
                                            min: 0.5,
                                            max: 5,
                                        },
                                    }}
                                    value={style.barcode_width ?? 1.5}
                                    onChange={(event) =>
                                        updateStyle(
                                            "barcode_width",
                                            clampNumber(
                                                event.target.value,
                                                0.5,
                                                5,
                                                1.5
                                            )
                                        )
                                    }
                                    sx={fieldSx}
                                />
                                <TextField
                                    size="small"
                                    type="number"
                                    label="Height"
                                    value={style.barcode_height ?? 30}
                                    onChange={(event) =>
                                        updateStyle(
                                            "barcode_height",
                                            numberValue(event, 30)
                                        )
                                    }
                                    sx={fieldSx}
                                />
                            </div>
                        </InspectorSection>
                    )}

                    {type === "divider" && (
                        <InspectorSection title="Divider">
                            <div className="grid grid-cols-2 gap-x-3 gap-y-5">
                                <TextField
                                    select
                                    size="small"
                                    label="Line style"
                                    value={style.line_style || "dashed"}
                                    onChange={(event) =>
                                        updateStyle(
                                            "line_style",
                                            event.target.value
                                        )
                                    }
                                    sx={fieldSx}
                                >
                                    <MenuItem value="solid">Solid</MenuItem>
                                    <MenuItem value="dashed">Dashed</MenuItem>
                                    <MenuItem value="dotted">Dotted</MenuItem>
                                </TextField>
                                <TextField
                                    size="small"
                                    type="number"
                                    label="Width (px)"
                                    value={style.line_width ?? 1}
                                    onChange={(event) =>
                                        updateStyle(
                                            "line_width",
                                            numberValue(event, 1)
                                        )
                                    }
                                    sx={fieldSx}
                                />
                            </div>
                        </InspectorSection>
                    )}

                    {type === "spacer" && (
                        <InspectorSection title="Spacer">
                            <TextField
                                fullWidth
                                size="small"
                                type="number"
                                label="Height (px)"
                                value={style.height ?? 10}
                                onChange={(event) =>
                                    updateStyle(
                                        "height",
                                        numberValue(event, 10)
                                    )
                                }
                                sx={fieldSx}
                            />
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
                            Spacer has no style options. Change its height in
                            the Content tab.
                        </p>
                    )}

                    {type === "columns" && (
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

                    {hasAlignmentOnly && (
                        <InspectorSection title="Alignment">
                            <SegmentedControl
                                ariaLabel="Alignment"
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
                        </InspectorSection>
                    )}

                    {type === "items_table" && (
                        <InspectorSection title="Table style">
                            <TextField
                                size="small"
                                type="number"
                                label="Cell padding (px)"
                                value={style.cell_padding ?? 1}
                                slotProps={{ htmlInput: { min: 0, max: 40 } }}
                                onChange={(event) =>
                                    updateStyle(
                                        "cell_padding",
                                        event.target.value === ""
                                            ? ""
                                            : clampNumber(
                                                  event.target.value,
                                                  0,
                                                  40,
                                                  1
                                              )
                                    )
                                }
                                sx={fieldSx}
                            />
                            <ColorField
                                label="Header background"
                                value={style.table_header_background || ""}
                                fallback="#f3f4f6"
                                placeholder="transparent"
                                onChange={(value) =>
                                    updateStyle("table_header_background", value)
                                }
                            />
                            <ColorField
                                label="Header text colour"
                                value={
                                    style.table_header_color ||
                                    style.color ||
                                    template.page.color
                                }
                                fallback="#000000"
                                onChange={(value) =>
                                    updateStyle("table_header_color", value)
                                }
                            />
                            <div className="grid grid-cols-2 gap-x-3 gap-y-5">
                                <ColorField
                                    label="Row line colour"
                                    value={
                                        style.table_row_border_color ||
                                        template.page.color ||
                                        "#000000"
                                    }
                                    fallback="#000000"
                                    onChange={(value) =>
                                        updateStyle(
                                            "table_row_border_color",
                                            value
                                        )
                                    }
                                />
                                <TextField
                                    size="small"
                                    type="number"
                                    label="Line width"
                                    value={style.table_row_border_width ?? 1}
                                    slotProps={{ htmlInput: { min: 0, max: 10 } }}
                                    onChange={(event) =>
                                        updateStyle(
                                            "table_row_border_width",
                                            event.target.value === ""
                                                ? ""
                                                : clampNumber(
                                                      event.target.value,
                                                      0,
                                                      10,
                                                      1
                                                  )
                                        )
                                    }
                                    sx={fieldSx}
                                />
                            </div>
                            <label className="flex cursor-pointer items-center justify-between rounded-lg border border-[#ECE8E1] bg-[#FBFAF8] px-3 py-2.5">
                                <span className="text-xs text-[#20242B]">
                                    Striped rows
                                </span>
                                <input
                                    type="checkbox"
                                    checked={Boolean(style.table_striped)}
                                    onChange={(event) =>
                                        updateStyle(
                                            "table_striped",
                                            event.target.checked
                                        )
                                    }
                                    className="h-4 w-4 rounded border-[#C9C3B8] text-blue-600 focus:ring-blue-500"
                                />
                            </label>
                            {style.table_striped && (
                                <ColorField
                                    label="Stripe colour"
                                    value={style.table_stripe_color || ""}
                                    fallback="#f8fafc"
                                    placeholder="transparent"
                                    onChange={(value) =>
                                        updateStyle("table_stripe_color", value)
                                    }
                                />
                            )}
                        </InspectorSection>
                    )}

                    {type === "totals" && (
                        <InspectorSection title="Total row">
                            <ColorField
                                label="Background colour"
                                value={style.total_row_background || ""}
                                fallback="#f3f4f6"
                                placeholder="transparent"
                                onChange={(value) =>
                                    updateStyle("total_row_background", value)
                                }
                            />
                            <ColorField
                                label="Text colour"
                                value={
                                    style.total_row_color ||
                                    style.color ||
                                    template.page.color
                                }
                                fallback="#000000"
                                onChange={(value) =>
                                    updateStyle("total_row_color", value)
                                }
                            />
                            <label className="flex cursor-pointer items-center justify-between rounded-lg border border-[#ECE8E1] bg-[#FBFAF8] px-3 py-2.5">
                                <span className="text-xs text-[#20242B]">
                                    Bold total row
                                </span>
                                <input
                                    type="checkbox"
                                    checked={style.total_row_bold !== false}
                                    onChange={(event) =>
                                        updateStyle(
                                            "total_row_bold",
                                            event.target.checked
                                        )
                                    }
                                    className="h-4 w-4 rounded border-[#C9C3B8] text-blue-600 focus:ring-blue-500"
                                />
                            </label>
                        </InspectorSection>
                    )}

                    {hasTypography && (
                        <InspectorSection title="Typography">
                            <div>
                                <p className="mb-2 text-xs font-medium text-[#59606B]">
                                    Alignment
                                </p>
                                <SegmentedControl
                                    ariaLabel="Text alignment"
                                    value={style.align || "left"}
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
                                value={
                                    style.font_family ||
                                    template.page.font_family
                                }
                                onChange={(event) =>
                                    updateStyle(
                                        "font_family",
                                        event.target.value
                                    )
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
                                    value={
                                        style.font_size ??
                                        template.page.font_size
                                    }
                                    onChange={(event) =>
                                        updateStyle(
                                            "font_size",
                                            numberValue(event, 12)
                                        )
                                    }
                                    sx={fieldSx}
                                />
                                <TextField
                                    select
                                    size="small"
                                    label="Weight"
                                    value={style.font_weight ?? 400}
                                    onChange={(event) =>
                                        updateStyle(
                                            "font_weight",
                                            Number(event.target.value)
                                        )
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
                                onChange={(value) =>
                                    updateStyle("color", value)
                                }
                            />

                            <div className="grid grid-cols-2 gap-x-3 gap-y-5">
                                <TextField
                                    size="small"
                                    type="number"
                                    label="Line height"
                                    slotProps={{
                                        htmlInput: {
                                            step: 0.05,
                                            min: 0.8,
                                            max: 3,
                                        },
                                    }}
                                    value={style.line_height ?? ""}
                                    placeholder="1.35"
                                    onChange={(event) =>
                                        updateStyle(
                                            "line_height",
                                            event.target.value === ""
                                                ? ""
                                                : clampNumber(
                                                      event.target.value,
                                                      0.8,
                                                      3,
                                                      1.35
                                                  )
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
                                                : clampNumber(
                                                      event.target.value,
                                                      -5,
                                                      20,
                                                      0
                                                  )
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
