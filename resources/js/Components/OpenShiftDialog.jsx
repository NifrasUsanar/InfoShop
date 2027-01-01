import React, { useState } from "react";
import {
    Alert,
    Button,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    MenuItem,
    Stack,
    TextField,
    Typography,
} from "@mui/material";
import axios from "axios";

export default function OpenShiftDialog({
    open,
    required = false,
    currentStoreId,
    storeName,
    registers = [],
    onOpened,
    onClose,
}) {
    const [registerId, setRegisterId] = useState("");
    const [openingFloat, setOpeningFloat] = useState("");
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState(null);

    const submit = async (event) => {
        event.preventDefault();
        setSaving(true);
        setError(null);

        try {
            await axios.post("/shifts/open", {
                store_id: currentStoreId,
                register_id: registerId || null,
                opening_float: openingFloat || 0,
            });

            if (onOpened) {
                onOpened();
            } else {
                window.location.reload();
            }
        } catch (err) {
            const data = err?.response?.data;
            const errors = data?.errors ? Object.values(data.errors).flat().join(" ") : null;
            setError(errors || data?.message || "Could not open the shift.");
        } finally {
            setSaving(false);
        }
    };

    return (
        <Dialog
            open={open}
            onClose={required ? undefined : onClose}
            disableEscapeKeyDown={required}
            maxWidth="xs"
            fullWidth
            slotProps={{ paper: { component: "form", onSubmit: submit } }}
        >
            <DialogTitle>Open Shift</DialogTitle>
            <DialogContent>
                <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
                    Open a shift before using the POS. Enter the Opening Cashier Balance (the cash already in the drawer) when starting the shift.
                </Typography>
                {error && (
                    <Alert severity="error" sx={{ mb: 2 }}>
                        {error}
                    </Alert>
                )}
                <Stack spacing={2} sx={{ mt: 1 }}>
                    <TextField
                        label="Store"
                        value={storeName || "Current store"}
                        size="small"
                        fullWidth
                        disabled
                    />
                    {registers.length > 0 && (
                        <TextField
                            select
                            label="Register"
                            value={registerId}
                            onChange={(event) => setRegisterId(event.target.value)}
                            size="small"
                            fullWidth
                        >
                            <MenuItem value="">No register</MenuItem>
                            {registers.map((register) => (
                                <MenuItem key={register.id} value={register.id}>
                                    {register.label || register.code || `Register ${register.register_no}`}
                                </MenuItem>
                            ))}
                        </TextField>
                    )}
                    <TextField
                        label="Opening Cashier Balance"
                        type="number"
                        value={openingFloat}
                        onChange={(event) => setOpeningFloat(event.target.value)}
                        size="small"
                        fullWidth
                        slotProps={{ htmlInput: { min: 0, step: "0.01" } }}
                    />
                </Stack>
            </DialogContent>
            <DialogActions>
                {!required && (
                    <Button onClick={onClose} disabled={saving}>
                        Cancel
                    </Button>
                )}
                <Button type="submit" variant="contained" disabled={saving}>
                    {saving ? "Opening..." : "Open Shift"}
                </Button>
            </DialogActions>
        </Dialog>
    );
}
