import React, { useState } from "react";
import {
    Alert,
    Button,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    Stack,
    TextField,
    Typography,
} from "@mui/material";
import { router } from "@inertiajs/react";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";

export default function CloseShiftDialog({ open, shift, onClose }) {
    const formatCurrency = useCurrencyFormatter();
    const [countedCash, setCountedCash] = useState("");
    const [note, setNote] = useState("");
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState(null);

    const shiftId = shift?.shift?.id ?? shift?.id;
    const expectedCash = shift?.expected_cash;

    const submit = (event) => {
        event.preventDefault();
        if (!shiftId) return;
        setSaving(true);
        setError(null);

        router.post(`/shifts/${shiftId}/close`, {
            counted_cash: countedCash,
            closing_note: note || null,
        }, {
            preserveScroll: true,
            onSuccess: () => {
                setSaving(false);
                setCountedCash("");
                setNote("");
                onClose?.();
            },
            onError: (errors) => {
                setSaving(false);
                setError(Object.values(errors || {}).flat().join(" ") || "Could not close the shift.");
            },
        });
    };

    return (
        <Dialog
            open={open}
            onClose={onClose}
            maxWidth="xs"
            fullWidth
            slotProps={{ paper: { component: "form", onSubmit: submit } }}
        >
            <DialogTitle>Close Shift</DialogTitle>
            <DialogContent>
                <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
                    Count the cash in the drawer and enter the Closing Cashier Balance. The expected cash and variance are calculated automatically.
                </Typography>
                {error && (
                    <Alert severity="error" sx={{ mb: 2 }}>
                        {error}
                    </Alert>
                )}
                <Stack spacing={2}>
                    {expectedCash !== undefined && (
                        <Typography variant="body2">
                            Expected cash: <strong>{formatCurrency(expectedCash)}</strong>
                        </Typography>
                    )}
                    <TextField
                        autoFocus
                        required
                        label="Closing Cashier Balance"
                        type="number"
                        value={countedCash}
                        onChange={(event) => setCountedCash(event.target.value)}
                        slotProps={{ htmlInput: { min: 0, step: "0.01" } }}
                    />
                    <TextField
                        label="Closing note"
                        multiline
                        minRows={2}
                        value={note}
                        onChange={(event) => setNote(event.target.value)}
                    />
                </Stack>
            </DialogContent>
            <DialogActions>
                <Button onClick={onClose} disabled={saving}>
                    Cancel
                </Button>
                <Button type="submit" variant="contained" color="error" disabled={saving}>
                    {saving ? "Closing..." : "Close Shift"}
                </Button>
            </DialogActions>
        </Dialog>
    );
}
