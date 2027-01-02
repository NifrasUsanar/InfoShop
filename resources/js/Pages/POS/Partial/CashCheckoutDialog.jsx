import React from "react";
import Button from "@mui/material/Button";
import Dialog from "@mui/material/Dialog";
import DialogActions from "@mui/material/DialogActions";
import DialogContent from "@mui/material/DialogContent";
import DialogTitle from "@mui/material/DialogTitle";
import { IconCash, IconPercentage, IconX } from "@tabler/icons-react";
import { Box, Grid, IconButton, TextField, FormControlLabel, Checkbox, Divider, Typography } from "@mui/material";

import PrintReceiptModal from "@/Components/PrintReceiptModal";

import InputAdornment from '@mui/material/InputAdornment';
import { router } from '@inertiajs/react';
import axios from "axios";
import Swal from "sweetalert2";
import { usePage } from "@inertiajs/react";
import { useState, useEffect, useContext } from 'react';

import { useSales as useCart } from '@/Context/SalesContext';
import { SharedContext } from "@/Context/SharedContext";
import { useCurrencyFormatter, toNumeric } from "@/lib/currencyFormatter";
import { useCurrencyStore } from "@/stores/currencyStore";
import LoyaltyRedeemField from "@/Components/LoyaltyRedeemField";
import CustomFields, {
    customFieldValues,
    useCustomFields,
} from "@/Components/CustomFields";
import { hasOpenDialog, isPosShortcut, POS_SHORTCUTS } from "../posShortcuts";

