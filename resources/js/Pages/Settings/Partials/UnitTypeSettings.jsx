import React, { useState } from "react";
import {
    Box,
    Button,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    FormControlLabel,
    Grid,
    IconButton,
    Paper,
    Switch,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableHead,
    TableRow,
    TextField,
    Typography,
} from "@mui/material";
import AddIcon from "@mui/icons-material/Add";
import { IconPencil, IconTrash, IconX } from "@tabler/icons-react";
import axios from "axios";
import Swal from "sweetalert2";

const emptyForm = {
    id: null,
    name: "",
    code: "",
    allow_decimal: false,
    is_active: true,
    sort_order: 0,
};

export default function UnitTypeSettings({ unitTypes = [] }) {
    const [items, setItems] = useState(unitTypes);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [form, setForm] = useState(emptyForm);
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState({});

    const openCreate = () => {
        setErrors({});
        setForm({ ...emptyForm, sort_order: (items.length + 1) * 10 });
        setDialogOpen(true);
    };

    const openEdit = (unit) => {
        setErrors({});
        setForm({
            id: unit.id,
            name: unit.name,
            code: unit.code,
            allow_decimal: Boolean(unit.allow_decimal),
            is_active: Boolean(unit.is_active),
            sort_order: unit.sort_order ?? 0,
        });
        setDialogOpen(true);
    };

    const handleFieldChange = (event) => {
        const { name, value, checked, type } = event.target;
        setForm((prev) => ({
            ...prev,
            [name]: type === "checkbox" ? checked : value,
        }));
    };

    const saveUnit = () => {
        if (saving) return;
        setSaving(true);
        setErrors({});

        const payload = {
            name: form.name,
            code: form.code,
            allow_decimal: form.allow_decimal,
            is_active: form.is_active,
            sort_order: Number(form.sort_order) || 0,
        };
        const request = form.id
            ? axios.post(`/settings/unit-types/${form.id}`, payload)
            : axios.post("/settings/unit-types", payload);

        request
            .then((response) => {
                const saved = response.data.unit_type;
                setItems((prev) => {
                    const exists = prev.some((item) => item.id === saved.id);
                    const next = exists
                        ? prev.map((item) => (item.id === saved.id ? saved : item))
                        : [...prev, saved];
                    return next.sort(
                        (a, b) =>
                            Number(a.sort_order ?? 0) - Number(b.sort_order ?? 0) ||
                            String(a.name).localeCompare(String(b.name))
                    );
                });
                setDialogOpen(false);
                Swal.fire({
                    title: "Saved",
                    text: response.data.message,
                    icon: "success",
                    showConfirmButton: false,
                    timer: 1600,
                });
            })
            .catch((error) => {
                if (error.response?.status === 422) {
                    setErrors(error.response.data.errors || {});
                    if (!error.response.data.errors) {
                        Swal.fire("Error", error.response.data.message || "Could not save unit type", "error");
                    }
                } else {
                    Swal.fire("Error", error.response?.data?.message || error.message, "error");
                }
            })
            .finally(() => setSaving(false));
    };

    const deleteUnit = (unit) => {
        Swal.fire({
            title: "Delete unit type?",
            text: `${unit.name} (${unit.code}) will be removed. Units in use cannot be deleted.`,
            showDenyButton: true,
            confirmButtonText: "YES",
            denyButtonText: "NO",
        }).then((result) => {
            if (!result.isConfirmed) return;

            axios
                .delete(`/settings/unit-types/${unit.id}`)
                .then((response) => {
                    setItems((prev) => prev.filter((item) => item.id !== unit.id));
                    Swal.fire("Deleted", response.data.message, "success");
                })
                .catch((error) => {
                    Swal.fire("Error", error.response?.data?.message || "Could not delete unit type", "error");
                });
        });
    };

    const fieldError = (key) => errors[key]?.[0] || "";

    return (
        <Box sx={{ width: "100%" }}>
            <Box sx={{ display: "flex", justifyContent: "space-between", alignItems: "center", mb: 2, gap: 1, flexWrap: "wrap" }}>
                <Typography variant="subtitle1" sx={{ fontWeight: 600 }}>
                    Unit Types
                </Typography>
                <Button
                    variant="contained"
                    color="success"
                    size="small"
                    startIcon={<AddIcon />}
                    onClick={openCreate}
                    sx={{ height: 40 }}
                >
                    Add Unit Type
                </Button>
            </Box>

            <Paper elevation={1}>
                <TableContainer>
                    <Table size="small" aria-label="Unit types">
                        <TableHead>
                            <TableRow>
                                <TableCell sx={{ fontWeight: 700 }}>Name</TableCell>
                                <TableCell sx={{ fontWeight: 700 }}>Code</TableCell>
                                <TableCell sx={{ fontWeight: 700 }}>Decimals</TableCell>
                                <TableCell sx={{ fontWeight: 700 }}>Status</TableCell>
                                <TableCell sx={{ fontWeight: 700 }} align="right">Sort</TableCell>
                                <TableCell sx={{ fontWeight: 700 }} align="right">Actions</TableCell>
                            </TableRow>
                        </TableHead>
                        <TableBody>
                            {items.length === 0 && (
                                <TableRow>
                                    <TableCell colSpan={6} align="center" sx={{ py: 4, color: "text.secondary" }}>
                                        No unit types yet.
                                    </TableCell>
                                </TableRow>
                            )}
                            {items.map((unit) => (
                                <TableRow key={unit.id} hover>
                                    <TableCell>{unit.name}</TableCell>
                                    <TableCell>{unit.code}</TableCell>
                                    <TableCell>{unit.allow_decimal ? "Allowed" : "Whole number"}</TableCell>
                                    <TableCell>{unit.is_active ? "Active" : "Inactive"}</TableCell>
                                    <TableCell align="right">{unit.sort_order}</TableCell>
                                    <TableCell align="right">
                                        <IconButton
                                            size="small"
                                            aria-label={`Edit ${unit.name}`}
                                            onClick={() => openEdit(unit)}
                                        >
                                            <IconPencil size={17} stroke={1.8} />
                                        </IconButton>
                                        <IconButton
                                            size="small"
                                            color="error"
                                            aria-label={`Delete ${unit.name}`}
                                            onClick={() => deleteUnit(unit)}
                                        >
                                            <IconTrash size={17} stroke={1.8} />
                                        </IconButton>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </TableContainer>
            </Paper>

            <Dialog open={dialogOpen} onClose={() => setDialogOpen(false)} fullWidth maxWidth="sm">
                <DialogTitle component="div" sx={{ display: "flex", justifyContent: "space-between", alignItems: "center" }}>
                    {form.id ? "Edit Unit Type" : "Add Unit Type"}
                    <IconButton aria-label="Close unit type dialog" onClick={() => setDialogOpen(false)}>
                        <IconX size={18} stroke={1.8} />
                    </IconButton>
                </DialogTitle>
                <DialogContent>
                    <Grid container spacing={2} sx={{ pt: 1 }}>
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <TextField
                                fullWidth
                                size="small"
                                label="Name"
                                name="name"
                                value={form.name}
                                onChange={handleFieldChange}
                                error={Boolean(fieldError("name"))}
                                helperText={fieldError("name")}
                                required
                            />
                        </Grid>
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <TextField
                                fullWidth
                                size="small"
                                label="Code"
                                name="code"
                                value={form.code}
                                onChange={handleFieldChange}
                                error={Boolean(fieldError("code"))}
                                helperText={fieldError("code") || "Max 10 characters, e.g. KG"}
                                required
                            />
                        </Grid>
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <TextField
                                fullWidth
                                size="small"
                                type="number"
                                label="Sort order"
                                name="sort_order"
                                value={form.sort_order}
                                onChange={handleFieldChange}
                                error={Boolean(fieldError("sort_order"))}
                                helperText={fieldError("sort_order")}
                            />
                        </Grid>
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <FormControlLabel
                                control={
                                    <Switch
                                        checked={form.allow_decimal}
                                        onChange={handleFieldChange}
                                        name="allow_decimal"
                                    />
                                }
                                label="Allow decimals"
                            />
                        </Grid>
                        <Grid size={12}>
                            <FormControlLabel
                                control={
                                    <Switch
                                        checked={form.is_active}
                                        onChange={handleFieldChange}
                                        name="is_active"
                                    />
                                }
                                label="Active"
                            />
                        </Grid>
                    </Grid>
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setDialogOpen(false)}>Cancel</Button>
                    <Button variant="contained" onClick={saveUnit} disabled={saving}>
                        {saving ? "Saving..." : "Save"}
                    </Button>
                </DialogActions>
            </Dialog>
        </Box>
    );
}
