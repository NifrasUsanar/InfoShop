import React, { useEffect, useState } from "react";
import {
    Box,
    Button,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    FormControlLabel,
    IconButton,
    MenuItem,
    Stack,
    Switch,
    TextField,
    Typography,
} from "@mui/material";
import CloseIcon from "@mui/icons-material/Close";
import axios from "axios";
import Swal from "sweetalert2";
import {
    PAYMENT_BEHAVIORS,
    PAYMENT_ICON_OPTIONS,
    PAYMENT_ICONS,
} from "@/lib/paymentMethods";

const initialState = {
    name: "",
    key: "",
    behavior: "standard",
    requires_reference: false,
    reference_label: "",
    icon: "other",
    color: "#1565c0",
    is_active: true,
    show_in_pos: true,
    sort_order: 10,
};

function slugifyKey(value) {
    return String(value || "")
        .trim()
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, "_")
        .replace(/^_+|_+$/g, "")
        .slice(0, 45);
}

export default function PaymentMethodDialog({
    open,
    setOpen,
    methodToEdit,
    behaviors = PAYMENT_BEHAVIORS,
    refreshPaymentMethods,
}) {
    const isEdit = Boolean(methodToEdit);
    const [form, setForm] = useState(initialState);
    const [keyTouched, setKeyTouched] = useState(false);
    const [loading, setLoading] = useState(false);
    const [errors, setErrors] = useState({});

    useEffect(() => {
        if (!open) return;

        if (methodToEdit) {
            setForm({
                name: methodToEdit.name || "",
                key: methodToEdit.key || "",
                behavior: methodToEdit.behavior || "standard",
                requires_reference: Boolean(methodToEdit.requires_reference),
                reference_label: methodToEdit.reference_label || "",
                icon: methodToEdit.icon || "other",
                color: methodToEdit.color || "#1565c0",
                is_active: methodToEdit.is_active ?? true,
                show_in_pos: methodToEdit.show_in_pos ?? true,
                sort_order: methodToEdit.sort_order ?? 10,
            });
            setKeyTouched(true);
        } else {
            setForm(initialState);
            setKeyTouched(false);
        }
        setErrors({});
    }, [open, methodToEdit]);

    const handleClose = () => {
        if (loading) return;
        setOpen(false);
    };

    const setField = (name, value) => {
        setForm((prev) => {
            const next = { ...prev, [name]: value };

            if (name === "name" && !isEdit && !keyTouched) {
                next.key = slugifyKey(value);
            }

            if (name === "key") {
                setKeyTouched(true);
            }

            return next;
        });

        if (errors[name]) {
            setErrors((prev) => ({ ...prev, [name]: undefined }));
        }
    };

    const handleSubmit = (event) => {
        event.preventDefault();
        if (loading) return;

        setLoading(true);
        setErrors({});

        const url = isEdit ? `/payment-methods/${methodToEdit.id}` : "/payment-methods";
        const request = isEdit ? axios.put(url, form) : axios.post(url, form);

        request
            .then((response) => {
                Swal.fire({
                    title: "Success!",
                    text: response.data.message,
                    icon: "success",
                    showConfirmButton: false,
                    timer: 1800,
                    timerProgressBar: true,
                });
                setOpen(false);
                refreshPaymentMethods();
            })
            .catch((error) => {
                const response = error?.response?.data;
                const validationErrors = response?.errors || {};

                setErrors(
                    Object.fromEntries(
                        Object.entries(validationErrors).map(([key, value]) => [
                            key,
                            Array.isArray(value) ? value[0] : String(value),
                        ])
                    )
                );

                Swal.fire({
                    title: "Could not save",
                    text:
                        response?.message ||
                        "Please check the form for errors.",
                    icon: "error",
                });
            })
            .finally(() => setLoading(false));
    };

    const IconPreview = PAYMENT_ICONS[form.icon] || PAYMENT_ICONS.other;

    return (
        <Dialog
            open={open}
            onClose={handleClose}
            fullWidth
            maxWidth="sm"
            slotProps={{ paper: { component: "form", onSubmit: handleSubmit } }}
        >
            <DialogTitle>{isEdit ? "Edit Payment Method" : "Add Payment Method"}</DialogTitle>
            <IconButton
                aria-label="close"
                onClick={handleClose}
                sx={(theme) => ({
                    position: "absolute",
                    right: 8,
                    top: 8,
                    color: theme.palette.grey[500],
                })}
            >
                <CloseIcon />
            </IconButton>

            <DialogContent>
                <Stack spacing={2} sx={{ mt: 1 }}>
                    <TextField
                        fullWidth
                        label="Name"
                        name="name"
                        required
                        value={form.name}
                        onChange={(event) => setField("name", event.target.value)}
                        placeholder="e.g., bKash, Debit Card, Store Credit"
                        error={Boolean(errors.name)}
                        helperText={errors.name}
                        size="small"
                    />

                    <TextField
                        fullWidth
                        label="Key"
                        name="key"
                        required
                        value={form.key}
                        disabled={isEdit}
                        onChange={(event) => setField("key", event.target.value)}
                        error={Boolean(errors.key)}
                        helperText={
                            errors.key ||
                            (isEdit
                                ? "Keys are fixed after creation so existing payments keep their meaning."
                                : "Stable identifier stored on payments. Auto-generated from the name.")
                        }
                        slotProps={{ htmlInput: { maxLength: 50 } }}
                        size="small"
                    />

                    <TextField
                        fullWidth
                        select
                        label="Behaviour"
                        name="behavior"
                        value={form.behavior}
                        onChange={(event) => setField("behavior", event.target.value)}
                        error={Boolean(errors.behavior)}
                        helperText={
                            errors.behavior ||
                            "Cash drawer creates cash-log entries. Customer credit and Account balance affect the customer/vendor ledger."
                        }
                        size="small"
                    >
                        {Object.entries(behaviors).map(([value, label]) => (
                            <MenuItem key={value} value={value}>
                                {label}
                            </MenuItem>
                        ))}
                    </TextField>

                    <Box
                        sx={{
                            display: "grid",
                            gridTemplateColumns: "repeat(2, minmax(0, 1fr))",
                            columnGap: 2,
                            rowGap: 1,
                            alignItems: "center",
                        }}
                    >
                        <FormControlLabel
                            sx={{ m: 0 }}
                            control={
                                <Switch
                                    checked={form.show_in_pos}
                                    onChange={(event) =>
                                        setField("show_in_pos", event.target.checked)
                                    }
                                />
                            }
                            label="Show in POS"
                        />
                        <FormControlLabel
                            sx={{ m: 0 }}
                            control={
                                <Switch
                                    checked={form.is_active}
                                    onChange={(event) =>
                                        setField("is_active", event.target.checked)
                                    }
                                />
                            }
                            label="Active"
                        />
                        <FormControlLabel
                            sx={{ m: 0, gridColumn: "1 / -1" }}
                            control={
                                <Switch
                                    checked={form.requires_reference}
                                    onChange={(event) =>
                                        setField("requires_reference", event.target.checked)
                                    }
                                />
                            }
                            label="Require a reference number"
                        />
                    </Box>

                    {form.requires_reference && (
                        <TextField
                            fullWidth
                            label="Reference label"
                            name="reference_label"
                            value={form.reference_label}
                            onChange={(event) =>
                                setField("reference_label", event.target.value)
                            }
                            placeholder="e.g., Transaction Ref, Cheque No."
                            error={Boolean(errors.reference_label)}
                            helperText={errors.reference_label}
                            size="small"
                        />
                    )}

                    <Box sx={{ display: "flex", gap: 2, alignItems: "center", flexWrap: "wrap" }}>
                        <Box
                            sx={{
                                width: 42,
                                height: 42,
                                borderRadius: "50%",
                                display: "flex",
                                alignItems: "center",
                                justifyContent: "center",
                                color: "#fff",
                                bgcolor: form.color || "#455a64",
                                flexShrink: 0,
                            }}
                        >
                            <IconPreview size={22} />
                        </Box>
                        <TextField
                            select
                            label="Icon"
                            name="icon"
                            value={form.icon}
                            onChange={(event) => setField("icon", event.target.value)}
                            sx={{ minWidth: 150 }}
                            size="small"
                        >
                            {PAYMENT_ICON_OPTIONS.map((option) => (
                                <MenuItem key={option.value} value={option.value}>
                                    {option.label}
                                </MenuItem>
                            ))}
                        </TextField>
                        <TextField
                            label="Colour"
                            name="color"
                            value={form.color}
                            onChange={(event) => setField("color", event.target.value)}
                            placeholder="#1565c0"
                            size="small"
                            sx={{ width: 130 }}
                        />
                        <TextField
                            label="Sort order"
                            name="sort_order"
                            type="number"
                            value={form.sort_order}
                            onChange={(event) =>
                                setField("sort_order", event.target.value === "" ? 0 : Number(event.target.value))
                            }
                            slotProps={{ htmlInput: { min: 0, max: 9999 } }}
                            size="small"
                            sx={{ width: 110 }}
                        />
                    </Box>
                    {errors.color && (
                        <Typography variant="caption" color="error">
                            {errors.color}
                        </Typography>
                    )}
                    {errors.sort_order && (
                        <Typography variant="caption" color="error">
                            {errors.sort_order}
                        </Typography>
                    )}
                </Stack>
            </DialogContent>

            <DialogActions sx={{ px: 3, pb: 2 }}>
                <Button onClick={handleClose} disabled={loading}>
                    Cancel
                </Button>
                <Button type="submit" variant="contained" disabled={loading}>
                    {loading ? "Saving…" : isEdit ? "Save Changes" : "Add Method"}
                </Button>
            </DialogActions>
        </Dialog>
    );
}
