import * as React from "react";
import { TextField } from "@mui/material";
import InspectorSection from "./InspectorSection";
import SegmentedControl from "./SegmentedControl";

const fieldSx = {
    "& .MuiInputBase-root": { fontSize: 13 },
    "& .MuiInputLabel-root": { fontSize: 13 },
};

export default function ColumnsInspector({
    element,
    updateElement,
    updateStyle,
    childBlocks,
    createChild,
    labels,
}) {
    const style = element.style ?? {};
    const count = Number(style.column_count) === 3 ? 3 : 2;
    const columns = Array.from({ length: count }, (_, index) => {
        const cell = element.columns?.[index];
        return Array.isArray(cell) ? cell : [];
    });

    const setColumnCount = (nextCount) => {
        updateElement(element.id, (current) => {
            const old = Array.isArray(current.columns) ? current.columns : [];
            const next = Array.from({ length: nextCount }, (_, index) => [
                ...(old[index] || []),
            ]);
            if (old.length > nextCount) {
                for (let i = nextCount; i < old.length; i += 1) {
                    next[nextCount - 1] = [
                        ...next[nextCount - 1],
                        ...(old[i] || []),
                    ];
                }
            }
            return {
                ...current,
                style: {
                    ...current.style,
                    column_count: nextCount,
                },
                columns: next,
            };
        });
    };

    const addChild = (columnIndex, type) => {
        if (!type) return;
        const child = createChild(type);
        updateElement(element.id, (current) => {
            const nextColumns = Array.from({ length: count }, (_, index) => [
                ...(current.columns?.[index] || []),
            ]);
            nextColumns[columnIndex] = [
                ...nextColumns[columnIndex],
                child,
            ];
            return { ...current, columns: nextColumns };
        });
    };

    const removeChild = (columnIndex, childId) => {
        updateElement(element.id, (current) => ({
            ...current,
            columns: Array.from({ length: count }, (_, index) =>
                index === columnIndex
                    ? (current.columns?.[index] || []).filter(
                          (child) => child.id !== childId
                      )
                    : [...(current.columns?.[index] || [])]
            ),
        }));
    };

    return (
        <div className="space-y-5">
            <InspectorSection title="Column layout">
                <div>
                    <p className="mb-2 text-xs font-medium text-[#59606B]">
                        Columns
                    </p>
                    <SegmentedControl
                        ariaLabel="Column count"
                        value={count}
                        onChange={setColumnCount}
                        options={[
                            { value: 2, label: "2 columns" },
                            { value: 3, label: "3 columns" },
                        ]}
                    />
                </div>
                <TextField
                    size="small"
                    type="number"
                    label="Column gap (px)"
                    value={style.column_gap ?? 12}
                    slotProps={{ htmlInput: { min: 0, max: 100 } }}
                    onChange={(event) =>
                        updateStyle(
                            "column_gap",
                            event.target.value === ""
                                ? ""
                                : Number(event.target.value)
                        )
                    }
                    sx={fieldSx}
                />
                <label className="flex cursor-pointer items-center justify-between rounded-lg border border-[#ECE8E1] bg-[#FBFAF8] px-3 py-2.5">
                    <span className="text-xs text-[#20242B]">
                        Stack columns on mobile
                    </span>
                    <input
                        type="checkbox"
                        checked={style.stack_on_mobile !== false}
                        onChange={(event) =>
                            updateStyle("stack_on_mobile", event.target.checked)
                        }
                        className="h-4 w-4 rounded border-[#C9C3B8] text-blue-600 focus:ring-blue-500"
                    />
                </label>
            </InspectorSection>

            <InspectorSection title="Column contents">
                {columns.map((children, columnIndex) => (
                    <div
                        key={columnIndex}
                        className="rounded-lg border border-[#ECE8E1] bg-[#FBFAF8] p-3"
                    >
                        <div className="mb-2 flex items-center justify-between">
                            <span className="text-xs font-semibold text-[#20242B]">
                                Column {columnIndex + 1}
                            </span>
                            <span className="text-[10px] text-[#8A8F98]">
                                {children.length}{" "}
                                {children.length === 1 ? "block" : "blocks"}
                            </span>
                        </div>
                        {children.length > 0 && (
                            <div className="mb-2 space-y-1">
                                {children.map((child) => (
                                    <div
                                        key={child.id}
                                        className="flex items-center justify-between gap-2 rounded-md bg-white px-2 py-1 text-[11px] text-[#20242B]"
                                    >
                                        <span className="truncate">
                                            {labels?.[child.type] ?? child.type}
                                        </span>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                removeChild(columnIndex, child.id)
                                            }
                                            className="shrink-0 text-[10px] text-red-600 hover:underline"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                ))}
                            </div>
                        )}
                        <select
                            value=""
                            aria-label={`Add block to column ${columnIndex + 1}`}
                            onChange={(event) => {
                                addChild(columnIndex, event.target.value);
                                event.target.value = "";
                            }}
                            className="w-full rounded-lg border border-[#DDD8CE] bg-white px-2.5 py-1.5 text-xs text-[#20242B] outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/15"
                        >
                            <option value="">Add block…</option>
                            {childBlocks.map((block) => (
                                <option key={block.type} value={block.type}>
                                    {block.label}
                                </option>
                            ))}
                        </select>
                    </div>
                ))}
            </InspectorSection>
        </div>
    );
}
