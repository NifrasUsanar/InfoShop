import React from "react";
import { Box } from "@mui/material";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";
import { chargeRateSuffix } from "@/lib/charges";
import { resolveReceiptBinding } from "@/lib/receiptTemplate";
import {
    FIELD_LABELS,
    TOTAL_ROW_LABELS,
    labeledValue,
    resolveBlockLabel,
    resolveRowLabel,
} from "@/lib/blockLabels";
import Barcode from "@/Pages/Sale/Barcode";
import ColumnsLayout from "@/designer/renderers/ColumnsLayout";
import { advancedStyle } from "@/designer/core/advancedStyle";

const MM_TO_PX = 3.7795275591;

const ALIGN_MARGIN = {
    left: { mr: "auto" },
    center: { mx: "auto" },
    right: { ml: "auto" },
};

function numeric(value, fallback = 0) {
    if (value === "" || value === null || value === undefined) return fallback;
    const parsed = Number(value);
    return Number.isFinite(parsed) ? parsed : fallback;
}

function boxPadding(style) {
    const sides = ["padding_top", "padding_right", "padding_bottom", "padding_left"];
    if (sides.some((key) => style[key] !== undefined && style[key] !== "")) {
        return `${numeric(style.padding_top)}px ${numeric(
            style.padding_right
        )}px ${numeric(style.padding_bottom)}px ${numeric(
            style.padding_left
        )}px`;
    }
    if (style.padding !== undefined && style.padding !== "") {
        return `${numeric(style.padding)}px`;
    }
    return undefined;
}

function blockStyle(element, page) {
    const style = element.style || {};
    const hasBorder = style.border_style && style.border_style !== "none";
    const radius =
        style.border_radius !== undefined && style.border_radius !== ""
            ? `${numeric(style.border_radius)}px`
            : hasBorder
              ? 2
              : undefined;

    return {
        textAlign: style.align || "left",
        fontFamily: style.font_family || page.font_family,
        fontSize: `${style.font_size ?? page.font_size}px`,
        fontWeight: style.font_weight ?? 400,
        color: style.color || page.color,
        lineHeight: style.line_height ?? 1.35,
        letterSpacing:
            style.letter_spacing !== undefined && style.letter_spacing !== ""
                ? `${style.letter_spacing}px`
                : undefined,
        fontStyle: style.italic ? "italic" : "normal",
        textDecoration:
            style.text_decoration && style.text_decoration !== "none"
                ? style.text_decoration
                : "none",
        textTransform:
            style.text_transform ||
            (style.uppercase ? "uppercase" : "none"),
        marginTop: `${numeric(style.margin_top)}px`,
        marginRight: `${numeric(style.margin_right)}px`,
        marginBottom: `${numeric(style.margin_bottom)}px`,
        marginLeft: `${numeric(style.margin_left)}px`,
        padding: boxPadding(style),
        backgroundColor:
            style.background && style.background !== "transparent"
                ? style.background
                : undefined,
        border: hasBorder
            ? `${numeric(style.border_width, 1)}px ${style.border_style} ${
                  style.border_color || page.color
              }`
            : undefined,
        borderRadius: radius,
        whiteSpace: "pre-line",
        overflowWrap: "anywhere",
        ...advancedStyle(style),
    };
}

function DividerBlock({ element, page }) {
    const style = element.style || {};

    return (
        <Box
            sx={{
                borderTop: `${style.line_width ?? 1}px ${style.line_style || "dashed"} ${
                    style.color || page.color
                }`,
                width: "100%",
            }}
        />
    );
}

