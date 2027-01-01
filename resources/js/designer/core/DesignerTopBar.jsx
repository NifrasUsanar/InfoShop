import * as React from "react";
import { Button, IconButton, Menu, MenuItem, Tooltip } from "@mui/material";
import AddIcon from "@mui/icons-material/Add";
import RemoveIcon from "@mui/icons-material/Remove";
import UndoIcon from "@mui/icons-material/Undo";
import RedoIcon from "@mui/icons-material/Redo";
import VisibilityOutlinedIcon from "@mui/icons-material/VisibilityOutlined";
import SaveIcon from "@mui/icons-material/Save";
import MoreVertIcon from "@mui/icons-material/MoreVert";
import RestoreIcon from "@mui/icons-material/Restore";
import SegmentedControl from "./controls/SegmentedControl";

export default function DesignerTopBar({
    definition,
    template,
    dirty,
    saving,
    canUndo,
    canRedo,
    zoom,
    setZoom,
    onUndo,
    onRedo,
    onPreview,
    onReset,
    onSave,
    onPageWidthChange,
}) {
    const [menuAnchor, setMenuAnchor] = React.useState(null);
    const pageOptions = definition.pageOptions ?? [];

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#E7E3DC] bg-white px-4 py-3">
            <div className="min-w-0">
                <div className="flex flex-wrap items-center gap-2">
                    <h2 className="m-0 text-lg font-semibold leading-tight text-[#20242B]">
                        {definition.title}
                    </h2>
                    <span
                        className={`inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-medium ${
                            dirty
                                ? "border-amber-200 bg-amber-50 text-amber-700"
                                : "border-emerald-200 bg-emerald-50 text-emerald-700"
                        }`}
                    >
                        <span
                            aria-hidden="true"
                            className={`h-1.5 w-1.5 rounded-full ${
                                dirty ? "bg-amber-500" : "bg-emerald-500"
                            }`}
                        />
                        {saving ? "Saving..." : dirty ? "Unsaved changes" : "Saved"}
                    </span>
                </div>
                <p className="mt-0.5 text-xs text-[#6B6F76]">
                    {definition.subtitle}
                </p>
            </div>

            <div className="flex flex-wrap items-center gap-2">
                {pageOptions.length > 0 && (
                    <div className="w-[148px]">
                        <SegmentedControl
                            options={pageOptions}
                            value={definition.getPageWidth(template)}
                            onChange={onPageWidthChange}
                            ariaLabel="Paper width"
                        />
                    </div>
                )}

                <div className="flex items-center gap-0.5 rounded-lg border border-[#DDD8CE] bg-white px-0.5">
                    <Tooltip title="Zoom out">
                        <span>
                            <IconButton
                                size="small"
                                aria-label="Zoom out"
                                disabled={zoom <= 50}
                                onClick={() => setZoom(Math.max(50, zoom - 25))}
                            >
                                <RemoveIcon fontSize="small" />
                            </IconButton>
                        </span>
                    </Tooltip>
                    <button
                        type="button"
                        onClick={() => setZoom(100)}
                        title="Reset zoom to 100%"
                        className="min-w-[46px] rounded-md px-1 py-1 text-xs font-medium tabular-nums text-[#59606B] hover:bg-[#F4F2EE] focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-600"
                    >
                        {zoom}%
                    </button>
                    <Tooltip title="Zoom in">
                        <span>
                            <IconButton
                                size="small"
                                aria-label="Zoom in"
                                disabled={zoom >= 200}
                                onClick={() => setZoom(Math.min(200, zoom + 25))}
                            >
                                <AddIcon fontSize="small" />
                            </IconButton>
                        </span>
                    </Tooltip>
                </div>

                <div className="flex items-center gap-0.5">
                    <Tooltip title="Undo (Ctrl+Z)">
                        <span>
                            <IconButton
                                size="small"
                                aria-label="Undo"
                                disabled={!canUndo}
                                onClick={onUndo}
                            >
                                <UndoIcon fontSize="small" />
                            </IconButton>
                        </span>
                    </Tooltip>
                    <Tooltip title="Redo (Ctrl+Shift+Z)">
                        <span>
                            <IconButton
                                size="small"
                                aria-label="Redo"
                                disabled={!canRedo}
                                onClick={onRedo}
                            >
                                <RedoIcon fontSize="small" />
                            </IconButton>
                        </span>
                    </Tooltip>
                </div>

                <Button
                    variant="outlined"
                    size="small"
                    startIcon={<VisibilityOutlinedIcon />}
                    onClick={onPreview}
                    sx={{ textTransform: "none", whiteSpace: "nowrap", height: 36 }}
                >
                    Preview
                </Button>

                <Tooltip title="More actions">
                    <IconButton
                        size="small"
                        aria-label="More actions"
                        onClick={(event) => setMenuAnchor(event.currentTarget)}
                    >
                        <MoreVertIcon fontSize="small" />
                    </IconButton>
                </Tooltip>
                <Menu
                    anchorEl={menuAnchor}
                    open={Boolean(menuAnchor)}
                    onClose={() => setMenuAnchor(null)}
                >
                    <MenuItem
                        onClick={() => {
                            setMenuAnchor(null);
                            onReset();
                        }}
                    >
                        <RestoreIcon fontSize="small" sx={{ mr: 1 }} />
                        Reset to default
                    </MenuItem>
                </Menu>

                <Button
                    variant="contained"
                    size="small"
                    startIcon={<SaveIcon />}
                    onClick={() => {
                        definition.onBeforeSave?.();
                        onSave();
                    }}
                    disabled={saving}
                    sx={{
                        textTransform: "none",
                        whiteSpace: "nowrap",
                        height: 36,
                        boxShadow: "none",
                    }}
                >
                    {saving ? "Saving..." : definition.saveButtonLabel ?? "Save template"}
                </Button>
            </div>
        </div>
    );
}
