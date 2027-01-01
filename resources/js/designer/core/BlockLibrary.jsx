import * as React from "react";
import { IconButton, Tooltip } from "@mui/material";
import SearchIcon from "@mui/icons-material/Search";
import AddIcon from "@mui/icons-material/Add";
import DragIndicatorIcon from "@mui/icons-material/DragIndicator";
import ArrowUpwardIcon from "@mui/icons-material/ArrowUpward";
import ArrowDownwardIcon from "@mui/icons-material/ArrowDownward";
import LayersOutlinedIcon from "@mui/icons-material/LayersOutlined";
import WidgetsOutlinedIcon from "@mui/icons-material/WidgetsOutlined";

function PresetCard({ preset, renderer, previewData, onApply }) {
    return (
        <button
            type="button"
            onClick={() => onApply(preset)}
            className="group flex min-w-0 flex-col gap-2 rounded-lg border border-[#E7E3DC] bg-[#FBFAF8] p-2 text-left transition-colors hover:border-blue-400 hover:bg-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
            title={preset.description}
        >
            <div className="pointer-events-none flex h-[98px] justify-center overflow-hidden rounded-md border border-[#ECE8E1] bg-[#F4F2EE] pt-2">
                <div
                    className="origin-top scale-[0.22]"
                    style={{ width: "max-content" }}
                >
                    {renderer({
                        template: preset.template,
                        data: previewData,
                    })}
                </div>
            </div>
            <div className="min-w-0">
                <div className="truncate text-xs font-semibold text-[#20242B]">
                    {preset.name}
                </div>
                <div className="line-clamp-2 text-[10px] leading-snug text-[#6B6F76]">
                    {preset.description}
                </div>
            </div>
        </button>
    );
}