function ItemsTable({ element, data, formatCurrency }) {
    const columns = element.columns?.length ? element.columns : [];
    const style = element.style || {};
    const cellPadding = `${style.cell_padding ?? 1}px 0`;
    const align = style.align || "left";
    const isLegacyLayout = element.layout !== "single";
    const rowBorderWidth =
        style.table_row_border_width !== undefined &&
        style.table_row_border_width !== ""
            ? Math.max(0, Math.min(10, Number(style.table_row_border_width)))
            : 0;
    const rowBorder =
        rowBorderWidth > 0
            ? `${rowBorderWidth}px solid ${
                  style.table_row_border_color || style.color || "#000000"
              }`
            : undefined;
    const headerBackground =
        style.table_header_background &&
        style.table_header_background !== "transparent"
            ? style.table_header_background
            : undefined;
    const headerColor = style.table_header_color || undefined;
    const striped = Boolean(style.table_striped);
    const stripeColor = style.table_stripe_color || "#f8fafc";
    const rowBackground = (index) =>
        striped && index % 2 === 1 ? stripeColor : undefined;
    const hasDiscountColumn = columns.some(
        (column) => column.field === "discount"
    );

    // The legacy receipt sizes its columns by their content and padding, which
    // puts the quantity around one third of the way across the receipt. Keep
    // that balance instead of letting the Item column push Quantity to the far
    // right.
    const legacyWidths = hasDiscountColumn
        ? {
              name: "20%",
              qty: "14%",
              price: "22%",
              discount: "16%",
              total: "28%",
          }
        : {
              name: "22%",
              qty: "12%",
              price: "26%",
              total: "40%",
          };

    const columnWidth = (column) =>
        isLegacyLayout
            ? legacyWidths[column.field] ?? column.width
            : column.width;

    return (
        <Box sx={{ textAlign: align }}>
            <table
                style={{
                    width: "100%",
                    borderCollapse: "collapse",
                    tableLayout: "fixed",
                    fontSize: "inherit",
                    color: "inherit",
                    textAlign: "inherit",
                }}
            >
                {element.show_header !== false && (
                    <thead>
                        <tr>
                            {columns.map((column) => (
                                <th
                                    key={column.field}
                                    style={{
                                        width: columnWidth(column),
                                        textAlign: column.align || "left",
                                        fontWeight: 700,
                                        padding: cellPadding,
                                        verticalAlign: "top",
                                        backgroundColor: headerBackground,
                                        color: headerColor,
                                        borderBottom: rowBorder,
                                    }}
                                >
                                    {column.label}
                                </th>
                            ))}
                        </tr>
                    </thead>
                )}
                <tbody>
                    {(data.items || []).map((item, index) => {
                        if (!isLegacyLayout) {
                            return (
                                <tr
                                    key={`${item.name}-${index}`}
                                    style={{
                                        backgroundColor: rowBackground(index),
                                    }}
                                >
                                    {columns.map((column) => {
                                        let value = item[column.field];

                                        if (
                                            column.field === "price" ||
                                            column.field === "total" ||
                                            column.field === "discount"
                                        ) {
                                            value = formatCurrency(value ?? 0, false);
                                        }

                                        return (
                                            <td
                                                key={column.field}
                                                style={{
                                                    width: columnWidth(column),
                                                    textAlign: column.align || "left",
                                                    padding: cellPadding,
                                                    verticalAlign: "top",
                                                    overflowWrap: "anywhere",
                                                    borderBottom: rowBorder,
                                                }}
                                            >
                                                {value}
                                            </td>
                                        );
                                    })}
                                </tr>
                            );
                        }

                        const hasNameColumn = columns.some(
                            (column) => column.field === "name"
                        );
                        const detailColumns = columns.filter(
                            (column) => column.field !== "name"
                        );

                        return (
                            <React.Fragment key={`${item.name}-${index}`}>
                                <tr
                                    style={{
                                        backgroundColor: rowBackground(index),
                                    }}
                                >
                                    <td
                                        colSpan={columns.length || 5}
                                        style={{
                                            textAlign: "left",
                                            padding: `${cellPadding} 0 0`,
                                            fontWeight: 700,
                                            wordBreak: "break-word",
                                        }}
                                    >
                                        {index + 1}. {item.name}
                                        {item.account_number
                                            ? ` | ${item.account_number}`
                                            : ""}
                                    </td>
                                </tr>
                                <tr
                                    style={{
                                        backgroundColor: rowBackground(index),
                                    }}
                                >
                                    {detailColumns.map((column, detailIndex) => {
                                        if (column.field === "qty") {
                                            return (
                                                <td
                                                    key={column.field}
                                                    colSpan={
                                                        hasNameColumn &&
                                                        detailIndex === 0
                                                            ? 2
                                                            : 1
                                                    }
                                                    style={{
                                                        textAlign:
                                                            column.align || "right",
                                                        padding: cellPadding,
                                                        fontWeight: 700,
                                                        borderBottom: rowBorder,
                                                    }}
                                                >
                                                    {item.qty}
                                                    {Number(item.free_quantity) > 0
                                                        ? ` + [Free: ${item.free_quantity}]`
                                                        : ""}
                                                </td>
                                            );
                                        }

                                        let value = item[column.field];

                                        if (
                                            column.field === "price" ||
                                            column.field === "discount"
                                        ) {
                                            value = formatCurrency(value ?? 0, false);
                                        } else if (column.field === "total") {
                                            value =
                                                Number(item.total) === 0
                                                    ? "Free"
                                                    : formatCurrency(
                                                          item.total ?? 0,
                                                          false
                                                      );
                                        }

                                        return (
                                            <td
                                                key={column.field}
                                                style={{
                                                    textAlign:
                                                        column.align || "right",
                                                    padding: cellPadding,
                                                    fontWeight: 700,
                                                    overflowWrap: "anywhere",
                                                    borderBottom: rowBorder,
                                                }}
                                            >
                                                {value}
                                            </td>
                                        );
                                    })}
                                </tr>
                            </React.Fragment>
                        );
                    })}
                </tbody>
            </table>
        </Box>
    );
}

