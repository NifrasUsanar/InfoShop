import React, { useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router, usePage } from "@inertiajs/react";
import {
    Alert,
    Box,
    Button,
    Grid,
    Paper,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableHead,
    TableRow,
    Typography,
} from "@mui/material";
import { IconTruckDelivery } from "@tabler/icons-react";
import dayjs from "dayjs";
import numeral from "numeral";
import Swal from "sweetalert2";

import { useCurrencyFormatter } from "@/lib/currencyFormatter";

const STATUS_LABELS = {
    draft: "Draft",
    in_transit: "In transit",
    received: "Received",
    cancelled: "Cancelled",
};

const STATUS_COLORS = {
    draft: "text.secondary",
    in_transit: "warning.dark",
    received: "success.main",
    cancelled: "error.main",
};

const formatQty = (value) => {
    const n = Number(value || 0);
    return numeral(n).format(Number.isInteger(n) ? "0,0" : "0,0.00");
};

const formatDateTime = (value) =>
    value ? dayjs(value).format("DD MMM YYYY, hh:mm A") : "—";

export default function TransferShow({ transfer }) {
    const formatCurrency = useCurrencyFormatter();
    const { flash } = usePage().props;
    const [processing, setProcessing] = useState(false);

    const statusLabel = STATUS_LABELS[transfer.status] || transfer.status;
    const statusColor = STATUS_COLORS[transfer.status] || "text.primary";
    const isDraft = transfer.status === "draft";
    const isInTransit = transfer.status === "in_transit";
    const totalQuantity = (transfer.items || []).reduce(
        (sum, item) => sum + Number(item.quantity || 0),
        0
    );

    const runAction = (action, title, text) => {
        if (processing) return;
        Swal.fire({
            title,
            text,
            showDenyButton: true,
            confirmButtonText: "YES",
            denyButtonText: "NO",
        }).then((result) => {
            if (!result.isConfirmed) return;
            setProcessing(true);
            router.post(`/transfers/${transfer.id}/${action}`, {}, {
                preserveScroll: true,
                onError: (errors) => {
                    const first = errors ? Object.values(errors).flat().find(Boolean) : null;
                    Swal.fire("Action failed", first || "Please try again.", "error");
                },
                onFinish: () => setProcessing(false),
            });
        });
    };

    return (
        <AuthenticatedLayout>
            <Head title={`Transfer ${transfer.reference_no || ""}`} />

            <Box sx={{ display: "flex", justifyContent: "space-between", alignItems: "center", gap: 1, flexWrap: "wrap", mb: 2 }}>
                <Box>
                    <Typography variant="h6" component="h1">
                        {transfer.reference_no}
                    </Typography>
                    <Typography variant="body2" sx={{ color: statusColor, fontWeight: 600 }}>
                        {statusLabel}
                    </Typography>
                </Box>
                <Box sx={{ display: "flex", gap: 1, flexWrap: "wrap" }}>
                    <Button variant="outlined" onClick={() => router.visit("/transfers")}>
                        Back
                    </Button>
                    {isDraft && (
                        <>
                            <Button
                                variant="outlined"
                                onClick={() => router.visit(`/transfers/${transfer.id}/edit`)}
                                disabled={processing}
                            >
                                Edit
                            </Button>
                            <Button
                                variant="contained"
                                color="success"
                                disabled={processing}
                                onClick={() =>
                                    runAction(
                                        "dispatch",
                                        "Dispatch transfer?",
                                        "Stock will be deducted from the source store."
                                    )
                                }
                            >
                                Dispatch
                            </Button>
                        </>
                    )}
                    {isInTransit && (
                        <Button
                            variant="contained"
                            color="success"
                            disabled={processing}
                            onClick={() =>
                                runAction(
                                    "receive",
                                    "Mark transfer received?",
                                    "Stock will be added to the destination store."
                                )
                            }
                        >
                            Receive
                        </Button>
                    )}
                    {(isDraft || isInTransit) && (
                        <Button
                            variant="outlined"
                            color="error"
                            disabled={processing}
                            onClick={() =>
                                runAction(
                                    "cancel",
                                    "Cancel transfer?",
                                    isInTransit
                                        ? "Stock will be restored to the source store."
                                        : "The draft will be cancelled."
                                )
                            }
                        >
                            Cancel Transfer
                        </Button>
                    )}
                </Box>
            </Box>

            {flash?.success && (
                <Alert severity="success" sx={{ mb: 2 }}>
                    {flash.success}
                </Alert>
            )}

            <Paper elevation={1} sx={{ p: 2, mb: 2 }}>
                <Grid container spacing={2}>
                    <Grid size={{ xs: 12, md: 6 }}>
                        <Typography variant="caption" color="text.secondary">
                            From store
                        </Typography>
                        <Typography variant="body1" sx={{ fontWeight: 600 }}>
                            {transfer.from_store?.name || "—"}
                        </Typography>
                    </Grid>
                    <Grid size={{ xs: 12, md: 6 }}>
                        <Typography variant="caption" color="text.secondary">
                            To store
                        </Typography>
                        <Typography variant="body1" sx={{ fontWeight: 600 }}>
                            {transfer.to_store?.name || "—"}
                        </Typography>
                    </Grid>
                    <Grid size={{ xs: 12, sm: 4 }}>
                        <Typography variant="caption" color="text.secondary">
                            Transfer date
                        </Typography>
                        <Typography variant="body2">
                            {transfer.transfer_date
                                ? dayjs(transfer.transfer_date).format("DD MMM YYYY")
                                : "—"}
                        </Typography>
                    </Grid>
                    <Grid size={{ xs: 12, sm: 4 }}>
                        <Typography variant="caption" color="text.secondary">
                            Created by
                        </Typography>
                        <Typography variant="body2">
                            {transfer.creator?.name || "—"}, {formatDateTime(transfer.created_at)}
                        </Typography>
                    </Grid>
                    <Grid size={{ xs: 12, sm: 4 }}>
                        <Typography variant="caption" color="text.secondary">
                            Total quantity
                        </Typography>
                        <Typography variant="body2">{formatQty(totalQuantity)}</Typography>
                    </Grid>
                    {transfer.note && (
                        <Grid size={12}>
                            <Typography variant="caption" color="text.secondary">
                                Note
                            </Typography>
                            <Typography variant="body2" sx={{ whiteSpace: "pre-line" }}>
                                {transfer.note}
                            </Typography>
                        </Grid>
                    )}
                </Grid>
            </Paper>

            <Paper elevation={1} sx={{ mb: 2 }}>
                <TableContainer>
                    <Table size="small" aria-label="Transfer items">
                        <TableHead>
                            <TableRow>
                                <TableCell sx={{ fontWeight: 700 }}>Product</TableCell>
                                <TableCell sx={{ fontWeight: 700 }}>Batch</TableCell>
                                <TableCell align="right" sx={{ fontWeight: 700 }}>Quantity</TableCell>
                                <TableCell sx={{ fontWeight: 700 }}>Unit</TableCell>
                                <TableCell align="right" sx={{ fontWeight: 700 }}>Unit cost</TableCell>
                                <TableCell align="right" sx={{ fontWeight: 700 }}>Line cost</TableCell>
                            </TableRow>
                        </TableHead>
                        <TableBody>
                            {(transfer.items || []).map((item) => (
                                <TableRow key={item.id} hover>
                                    <TableCell>{item.product_name}</TableCell>
                                    <TableCell>{item.batch_number || "—"}</TableCell>
                                    <TableCell align="right">{formatQty(item.quantity)}</TableCell>
                                    <TableCell>{item.unit || item.unit_type?.code || "—"}</TableCell>
                                    <TableCell align="right">
                                        {formatCurrency(item.unit_cost, false)}
                                    </TableCell>
                                    <TableCell align="right">
                                        {formatCurrency(
                                            Number(item.quantity || 0) * Number(item.unit_cost || 0),
                                            false
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </TableContainer>
            </Paper>

            <Paper elevation={1} sx={{ p: 2 }}>
                <Typography variant="subtitle1" sx={{ fontWeight: 600, mb: 1.5, display: "flex", alignItems: "center", gap: 1 }}>
                    <IconTruckDelivery size={18} stroke={1.8} />
                    Timeline
                </Typography>
                <Box sx={{ display: "flex", flexDirection: "column", gap: 1 }}>
                    <Typography variant="body2">
                        Created: {formatDateTime(transfer.created_at)}
                        {transfer.creator?.name ? ` by ${transfer.creator.name}` : ""}
                    </Typography>
                    {transfer.dispatched_at && (
                        <Typography variant="body2">
                            Dispatched: {formatDateTime(transfer.dispatched_at)}
                            {transfer.dispatcher?.name ? ` by ${transfer.dispatcher.name}` : ""}
                        </Typography>
                    )}
                    {transfer.received_at && (
                        <Typography variant="body2">
                            Received: {formatDateTime(transfer.received_at)}
                            {transfer.receiver?.name ? ` by ${transfer.receiver.name}` : ""}
                        </Typography>
                    )}
                    {transfer.cancelled_at && (
                        <Typography variant="body2">
                            Cancelled: {formatDateTime(transfer.cancelled_at)}
                            {transfer.canceller?.name ? ` by ${transfer.canceller.name}` : ""}
                        </Typography>
                    )}
                </Box>
            </Paper>
        </AuthenticatedLayout>
    );
}
