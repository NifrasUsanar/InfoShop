import * as React from "react";

function numeric(value, fallback = 0) {
    if (value === "" || value === null || value === undefined) return fallback;
    const parsed = Number(value);
    return Number.isFinite(parsed) ? parsed : fallback;
}

/**
 * Screen/print preview for the shared `columns` container block.
 * Child rendering is delegated to the active document renderer so each
 * document type keeps its own block styling.
 */
export default function ColumnsLayout({
    element,
    renderBlock,
    renderBlockWrapper,
    onDropIntoColumn,
    blockStyle,
}) {
    const style = element.style || {};
    const columns = Array.isArray(element.columns) ? element.columns : [];
    const count = Math.max(2, Math.min(3, numeric(style.column_count, columns.length || 2)));
    const gap = Math.max(0, Math.min(100, numeric(style.column_gap, 12)));
    const verticalAlign = style.column_valign || "top";
    const alignItems =
        verticalAlign === "middle"
            ? "center"
            : verticalAlign === "bottom"
              ? "end"
              : "start";
    const [hoverColumn, setHoverColumn] = React.useState(null);
    const editable = Boolean(renderBlockWrapper);
    const cells = Array.from({ length: count }, (_, index) => columns[index] || []);

    return (
        <div
            style={{
                display: "grid",
                gridTemplateColumns: `repeat(${count}, minmax(0, 1fr))`,
                gap: `${gap}px`,
                alignItems,
                width: "100%",
            }}
        >
            {cells.map((children, columnIndex) => (
                <div
                    key={`${element.id}-column-${columnIndex}`}
                    style={{
                        minWidth: 0,
                        outline:
                            editable && hoverColumn === columnIndex
                                ? "1.5px dashed #60a5fa"
                                : "1px dashed transparent",
                        outlineOffset: "3px",
                        borderRadius: "4px",
                        minHeight: editable ? "38px" : undefined,
                        padding: editable ? "2px" : undefined,
                    }}
                    onClick={(event) => event.stopPropagation()}
                    onDragOver={(event) => {
                        if (!onDropIntoColumn) return;
                        event.preventDefault();
                        event.stopPropagation();
                        setHoverColumn(columnIndex);
                    }}
                    onDragLeave={(event) => {
                        if (!onDropIntoColumn) return;
                        if (!event.currentTarget.contains(event.relatedTarget)) {
                            setHoverColumn((current) =>
                                current === columnIndex ? null : current
                            );
                        }
                    }}
                    onDrop={(event) => {
                        if (!onDropIntoColumn) return;
                        event.preventDefault();
                        event.stopPropagation();
                        setHoverColumn(null);
                        onDropIntoColumn(event, element.id, columnIndex);
                    }}
                >
                    {children.length === 0 ? (
                        editable ? (
                            <div
                                style={{
                                    minHeight: "34px",
                                    display: "flex",
                                    alignItems: "center",
                                    justifyContent: "center",
                                    color: "#8A8F98",
                                    fontSize: "10px",
                                    textAlign: "center",
                                    border: "1px dashed #D8D2C7",
                                    borderRadius: "5px",
                                    padding: "4px",
                                }}
                            >
                                Drop a block here
                            </div>
                        ) : null
                    ) : (
                        children.map((child, childIndex) =>
                            renderBlock(child, childIndex, children)
                        )
                    )}
                </div>
            ))}
        </div>
    );
}