function SummaryRows({ element, data, formatCurrency, prefix = "" }) {
    const rows = element.rows || {};
    const entries = [];

    if (prefix === "totals") {
        if (rows.subtotal) entries.push(["subtotal", "Subtotal", data.subtotal]);
        if (rows.discount) entries.push(["discount", "Discount", data.discount]);
        if (rows.total) entries.push(["total", "Total", data.total]);
    } else {
        if (rows.paid) entries.push(["paid", "Paid", data.paid]);
        if (rows.balance) entries.push(["balance", "Balance", data.balance]);
        if (rows.change) entries.push(["change", "Change", data.change]);
    }

    const bold = element.style?.font_weight === 700;
    const rightAligned = element.style?.align === "right";
    const totalBackground = element.style?.total_row_background;
    const totalColor = element.style?.total_row_color;
    const totalBold = element.style?.total_row_bold !== false;

    return (
        <Box>
            {entries.map(([key, defaultLabel, value], index) => {
                const label = resolveRowLabel(
                    element,
                    key,
                    defaultLabel
                );
                const isTotalRow = prefix === "totals" && key === "total";
                const totalStyled =
                    isTotalRow && (totalBackground || totalColor);

                return (
                    <Box
                        key={key}
                        sx={{
                            display: "flex",
                            justifyContent: rightAligned
                                ? "flex-end"
                                : "space-between",
                            gap: rightAligned ? 1.5 : 1.5,
                            fontWeight:
                                (isTotalRow && totalBold) || bold
                                    ? 700
                                    : "inherit",
                            bgcolor: isTotalRow
                                ? totalBackground || undefined
                                : undefined,
                            color: isTotalRow
                                ? totalColor || undefined
                                : undefined,
                            px: totalStyled ? 0.75 : 0,
                            py: totalStyled ? 0.5 : 0,
                            borderRadius: totalStyled ? "4px" : undefined,
                            pb:
                                totalStyled || index === entries.length - 1
                                    ? totalStyled
                                        ? 0.5
                                        : 0
                                    : "1px",
                        }}
                    >
                        <span>{label}</span>
                        <span>
                            {formatCurrency(value ?? 0, false)}
                        </span>
                    </Box>
                );
            })}
        </Box>
    );
}

