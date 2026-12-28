import * as React from "react";
import { useEffect, useState } from "react";
import {
    Button,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    Grid,
    MenuItem,
    TextField,
} from "@mui/material";
import axios from "axios";

/**
 * Adds a counter, or renames one.
 *
 * A new counter belongs to a store and gets its own invoice series - the
 * numbers its invoices carry. The token that lets it talk to the master
 * comes back with the answer.
 */
export default function TillDialog({ open, handleClose, till, stores, onSaved }) {
    const isRename = Boolean(till);

    const [form, setForm] = useState({
        label: "",
        code: "",
        store_id: "",
    });

    const [busy, setBusy] = useState(false);

    useEffect(() => {
        if (till) {
            setForm({
                label: till.label ?? "",
                code: till.code ?? "",
                store_id: String(till.store_id ?? ""),
            });
        } else {
            setForm({
                label: "",
                code: "",
                store_id: stores?.[0] ? String(stores[0].id) : "",
            });
        }
    }, [till, open, stores]);

    const handleChange = (event) => {
        const { name, value } = event.target;

        setForm((previous) => ({
            ...previous,
            [name]: name === "code" ? value.toUpperCase() : value,
        }));
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        setBusy(true);

        try {
            const response = isRename
                ? await axios.post(`/clients/${till.id}/rename`, {
                      label: form.label,
                      code: form.code,
                  })
                : await axios.post("/clients", {
                      label: form.label,
                      code: form.code,
                      store_id: form.store_id,
                  });

            handleClose();

            onSaved(
                response.data?.message ?? "The counter was saved.",
                response.data?.token ?? null,
                true,
                response.data?.setup_code ?? null
            );
        } catch (error) {
            const errors = error.response?.data?.errors ?? {};

            const first = Object.keys(errors)[0];

            onSaved(
                first
                    ? errors[first][0]
                    : error.response?.data?.message ?? "The counter could not be saved.",
                null,
                false
            );
        } finally {
            setBusy(false);
        }
    };

    return (
        <Dialog open={open} onClose={handleClose} fullWidth maxWidth="sm">
            <form onSubmit={handleSubmit}>
                <DialogTitle>{isRename ? "Edit the counter" : "Add a counter"}</DialogTitle>

                <DialogContent>
                    <Grid container flexDirection={"column"} spacing={2.6} sx={{ pt: 1 }}>
                        <TextField
                            required
                            autoFocus
                            name="label"
                            label="Name of the counter"
                            type="text"
                            fullWidth
                            variant="outlined"
                            value={form.label}
                            onChange={handleChange}
                            helperText="The name the cashier sees, for example “Counter 1”."
                        />

                        <TextField
                            name="code"
                            label="Counter code"
                            type="text"
                            fullWidth
                            variant="outlined"
                            value={form.code}
                            onChange={handleChange}
                            inputProps={{ maxLength: 12 }}
                            placeholder="e.g. C1"
                            helperText="Shown in the invoice number, e.g. 2026/C1/0001. Leave blank to use the automatic number."
                        />

                        <TextField
                            required
                            select
                            name="store_id"
                            label="Store"
                            fullWidth
                            variant="outlined"
                            value={form.store_id}
                            onChange={handleChange}
                            disabled={isRename}
                            helperText={
                                isRename
                                    ? "A counter cannot be moved to another store."
                                    : "The store this counter sells in."
                            }
                        >
                            {(stores ?? []).map((store) => (
                                <MenuItem key={store.id} value={String(store.id)}>
                                    {store.name}
                                </MenuItem>
                            ))}
                        </TextField>
                    </Grid>
                </DialogContent>

                <DialogActions>
                    <Button onClick={handleClose}>Cancel</Button>
                    <Button type="submit" disabled={busy}>
                        {isRename ? "Save" : "Add counter"}
                    </Button>
                </DialogActions>
            </form>
        </Dialog>
    );
}
