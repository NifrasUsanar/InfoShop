import * as React from "react";
import { useEffect, useRef, useState } from "react";
import { Box } from "@mui/material";
import JsBarcode from "jsbarcode";
import { resolveBarcodeBinding } from "@/lib/barcodeTemplate";
import { labeledValue, resolveBlockLabel } from "@/lib/blockLabels";
import ColumnsLayout from "./ColumnsLayout";
import { advancedStyle } from "../core/advancedStyle";

const MM_TO_PX = 3.7795275591;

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

function BarcodeSvg({ value, style }) {
    const svgRef = useRef(null);
    const [error, setError] = useState(null);

    useEffect(() => {
        if (!svgRef.current) return;

        try {
            JsBarcode(svgRef.current, value || " ", {
                format: style.barcode_format || "CODE128",
                lineColor: "#000000",
                background: "transparent",
                width: numeric(style.barcode_width, 1.5),
                height: numeric(style.barcode_height, 35),
                fontSize: numeric(style.barcode_font_size, 14),
                displayValue: style.barcode_show_value !== false,
                margin: 0,
            });
            setError(null);
        } catch (err) {
            setError(
                style.barcode_format
                    ? `Invalid barcode for ${style.barcode_format}`
                    : "Invalid barcode"
            );
        }
    }, [
        value,
        style.barcode_format,
        style.barcode_width,
        style.barcode_height,
        style.barcode_font_size,
        style.barcode_show_value,
    ]);

    if (error) {
        return (
            <div style={{ color: "#b91c1c", fontSize: 10, textAlign: "center" }}>
                {error}
            </div>
        );
    }

    return <svg ref={svgRef} style={{ display: "block", maxWidth: "100%" }} />;
}

function renderBlockContent(element, data) {
    const style = element.style || {};

    if (element.type === "barcode") {
        return <BarcodeSvg value={data?.barcode_code} style={style} />;
    }

    if (element.type === "divider") {
        return (
            <Box
                sx={{
                    borderTop: `${numeric(style.line_width, 1)}px ${
                        style.line_style || "dashed"
                    } ${style.color || "#000000"}`,
                    width: "100%",
                }}
            />
        );
    }

    if (element.type === "spacer") {
        return <Box sx={{ height: `${numeric(style.height, 8)}px` }} />;
    }

    if (element.type === "text" || element.type === "box") {
        const text =
            (element.binding || "custom") === "custom"
                ? element.text ?? ""
                : resolveBarcodeBinding(element.binding, data) || element.text || "";
        return (
            <>
                {labeledValue(
                    resolveBlockLabel(element, ""),
                    text
                )}
            </>
        );
    }

    if (
        [
            "product_name",
            "price",
            "store_name",
            "barcode_code",
            "date",
        ].includes(element.type)
    ) {
        return (
            <>
                {labeledValue(
                    resolveBlockLabel(element, ""),
                    resolveBarcodeBinding(element.type, data)
                )}
            </>
        );
    }

    return <>{resolveBarcodeBinding(element.type, data)}</>;
}

export default function BarcodeLabelRenderer({
    template,
    data,
    renderBlockWrapper,
    onDropIntoColumn,
}) {
    const page = template.page || {};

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
                    {renderBlockContent(element, data)}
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
            sx={{
                width: `${numeric(page.width_mm, 40) * MM_TO_PX}px`,
                maxWidth: "100%",
                bgcolor: page.background || "#ffffff",
                color: page.color || "#000000",
                fontFamily: page.font_family,
                fontSize: `${page.font_size ?? 11}px`,
                p: `${numeric(page.padding_mm, 2) * MM_TO_PX}px`,
                boxSizing: "border-box",
            }}
        >
            {(template.elements || []).map((element, index) =>
                renderElement(element, index, template.elements)
            )}
        </Box>
    );
}