function TextValue({ element, data, page, formatCurrency }) {
    let value =
        element.binding && element.binding !== "custom"
            ? resolveReceiptBinding(element.binding, data)
            : element.text ?? "";

    if (element.binding === "total_discount_message") {
        const totalDiscount = Number(data?.total_discount ?? 0);
        value =
            totalDiscount > 0
                ? `You saved ${formatCurrency(totalDiscount)} on this bill!`
                : "";
    }

    if (
        ["receipt_note", "receipt_note2"].includes(element.binding) &&
        value
    ) {
        return (
            <Box
                component="div"
                dangerouslySetInnerHTML={{ __html: value }}
            />
        );
    }

    return (
        <Box component="span" sx={{ display: "block", whiteSpace: "pre-line" }}>
            {value}
        </Box>
    );
}

function BlockContent({ element, data, formatCurrency, page }) {
    const style = element.style || {};

    switch (element.type) {
        case "logo":
            if (!data.shop_logo) {
                return (
                    <Box
                        sx={{
                            width: style.logo_width ?? 120,
                            py: 1,
                            textAlign: "center",
                            color: "text.disabled",
                            fontSize: 10,
                            ...ALIGN_MARGIN[style.align || "center"],
                        }}
                    >
                        Shop logo
                    </Box>
                );
            }
            return (
                <Box
                    component="img"
                    src={data.shop_logo}
                    alt="Shop logo"
                    sx={{
                        display: "block",
                        width: style.logo_width ?? 120,
                        maxHeight: style.logo_width ?? 120,
                        objectFit: "contain",
                        ...ALIGN_MARGIN[style.align || "center"],
                    }}
                />
            );

        case "shop_name":
            return (
                <TextValue
                    element={{
                        ...element,
                        binding: "custom",
                        text: labeledValue(
                            resolveBlockLabel(element, ""),
                            resolveReceiptBinding("shop_name", data)
                        ),
                    }}
                    data={data}
                    page={page}
                    formatCurrency={formatCurrency}
                />
            );

        case "shop_info":
            return (
                <Box>
                    <div>
                        {labeledValue(
                            resolveBlockLabel(element, ""),
                            data.shop_address
                        )}
                    </div>
                    {data.shop_contact ? <div>{data.shop_contact}</div> : null}
                </Box>
            );

        case "meta":
            return (
                <Box>
                    <div>
                        {labeledValue(
                            resolveRowLabel(
                                element,
                                "receipt_number",
                                FIELD_LABELS.receipt_number
                            ),
                            data.receipt_number
                        )}
                    </div>
                    <div>
                        {labeledValue(
                            resolveRowLabel(
                                element,
                                "receipt_date",
                                FIELD_LABELS.receipt_date
                            ),
                            data.receipt_date
                        )}
                    </div>
                    <div>
                        {labeledValue(
                            resolveRowLabel(
                                element,
                                "cashier",
                                FIELD_LABELS.cashier
                            ),
                            data.cashier
                        )}
                    </div>
                </Box>
            );

        case "receipt_number":
            return (
                <Box>
                    {labeledValue(
                        resolveBlockLabel(
                            element,
                            FIELD_LABELS.receipt_number
                        ),
                        data.receipt_number
                    )}
                </Box>
            );

        case "receipt_date":
            return (
                <Box>
                    {labeledValue(
                        resolveBlockLabel(element, FIELD_LABELS.receipt_date),
                        data.receipt_date
                    )}
                </Box>
            );

        case "cashier":
            return (
                <Box>
                    {labeledValue(
                        resolveBlockLabel(element, FIELD_LABELS.cashier),
                        data.cashier
                    )}
                </Box>
            );

        case "customer":
            return (
                <Box>
                    {labeledValue(
                        resolveBlockLabel(element, FIELD_LABELS.customer),
                        data.customer
                    )}
                </Box>
            );

        case "items_table":
            return (
                <ItemsTable
                    element={element}
                    data={data}
                    formatCurrency={formatCurrency}
                />
            );

        case "totals":
            return (
                <SummaryRows
                    element={element}
                    data={data}
                    formatCurrency={formatCurrency}
                    prefix="totals"
                />
            );

        case "payments":
            return (
                <SummaryRows
                    element={element}
                    data={data}
                    formatCurrency={formatCurrency}
                    prefix="payments"
                />
            );

        case "charges":
            if (!data.charges?.length) {
                return null;
            }
            return (
                <Box>
                    {data.charges.map((charge, index) => (
                        <Box
                            key={`${charge.description}-${index}`}
                            sx={{
                                display: "flex",
                                justifyContent: "space-between",
                                gap: 1.5,
                            }}
                        >
                            <span>
                                {charge.description}
                                {chargeRateSuffix(charge, { fixed: null })}
                            </span>
                            <span>
                                {formatCurrency(charge.amount ?? 0, false)}
                            </span>
                        </Box>
                    ))}
                </Box>
            );

        case "barcode":
            return (
                <Box sx={{ textAlign: style.align || "center" }}>
                    <Box
                        component="span"
                        sx={{
                            display: "inline-block",
                            maxWidth: "100%",
                            "& svg": { maxWidth: "100%", height: "auto" },
                        }}
                    >
                        <Barcode
                            value={data.receipt_number || "000000"}
                            width={style.barcode_width ?? 1.5}
                            height={style.barcode_height ?? 30}
                        />
                    </Box>
                </Box>
            );

        case "divider":
            return <DividerBlock element={element} page={page} />;

        case "spacer":
            return <Box sx={{ height: `${style.height ?? 10}px` }} />;

        case "text":
            return (
                <TextValue
                    element={element}
                    data={data}
                    page={page}
                    formatCurrency={formatCurrency}
                />
            );

        case "box":
            return (
                <TextValue
                    element={element}
                    data={data}
                    page={page}
                    formatCurrency={formatCurrency}
                />
            );

        default:
            return null;
    }
}