export default function BlockLibrary({
    definition,
    editor,
    previewData,
    renderTemplate,
}) {
    const [tab, setTab] = React.useState("elements");
    const [query, setQuery] = React.useState("");

    const normalizedQuery = query.trim().toLowerCase();
    const groups = React.useMemo(
        () =>
            (definition.blockGroups ?? [])
                .map((group) => ({
                    ...group,
                    types: group.types.filter((type) => {
                        if (!normalizedQuery) return true;
                        const meta = definition.blockMeta[type] ?? {};
                        return `${meta.label ?? type} ${meta.hint ?? ""}`
                            .toLowerCase()
                            .includes(normalizedQuery);
                    }),
                }))
                .filter((group) => group.types.length > 0),
        [definition, normalizedQuery]
    );

    return (
        <aside className="flex max-h-[780px] min-h-[520px] flex-col overflow-hidden rounded-xl border border-[#E7E3DC] bg-white">
            <div className="border-b border-[#ECE8E1] px-3 py-3">
                <div className="flex rounded-lg bg-[#F4F2EE] p-0.5">
                    <button
                        type="button"
                        onClick={() => setTab("elements")}
                        className={`flex flex-1 items-center justify-center gap-1.5 rounded-md px-2 py-1.5 text-xs font-medium transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-600 ${
                            tab === "elements"
                                ? "bg-white text-[#20242B] shadow-[0_1px_2px_rgba(32,36,43,0.12)]"
                                : "text-[#6B6F76] hover:text-[#20242B]"
                        }`}
                    >
                        <WidgetsOutlinedIcon sx={{ fontSize: 15 }} />
                        Elements
                    </button>
                    <button
                        type="button"
                        onClick={() => setTab("layers")}
                        className={`flex flex-1 items-center justify-center gap-1.5 rounded-md px-2 py-1.5 text-xs font-medium transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-600 ${
                            tab === "layers"
                                ? "bg-white text-[#20242B] shadow-[0_1px_2px_rgba(32,36,43,0.12)]"
                                : "text-[#6B6F76] hover:text-[#20242B]"
                        }`}
                    >
                        <LayersOutlinedIcon sx={{ fontSize: 15 }} />
                        Layers
                        <span className="rounded-full bg-[#ECE8E1] px-1.5 text-[10px] tabular-nums text-[#59606B]">
                            {editor.elements.length}
                        </span>
                    </button>
                </div>

                {tab === "elements" && (
                    <label className="relative mt-3 block">
                        <SearchIcon
                            sx={{
                                fontSize: 17,
                                position: "absolute",
                                left: 9,
                                top: "50%",
                                transform: "translateY(-50%)",
                                color: "#8A8F98",
                            }}
                        />
                        <input
                            type="search"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            placeholder="Search elements"
                            aria-label="Search elements"
                            className="w-full rounded-lg border border-[#DDD8CE] bg-[#FBFAF8] py-1.5 pl-8 pr-2.5 text-xs text-[#20242B] outline-none placeholder:text-[#8A8F98] focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-500/15"
                        />
                    </label>
                )}
            </div>

            <div className="min-h-0 flex-1 overflow-y-auto p-3">
                {tab === "elements" ? (
                    <div className="space-y-4">
                        {definition.presets?.length > 0 && (
                            <section>
                                <div className="mb-2 flex items-baseline justify-between gap-2">
                                    <h3 className="m-0 text-xs font-semibold text-[#20242B]">
                                        Start from a layout
                                    </h3>
                                    <span className="text-[10px] text-[#8A8F98]">
                                        applies a preset
                                    </span>
                                </div>
                                <div className="grid grid-cols-3 gap-2">
                                    {definition.presets.map((preset) => (
                                        <PresetCard
                                            key={preset.id}
                                            preset={preset}
                                            renderer={renderTemplate}
                                            previewData={previewData}
                                            onApply={editor.applyPreset}
                                        />
                                    ))}
                                </div>
                            </section>
                        )}

                        <section>
                            <div className="mb-2 flex items-baseline justify-between gap-2">
                                <h3 className="m-0 text-xs font-semibold text-[#20242B]">
                                    Elements
                                </h3>
                                <span className="text-[10px] text-[#8A8F98]">
                                    Drag or click to add
                                </span>
                            </div>
                            <div className="space-y-3">
                                {groups.length === 0 && (
                                    <p className="rounded-lg bg-[#F4F2EE] px-3 py-4 text-center text-xs text-[#6B6F76]">
                                        No elements match this search.
                                    </p>
                                )}
                                {groups.map((group) => (
                                    <div key={group.id}>
                                        <h4 className="mb-1.5 text-[10px] font-semibold text-[#8A8F98]">
                                            {group.label}
                                        </h4>
                                        <div className="space-y-1">
                                            {group.types.map((type) => {
                                                const meta = definition.blockMeta[type] ?? {};
                                                const Icon = meta.icon;
                                                return (
                                                    <button
                                                        key={type}
                                                        type="button"
                                                        draggable
                                                        onDragStart={(event) => {
                                                            event.dataTransfer.setData(
                                                                "text/plain",
                                                                `new:${type}`
                                                            );
                                                            event.dataTransfer.effectAllowed =
                                                                "copy";
                                                        }}
                                                        onClick={() =>
                                                            editor.addBlock(type)
                                                        }
                                                        title={meta.hint}
                                                        className="group flex w-full cursor-grab items-center gap-2 rounded-lg border border-transparent px-1.5 py-1.5 text-left transition-colors hover:border-[#DDD8CE] hover:bg-[#FBFAF8] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-blue-600 active:cursor-grabbing"
                                                    >
                                                        <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-[#EEF4FF] text-[#2563EB]">
                                                            {Icon ? (
                                                                <Icon size={15} />
                                                            ) : (
                                                                <AddIcon sx={{ fontSize: 15 }} />
                                                            )}
                                                        </span>
                                                        <span className="min-w-0 flex-1">
                                                            <span className="block truncate text-xs font-medium text-[#20242B]">
                                                                {meta.label ?? type}
                                                            </span>
                                                            <span className="block truncate text-[10px] text-[#6B6F76]">
                                                                {meta.hint}
                                                            </span>
                                                        </span>
                                                        <span className="flex items-center text-[#B3B7BE] opacity-0 transition-opacity group-hover:opacity-100">
                                                            <DragIndicatorIcon sx={{ fontSize: 15 }} />
                                                            <AddIcon sx={{ fontSize: 15 }} />
                                                        </span>
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </section>
                    </div>
                ) : (
                    <div className="space-y-2">
                        <div className="mb-1 flex items-baseline justify-between">
                            <h3 className="m-0 text-xs font-semibold text-[#20242B]">
                                Layers
                            </h3>
                            <span className="text-[10px] text-[#8A8F98]">
                                Top to bottom
                            </span>
                        </div>
                        {editor.elements.length === 0 ? (
                            <div className="rounded-lg border border-dashed border-[#DDD8CE] bg-[#FBFAF8] px-3 py-6 text-center text-xs text-[#6B6F76]">
                                No blocks yet. Add one from Elements.
                            </div>
                        ) : (
                            editor.flatElements.map((entry) => {
                                const { element, depth, columnIndex } = entry;
                                const meta = definition.blockMeta[element.type] ?? {};
                                const Icon = meta.icon;
                                const selected = element.id === editor.selectedId;
                                return (
                                    <div
                                        key={element.id}
                                        style={{
                                            marginLeft: depth * 14,
                                        }}
                                        className={`group flex items-center gap-1.5 rounded-lg border px-1.5 py-1.5 transition-colors ${
                                            selected
                                                ? "border-blue-300 bg-blue-50/70"
                                                : "border-transparent hover:border-[#E7E3DC] hover:bg-[#FBFAF8]"
                                        }`}
                                    >
                                        {depth > 0 ? (
                                            <span className="ml-0.5 h-4 w-2 shrink-0 rounded-bl border-b border-l border-[#D8D2C7]" />
                                        ) : (
                                            <DragIndicatorIcon
                                                sx={{
                                                    fontSize: 15,
                                                    color: "#B3B7BE",
                                                    flexShrink: 0,
                                                }}
                                            />
                                        )}
                                        <button
                                            type="button"
                                            onClick={() =>
                                                editor.setSelectedId(element.id)
                                            }
                                            className="flex min-w-0 flex-1 items-center gap-2 rounded text-left focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-600"
                                        >
                                            <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-[#F4F2EE] text-[#59606B]">
                                                {Icon ? (
                                                    <Icon size={13} />
                                                ) : null}
                                            </span>
                                            <span className="min-w-0 flex-1 truncate text-xs font-medium text-[#20242B]">
                                                {meta.label ?? element.type}
                                                {depth > 0 && (
                                                    <span className="ml-1 text-[10px] font-normal text-[#8A8F98]">
                                                        col {(columnIndex ?? 0) + 1}
                                                    </span>
                                                )}
                                            </span>
                                        </button>
                                        <div className="flex shrink-0 items-center opacity-60 group-hover:opacity-100">
                                            <Tooltip title="Move up">
                                                <span>
                                                    <IconButton
                                                        size="small"
                                                        aria-label="Move block up"
                                                        onClick={() =>
                                                            editor.moveElement(
                                                                element.id,
                                                                -1
                                                            )
                                                        }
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
                                                        onClick={() =>
                                                            editor.moveElement(
                                                                element.id,
                                                                1
                                                            )
                                                        }
                                                        sx={{ p: 0.25 }}
                                                    >
                                                        <ArrowDownwardIcon sx={{ fontSize: 14 }} />
                                                    </IconButton>
                                                </span>
                                            </Tooltip>
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>
                )}
            </div>
        </aside>
    );
}
