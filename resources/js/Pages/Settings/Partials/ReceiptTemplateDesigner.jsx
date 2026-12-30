import React, { useMemo, useState } from "react";
import {
    Box,
    Button,
    Checkbox,
    Divider,
    FormControlLabel,
    IconButton,
    MenuItem,
    Paper,
    Stack,
    Switch,
    TextField,
    Tooltip,
    Typography,
} from "@mui/material";
import AddIcon from "@mui/icons-material/Add";
import ArrowDownwardIcon from "@mui/icons-material/ArrowDownward";
import ArrowUpwardIcon from "@mui/icons-material/ArrowUpward";
import ContentCopyIcon from "@mui/icons-material/ContentCopy";
import DragIndicatorIcon from "@mui/icons-material/DragIndicator";
import RedoIcon from "@mui/icons-material/Redo";
import RestoreIcon from "@mui/icons-material/Restore";
import SaveIcon from "@mui/icons-material/Save";
import UndoIcon from "@mui/icons-material/Undo";
import DeleteIcon from "@mui/icons-material/HighlightOff";
import axios from "axios";
import Swal from "sweetalert2";

import ReceiptTemplateRenderer from "@/Components/ReceiptTemplateRenderer";
import {
    RECEIPT_BINDINGS,
    RECEIPT_BLOCK_LIBRARY,
    TABLE_COLUMNS,
    clampNumber,
    createReceiptBlock,
    defaultReceiptTemplate,
    normalizeReceiptTemplate,
    sampleReceiptData,
} from "@/lib/receiptTemplate";

const FALLBACK_FONTS = [
    { label: "Arial", fontFamily: "Arial, sans-serif" },
    { label: "Courier New", fontFamily: "'Courier New', monospace" },
    { label: "Consolas", fontFamily: "Consolas, monospace" },
];

const blockLabel = (type) =>
    RECEIPT_BLOCK_LIBRARY.find((item) => item.type === type)?.label ?? type;

const numberValue = (event, fallback) => {
    const value = event.target.value;
    return value === "" ? "" : clampNumber(value, -200, 500, fallback);
};

function SectionTitle({ children }) {
    return (
        <Typography
            variant="caption"
            color="text.secondary"
            sx={{
                display: "block",
                textTransform: "uppercase",
                fontWeight: 700,
                letterSpacing: "0.04em",
                mt: 1,
                mb: 0,
            }}
        >
            {children}
        </Typography>
    );
}

