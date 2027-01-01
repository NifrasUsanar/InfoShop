import * as React from "react";
import { IconButton, Tooltip } from "@mui/material";
import ArrowUpwardIcon from "@mui/icons-material/ArrowUpward";
import ArrowDownwardIcon from "@mui/icons-material/ArrowDownward";
import ContentCopyIcon from "@mui/icons-material/ContentCopy";
import DeleteIcon from "@mui/icons-material/HighlightOff";

export default function InspectorPanel({
    definition,
    editor,
    fonts,
}) {
    const { selectedElement, elements, selectedId } = editor;
    const index = selectedElement
        ? elements.findIndex((element) => element.id === selectedElement.id)
        : -1;
    const meta = selectedElement
        ? definition.blockMeta[selectedElement.type] ?? {}
        : null;
    const Icon = meta?.icon;

    return (
        <aside className="flex max-h-[780px] min-h-[520px] flex-col overflow-hidden rounded-xl border border-[#E7E3DC] bg-white">
            <div className="flex items-start justify-between gap-2 border-b border-[#ECE8E1] px-4 py-3.5">
                <div className="min-w-0">
                    <p className="m-0 text-[11px] font-semibold text-[#8A8F98]">
                        Inspector
                    </p>
                    <div className="mt-0.5 flex items-center gap-1.5">
                        {selectedElement && Icon && (
                            <span className="flex h-5 w-5 shrink-0 items-center justify-center rounded-md bg-[#EEF4FF] text-[#2563EB]">
                                <Icon size={12} />
                            </span>
                        )}
                        <h3 className="m-0 truncate text-sm font-semibold text-[#20242B]">
                            {selectedElement
                                ? meta?.label ?? selectedElement.type
                                : "Page settings"}
                        </h3>
                    </div>
                </div>

                {selectedElement && (
                    <div className="flex shrink-0 items-center gap-0.5">
                        <Tooltip title="Move up">
                            <span>
                                <IconButton
                                    size="small"
                                    aria-label="Move block up"
                                    disabled={index <= 0}
                                    onClick={() =>
                                        editor.moveElement(selectedId, -1)
                                    }
                                    sx={{ p: 0.5 }}
                                >
                                    <ArrowUpwardIcon sx={{ fontSize: 16 }} />
                                </IconButton>
                            </span>
                        </Tooltip>
                        <Tooltip title="Move down">
                            <span>
                                <IconButton
                                    size="small"
                                    aria-label="Move block down"
                                    disabled={index === elements.length - 1}
                                    onClick={() =>
                                        editor.moveElement(selectedId, 1)
                                    }
                                    sx={{ p: 0.5 }}
                                >
                                    <ArrowDownwardIcon sx={{ fontSize: 16 }} />
                                </IconButton>
                            </span>
                        </Tooltip>
                        <Tooltip title="Duplicate">
                            <IconButton
                                size="small"
                                aria-label="Duplicate block"
                                onClick={() =>
                                    editor.duplicateElement(selectedId)
                                }
                                sx={{ p: 0.5 }}
                            >
                                <ContentCopyIcon sx={{ fontSize: 15 }} />
                            </IconButton>
                        </Tooltip>
                        <Tooltip title="Delete">
                            <IconButton
                                size="small"
                                aria-label="Delete block"
                                color="error"
                                onClick={() => editor.deleteElement(selectedId)}
                                sx={{ p: 0.5 }}
                            >
                                <DeleteIcon sx={{ fontSize: 17 }} />
                            </IconButton>
                        </Tooltip>
                    </div>
                )}
            </div>

            <div className="min-h-0 flex-1 overflow-y-auto px-4 py-5">
                {selectedElement ? (
                    definition.renderBlockInspector({
                        element: selectedElement,
                        template: editor.template,
                        fonts,
                        updateElement: editor.updateElement,
                        updateStyle: editor.updateStyle,
                    })
                ) : (
                    <div className="space-y-5">
                        <p className="m-0 text-xs leading-relaxed text-[#6B6F76]">
                            Select a block on the receipt to style it, or adjust
                            the page settings below.
                        </p>
                        {definition.renderPageSettings({
                            template: editor.template,
                            page: editor.page,
                            fonts,
                            updatePage: editor.updatePage,
                        })}
                    </div>
                )}
            </div>
        </aside>
    );
}
