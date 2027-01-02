import React, { useState, useEffect } from "react";
import Dialog from "@mui/material/Dialog";
import DialogContent from "@mui/material/DialogContent";
import DialogTitle from "@mui/material/DialogTitle";
import ListItemText from "@mui/material/ListItemText";
import ListItemButton from "@mui/material/ListItemButton";
import {
    Alert,
    Box,
    IconButton,
    Stack,
    Typography,
} from "@mui/material";
import { IconTrash, IconX } from "@tabler/icons-react";
import axios from "axios";
import dayjs from "dayjs";
import { useSales as useCart } from "@/Context/SalesContext";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";

export default function HeldItemsModal({ modalOpen, setModalOpen }) {
    const { setHeldCartToCart } = useCart();
    const formatCurrency = useCurrencyFormatter();
    const [heldCarts, setHeldCarts] = useState([]);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);

    const retrieveHeldCarts = async () => {
        setLoading(true);
        setError(null);
        try {
            const response = await axios.get("/pos/held-carts");
            setHeldCarts(response.data?.data ?? []);
        } catch (err) {
            setError(err?.response?.data?.message || "Could not load held carts.");
        } finally {
            setLoading(false);
        }
    };

    const handleClose = () => {
        setModalOpen(false);
    };

    const handleLoadHeldCart = async (cart) => {
        try {
            const response = await axios.post(`/pos/held-carts/${cart.id}/resume`);
            setHeldCartToCart({
                items: response.data?.items ?? [],
                charges: response.data?.charges ?? [],
                discount: response.data?.discount ?? 0,
            });
            await retrieveHeldCarts();
            handleClose();
        } catch (err) {
            setError(err?.response?.data?.message || "Could not load the held cart.");
        }
    };

    const handleRemoveHeldCart = async (cart) => {
        try {
            await axios.delete(`/pos/held-carts/${cart.id}`);
            await retrieveHeldCarts();
        } catch (err) {
            setError(err?.response?.data?.message || "Could not remove the held cart.");
        }
    };

    useEffect(() => {
        if (modalOpen) {
            retrieveHeldCarts();
        }
    }, [modalOpen]);

    return (
        <Dialog
            fullWidth={true}
            maxWidth={"sm"}
            open={modalOpen}
            onClose={handleClose}
            aria-labelledby="held-items-title"
        >
            <DialogTitle id="held-items-title">Held Items</DialogTitle>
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
                <IconX size={20} stroke={1.8} />
            </IconButton>
            <DialogContent>
                {error && (
                    <Alert severity="error" sx={{ mb: 2 }} onClose={() => setError(null)}>
                        {error}
                    </Alert>
                )}
                {loading ? (
                    <Typography variant="body2" color="text.secondary" sx={{ py: 3, textAlign: "center" }}>
                        Loading held carts...
                    </Typography>
                ) : heldCarts.length === 0 ? (
                    <Typography variant="body2" color="text.secondary" sx={{ py: 3, textAlign: "center" }}>
                        No held carts for this store.
                    </Typography>
                ) : (
                    <Stack spacing={1}>
                        {heldCarts.map((cart) => (
                            <Box
                                key={cart.id}
                                sx={{
                                    display: "flex",
                                    alignItems: "center",
                                    gap: 1,
                                    border: 1,
                                    borderColor: "divider",
                                    borderRadius: 1.5,
                                    pr: 1,
                                }}
                            >
                                <ListItemButton onClick={() => handleLoadHeldCart(cart)} sx={{ flex: 1, py: 1.5 }}>
                                    <ListItemText
                                        primary={
                                            <Stack direction="row" spacing={1} alignItems="center" useFlexGap flexWrap="wrap">
                                                <strong>{cart.customer_name || cart.label || `Held cart #${cart.id}`}</strong>
                                                <Typography variant="caption" color="text.secondary">
                                                    {dayjs(cart.created_at).format("DD MMM YYYY, h:mm A")}
                                                </Typography>
                                            </Stack>
                                        }
                                        secondary={
                                            <>
                                                {cart.item_count} {cart.item_count === 1 ? "item" : "items"} ·{" "}
                                                {formatCurrency(cart.total)}
                                                {cart.deposit > 0 ? ` · Deposit ${formatCurrency(cart.deposit)}` : ""}
                                                {cart.cashier ? ` · Held by ${cart.cashier}` : ""}
                                                {cart.note ? ` · ${cart.note}` : ""}
                                            </>
                                        }
                                    />
                                </ListItemButton>
                                <IconButton
                                    aria-label={`Remove held cart ${cart.id}`}
                                    onClick={() => handleRemoveHeldCart(cart)}
                                    size="small"
                                    color="error"
                                >
                                    <IconTrash size={18} stroke={1.8} />
                                </IconButton>
                            </Box>
                        ))}
                    </Stack>
                )}
            </DialogContent>
        </Dialog>
    );
}