export default function ReceiptTemplateDesigner({
    initialTemplate,
    settings,
    fontOptions = [],
}) {
    const initial = useMemo(
        () => normalizeReceiptTemplate(initialTemplate),
        [initialTemplate]
    );
    const [template, setTemplate] = useState(initial);
    const [past, setPast] = useState([]);
    const [future, setFuture] = useState([]);
    const [selectedId, setSelectedId] = useState(
        initial.elements?.[0]?.id ?? null
    );
    const [zoom, setZoom] = useState(100);
    const [saving, setSaving] = useState(false);
    const [dropTarget, setDropTarget] = useState(null);

    const fonts = fontOptions?.length ? fontOptions : FALLBACK_FONTS;
    const previewData = useMemo(
        () => sampleReceiptData(settings || {}),
        [settings]
    );

    const selectedElement =
        template.elements.find((element) => element.id === selectedId) ?? null;

    const remember = (previous, next) => {
        setPast((items) => [...items.slice(-49), previous]);
        setFuture([]);
        setTemplate(next);
    };

    const commit = (producer) => {
        const next =
            typeof producer === "function" ? producer(template) : producer;
        remember(template, next);
        return next;
    };

    const updateElement = (id, updater) => {
        commit((current) => ({
            ...current,
            elements: current.elements.map((element) =>
                element.id === id ? updater(element) : element
            ),
        }));
    };

    const updateStyle = (key, value) => {
        if (!selectedElement) return;
        updateElement(selectedElement.id, (element) => ({
            ...element,
            style: { ...element.style, [key]: value },
        }));
    };

    const updatePage = (key, value) => {
        commit((current) => ({
            ...current,
            page: { ...current.page, [key]: value },
        }));
    };

    const addBlock = (type, index) => {
        const block = createReceiptBlock(type);
        commit((current) => {
            const elements = [...current.elements];
            const at =
                index === undefined || index === null
                    ? elements.length
                    : Math.max(0, Math.min(index, elements.length));
            elements.splice(at, 0, block);
            return { ...current, elements };
        });
        setSelectedId(block.id);
    };

    const duplicateElement = (id) => {
        const source = template.elements.find((element) => element.id === id);
        if (!source) return;

        const copy = {
            ...JSON.parse(JSON.stringify(source)),
            id: `${source.type}-${Date.now()}-${Math.random()
                .toString(36)
                .slice(2, 7)}`,
        };
        const index = template.elements.findIndex((element) => element.id === id);
        commit((current) => {
            const elements = [...current.elements];
            elements.splice(index + 1, 0, copy);
            return { ...current, elements };
        });
        setSelectedId(copy.id);
    };

    const deleteElement = (id) => {
        const index = template.elements.findIndex((element) => element.id === id);
        const next = commit((current) => ({
            ...current,
            elements: current.elements.filter((element) => element.id !== id),
        }));

        if (selectedId === id) {
            const fallback =
                next.elements[index] ?? next.elements[index - 1] ?? null;
            setSelectedId(fallback?.id ?? null);
        }
    };

    const moveElement = (id, direction) => {
        const index = template.elements.findIndex((element) => element.id === id);
        const target = index + direction;
        if (index < 0 || target < 0 || target >= template.elements.length) {
            return;
        }

        commit((current) => {
            const elements = [...current.elements];
            const [item] = elements.splice(index, 1);
            elements.splice(target, 0, item);
            return { ...current, elements };
        });
    };

    const undo = () => {
        if (!past.length) return;
        const previous = past[past.length - 1];
        setPast(past.slice(0, -1));
        setFuture([template, ...future]);
        setTemplate(previous);
        if (!previous.elements.some((element) => element.id === selectedId)) {
            setSelectedId(previous.elements[0]?.id ?? null);
        }
    };

    const redo = () => {
        if (!future.length) return;
        const [next, ...rest] = future;
        setFuture(rest);
        setPast([...past, template]);
        setTemplate(next);
        if (!next.elements.some((element) => element.id === selectedId)) {
            setSelectedId(next.elements[0]?.id ?? null);
        }
    };

    const handleDrop = (event, targetIndex) => {
        event.preventDefault();
        event.stopPropagation();
        setDropTarget(null);

        const payload = event.dataTransfer.getData("text/plain") || "";

        if (payload.startsWith("new:")) {
            addBlock(payload.slice(4), targetIndex);
            return;
        }

        if (payload.startsWith("move:")) {
            const from = Number(payload.slice(5));
            if (!Number.isInteger(from) || from < 0 || from >= template.elements.length) {
                return;
            }

            commit((current) => {
                const elements = [...current.elements];
                const [item] = elements.splice(from, 1);
                let to = targetIndex;
                if (to > from) to -= 1;
                to = Math.max(0, Math.min(to, elements.length));
                elements.splice(to, 0, item);
                return { ...current, elements };
            });
        }
    };

    const saveTemplate = async () => {
        setSaving(true);

        try {
            const response = await axios.post("/settings/receipt-template", {
                template,
            });

            if (response.data?.template) {
                setTemplate(normalizeReceiptTemplate(response.data.template));
            }

            Swal.fire({
                title: "Receipt template saved",
                icon: "success",
                timer: 2000,
                timerProgressBar: true,
                showConfirmButton: false,
                toast: true,
                position: "bottom-start",
            });
        } catch (error) {
            Swal.fire({
                title: "Could not save receipt template",
                text:
                    error.response?.data?.message ??
                    "Please check the template and try again.",
                icon: "error",
            });
        } finally {
            setSaving(false);
        }
    };

    const resetTemplate = () => {
        Swal.fire({
            title: "Reset receipt template?",
            text: "This replaces the designer with the default receipt layout.",
            showCancelButton: true,
            confirmButtonText: "Reset",
            reverseButtons: true,
        }).then((result) => {
            if (!result.isConfirmed) return;
            const next = defaultReceiptTemplate();
            remember(template, next);
            setSelectedId(next.elements[0]?.id ?? null);
        });
    };

    const toggleColumn = (field, checked) => {
        if (!selectedElement) return;

        updateElement(selectedElement.id, (element) => {
            const current = element.columns || [];
            let columns = checked
                ? TABLE_COLUMNS.filter(
                      (column) =>
                          current.some((item) => item.field === column.field) ||
                          column.field === field
                  ).map(
                      (column) =>
                          current.find((item) => item.field === column.field) ?? {
                              ...column,
                          }
                  )
                : current.filter((column) => column.field !== field);

            if (columns.length === 0) {
                columns = [TABLE_COLUMNS[0]];
            }

            return { ...element, columns };
        });
    };

    const toggleRow = (key, checked) => {
        if (!selectedElement) return;
        updateElement(selectedElement.id, (element) => ({
            ...element,
            rows: { ...element.rows, [key]: checked },
        }));
    };

    const renderBlockWrapper = (element, content, index) => {
        const selected = element.id === selectedId;

        return (
            <Box
                onClick={(event) => {
                    event.stopPropagation();
                    setSelectedId(element.id);
                }}
                draggable
                onDragStart={(event) => {
                    event.stopPropagation();
                    event.dataTransfer.setData("text/plain", `move:${index}`);
                    event.dataTransfer.effectAllowed = "move";
                }}
                onDragOver={(event) => {
                    event.preventDefault();
                    event.stopPropagation();
                    setDropTarget(index);
                }}
                onDrop={(event) => handleDrop(event, index)}
                sx={{
                    position: "relative",
                    cursor: "grab",
                    outline: selected ? "2px solid" : "1px solid transparent",
                    outlineColor: selected ? "primary.main" : "transparent",
                    outlineOffset: 2,
                    borderRadius: 0.75,
                    "&:hover": {
                        outlineColor: selected
                            ? "primary.main"
                            : "rgba(25, 118, 210, 0.35)",
                    },
                    ...(dropTarget === index
                        ? { boxShadow: "0 -2px 0 0 #1976d2" }
                        : {}),
                }}
            >
                <Box
                    sx={{
                        position: "absolute",
                        top: -14,
                        right: 0,
                        zIndex: 4,
                        display: selected ? "flex" : "none",
                        alignItems: "center",
                        bgcolor: "background.paper",
                        border: "1px solid",
                        borderColor: "divider",
                        borderRadius: 0.75,
                        px: 0.25,
                    }}
                >
                    <DragIndicatorIcon
                        sx={{ fontSize: 16, color: "text.secondary", mr: 0.25 }}
                    />
                    <IconButton
                        size="small"
                        aria-label="Move block up"
                        disabled={index === 0}
                        onClick={(event) => {
                            event.stopPropagation();
                            moveElement(element.id, -1);
                        }}
                        sx={{ p: 0.25 }}
                    >
                        <ArrowUpwardIcon sx={{ fontSize: 15 }} />
                    </IconButton>
                    <IconButton
                        size="small"
                        aria-label="Move block down"
                        disabled={index === template.elements.length - 1}
                        onClick={(event) => {
                            event.stopPropagation();
                            moveElement(element.id, 1);
                        }}
                        sx={{ p: 0.25 }}
                    >
                        <ArrowDownwardIcon sx={{ fontSize: 15 }} />
                    </IconButton>
                    <IconButton
                        size="small"
                        aria-label="Duplicate block"
                        onClick={(event) => {
                            event.stopPropagation();
                            duplicateElement(element.id);
                        }}
                        sx={{ p: 0.25 }}
                    >
                        <ContentCopyIcon sx={{ fontSize: 14 }} />
                    </IconButton>
                    <IconButton
                        size="small"
                        aria-label="Delete block"
                        color="error"
                        onClick={(event) => {
                            event.stopPropagation();
                            deleteElement(element.id);
                        }}
                        sx={{ p: 0.25 }}
                    >
                        <DeleteIcon sx={{ fontSize: 16 }} />
                    </IconButton>
                </Box>

                {content}
            </Box>
        );
    };

    return (
        <Box>
            <Box
                sx={{
                    display: "flex",
                    flexWrap: "wrap",
                    alignItems: "center",
                    justifyContent: "space-between",
                    gap: 1.5,
                    mb: 2,
                }}
            >
                <Typography variant="h6" sx={{ fontWeight: 600 }}>
                    Receipt designer
                </Typography>

                <Box
                    sx={{
                        display: "flex",
                        flexWrap: "wrap",
                        alignItems: "center",
                        gap: 1,
                    }}
                >
                    <TextField
                        select
                        size="small"
                        label="Paper"
                        value={template.page.width_mm}
                        onChange={(event) =>
                            updatePage("width_mm", Number(event.target.value))
                        }
                        sx={{ minWidth: 120 }}
                    >
                        <MenuItem value={58}>58 mm</MenuItem>
                        <MenuItem value={80}>80 mm</MenuItem>
                    </TextField>

                    <TextField
                        select
                        size="small"
                        label="Zoom"
                        value={zoom}
                        onChange={(event) => setZoom(Number(event.target.value))}
                        sx={{ minWidth: 95 }}
                    >
                        <MenuItem value={100}>100%</MenuItem>
                        <MenuItem value={125}>125%</MenuItem>
                        <MenuItem value={150}>150%</MenuItem>
                    </TextField>

                    <Tooltip title="Undo">
                        <span>
                            <IconButton
                                onClick={undo}
                                disabled={!past.length}
                                aria-label="Undo"
                            >
                                <UndoIcon />
                            </IconButton>
                        </span>
                    </Tooltip>
                    <Tooltip title="Redo">
                        <span>
                            <IconButton
                                onClick={redo}
                                disabled={!future.length}
                                aria-label="Redo"
                            >
                                <RedoIcon />
                            </IconButton>
                        </span>
                    </Tooltip>

                    <Button
                        variant="outlined"
                        size="small"
                        startIcon={<RestoreIcon />}
                        onClick={resetTemplate}
                        sx={{ height: 40, textTransform: "none", whiteSpace: "nowrap" }}
                    >
                        Reset default
                    </Button>
                    <Button
                        variant="contained"
                        color="success"
                        size="small"
                        startIcon={<SaveIcon />}
                        onClick={saveTemplate}
                        disabled={saving}
                        sx={{ height: 40, textTransform: "none", whiteSpace: "nowrap" }}
                    >
                        {saving ? "Saving..." : "Save template"}
                    </Button>
                </Box>
            </Box>

            <Box
                sx={{
                    display: "grid",
                    gridTemplateColumns: {
                        xs: "1fr",
                        md: "200px minmax(0, 1fr)",
                        xl: "220px minmax(0, 1fr) 300px",
                    },
                    gridTemplateAreas: {
                        xs: '"palette" "canvas" "inspector"',
                        md: '"palette canvas" "palette inspector"',
                        xl: '"palette canvas inspector"',
                    },
                    gap: { xs: 2, sm: 2.5 },
                    alignItems: "start",
                }}
            >
                <Paper
                    variant="outlined"
                    sx={{
                        gridArea: "palette",
                        p: 2,
                        borderRadius: 2,
                        maxHeight: 760,
                        overflow: "auto",
                    }}
                >
                    <Typography
                        variant="subtitle2"
                        sx={{ fontWeight: 600, mb: 0.5 }}
                    >
                        Blocks
                    </Typography>
                    <Typography
                        variant="caption"
                        color="text.secondary"
                        sx={{ display: "block", mb: 1.25 }}
                    >
                        Drag onto the receipt or click to add.
                    </Typography>
                    <Stack spacing={0.75}>
                        {RECEIPT_BLOCK_LIBRARY.map((block) => (
                            <Box
                                key={block.type}
                                component="button"
                                type="button"
                                draggable
                                onDragStart={(event) => {
                                    event.dataTransfer.setData(
                                        "text/plain",
                                        `new:${block.type}`
                                    );
                                    event.dataTransfer.effectAllowed = "copy";
                                }}
                                onClick={() => addBlock(block.type)}
                                title={block.hint}
                                sx={{
                                    width: "100%",
                                    display: "flex",
                                    alignItems: "center",
                                    gap: 0.75,
                                    p: 0.75,
                                    border: "1px solid",
                                    borderColor: "divider",
                                    borderRadius: 1,
                                    bgcolor: "background.paper",
                                    color: "text.primary",
                                    cursor: "grab",
                                    textAlign: "left",
                                    font: "inherit",
                                    "&:hover": {
                                        borderColor: "primary.main",
                                        bgcolor: "action.hover",
                                    },
                                    "&:focus-visible": {
                                        outline: "2px solid",
                                        outlineOffset: 2,
                                    },
                                }}
                            >
                                <DragIndicatorIcon
                                    sx={{
                                        fontSize: 16,
                                        color: "text.secondary",
                                        flexShrink: 0,
                                    }}
                                />
                                <Box sx={{ minWidth: 0 }}>
                                    <Typography
                                        variant="body2"
                                        sx={{ fontWeight: 600, lineHeight: 1.2 }}
                                    >
                                        {block.label}
                                    </Typography>
                                    <Typography
                                        variant="caption"
                                        color="text.secondary"
                                        sx={{ lineHeight: 1.2 }}
                                    >
                                        {block.hint}
                                    </Typography>
                                </Box>
                            </Box>
                        ))}
                    </Stack>
                </Paper>

                <Paper
                    variant="outlined"
                    sx={{
                        gridArea: "canvas",
                        p: { xs: 2, sm: 2.5 },
                        borderRadius: 2,
                        bgcolor: "grey.100",
                        minHeight: 520,
                        maxHeight: 760,
                        overflow: "auto",
                        display: "flex",
                        justifyContent: "center",
                        alignItems: "flex-start",
                    }}
                    onDragOver={(event) => {
                        event.preventDefault();
                        setDropTarget(template.elements.length);
                    }}
                    onDrop={(event) =>
                        handleDrop(event, template.elements.length)
                    }
                    onClick={() => setSelectedId(null)}
                >
                    <Box
                        style={{ zoom: `${zoom}%` }}
                        sx={{
                            mt: 2,
                            boxShadow: 2,
                            borderRadius: 0.5,
                            overflow: "visible",
                            bgcolor: "white",
                            outline:
                                dropTarget === template.elements.length
                                    ? "2px solid"
                                    : "none",
                            outlineColor: "primary.main",
                        }}
                    >
                        <ReceiptTemplateRenderer
                            template={template}
                            data={previewData}
                            renderBlockWrapper={renderBlockWrapper}
                        />
                    </Box>
                </Paper>

                <Paper
                    variant="outlined"
                    sx={{
                        gridArea: "inspector",
                        p: { xs: 2, sm: 2.5 },
                        borderRadius: 2,
                        maxHeight: { xs: "none", md: 760 },
                        overflow: "auto",
                    }}
                >
                    <Typography variant="subtitle2" sx={{ fontWeight: 600 }}>
                        {selectedElement
                            ? `${blockLabel(selectedElement.type)} settings`
                            : "Block settings"}
                    </Typography>

                    {!selectedElement ? (
                        <Typography
                            variant="body2"
                            color="text.secondary"
                            
                        >
                            Select a block on the receipt to style it. Drag blocks
                            to reorder, or add a block from the left.
                        </Typography>
                    ) : (
                        <Box
                            sx={{
                                display: "flex",
                                flexDirection: "column",
                                gap: 1.5,
                                mt: 1.5,
                                minWidth: 0,
                                "& > *": { minWidth: 0 },
                                "& .MuiFormControlLabel-root": { m: 0 },
                            }}
                        >
                            <Stack
                                direction="row"
                                spacing={1}
                                sx={{
                                    flexWrap: "wrap",
                                    alignItems: "center",
                                }}
                            >
                                <Button
                                    size="small"
                                    variant="outlined"
                                    startIcon={<ArrowUpwardIcon />}
                                    disabled={
                                        template.elements.findIndex(
                                            (element) =>
                                                element.id === selectedElement.id
                                        ) === 0
                                    }
                                    onClick={() =>
                                        moveElement(selectedElement.id, -1)
                                    }
                                    sx={{ textTransform: "none" }}
                                >
                                    Up
                                </Button>
                                <Button
                                    size="small"
                                    variant="outlined"
                                    startIcon={<ArrowDownwardIcon />}
                                    disabled={
                                        template.elements.findIndex(
                                            (element) =>
                                                element.id === selectedElement.id
                                        ) ===
                                        template.elements.length - 1
                                    }
                                    onClick={() =>
                                        moveElement(selectedElement.id, 1)
                                    }
                                    sx={{ textTransform: "none" }}
                                >
                                    Down
                                </Button>
                                <Tooltip title="Duplicate">
                                    <IconButton
                                        size="small"
                                        onClick={() =>
                                            duplicateElement(selectedElement.id)
                                        }
                                    >
                                        <ContentCopyIcon fontSize="small" />
                                    </IconButton>
                                </Tooltip>
                                <Tooltip title="Delete">
                                    <IconButton
                                        size="small"
                                        color="error"
                                        onClick={() =>
                                            deleteElement(selectedElement.id)
                                        }
                                    >
                                        <DeleteIcon fontSize="small" />
                                    </IconButton>
                                </Tooltip>
                            </Stack>

                            {(selectedElement.type === "text" ||
                                selectedElement.type === "box") && (
                                <>
                                    <SectionTitle>Content</SectionTitle>
                                    <TextField
                                        select
                                        fullWidth
                                        size="small"
                                        label="Content"
                                        value={selectedElement.binding || "custom"}
                                        onChange={(event) =>
                                            updateElement(
                                                selectedElement.id,
                                                (element) => ({
                                                    ...element,
                                                    binding: event.target.value,
                                                })
                                            )
                                        }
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
                                    {(selectedElement.binding || "custom") ===
                                        "custom" && (
                                        <TextField
                                            fullWidth
                                            multiline
                                            minRows={2}
                                            size="small"
                                            label="Text"
                                            value={selectedElement.text ?? ""}
                                            onChange={(event) =>
                                                updateElement(
                                                    selectedElement.id,
                                                    (element) => ({
                                                        ...element,
                                                        text: event.target.value,
                                                    })
                                                )
                                            }
                                            
                                        />
                                    )}
                                </>
                            )}

                            {selectedElement.type === "items_table" && (
                                <>
                                    <SectionTitle>Table layout</SectionTitle>
                                    <TextField
                                        select
                                        fullWidth
                                        size="small"
                                        label="Item row style"
                                        value={
                                            selectedElement.layout === "single"
                                                ? "single"
                                                : "legacy"
                                        }
                                        onChange={(event) =>
                                            updateElement(
                                                selectedElement.id,
                                                (element) => ({
                                                    ...element,
                                                    layout: event.target.value,
                                                })
                                            )
                                        }
                                    >
                                        <MenuItem value="legacy">
                                            Two-line item rows (current receipt)
                                        </MenuItem>
                                        <MenuItem value="single">
                                            Single row per item
                                        </MenuItem>
                                    </TextField>
                                    <SectionTitle>Columns</SectionTitle>
                                    <Stack spacing={0}>
                                        {TABLE_COLUMNS.map((column) => {
                                            const checked = (
                                                selectedElement.columns || []
                                            ).some(
                                                (item) =>
                                                    item.field === column.field
                                            );
                                            const lastOne =
                                                (
                                                    selectedElement.columns || []
                                                ).length === 1;

                                            return (
                                                <FormControlLabel
                                                    key={column.field}
                                                    control={
                                                        <Checkbox
                                                            size="small"
                                                            checked={checked}
                                                            disabled={
                                                                checked && lastOne
                                                            }
                                                            onChange={(event) =>
                                                                toggleColumn(
                                                                    column.field,
                                                                    event.target
                                                                        .checked
                                                                )
                                                            }
                                                        />
                                                    }
                                                    label={column.label}
                                                />
                                            );
                                        })}
                                    </Stack>
                                    <FormControlLabel
                                        control={
                                            <Switch
                                                size="small"
                                                checked={
                                                    selectedElement.show_header !==
                                                    false
                                                }
                                                onChange={(event) =>
                                                    updateElement(
                                                        selectedElement.id,
                                                        (element) => ({
                                                            ...element,
                                                            show_header:
                                                                event.target
                                                                    .checked,
                                                        })
                                                    )
                                                }
                                            />
                                        }
                                        label="Show column headings"
                                    />
                                </>
                            )}

                            {(selectedElement.type === "totals" ||
                                selectedElement.type === "payments") && (
                                <>
                                    <SectionTitle>Rows</SectionTitle>
                                    {(
                                        (selectedElement.type === "totals"
                                            ? [
                                                  ["subtotal", "Subtotal"],
                                                  ["discount", "Discount"],
                                                  ["total", "Total"],
                                              ]
                                            : [
                                                  ["paid", "Paid"],
                                                  ["balance", "Balance"],
                                                  ["change", "Change"],
                                              ]) || []
                                    ).map(([key, label]) => (
                                        <Stack key={key} spacing={0}>
                                            <FormControlLabel
                                                sx={{ display: "flex" }}
                                                control={
                                                    <Checkbox
                                                        size="small"
                                                        checked={Boolean(
                                                            selectedElement.rows?.[key]
                                                        )}
                                                        onChange={(event) =>
                                                            toggleRow(
                                                                key,
                                                                event.target.checked
                                                            )
                                                        }
                                                    />
                                                }
                                                label={label}
                                            />
                                        </Stack>
                                    ))}
                                </>
                            )}

                            {selectedElement.type === "logo" && (
                                <>
                                    <SectionTitle>Logo</SectionTitle>
                                    <TextField
                                        fullWidth
                                        size="small"
                                        type="number"
                                        label="Logo width (px)"
                                        value={selectedElement.style?.logo_width ?? 120}
                                        onChange={(event) =>
                                            updateStyle(
                                                "logo_width",
                                                numberValue(event, 120)
                                            )
                                        }
                                    />
                                </>
                            )}

                            {selectedElement.type === "barcode" && (
                                <>
                                    <SectionTitle>Barcode</SectionTitle>
                                    <Stack direction="row" spacing={1}>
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
                                            value={
                                                selectedElement.style
                                                    ?.barcode_width ?? 1.5
                                            }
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
                                            sx={{ flex: 1 }}
                                        />
                                        <TextField
                                            size="small"
                                            type="number"
                                            label="Height"
                                            value={
                                                selectedElement.style
                                                    ?.barcode_height ?? 30
                                            }
                                            onChange={(event) =>
                                                updateStyle(
                                                    "barcode_height",
                                                    numberValue(event, 30)
                                                )
                                            }
                                            sx={{ flex: 1 }}
                                        />
                                    </Stack>
                                </>
                            )}

                            {selectedElement.type === "divider" && (
                                <>
                                    <SectionTitle>Divider</SectionTitle>
                                    <TextField
                                        select
                                        fullWidth
                                        size="small"
                                        label="Line style"
                                        value={
                                            selectedElement.style?.line_style ||
                                            "dashed"
                                        }
                                        onChange={(event) =>
                                            updateStyle(
                                                "line_style",
                                                event.target.value
                                            )
                                        }
                                    >
                                        <MenuItem value="solid">Solid</MenuItem>
                                        <MenuItem value="dashed">Dashed</MenuItem>
                                        <MenuItem value="dotted">Dotted</MenuItem>
                                    </TextField>
                                    <TextField
                                        fullWidth
                                        size="small"
                                        type="number"
                                        label="Line width (px)"
                                        value={
                                            selectedElement.style?.line_width ?? 1
                                        }
                                        onChange={(event) =>
                                            updateStyle(
                                                "line_width",
                                                numberValue(event, 1)
                                            )
                                        }
                                        
                                    />
                                </>
                            )}

                            {selectedElement.type === "spacer" && (
                                <>
                                    <SectionTitle>Spacer</SectionTitle>
                                    <TextField
                                        fullWidth
                                        size="small"
                                        type="number"
                                        label="Height (px)"
                                        value={selectedElement.style?.height ?? 10}
                                        onChange={(event) =>
                                            updateStyle(
                                                "height",
                                                numberValue(event, 10)
                                            )
                                        }
                                    />
                                </>
                            )}

                            {selectedElement.type !== "divider" &&
                                selectedElement.type !== "spacer" &&
                                selectedElement.type !== "barcode" && (
                                    <>
                                        <SectionTitle>Typography</SectionTitle>
                                        <TextField
                                            select
                                            fullWidth
                                            size="small"
                                            label="Align"
                                            value={
                                                selectedElement.style?.align ||
                                                "left"
                                            }
                                            onChange={(event) =>
                                                updateStyle(
                                                    "align",
                                                    event.target.value
                                                )
                                            }
                                        >
                                            <MenuItem value="left">Left</MenuItem>
                                            <MenuItem value="center">Center</MenuItem>
                                            <MenuItem value="right">Right</MenuItem>
                                        </TextField>
                                        <TextField
                                            select
                                            fullWidth
                                            size="small"
                                            label="Font"
                                            value={
                                                selectedElement.style?.font_family ||
                                                template.page.font_family
                                            }
                                            onChange={(event) =>
                                                updateStyle(
                                                    "font_family",
                                                    event.target.value
                                                )
                                            }
                                            
                                        >
                                            {fonts.map((font) => (
                                                <MenuItem
                                                    key={font.fontFamily}
                                                    value={font.fontFamily}
                                                    sx={{
                                                        fontFamily:
                                                            font.fontFamily,
                                                    }}
                                                >
                                                    {font.label}
                                                </MenuItem>
                                            ))}
                                        </TextField>
                                        <Stack
                                            direction="row"
                                            spacing={1}
                                            
                                        >
                                            <TextField
                                                size="small"
                                                type="number"
                                                label="Size (px)"
                                                value={
                                                    selectedElement.style
                                                        ?.font_size ??
                                                    template.page.font_size
                                                }
                                                onChange={(event) =>
                                                    updateStyle(
                                                        "font_size",
                                                        numberValue(event, 12)
                                                    )
                                                }
                                                sx={{ flex: 1 }}
                                            />
                                            <TextField
                                                select
                                                size="small"
                                                label="Weight"
                                                value={
                                                    selectedElement.style
                                                        ?.font_weight ?? 400
                                                }
                                                onChange={(event) =>
                                                    updateStyle(
                                                        "font_weight",
                                                        Number(event.target.value)
                                                    )
                                                }
                                                sx={{ flex: 1 }}
                                            >
                                                <MenuItem value={400}>Normal</MenuItem>
                                                <MenuItem value={500}>Medium</MenuItem>
                                                <MenuItem value={600}>Semibold</MenuItem>
                                                <MenuItem value={700}>Bold</MenuItem>
                                            </TextField>
                                        </Stack>
                                        <Stack
                                            direction="row"
                                            spacing={1}
                                            alignItems="center"
                                            
                                        >
                                            <TextField
                                                fullWidth
                                                size="small"
                                                label="Color"
                                                value={
                                                    selectedElement.style?.color ||
                                                    template.page.color
                                                }
                                                onChange={(event) =>
                                                    updateStyle(
                                                        "color",
                                                        event.target.value
                                                    )
                                                }
                                            />
                                            <input
                                                type="color"
                                                aria-label="Choose text color"
                                                value={
                                                    /^#[0-9a-f]{6}$/i.test(
                                                        selectedElement.style?.color ||
                                                            template.page.color
                                                    )
                                                        ? selectedElement.style
                                                              ?.color ||
                                                          template.page.color
                                                        : "#000000"
                                                }
                                                onChange={(event) =>
                                                    updateStyle(
                                                        "color",
                                                        event.target.value
                                                    )
                                                }
                                                style={{
                                                    width: 42,
                                                    height: 40,
                                                    padding: 0,
                                                    border: "none",
                                                    background: "none",
                                                    cursor: "pointer",
                                                }}
                                            />
                                        </Stack>
                                        <Stack
                                            direction="row"
                                            spacing={1}
                                            
                                        >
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
                                                value={
                                                    selectedElement.style
                                                        ?.line_height ?? ""
                                                }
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
                                                sx={{ flex: 1 }}
                                            />
                                            <TextField
                                                size="small"
                                                type="number"
                                                label="Letter space"
                                                value={
                                                    selectedElement.style
                                                        ?.letter_spacing ?? ""
                                                }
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
                                                sx={{ flex: 1 }}
                                            />
                                        </Stack>
                                        <FormControlLabel
                                            control={
                                                <Switch
                                                    size="small"
                                                    checked={Boolean(
                                                        selectedElement.style
                                                            ?.uppercase
                                                    )}
                                                    onChange={(event) =>
                                                        updateStyle(
                                                            "uppercase",
                                                            event.target.checked
                                                        )
                                                    }
                                                />
                                            }
                                            label="Uppercase"
                                        />
                                    </>
                                )}

                            <SectionTitle>Spacing</SectionTitle>
                            <Stack direction="row" spacing={1}>
                                <TextField
                                    size="small"
                                    type="number"
                                    label="Margin top"
                                    value={selectedElement.style?.margin_top ?? ""}
                                    placeholder="0"
                                    onChange={(event) =>
                                        updateStyle(
                                            "margin_top",
                                            numberValue(event, 0)
                                        )
                                    }
                                    sx={{ flex: 1 }}
                                />
                                <TextField
                                    size="small"
                                    type="number"
                                    label="Margin bottom"
                                    value={selectedElement.style?.margin_bottom ?? ""}
                                    placeholder="0"
                                    onChange={(event) =>
                                        updateStyle(
                                            "margin_bottom",
                                            numberValue(event, 0)
                                        )
                                    }
                                    sx={{ flex: 1 }}
                                />
                            </Stack>

                            {selectedElement.type === "box" && (
                                <>
                                    <SectionTitle>Box style</SectionTitle>
                                    <Stack direction="row" spacing={1}>
                                        <TextField
                                            select
                                            size="small"
                                            label="Border"
                                            value={
                                                selectedElement.style?.border_style ||
                                                "solid"
                                            }
                                            onChange={(event) =>
                                                updateStyle(
                                                    "border_style",
                                                    event.target.value
                                                )
                                            }
                                            sx={{ flex: 1 }}
                                        >
                                            <MenuItem value="solid">Solid</MenuItem>
                                            <MenuItem value="dashed">Dashed</MenuItem>
                                            <MenuItem value="dotted">Dotted</MenuItem>
                                            <MenuItem value="none">None</MenuItem>
                                        </TextField>
                                        <TextField
                                            size="small"
                                            type="number"
                                            label="Width"
                                            value={
                                                selectedElement.style?.border_width ?? 1
                                            }
                                            onChange={(event) =>
                                                updateStyle(
                                                    "border_width",
                                                    numberValue(event, 1)
                                                )
                                            }
                                            sx={{ width: 85 }}
                                        />
                                    </Stack>
                                    <TextField
                                        fullWidth
                                        size="small"
                                        label="Background"
                                        placeholder="transparent"
                                        value={
                                            selectedElement.style?.background ?? ""
                                        }
                                        onChange={(event) =>
                                            updateStyle(
                                                "background",
                                                event.target.value
                                            )
                                        }
                                        
                                    />
                                    <TextField
                                        fullWidth
                                        size="small"
                                        type="number"
                                        label="Padding"
                                        value={selectedElement.style?.padding ?? 6}
                                        onChange={(event) =>
                                            updateStyle(
                                                "padding",
                                                numberValue(event, 6)
                                            )
                                        }
                                        
                                    />
                                </>
                            )}

                            {selectedElement.type === "divider" && (
                                <>
                                    <SectionTitle>Color</SectionTitle>
                                    <Stack
                                        direction="row"
                                        spacing={1}
                                        alignItems="center"
                                    >
                                        <TextField
                                            fullWidth
                                            size="small"
                                            label="Color"
                                            value={
                                                selectedElement.style?.color ||
                                                template.page.color
                                            }
                                            onChange={(event) =>
                                                updateStyle(
                                                    "color",
                                                    event.target.value
                                                )
                                            }
                                        />
                                        <input
                                            type="color"
                                            aria-label="Choose divider color"
                                            value={
                                                /^#[0-9a-f]{6}$/i.test(
                                                    selectedElement.style?.color ||
                                                        template.page.color
                                                )
                                                    ? selectedElement.style
                                                          ?.color ||
                                                      template.page.color
                                                    : "#000000"
                                            }
                                            onChange={(event) =>
                                                updateStyle(
                                                    "color",
                                                    event.target.value
                                                )
                                            }
                                            style={{
                                                width: 42,
                                                height: 40,
                                                padding: 0,
                                                border: "none",
                                                background: "none",
                                                cursor: "pointer",
                                            }}
                                        />
                                    </Stack>
                                </>
                            )}
                        </Box>
                    )}
                </Paper>
            </Box>
        </Box>
    );
}
