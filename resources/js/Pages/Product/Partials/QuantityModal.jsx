import React, { useEffect, useState } from "react";
import {
    Alert,
    Autocomplete,
    Box,
    Button,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    Grid,
    IconButton,
    MenuItem,
    TextField,
    ToggleButton,
    ToggleButtonGroup,
    Typography,
} from "@mui/material";
import {
    IconMinus,
    IconPackage,
    IconPlus,
    IconX,
} from "@tabler/icons-react";
import axios from "axios";
import Swal from "sweetalert2";
import { usePage } from "@inertiajs/react";

const reasonOptions = [
    "Stock Entry",
    "Purchase",
    "Damaged",
    "Theft",
    "Expense",
    "Return",
    "Donation",
    "Sample",
    "Promotion",
    "Write-Off",
    "Expired",
    "Lost",
    "Transfer Out",
    "Transfer In",
    "Production",
    "Consumption",
    "Adjustment",
    "Vendor Return",
    "Customer Return",
    "Internal Use",
    "Audit Correction",
    "Seasonal Adjustment",
    "Overstock Reduction",
    "Understock Adjustment",
    "Quality Control Reject",
    "Repair",
    "Replacement",
    "Disposal",
    "Reconciliation",
    "Miscellaneous",
];

function formatQty(value) {
    const rounded = Math.round(Number(value) * 100) / 100;
    if (!Number.isFinite(rounded)) return "0";
    return Number.isInteger(rounded)
        ? String(rounded)
        : rounded.toFixed(2).replace(/\.?0+$/, "");
}

