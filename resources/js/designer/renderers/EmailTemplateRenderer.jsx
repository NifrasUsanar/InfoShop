import * as React from "react";
import { Box } from "@mui/material";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";
import { resolveEmailBinding } from "@/lib/emailTemplate";
import {
    FIELD_LABELS,
    labeledValue,
    resolveBlockLabel,
    resolveRowLabel,
} from "@/lib/blockLabels";
import ColumnsLayout from "./ColumnsLayout";
import { advancedStyle } from "../core/advancedStyle";

function numeric(value, fallback = 0) {
    if (value === "" || value === null || value === undefined) return fallback;
    const parsed = Number(value);
    return Number.isFinite(parsed) ? parsed : fallback;
}

function boxPadding(style) {
    const sides = [
        "padding_top",
        "padding_right",
        "padding_bottom",
        "padding_left",
    ];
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
        lineHeight: style.line_height ?? 1.5,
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

function TextValue({ element, data }) {
    const value =
        element.binding && element.binding !== "custom"
            ? resolveEmailBinding(element.binding, data)
            : element.text ?? "";
    return <>{value}</>;
}

function ItemsTable({ element, data, formatCurrency }) {
    const columns = element.columns?.length ? element.columns : [];
    const style = element.style || {};
    const cellPadding = `${numeric(style.cell_padding, 6)}px 0`;
    const rowBorderWidth =
        style.table_row_border_width !== undefined &&
        style.table_row_border_width !== ""
            ? Math.max(0, Math.min(10, numeric(style.table_row_border_width, 1)))
            : 1;
    const rowBorderColor = style.table_row_border_color || undefined;
    const headerBackground =
        style.table_header_background &&
        style.table_header_background !== "transparent"
            ? style.table_header_background
            : undefined;
    const headerColor = style.table_header_color || undefined;
    const striped = Boolean(style.table_striped);
    const stripeColor = style.table_stripe_color || "#f8fafc";

    if (!columns.length) return null;

    return (
        <table style={{ width: "100%", borderCollapse: "collapse" }}>
            {element.show_header !== false && (
                <thead>
                    <tr>
                        {columns.map((column) => (
                            <th
                                key={column.field}
                                style={{
                                    textAlign: column.align || "right",
                                    padding: cellPadding,
                                    fontWeight: 700,
                                    borderBottom:
                                        rowBorderWidth > 0
                                            ? `${rowBorderWidth}px solid ${
                                                  rowBorderColor || "#e5e7eb"
                                              }`
                                            : "none",
                                    backgroundColor: headerBackground,
                                    color: headerColor,
                                    width: column.width,
                                    fontSize: "inherit",
                                }}
                            >
                                {column.label}
                            </th>
                        ))}
                    </tr>
                </thead>
            )}
            <tbody>
                {(data.items || []).map((item, index) => (
                    <tr
                        key={`${item.name}-${index}`}
                        style={{
                            backgroundColor:
                                striped && index % 2 === 1
                                    ? stripeColor
                                    : undefined,
                        }}
                    >
                        {columns.map((column) => {
                            let value = item[column.field];
                            if (column.field === "price") {
                                value = formatCurrency(value ?? 0, false);
                            } else if (column.field === "discount") {
                                value = formatCurrency(value ?? 0, false);
                            } else if (column.field === "total") {
                                value =
                                    Number(item.total) === 0
                                        ? "Free"
                                        : formatCurrency(item.total ?? 0, false);
                            }
                            return (
                                <td
                                    key={column.field}
                                    style={{
                                        textAlign: column.align || "right",
                                        padding: cellPadding,
                                        borderBottom:
                                            rowBorderWidth > 0
                                                ? `${rowBorderWidth}px solid ${
                                                      rowBorderColor || "#f1f2f4"
                                                  }`
                                                : "none",
                                        fontWeight: 400,
                                        overflowWrap: "anywhere",
                                    }}
                                >
                                    {value}
                                </td>
                            );
                        })}
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

function Totals({ element, data, formatCurrency }) {
    const rows = element.rows || {};
    const entries = [
        ["subtotal", "Subtotal", data.subtotal],
        ["discount", "Discount", data.discount],
        ["total", "Total", data.total],
        ["paid", "Paid", data.paid],
        ["balance", "Balance", data.balance],
        ["change", "Change", data.change],
    ].filter(([key]) => rows[key]);

    const rightAligned = (element.style?.align || "right") === "right";
    const bold = element.style?.font_weight === 700;
    const totalRowBackground = element.style?.total_row_background;
    const totalRowColor = element.style?.total_row_color;
    const totalRowBold = element.style?.total_row_bold !== false;

    return (
        <div>
            {entries.map(([key, defaultLabel, value], index) => {
                const label = resolveRowLabel(element, key, defaultLabel);
                const isTotal = key === "total";
                const totalStyled =
                    isTotal && (totalRowBackground || totalRowColor);
                return (
                    <div
                        key={key}
                        style={{
                            display: "flex",
                            justifyContent: rightAligned
                                ? "flex-end"
                                : "space-between",
                            gap: "12px",
                            fontWeight:
                                (isTotal && totalRowBold) || bold
                                    ? 700
                                    : "inherit",
                            backgroundColor: isTotal
                                ? totalRowBackground || undefined
                                : undefined,
                            color: isTotal
                                ? totalRowColor || undefined
                                : undefined,
                            padding: totalStyled ? "4px 6px" : undefined,
                            borderRadius: totalStyled ? "4px" : undefined,
                            paddingBottom:
                                totalStyled || index === entries.length - 1
                                    ? totalStyled
                                        ? "4px"
                                        : 0
                                    : "3px",
                        }}
                    >
                        <span>{label}</span>
                        <span>{formatCurrency(value ?? 0, false)}</span>
                    </div>
                );
            })}
        </div>
    );
}

function BlockContent({ element, data, formatCurrency }) {
    const style = element.style || {};

    switch (element.type) {
        case "logo":
            if (!data.shop_logo) {
                return (
                    <div
                        style={{
                            width: style.logo_width ?? 120,
                            padding: "8px 0",
                            textAlign: style.align || "center",
                            color: "#9ca3af",
                            fontSize: "11px",
                            margin:
                                style.align === "left"
                                    ? "0 auto 0 0"
                                    : style.align === "right"
                                      ? "0 0 0 auto"
                                      : "0 auto",
                        }}
                    >
                        Shop logo
                    </div>
                );
            }
            return (
                <img
                    src={data.shop_logo}
                    alt="Shop logo"
                    style={{
                        display: "block",
                        width: style.logo_width ?? 120,
                        maxWidth: "100%",
                        height: "auto",
                        margin:
                            style.align === "left"
                                ? "0 auto 0 0"
                                : style.align === "right"
                                  ? "0 0 0 auto"
                                  : "0 auto",
                    }}
                />
            );
        case "shop_name":
            return (
                <>
                    {labeledValue(
                        resolveBlockLabel(element, ""),
                        data.shop_name
                    )}
                </>
            );
        case "shop_info":
            return (
                <>
                    <div>
                        {labeledValue(
                            resolveBlockLabel(element, ""),
                            data.shop_address
                        )}
                    </div>
                    {data.shop_contact ? <div>{data.shop_contact}</div> : null}
                </>
            );
        case "receipt_number":
            return (
                <>
                    {labeledValue(
                        resolveBlockLabel(
                            element,
                            FIELD_LABELS.receipt_number
                        ),
                        data.receipt_number
                    )}
                </>
            );
        case "receipt_date":
            return (
                <>
                    {labeledValue(
                        resolveBlockLabel(element, FIELD_LABELS.receipt_date),
                        data.receipt_date
                    )}
                </>
            );
        case "cashier":
            return (
                <>
                    {labeledValue(
                        resolveBlockLabel(element, FIELD_LABELS.cashier),
                        data.cashier
                    )}
                </>
            );
        case "customer":
            return (
                <>
                    {labeledValue(
                        resolveBlockLabel(element, FIELD_LABELS.customer),
                        data.customer
                    )}
                </>
            );
        case "heading":
        case "text":
            return <TextValue element={element} data={data} />;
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
                <Totals
                    element={element}
                    data={data}
                    formatCurrency={formatCurrency}
                />
            );
        case "button": {
            const url =
                (element.url_binding || "receipt_url") === "custom"
                    ? element.url || "#"
                    : data[element.url_binding || "receipt_url"] || "#";
            return (
                <a
                    href={url}
                    target="_blank"
                    rel="noreferrer"
                    style={{
                        display: "inline-block",
                        textDecoration: "none",
                        color: style.color || "#ffffff",
                        backgroundColor: style.background || "#2563eb",
                        fontSize: `${style.font_size ?? 14}px`,
                        fontWeight: style.font_weight ?? 600,
                        padding: boxPadding(style) || "10px 18px",
                        borderRadius: `${numeric(style.border_radius, 8)}px`,
                    }}
                >
                    {element.label || "View receipt"}
                </a>
            );
        }
        case "divider":
            return (
                <hr
                    style={{
                        border: 0,
                        borderTop: `${numeric(style.line_width, 1)}px ${
                            style.line_style || "dashed"
                        } ${style.color || "#e5e7eb"}`,
                        margin: 0,
                        width: "100%",
                    }}
                />
            );
        case "spacer":
            return <div style={{ height: `${numeric(style.height, 12)}px` }} />;
        default:
            return null;
    }
}

export default function EmailTemplateRenderer({
    template,
    data,
    renderBlockWrapper,
    onDropIntoColumn,
}) {
    const formatCurrency = useCurrencyFormatter();
    const page = template.page || {};

    const renderElement = (element, index, siblings, nested = false) => {
        const wrapperStyle = blockStyle(element, page);
        if (element.type === "button") {
            wrapperStyle.backgroundColor = undefined;
            wrapperStyle.padding = undefined;
            wrapperStyle.borderRadius = undefined;
            wrapperStyle.border = undefined;
        }
        const content =
            element.type === "columns" ? (
                <Box sx={wrapperStyle}>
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
                <Box sx={wrapperStyle}>
                    <BlockContent
                        element={element}
                        data={data}
                        formatCurrency={formatCurrency}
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
        <div
            style={{
                width: "100%",
                padding: "24px",
                boxSizing: "border-box",
                backgroundColor: page.background || "#f3f4f6",
                fontFamily: page.font_family,
                color: page.color || "#1f2937",
            }}
        >
            <div
                style={{
                    width: `${numeric(page.width_px, 600)}px`,
                    maxWidth: "100%",
                    margin: "0 auto",
                    backgroundColor: page.card_background || "#ffffff",
                    borderRadius: `${numeric(page.card_radius, 12)}px`,
                    padding: `${numeric(page.padding_px, 28)}px`,
                    boxSizing: "border-box",
                    fontSize: `${page.font_size ?? 14}px`,
                    color: page.color || "#1f2937",
                    fontFamily: page.font_family,
                }}
            >
                {(template.elements || []).map((element, index) =>
                    renderElement(element, index, template.elements)
                )}
            </div>
        </div>
    );
}
