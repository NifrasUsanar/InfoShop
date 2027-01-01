import React, { useEffect, useState } from "react";
import {
    Alert,
    Box,
    Button,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    Stack,
    TextField,
    Typography,
} from "@mui/material";
import axios from "axios";
import dayjs from "dayjs";

const TYPE_LABELS = {
    earn: "Earned",
    redeem: "Redeemed",
    expire: "Expired",
    manual_adjustment: "Manual adjustment",
};

export default function LoyaltyDialog({ open, onClose, contact, onChanged }) {
    const [data, setData] = useState(null);
    const [points, setPoints] = useState("");
    const [description, setDescription] = useState("");
    const [loading, setLoading] = useState(false);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState(null);
    const [message, setMessage] = useState(null);

    const load = async () => {
        if (!contact?.id) return;
        setLoading(true);
        setError(null);
        try {
            const response = await axios.get(`/loyalty/${contact.id}`);
            setData(response.data);
        } catch (err) {
            setError(err?.response?.data?.message || "Could not load loyalty history.");
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        if (open && contact?.id) {
            load();
            setPoints("");
            setDescription("");
            setMessage(null);
        }
    }, [open, contact?.id]);

    const submitAdjustment = async (event) => {
        event.preventDefault();
        if (!contact?.id || !points) return;
        setSaving(true);
        setError(null);
        setMessage(null);
        try {
            const response = await axios.post(`/loyalty/${contact.id}/adjust`, {
                points,
                description,
            });
            setMessage(`Points adjusted. New balance: ${response.data.balance}`);
            setPoints("");
            setDescription("");
            await load();
            onChanged?.();
        } catch (err) {
            const errs = err?.response?.data?.errors
                ? Object.values(err.response.data.errors).flat().join(" ")
                : null;
            setError(errs || err?.response?.data?.message || "Could not adjust points.");
        } finally {
            setSaving(false);
        }
    };

    return (
        <Dialog open={open} onClose={onClose} maxWidth="sm" fullWidth>
            <DialogTitle>Loyalty Points · {contact?.name || "Customer"}</DialogTitle>
            <DialogContent>
                {loading ? (
                    <Typography variant="body2" color="text.secondary" sx={{ py: 3 }}>
                        Loading...
                    </Typography>
                ) : (
                    <Stack spacing={2}>
                        {error && <Alert severity="error">{error}</Alert>}
                        {message && <Alert severity="success">{message}</Alert>}
                        <Box>
                            <Typography variant="caption" color="text.secondary">Current points balance</Typography>
                            <Typography variant="h5" fontWeight={700}>
                                {Number(data?.contact?.loyalty_points ?? 0)} pts
                            </Typography>
                        </Box>

                        <Box
                            component="form"
                            onSubmit={submitAdjustment}
                            sx={{ border: 1, borderColor: "divider", borderRadius: 1.5, p: 2 }}
                        >
                            <Typography variant="subtitle2" sx={{ mb: 1 }}>Manual adjustment</Typography>
                            <Stack direction={{ xs: "column", sm: "row" }} spacing={1}>
                                <TextField
                                    label="Points (+/-)"
                                    type="number"
                                    size="small"
                                    value={points}
                                    onChange={(e) => setPoints(e.target.value)}
                                    sx={{ width: { xs: "100%", sm: 140 } }}
                                />
                                <TextField
                                    label="Reason"
                                    size="small"
                                    value={description}
                                    onChange={(e) => setDescription(e.target.value)}
                                    sx={{ flex: 1 }}
                                />
                                <Button type="submit" variant="contained" size="small" disabled={saving || !points}>
                                    {saving ? "Saving..." : "Adjust"}
                                </Button>
                            </Stack>
                        </Box>

                        <Box>
                            <Typography variant="subtitle2" sx={{ mb: 1 }}>Points history</Typography>
                            {!data?.transactions?.length ? (
                                <Typography variant="body2" color="text.secondary">No loyalty transactions yet.</Typography>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[360px] text-sm">
                                        <thead>
                                            <tr className="border-y border-[var(--border)] bg-[var(--muted)] text-xs text-[var(--muted-foreground)]">
                                                <th className="px-2 py-2 text-left font-medium">Date</th>
                                                <th className="px-2 py-2 text-left font-medium">Type</th>
                                                <th className="px-2 py-2 text-left font-medium">Description</th>
                                                <th className="px-2 py-2 text-right font-medium">Points</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {data.transactions.map((tx) => (
                                                <tr key={tx.id} className="border-b border-[var(--border)] last:border-b-0">
                                                    <td className="whitespace-nowrap px-2 py-2">
                                                        {tx.created_at ? dayjs(tx.created_at).format("DD MMM YYYY") : "-"}
                                                    </td>
                                                    <td className="px-2 py-2">{TYPE_LABELS[tx.type] || tx.type}</td>
                                                    <td className="px-2 py-2 text-[var(--muted-foreground)]">{tx.description || "-"}</td>
                                                    <td className={`px-2 py-2 text-right tabular-nums ${Number(tx.points) < 0 ? "text-[var(--destructive)]" : ""}`}>
                                                        {Number(tx.points) > 0 ? "+" : ""}{Number(tx.points)}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </Box>
                    </Stack>
                )}
            </DialogContent>
            <DialogActions>
                <Button onClick={onClose}>Close</Button>
            </DialogActions>
        </Dialog>
    );
}
