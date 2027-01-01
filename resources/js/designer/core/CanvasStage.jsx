import * as React from "react";
import { IconButton, Tooltip } from "@mui/material";
import DragIndicatorIcon from "@mui/icons-material/DragIndicator";
import ArrowUpwardIcon from "@mui/icons-material/ArrowUpward";
import ArrowDownwardIcon from "@mui/icons-material/ArrowDownward";
import ContentCopyIcon from "@mui/icons-material/ContentCopy";
import DeleteIcon from "@mui/icons-material/HighlightOff";

export default function CanvasStage({
    definition,
    editor,
    renderTemplate,
    previewData,
    zoom,
    dropTarget,
    setDropTarget,
    onDrop,
}) {
    const { template, elements, selectedId, setSelectedId } = editor;

    const renderBlockWrapper = (
        element,
        content,
        index,
        siblings = elements,
        options = {}
    ) => {
        const selected = element.id === selectedId;
        const meta = definition.blockMeta[element.type] ?? {};
        const nested = Boolean(options.nested);

        return (
            <div
                onClick={(event) => {
                    event.stopPropagation();
                    setSelectedId(element.id);
                }}
                draggable
                onDragStart={(event) => {
                    event.stopPropagation();
                    event.dataTransfer.setData(
                        "text/plain",
                        `moveid:${element.id}`
                    );
                    event.dataTransfer.effectAllowed = "move";
                }}
                onDragOver={(event) => {
                    if (nested) return;
                    event.preventDefault();
                    event.stopPropagation();
                    setDropTarget(index);
                }}
                onDrop={(event) => {
                    if (nested) return;
                    onDrop(event, index);
                }}
                className={`group relative cursor-grab rounded-[5px] outline-offset-2 transition-[outline-color] active:cursor-grabbing ${
                    selected
                        ? "outline outline-2 outline-blue-500"
                        : "outline outline-1 outline-transparent hover:outline-blue-300"
                }`}
            >
                <div
                    className={`absolute -top-4 right-0 z-10 flex items-center rounded-lg border border-[#DDD8CE] bg-white px-0.5 py-0.5 shadow-[0_2px_8px_rgba(32,36,43,0.12)] transition-opacity ${
                        selected
                            ? "pointer-events-auto opacity-100"
                            : "pointer-events-none opacity-0 group-hover:pointer-events-auto group-hover:opacity-100"
                    }`}
                >
                    <span
                        className="flex cursor-grab items-center px-0.5 text-[#8A8F98]"
                        title="Drag to reorder"
                    >
                        <DragIndicatorIcon sx={{ fontSize: 15 }} />
                    </span>
                    <Tooltip title="Move up">
                        <span>
                            <IconButton
                                size="small"
                                aria-label="Move block up"
                                disabled={index === 0}
                                onClick={(event) => {
                                    event.stopPropagation();
                                    editor.moveElement(element.id, -1);
                                }}
                                sx={{ p: 0.25 }}
                            >
                                <ArrowUpwardIcon sx={{ fontSize: 14 }} />
                            </IconButton>
                        </span>
                    </Tooltip>
                    <Tooltip title="Move down">
                        <span>
                            <IconButton
                                size="small"
                                aria-label="Move block down"
                                disabled={index === siblings.length - 1}
                                onClick={(event) => {
                                    event.stopPropagation();
                                    editor.moveElement(element.id, 1);
                                }}
                                sx={{ p: 0.25 }}
                            >
                                <ArrowDownwardIcon sx={{ fontSize: 14 }} />
                            </IconButton>
                        </span>
                    </Tooltip>
                    <Tooltip title="Duplicate">
                        <IconButton
                            size="small"
                            aria-label={`Duplicate ${meta.label ?? "block"}`}
                            onClick={(event) => {
                                event.stopPropagation();
                                editor.duplicateElement(element.id);
                            }}
                            sx={{ p: 0.25 }}
                        >
                            <ContentCopyIcon sx={{ fontSize: 13 }} />
                        </IconButton>
                    </Tooltip>
                    <Tooltip title="Delete">
                        <IconButton
                            size="small"
                            aria-label={`Delete ${meta.label ?? "block"}`}
                            color="error"
                            onClick={(event) => {
                                event.stopPropagation();
                                editor.deleteElement(element.id);
                            }}
                            sx={{ p: 0.25 }}
                        >
                            <DeleteIcon sx={{ fontSize: 15 }} />
                        </IconButton>
                    </Tooltip>
                </div>

                {dropTarget === index && (
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute -top-[2px] left-0 right-0 z-20 h-0.5 rounded-full bg-blue-500"
                    />
                )}

                {content}
            </div>
        );
    };

    return (
        <main
            className="relative min-h-[520px] max-h-[780px] overflow-auto rounded-xl border border-[#E7E3DC]"
            style={{
                backgroundColor: "#F4F2EE",
                backgroundImage:
                    "radial-gradient(circle, rgba(32, 36, 43, 0.13) 1px, transparent 1px)",
                backgroundSize: "18px 18px",
            }}
            onDragOver={(event) => {
                event.preventDefault();
                setDropTarget(elements.length);
            }}
            onDrop={(event) => onDrop(event, elements.length)}
            onClick={() => setSelectedId(null)}
        >
            <div className="flex min-h-full justify-center p-6 sm:p-10">
                <div
                    style={{ zoom: `${zoom}%` }}
                    className="relative h-max rounded-[3px] bg-white shadow-[0_20px_50px_rgba(32,36,43,0.16),0_2px_8px_rgba(32,36,43,0.08)] ring-1 ring-black/5"
                >
                    {renderTemplate({
                        template,
                        data: previewData,
                        renderBlockWrapper,
                    })}

                    {elements.length === 0 && (
                        <div className="pointer-events-none absolute inset-0 flex items-center justify-center p-6">
                            <div className="max-w-[210px] rounded-xl border border-dashed border-[#C9C3B8] bg-white/90 px-5 py-6 text-center">
                                <p className="m-0 text-sm font-semibold text-[#20242B]">
                                    Start your receipt
                                </p>
                                <p className="mt-1 text-xs leading-relaxed text-[#6B6F76]">
                                    Drag a block here or pick one from the
                                    Elements panel.
                                </p>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </main>
    );
}