export default function QuantityModal({
    modalOpen,
    setModalOpen,
    selectedStock,
    refreshProducts,
    stores = [],
}) {
    const auth = usePage().props.auth.user;
    const [mode, setMode] = useState("add");
    const [quantity, setQuantity] = useState("");
    const [reason, setReason] = useState("");
    const [storeId, setStoreId] = useState("");
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);

    const currentQuantity = Number(selectedStock?.quantity ?? 0);

    useEffect(() => {
        if (!modalOpen) return;
        setMode("add");
        setQuantity("");
        setReason("");
        setError(null);
        setStoreId(
            selectedStock?.store_id ?? auth.store_id ?? stores?.[0]?.id ?? ""
        );
    }, [modalOpen, selectedStock]);

    const numericQuantity = Number(quantity);
    const isValidQuantity =
        quantity !== "" && Number.isFinite(numericQuantity) && numericQuantity > 0;
    const signedQuantity = isValidQuantity
        ? mode === "remove"
            ? -Math.abs(numericQuantity)
            : Math.abs(numericQuantity)
        : 0;
    const resultingQuantity = currentQuantity + signedQuantity;
    const willMakeNegative = isValidQuantity && resultingQuantity < 0;

    const handleClose = () => {
        if (loading) return;
        setModalOpen(false);
    };

    const handleSubmit = async (event) => {
        event.preventDefault();
        if (
            loading ||
            !isValidQuantity ||
            !reason.trim() ||
            !selectedStock?.batch_id ||
            storeId === ""
        ) {
            return;
        }

        setLoading(true);
        setError(null);

        try {
            const response = await axios.post("/quantity/store", {
                batch_id: selectedStock.batch_id,
                stock_id: selectedStock.stock_id ?? null,
                quantity: signedQuantity,
                reason: reason.trim(),
                store_id: storeId,
            });

            refreshProducts();
            handleClose();
            Swal.fire({
                title: "Saved",
                text:
                    response.data.message ||
                    "Quantity adjustment saved.",
                icon: "success",
                position: "bottom-end",
                showConfirmButton: false,
                timer: 1800,
                timerProgressBar: true,
            });
        } catch (submitError) {
            const data = submitError?.response?.data;
            const message = data?.errors
                ? Object.values(data.errors).flat().join(" | ")
                : data?.error || data?.message || "Could not save the adjustment.";
            setError(message);
            console.error("Quantity adjustment failed:", submitError);
        } finally {
            setLoading(false);
        }
    };

    return (
        <Dialog
            fullWidth
            fullScreen={window.innerWidth < 768}
            maxWidth="sm"
            open={modalOpen}
            onClose={handleClose}
            aria-labelledby="quantity-adjustment-title"
            slotProps={{
                paper: {
                    component: "form",
                    onSubmit: handleSubmit,
                },
            }}
        >
            <DialogTitle
                id="quantity-adjustment-title"
                sx={{ alignItems: "center", display: "flex", gap: 1 }}
            >
                <Box
                    component="span"
                    sx={{ display: "inline-flex", color: "primary.main" }}
                >
                    <IconPackage size={22} stroke={1.8} />
                </Box>
                <Typography component="span" variant="h6" fontWeight={600}>
                    Quantity adjustment
                </Typography>
            </DialogTitle>
            <IconButton
                aria-label="Close quantity adjustment"
                onClick={handleClose}
                disabled={loading}
                sx={(theme) => ({
                    position: "absolute",
                    right: 8,
                    top: 8,
                    color: theme.palette.grey[500],
                })}
            >
                <IconX size={22} stroke={1.8} />
            </IconButton>

            <DialogContent sx={{ padding: 2 }}>
                {error && (
                    <Alert severity="error" sx={{ mb: 2 }}>
                        {error}
                    </Alert>
                )}

                <Grid container spacing={2}>
                    <Grid size={12}>
                        <Box
                            sx={{
                                pb: 1.5,
                                borderBottom: "1px solid",
                                borderColor: "divider",
                            }}
                        >
                            <Box
                                sx={{
                                    display: "grid",
                                    gridTemplateColumns: "1fr 1fr",
                                    gap: 2,
                                }}
                            >
                                <Box>
                                    <Typography variant="caption" color="text.secondary">
                                        Current stock
                                    </Typography>
                                    <Typography
                                        variant="h6"
                                        fontWeight={600}
                                        sx={{
                                            mt: 0.25,
                                            fontVariantNumeric: "tabular-nums",
                                        }}
                                    >
                                        {formatQty(currentQuantity)}
                                    </Typography>
                                </Box>
                                <Box>
                                    <Typography variant="caption" color="text.secondary">
                                        New stock
                                    </Typography>
                                    <Typography
                                        variant="h6"
                                        fontWeight={600}
                                        aria-live="polite"
                                        aria-atomic="true"
                                        sx={{
                                            mt: 0.25,
                                            fontVariantNumeric: "tabular-nums",
                                            color: !isValidQuantity
                                                ? "text.secondary"
                                                : resultingQuantity < 0
                                                    ? "error.main"
                                                    : resultingQuantity > currentQuantity
                                                        ? "success.main"
                                                        : "text.primary",
                                        }}
                                    >
                                        {isValidQuantity
                                            ? formatQty(resultingQuantity)
                                            : "-"}
                                    </Typography>
                                </Box>
                            </Box>
                        </Box>
                    </Grid>

                    <Grid size={12}>
                        <ToggleButtonGroup
                            fullWidth
                            exclusive
                            size="small"
                            aria-label="Adjustment direction"
                            value={mode}
                            onChange={(event, value) => {
                                if (value) {
                                    setMode(value);
                                    setError(null);
                                }
                            }}
                            sx={{
                                "& .MuiToggleButton-root": {
                                    textTransform: "none",
                                    fontWeight: 600,
                                    gap: 0.75,
                                    py: 0.875,
                                },
                            }}
                        >
                            <ToggleButton
                                value="add"
                                aria-label="Add quantity"
                                sx={{
                                    "&.Mui-selected": {
                                        backgroundColor: "primary.main",
                                        color: "primary.contrastText",
                                        "&:hover": {
                                            backgroundColor: "primary.dark",
                                        },
                                    },
                                }}
                            >
                                <IconPlus size={17} stroke={1.9} />
                                <span>
                                    Add
                                    <Box
                                        component="span"
                                        sx={{
                                            display: { xs: "none", sm: "inline" },
                                        }}
                                    >
                                        {" "}quantity
                                    </Box>
                                </span>
                            </ToggleButton>
                            <ToggleButton
                                value="remove"
                                aria-label="Remove quantity"
                                sx={{
                                    "&.Mui-selected": {
                                        backgroundColor: "error.main",
                                        color: "error.contrastText",
                                        "&:hover": {
                                            backgroundColor: "error.dark",
                                        },
                                    },
                                }}
                            >
                                <IconMinus size={17} stroke={1.9} />
                                <span>
                                    Remove
                                    <Box
                                        component="span"
                                        sx={{
                                            display: { xs: "none", sm: "inline" },
                                        }}
                                    >
                                        {" "}quantity
                                    </Box>
                                </span>
                            </ToggleButton>
                        </ToggleButtonGroup>
                    </Grid>

                    {willMakeNegative && (
                        <Grid size={12}>
                            <Alert severity="warning" sx={{ py: 0.5 }}>
                                This adjustment will make stock negative.
                            </Alert>
                        </Grid>
                    )}

                    <Grid size={{ xs: 12, sm: 6 }}>
                        <TextField
                            autoFocus
                            required
                            fullWidth
                            type="number"
                            name="quantity"
                            label="Quantity"
                            value={quantity}
                            onChange={(event) => {
                                const value = event.target.value;
                                const numeric = Number(value);
                                if (
                                    value !== "" &&
                                    Number.isFinite(numeric) &&
                                    numeric < 0
                                ) {
                                    setMode("remove");
                                    setQuantity(String(Math.abs(numeric)));
                                } else {
                                    setQuantity(value);
                                }
                                setError(null);
                            }}
                            onFocus={(event) => event.target.select()}
                            slotProps={{
                                inputLabel: { shrink: true },
                                htmlInput: { min: 0.01, step: "0.01" },
                            }}
                            sx={{
                                "& input": {
                                    fontVariantNumeric: "tabular-nums",
                                },
                            }}
                        />
                    </Grid>

                    <Grid size={{ xs: 12, sm: 6 }}>
                        <TextField
                            select
                            fullWidth
                            required
                            label="Store"
                            value={storeId}
                            onChange={(event) => {
                                setStoreId(event.target.value);
                                setError(null);
                            }}
                        >
                            {stores.map((store) => (
                                <MenuItem key={store.id} value={store.id}>
                                    {store.name}
                                </MenuItem>
                            ))}
                        </TextField>
                    </Grid>

                    <Grid size={12}>
                        <Autocomplete
                            freeSolo
                            options={reasonOptions}
                            value={reason}
                            onChange={(event, newValue) => {
                                setReason(newValue || "");
                                setError(null);
                            }}
                            onInputChange={(event, newValue, changeReason) => {
                                if (changeReason === "input" || changeReason === "clear") {
                                    setReason(newValue);
                                    setError(null);
                                }
                            }}
                            renderInput={(params) => (
                                <TextField
                                    {...params}
                                    required
                                    fullWidth
                                    label="Reason"
                                    placeholder="Select or type"
                                />
                            )}
                        />
                    </Grid>
                </Grid>
            </DialogContent>

            <DialogActions>
                <Button
                    variant="contained"
                    fullWidth
                    sx={{ paddingY: "10px", fontSize: "1.1rem" }}
                    type="submit"
                    color={mode === "remove" ? "error" : "primary"}
                    disabled={
                        loading ||
                        !isValidQuantity ||
                        !reason.trim() ||
                        storeId === ""
                    }
                >
                    {loading
                        ? "Saving..."
                        : mode === "remove"
                            ? "Remove quantity"
                            : "Add quantity"}
                </Button>
            </DialogActions>
        </Dialog>
    );
}