/**
 * Renders a saved receipt template with data.
 *
 * The same component is meant for the Settings preview now and the real
 * receipt/print later, so the designer never drifts from the printed receipt.
 */
export default function ReceiptTemplateRenderer({
    template,
    data,
    renderBlockWrapper,
    onDropIntoColumn,
    rootSx,
}) {
    const formatCurrency = useCurrencyFormatter();
    const page = template.page;

    const renderElement = (element, index, siblings, nested = false) => {
        const content =
            element.type === "columns" ? (
                <Box sx={blockStyle(element, page)}>
                    <ColumnsLayout
                        element={element}
                        renderBlockWrapper={renderBlockWrapper}
                        onDropIntoColumn={onDropIntoColumn}
                        renderBlock={(child, childIndex, children) =>
                            renderElement(child, childIndex, children, true)
                        }
                    />
                </Box>
            ) : (
                <Box sx={blockStyle(element, page)}>
                    <BlockContent
                        element={element}
                        data={data}
                        formatCurrency={formatCurrency}
                        page={page}
                    />
                </Box>
            );

        if (renderBlockWrapper) {
            return (
                <React.Fragment key={element.id}>
                    {renderBlockWrapper(
                        element,
                        content,
                        index,
                        siblings,
                        nested ? { nested: true } : undefined
                    )}
                </React.Fragment>
            );
        }

        return <React.Fragment key={element.id}>{content}</React.Fragment>;
    };

    return (
        <Box
            data-receipt-template-root
            sx={{
                width: `${page.width_mm * MM_TO_PX}px`,
                maxWidth: "100%",
                bgcolor: page.background || "#ffffff",
                color: page.color || "#000000",
                fontFamily: page.font_family,
                fontSize: `${page.font_size}px`,
                p: `${page.padding_mm}px`,
                boxSizing: "border-box",
                lineHeight: 1.35,
                "& *": { boxSizing: "border-box" },
                ...rootSx,
            }}
        >
            {(template.elements || []).map((element, index) =>
                renderElement(element, index, template.elements)
            )}
        </Box>
    );
}