export default function CashCheckoutDialog({ disabled }) {
    const formatCurrency = useCurrencyFormatter();
    const currencySymbol = useCurrencyStore((state) => state.settings.currency_symbol);
    const return_sale = usePage().props.return_sale;
    const return_sale_id = usePage().props.sale_id;
    const edit_sale = usePage().props.edit_sale;
    const edit_sale_id = usePage().props.sale_id;
    const sale_data = usePage().props.sale_data;
    const saleCustomFields = useCustomFields("sale");
    const paymentMethods = usePage().props.paymentMethods ?? [];
    const cashMethod =
        paymentMethods.find((method) => method.behavior === "cash") || null;
    const cashMethodKey = cashMethod?.key || "Cash";
    const cashLabel = (cashMethod?.name || "Cash").toUpperCase();

    const { cartState, cartTotal, totalProfit, emptyCart, charges, totalChargeAmount, finalTotal, discount, setDiscount: setContextDiscount, calculateChargesWithDiscount } = useCart();
    const { selectedCustomer, saleDate, saleTime } = useContext(SharedContext);
    const [loading, setLoading] = useState(false);

    const [showPrintModal, setShowPrintModal] = useState(false);
    const [receiptData, setReceiptData] = useState(null);
    const autoOpenPrintSetting = usePage().props.settings?.auto_open_print_dialog ?? '1';
    const [openPrintDialog, setOpenPrintDialog] = useState(autoOpenPrintSetting === '1');

    const loyaltySettings = usePage().props.loyalty ?? { enabled: false };
    const [amountReceived, setAmountReceived] = useState(0);
    const [recalculatedCharges, setRecalculatedCharges] = useState(totalChargeAmount);
    const [loyaltyPointsRedeemed, setLoyaltyPointsRedeemed] = useState(0);
    const [loyaltyDiscount, setLoyaltyDiscount] = useState(0);
    const isMobile = window.innerWidth < 768;
    const isRefund = return_sale || cartTotal < 0;

    // Calculate reactive final total with bill discount, charges and loyalty redemption.
    // A return keeps its negative total so the refund amount and REFUND action stay usable.
    const payableBeforeLoyalty = (cartTotal - discount) + recalculatedCharges;
    const rawFinalTotal = payableBeforeLoyalty - loyaltyDiscount;
    const reactiveFinalTotal = isRefund ? rawFinalTotal : Math.max(0, rawFinalTotal);
    const loyaltyEligible = !return_sale && !edit_sale && cartTotal > 0;
    const loyaltyMin = Number(loyaltySettings?.min_points_for_redeem || 0);
    const loyaltyValid = loyaltyPointsRedeemed === 0 || loyaltyPointsRedeemed >= loyaltyMin;

    const handleLoyaltyChange = (points, discountAmount) => {
        setLoyaltyPointsRedeemed(points);
        setLoyaltyDiscount(discountAmount);
    };

    // Initialize recalculated charges when dialog opens or when charges/cartTotal/discount change
    useEffect(() => {
        setRecalculatedCharges(calculateChargesWithDiscount(discount));
    }, [charges, cartTotal, discount]);

    const handleDiscountChange = (event) => {
        const inputDiscount = event.target.value;
        const newDiscount = inputDiscount !== "" ? parseFloat(inputDiscount) : 0;
        setContextDiscount(newDiscount);

        const recalculatedChargeAmount = calculateChargesWithDiscount(newDiscount);
        setRecalculatedCharges(recalculatedChargeAmount);
    };

    const [open, setOpen] = React.useState(false);

    const handleClickOpen = () => {
        setContextDiscount(0);
        setLoyaltyPointsRedeemed(0);
        setLoyaltyDiscount(0);
        setOpen(true);
    };

    const handleClose = () => {
        setAmountReceived(0)
        setContextDiscount(0)
        setLoyaltyPointsRedeemed(0);
        setLoyaltyDiscount(0);
        setOpen(false);
    };

    useEffect(() => {
        const handleShortcut = (event) => {
            if (!isPosShortcut(event, POS_SHORTCUTS.cash)) return;
            event.preventDefault();
            if (disabled || !cashMethod || open || hasOpenDialog()) return;
            handleClickOpen();
        };

        window.addEventListener('keydown', handleShortcut);
        return () => window.removeEventListener('keydown', handleShortcut);
    }, [disabled, cashMethod, open]);

    const handleSubmit = (event) => {
        event.preventDefault();
        if (loading) return;
        setLoading(true);

        const formData = new FormData(event.currentTarget);
        const formJson = Object.fromEntries(formData.entries());

        // Sanitize numeric fields
        formJson.amount_received = toNumeric(formJson.amount_received);
        formJson.discount = toNumeric(formJson.discount);
        formJson.loyalty_points_redeemed = toNumeric(loyaltyPointsRedeemed);
        formJson.loyalty_discount = toNumeric(loyaltyDiscount);
        formJson.net_total = toNumeric(reactiveFinalTotal);
        formJson.change_amount = toNumeric(amountReceived - reactiveFinalTotal);

        formJson.cartItems = cartState.map(item => ({
            ...item,
            price: toNumeric(item.price),
            quantity: toNumeric(item.quantity),
            discount: toNumeric(item.discount || 0)
        }));
        formJson.charges = charges.map(c => ({
            ...c,
            rate_value: toNumeric(c.rate_value)
        }));
        formJson.profit_amount = totalProfit - discount - loyaltyDiscount; // total profit includes bill discount and loyalty redemption also
        formJson.sale_date = saleDate;
        formJson.sale_time = saleTime;
        formJson.payment_method = cashMethodKey
        formJson.contact_id = selectedCustomer.id
        formJson.return_sale = return_sale;
        formJson.return_sale_id = return_sale_id;
        formJson.edit_sale_id = edit_sale_id;
        formJson.edit_sale = edit_sale;

        axios.post('/pos/checkout', formJson)
            .then((resp) => {
                Swal.fire({
                    title: "Success!",
                    text: resp.data.message,
                    icon: "success",
                    showConfirmButton: false,
                    timer: 2000,
                    timerProgressBar: true,
                });
                emptyCart() //Clear the cart from the Context API
                setAmountReceived(0)
                setContextDiscount(0)
                setLoyaltyPointsRedeemed(0)
                setLoyaltyDiscount(0)
                if (openPrintDialog && resp.data.receipt) {
                    setReceiptData(resp.data.receipt);
                    setShowPrintModal(true);
                } else {
                    router.visit('/receipt/' + resp.data.sale_id)
                }
                axios.get('/sale-notification/' + resp.data.sale_id)
                    .then((resp) => {
                        console.log("Notification sent successfully:", resp.data.success);
                    })
                    .catch((error) => {
                        console.error("Failed to send notification:", error.response.data.error);
                    });
                setOpen(false)
            })
            .catch((error) => {
                // console.error("Submission failed with errors:", error);
                Swal.fire({
                    title: "Failed!",
                    text:
                        error?.response?.data?.error ||
                        error?.response?.data?.message ||
                        "Checkout failed.",
                    icon: "error",
                    showConfirmButton: true,
                });
                console.log(error);
            }).finally(() => {
                setLoading(false); // Reset submitting state
            });
    };

    const discountPercentage = () => {
        if (discount < 0 || discount > 100) {
            alert("Discount must be between 0 and 100");
            return;
        }
        const discountAmount = (cartTotal * discount) / 100;
        setContextDiscount(discountAmount);

        const recalculatedChargeAmount = calculateChargesWithDiscount(discountAmount);
        setRecalculatedCharges(recalculatedChargeAmount);
    }

    return (
        <Grid size={12}>
            <Button
                variant="contained"
                color="success"
                sx={{ paddingY: "15px", flexGrow: "1" }}
                size="large"
                endIcon={<IconCash size={20} stroke={1.8} />}
                onClick={handleClickOpen}
                disabled={disabled || !cashMethod}
                aria-keyshortcuts={POS_SHORTCUTS.cash}
                fullWidth
            >
                {reactiveFinalTotal < 0
                    ? `REFUND ${formatCurrency(Math.abs(reactiveFinalTotal))} (${POS_SHORTCUTS.cash})`
                    : `${cashLabel} ${formatCurrency(reactiveFinalTotal)} (${POS_SHORTCUTS.cash})`}
            </Button>
            <Dialog
                fullWidth={true}
                maxWidth={"sm"}
                open={open}
                onClose={handleClose}
                aria-labelledby="alert-dialog-title"
                slotProps={{
                    paper: {
                        component: 'form',
                        onSubmit: handleSubmit,
                    }
                }}
                fullScreen={isMobile}
            >
                <DialogTitle id="alert-dialog-title">
                    {"Cash Checkout"}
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
                    <IconX size={20} stroke={1.8} />
                </IconButton>
                <DialogContent>
                    {cashMethod?.requires_reference && (
                        <TextField
                            fullWidth
                            required
                            name="reference"
                            label={cashMethod.reference_label || "Reference"}
                            sx={{ mb: 2 }}
                        />
                    )}
                    <TextField
                        id="txtAmount"
                        fullWidth
                        autoFocus
                        variant="outlined"
                        label={cartTotal < 0 ? 'Refund' : 'Amount Received'}
                        type="number"
                        name="amount_received"
                        onFocus={event => {
                            event.target.select();
                        }}

                        onChange={(event) => {
                            const value = event.target.value;

                            const numericValue = parseFloat(value); // Convert to number
                            setAmountReceived(
                                return_sale && numericValue > 0 ? -numericValue : numericValue
                            );
                        }}

                        sx={{ input: { textAlign: "center", fontSize: '2rem' }, }}
                        value={amountReceived}
                        slotProps={{
                            input: {
                                style: { textAlign: 'center' },
                                placeholder: cartTotal < 0 ? 'Refund Amount' : 'Amount Received',
                                startAdornment: <InputAdornment position="start">{currencySymbol}</InputAdornment>,
                            },
                        }}
                    />

                    <TextField
                        fullWidth
                        id="txtDiscount"
                        // label="Discount"
                        type="number"
                        name="discount"
                        label="Discount"
                        variant="outlined"
                        value={discount}
                        sx={{ mt: "1.5rem", mb: "2rem", input: { textAlign: "center", fontSize: '2rem' }, }}
                        onChange={handleDiscountChange}
                        onFocus={event => {
                            event.target.select();
                        }}
                        slotProps={{
                            inputLabel: {
                                shrink: true,
                            },
                            input: {
                                startAdornment: <InputAdornment position="start">{currencySymbol}</InputAdornment>,
                                endAdornment: (
                                    <InputAdornment position="start">
                                        <IconButton color="primary" onClick={discountPercentage}>
                                            <IconPercentage size={24} stroke={1.8} />
                                        </IconButton>
                                    </InputAdornment>
                                ),
                            }
                        }}
                    />

                    {loyaltyEligible && (
                        <LoyaltyRedeemField
                            contact={selectedCustomer}
                            settings={loyaltySettings}
                            points={loyaltyPointsRedeemed}
                            maxAmount={payableBeforeLoyalty}
                            onChange={handleLoyaltyChange}
                        />
                    )}

                    <Grid container spacing={{ xs: 2, md: 1 }} mt={3}>
                        <Grid size={{ xs: 12, sm: 6 }}>
                            {/* Net total (after discount + recalculated charges) */}
                            <TextField
                                fullWidth
                                label="Payable Amount"
                                variant="outlined"
                                name="net_total"
                                value={formatCurrency(reactiveFinalTotal, false)}
                                sx={{input: { textAlign: "center", fontSize: '2rem' }, }}
                                slotProps={{
                                    input: {
                                        readOnly: true,
                                        style: { textAlign: 'center' },
                                        startAdornment: <InputAdornment position="start">{currencySymbol}</InputAdornment>,
                                    },
                                }}
                            />
                        </Grid>
                        <Grid size={{ xs: 12, sm:6}}>
                            <TextField
                                id="txtChange"
                                fullWidth
                                label="Change"
                                variant="outlined"
                                name="change_amount"
                                sx={{input: { textAlign: "center", fontSize: '2rem' } }}
                                value={formatCurrency(amountReceived - reactiveFinalTotal, false)}
                                slotProps={{
                                    input: {
                                        readOnly: true,
                                        startAdornment: <InputAdornment position="start">{currencySymbol}</InputAdornment>,
                                    },
                                }}
                            />
                        </Grid>
                    </Grid>

                    <TextField
                        fullWidth
                        variant="outlined"
                        label={'Note'}
                        name="note"
                        multiline
                        sx={{ mt: '2rem', }}
                    />

                    {saleCustomFields.length > 0 && (
                        <Box sx={{ mt: 2 }}>
                            <Divider sx={{ mb: 2 }} />
                            <Typography variant="subtitle2" sx={{ mb: 1.5 }}>
                                Additional Information
                            </Typography>
                            <CustomFields
                                key={`cash-${sale_data?.id ?? "new"}`}
                                entity="sale"
                                values={customFieldValues(sale_data?.meta_data)}
                                columns={1}
                            />
                        </Box>
                    )}

                    <Grid container size={12} sx={{ mt: "2rem", mb: "1rem" }}>
                        <FormControlLabel
                            control={
                                <Checkbox
                                    checked={openPrintDialog}
                                    onChange={(e) => setOpenPrintDialog(e.target.checked)}
                                    name="open_print_dialog"
                                />
                            }
                            label="Open Print Dialog"
                        />
                    </Grid>

                </DialogContent>
                <DialogActions>
                    <Button
                        variant="contained"
                        fullWidth
                        sx={{ paddingY: "15px", fontSize: "1.5rem" }}
                        type="submit"
                        // onClick={handleClose}
                        disabled={
                            !amountReceived ||
                            !loyaltyValid ||
                            (cartTotal < 0 && amountReceived === 0) ||
                            (cartTotal < 0 && amountReceived != reactiveFinalTotal) ||
                            (cartTotal >= 0 && (amountReceived - reactiveFinalTotal) < 0) ||
                            loading

                        }
                    >
                        {loading ? 'Loading...' : cartTotal < 0 ? 'REFUND' : 'PAY'}
                    </Button>
                </DialogActions>
            </Dialog>
            <PrintReceiptModal
                open={showPrintModal}
                onClose={() => {
                    setShowPrintModal(false);
                    setReceiptData(null);
                }}
                receiptData={receiptData}
            />
        </Grid>
    );
}
