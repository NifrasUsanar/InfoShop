import React, { useEffect, useState } from "react";
import {
    Box,
    Button,
    Checkbox,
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

const initialState = {
    entity: "product",
    label: "",
    key: "",
    type: "text",
    options: "",
    placeholder: "",
    help_text: "",
    default_value: "",
    is_required: false,
    is_active: true,
    sort_order: 10,
};

function slugifyKey(value) {
    return String(value || "")
        .trim()
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, "_")
        .replace(/^_+|_+$/g, "")
        .slice(0, 50);
}

export default function CustomFieldDialog({
    open,
    setOpen,
    fieldToEdit,
    entities = {},
    types = {},
    refreshCustomFields,
}) {
    const isEdit = Boolean(fieldToEdit);
    const [form, setForm] = useState(initialState);
    const [keyTouched, setKeyTouched] = useState(false);
    const [loading, setLoading] = useState(false);
    const [errors, setErrors] = useState({});

    useEffect(() => {
        if (!open) return;

        if (fieldToEdit) {
            setForm({
                entity: fieldToEdit.entity || "product",
                label: fieldToEdit.label || "",
                key: fieldToEdit.key || "",
                type: fieldToEdit.type || "text",
                options: Array.isArray(fieldToEdit.options)
                    ? fieldToEdit.options.join("\n")
                    : "",
                placeholder: fieldToEdit.placeholder || "",
                help_text: fieldToEdit.help_text || "",
                default_value: fieldToEdit.default_value ?? "",
                is_required: Boolean(fieldToEdit.is_required),
                is_active: fieldToEdit.is_active ?? true,
                sort_order: fieldToEdit.sort_order ?? 10,
            });
            setKeyTouched(true);
        } else {
            setForm(initialState);
            setKeyTouched(false);
        }

        setErrors({});
    }, [open, fieldToEdit]);

    const handleClose = () => {
        if (loading) return;
        setOpen(false);
    };

    const setField = (name, value) => {
        setForm((prev) => {
            const next = { ...prev, [name]: value };

            if (name === "label" && !isEdit && !keyTouched) {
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

    const parsedOptions = form.options
        .split(/\r?\n/)
        .map((option) => option.trim())
        .filter(Boolean);

    const handleSubmit = (event) => {
        event.preventDefault();
        if (loading) return;

        setLoading(true);
        setErrors({});

        const payload = {
            ...form,
            options:
                form.type === "select"
                    ? parsedOptions
                    : null,
            default_value:
                form.type === "checkbox"
                    ? form.default_value
                        ? "1"
                        : "0"
                    : form.default_value,
        };

        const url = isEdit
            ? `/custom-fields/${fieldToEdit.id}`
            : "/custom-fields";
        const request = isEdit
            ? axios.put(url, payload)
            : axios.post(url, payload);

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
                refreshCustomFields();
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

    return (
        <Dialog
            open={open}
            onClose={handleClose}
            fullWidth
            maxWidth="sm"
            slotProps={{ paper: { component: "form", onSubmit: handleSubmit } }}
        >
            <DialogTitle>
                {isEdit ? "Edit Custom Field" : "Add Custom Field"}
            </DialogTitle>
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
                        select
                        size="small"
                        label="Applies to"
                        name="entity"
                        value={form.entity}
                        disabled={isEdit}
                        onChange={(event) =>
                            setField("entity", event.target.value)
                        }
                        error={Boolean(errors.entity)}
                        helperText={
                            errors.entity ||
                            (isEdit
                                ? "The section is fixed after creation."
                                : "Choose where this field appears.")
                        }
                    >
                        {Object.entries(entities).map(([value, label]) => (
                            <MenuItem key={value} value={value}>
                                {label}
                            </MenuItem>
                        ))}
                    </TextField>

                    <Box
                        sx={{
                            display: "grid",
                            gridTemplateColumns: { xs: "1fr", sm: "1fr 1fr" },
                            gap: 2,
                        }}
                    >
                        <TextField
                            fullWidth
                            size="small"
                            label="Label"
                            name="label"
                            required
                            value={form.label}
                            onChange={(event) =>
                                setField("label", event.target.value)
                            }
                            placeholder="e.g., Warranty months, Tax ID"
                            error={Boolean(errors.label)}
                            helperText={errors.label}
                        />

                        <TextField
                            fullWidth
                            size="small"
                            label="Key"
                            name="key"
                            required
                            value={form.key}
                            disabled={isEdit}
                            onChange={(event) =>
                                setField("key", event.target.value)
                            }
                            error={Boolean(errors.key)}
                            helperText={
                                errors.key ||
                                (isEdit
                                    ? "Fixed after creation: saved values use this key."
                                    : "Stored inside meta_data. Auto-generated from the label.")
                            }
                            slotProps={{ htmlInput: { maxLength: 60 } }}
                        />
                    </Box>

                    <TextField
                        fullWidth
                        select
                        size="small"
                        label="Field type"
                        name="type"
                        value={form.type}
                        onChange={(event) =>
                            setField("type", event.target.value)
                        }
                        error={Boolean(errors.type)}
                        helperText={errors.type}
                    >
                        {Object.entries(types).map(([value, label]) => (
                            <MenuItem key={value} value={value}>
                                {label}
                            </MenuItem>
                        ))}
                    </TextField>

                    {form.type === "select" && (
                        <TextField
                            fullWidth
                            size="small"
                            label="Dropdown options"
                            name="options"
                            multiline
                            minRows={3}
                            required
                            value={form.options}
                            onChange={(event) =>
                                setField("options", event.target.value)
                            }
                            placeholder={"Small\nMedium\nLarge"}
                            error={Boolean(errors.options)}
                            helperText={
                                errors.options ||
                                "One option per line."
                            }
                        />
                    )}

                    {form.type === "select" ? (
                        <TextField
                            fullWidth
                            select
                            size="small"
                            label="Default value"
                            name="default_value"
                            value={form.default_value}
                            onChange={(event) =>
                                setField("default_value", event.target.value)
                            }
                            error={Boolean(errors.default_value)}
                            helperText={errors.default_value}
                        >
                            <MenuItem value="">No default</MenuItem>
                            {parsedOptions.map((option) => (
                                <MenuItem key={option} value={option}>
                                    {option}
                                </MenuItem>
                            ))}
                        </TextField>
                    ) : form.type === "checkbox" ? (
                        <FormControlLabel
                            sx={{ m: 0 }}
                            control={
                                <Checkbox
                                    checked={
                                        form.default_value === "1" ||
                                        form.default_value === 1 ||
                                        form.default_value === true
                                    }
                                    onChange={(event) =>
                                        setField(
                                            "default_value",
                                            event.target.checked ? "1" : "0"
                                        )
                                    }
                                />
                            }
                            label="Checked by default"
                        />
                    ) : (
                        <TextField
                            fullWidth
                            size="small"
                            label="Default value"
                            name="default_value"
                            type={
                                form.type === "number"
                                    ? "number"
                                    : form.type === "date"
                                      ? "date"
                                      : "text"
                            }
                            value={form.default_value ?? ""}
                            onChange={(event) =>
                                setField("default_value", event.target.value)
                            }
                            error={Boolean(errors.default_value)}
                            helperText={errors.default_value}
                            slotProps={{
                                inputLabel: {
                                    shrink:
                                        form.type === "date" ||
                                        Boolean(form.default_value),
                                },
                            }}
                        />
                    )}

                    <Box
                        sx={{
                            display: "grid",
                            gridTemplateColumns: { xs: "1fr", sm: "1fr 1fr" },
                            gap: 2,
                        }}
                    >
                        <TextField
                            fullWidth
                            size="small"
                            label="Placeholder"
                            name="placeholder"
                            value={form.placeholder}
                            onChange={(event) =>
                                setField("placeholder", event.target.value)
                            }
                            error={Boolean(errors.placeholder)}
                            helperText={errors.placeholder}
                        />
                        <TextField
                            fullWidth
                            size="small"
                            label="Help text"
                            name="help_text"
                            value={form.help_text}
                            onChange={(event) =>
                                setField("help_text", event.target.value)
                            }
                            error={Boolean(errors.help_text)}
                            helperText={errors.help_text}
                        />
                    </Box>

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
                                    checked={form.is_required}
                                    onChange={(event) =>
                                        setField(
                                            "is_required",
                                            event.target.checked
                                        )
                                    }
                                />
                            }
                            label="Required"
                        />
                        <FormControlLabel
                            sx={{ m: 0 }}
                            control={
                                <Switch
                                    checked={form.is_active}
                                    onChange={(event) =>
                                        setField(
                                            "is_active",
                                            event.target.checked
                                        )
                                    }
                                />
                            }
                            label="Active"
                        />
                    </Box>

                    <TextField
                        label="Sort order"
                        name="sort_order"
                        type="number"
                        size="small"
                        value={form.sort_order}
                        onChange={(event) =>
                            setField(
                                "sort_order",
                                event.target.value === ""
                                    ? 0
                                    : Number(event.target.value)
                            )
                        }
                        slotProps={{ htmlInput: { min: 0, max: 9999 } }}
                        error={Boolean(errors.sort_order)}
                        helperText={
                            errors.sort_order ||
                            "Lower numbers appear first."
                        }
                        sx={{ maxWidth: 180 }}
                    />

                    {errors.default_value && form.type === "checkbox" && (
                        <Typography variant="caption" color="error">
                            {errors.default_value}
                        </Typography>
                    )}
                </Stack>
            </DialogContent>

            <DialogActions sx={{ px: 3, pb: 2 }}>
                <Button onClick={handleClose} disabled={loading}>
                    Cancel
                </Button>
                <Button type="submit" variant="contained" disabled={loading}>
                    {loading
                        ? "Saving..."
                        : isEdit
                          ? "Save Changes"
                          : "Add Field"}
                </Button>
            </DialogActions>
        </Dialog>
    );
}
