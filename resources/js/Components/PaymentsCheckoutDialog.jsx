import Button from "@mui/material/Button";
import Dialog from "@mui/material/Dialog";
import DialogActions from "@mui/material/DialogActions";
import DialogContent from "@mui/material/DialogContent";
import DialogTitle from "@mui/material/DialogTitle";
import {
    Box,
    IconButton,
    TextField,
    Grid,
    Divider,
    Table, TableBody, TableRow, TableCell,
    FormControlLabel,
    Checkbox,
    Typography,
} from "@mui/material";
import { alpha } from "@mui/material/styles";
import PrintReceiptModal from "@/Components/PrintReceiptModal";

import {
    IconCash,
    IconCirclePause,
    IconCreditCard,
    IconPercentage,
    IconTrash,
    IconX,
} from "@tabler/icons-react";
import InputAdornment from "@mui/material/InputAdornment";
import { router } from "@inertiajs/react";
import axios from "axios";
import Swal from "sweetalert2";
import { usePage } from "@inertiajs/react";
import React, { useState, useEffect, useContext, useMemo } from 'react';
import { useCurrencyFormatter, toNumeric } from "@/lib/currencyFormatter";
import { useCurrencyStore } from "@/stores/currencyStore";
import LoyaltyRedeemField from "@/Components/LoyaltyRedeemField";
import CustomFields, {
    customFieldValues,
    useCustomFields,
} from "@/Components/CustomFields";
import {
    findPaymentMethod,
    paymentMethodIcon,
    paymentMethodLabel,
} from "@/lib/paymentMethods";

export default function PaymentsCheckoutDialog({
    useCart,
    open,
    setOpen,
    selectedContact,
    formData,
    is_sale = false,
}) {
    const formatCurrency = useCurrencyFormatter();
    const currencySymbol = useCurrencyStore((state) => state.settings.currency_symbol);
    const { cartState, cartTotal, emptyCart, totalProfit, charges, totalChargeAmount, finalTotal, discount, setDiscount: setContextDiscount, calculateChargesWithDiscount } = useCart();
    const return_sale = usePage().props.return_sale;
    const return_sale_id = usePage().props.sale_id;
    const edit_sale = usePage().props.edit_sale;
    const edit_sale_id = usePage().props.sale_id;
    const sale_data = usePage().props.sale_data;
    const allPaymentMethods = usePage().props.paymentMethods ?? [];
    const customFieldEntity = is_sale ? "sale" : "purchase";
    const entityCustomFields = useCustomFields(customFieldEntity);
    const walkInCustomer = Number(selectedContact?.id) === 1;

    const posMethods = useMemo(
        () =>
            allPaymentMethods.filter((method) => {
                if (!method.is_active || !method.show_in_pos) return false;
                if (
                    walkInCustomer &&
                    ["credit", "account"].includes(method.behavior)
                ) {
                    return false;
                }
                return true;
            }),
        [allPaymentMethods, walkInCustomer]
    );

    const [loading, setLoading] = useState(false);

    const [showPrintModal, setShowPrintModal] = useState(false);
    const [receiptData, setReceiptData] = useState(null);
    const autoOpenPrintSetting = usePage().props.settings?.auto_open_print_dialog ?? '1';
    const [openPrintDialog, setOpenPrintDialog] = useState(autoOpenPrintSetting === '1');

    const loyaltySettings = usePage().props.loyalty ?? { enabled: false };
    const [amount, setAmount] = useState((finalTotal - discount))
    const [payments, setPayments] = useState([])
    const [reference, setReference] = useState("")
    const [referenceError, setReferenceError] = useState("")
    const [amountReceived, setAmountReceived] = useState(0)
    const [recalculatedCharges, setRecalculatedCharges] = useState(totalChargeAmount)
    const [loyaltyPointsRedeemed, setLoyaltyPointsRedeemed] = useState(0)
    const [loyaltyDiscount, setLoyaltyDiscount] = useState(0)

    const isRefund = return_sale || cartTotal < 0;

    // Calculate reactive final total with bill discount, charges and loyalty redemption.
    // A return keeps its negative total so the refund amount and action stay usable.
    const payableBeforeLoyalty = (cartTotal - discount) + recalculatedCharges;
    const rawFinalTotal = payableBeforeLoyalty - loyaltyDiscount;
    const reactiveFinalTotal = isRefund ? rawFinalTotal : Math.max(0, rawFinalTotal);
    const loyaltyEligible = is_sale && !return_sale && !edit_sale && cartTotal > 0;
    const loyaltyMin = Number(loyaltySettings?.min_points_for_redeem || 0);
    const loyaltyValid = loyaltyPointsRedeemed === 0 || loyaltyPointsRedeemed >= loyaltyMin;

    const handleLoyaltyChange = (points, discountAmount) => {
        setLoyaltyPointsRedeemed(points);
        setLoyaltyDiscount(discountAmount);
    };

    // Initialize recalculated charges when dialog opens or charges/cartTotal/discount change
    useEffect(() => {
        const initialCharges = calculateChargesWithDiscount(discount);
        setRecalculatedCharges(initialCharges);
        const nextTotal = (cartTotal - discount) + initialCharges - loyaltyDiscount;
        setAmount(isRefund ? nextTotal : Math.max(0, nextTotal));
    }, [charges, cartTotal, discount, loyaltyDiscount]);

    const [anchorEl, setAnchorEl] = React.useState(null);
    const openPayment = Boolean(anchorEl);
    const handlePaymentClick = (event) => {
        setAnchorEl(event.currentTarget);
    };
    const handlePaymentClose = () => {
        setAnchorEl(null);
    };

    const handleDiscountChange = (event) => {
        const inputDiscount = event.target.value;
        const newDiscount =
            inputDiscount !== "" ? parseFloat(inputDiscount) : 0;
        setContextDiscount(newDiscount);

        const recalculatedChargeAmount = calculateChargesWithDiscount(newDiscount);
        setRecalculatedCharges(recalculatedChargeAmount);
    };

    const handleClose = () => {
        setPayments([])
        setAmountReceived(0)
        setReference("")
        setReferenceError("")
        setContextDiscount(0)
        setLoyaltyPointsRedeemed(0)
        setLoyaltyDiscount(0)
        setOpen(false);
    };

    useEffect(() => {
        if (open) {
            setContextDiscount(0);
            setLoyaltyPointsRedeemed(0);
            setLoyaltyDiscount(0);
        }
    }, [open])

    useEffect(() => {
        const nextTotal = (cartTotal - discount) + recalculatedCharges - loyaltyDiscount;
        const initialAmount = isRefund ? nextTotal : Math.max(0, nextTotal);
        setAmount(initialAmount);
        setAmountReceived(payments.reduce((sum, payment) => sum + payment.amount, 0));
    }, [])

    useEffect(() => {
        setAmountReceived(payments.reduce((sum, payment) => sum + payment.amount, 0));
    }, [payments])

    const handleSubmit = (event) => {
        event.preventDefault();

        if (loading) return;
        setLoading(true);

        const submittedFormData = new FormData(event.currentTarget);
        let formJson = Object.fromEntries(submittedFormData.entries());

        // Sanitize numeric fields
        formJson.discount = toNumeric(formJson.discount);
        formJson.loyalty_points_redeemed = toNumeric(loyaltyPointsRedeemed);
        formJson.loyalty_discount = toNumeric(loyaltyDiscount);
        formJson.net_total = toNumeric(reactiveFinalTotal);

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
        formJson.contact_id = selectedContact.id;
        formJson.payments = payments.map(p => ({
            ...p,
            amount: toNumeric(p.amount)
        }));
        formJson = { ...formJson, ...formData } //Form data from the POS / Purchase form
        formJson.profit_amount = totalProfit - discount - loyaltyDiscount

        formJson.return_sale = return_sale;
        formJson.return_sale_id = return_sale_id;
        formJson.edit_sale_id = edit_sale_id;
        formJson.edit_sale = edit_sale;

        let url = '/pos/checkout';
        if (!is_sale) { url = "/purchase/store" }
        axios
            .post(url, formJson)
            .then((resp) => {
                Swal.fire({
                    title: "Success!",
                    text: resp.data.message,
                    icon: "success",
                    showConfirmButton: false,
                    timer: 2000,
                    timerProgressBar: true,
                });
                emptyCart(); //Clear the cart from the Context API
                setContextDiscount(0);
                setLoyaltyPointsRedeemed(0);
                setLoyaltyDiscount(0);
                setPayments([])
                if (!is_sale) {
                    router.visit("/purchases");
                } else {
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
                }
                setOpen(false)
            })
            .catch((error) => {
                const message =
                    error?.response?.data?.error ||
                    error?.response?.data?.message ||
                    JSON.stringify(error?.response?.data || {}) ||
                    "Checkout failed.";
                Swal.fire({
                    title: "Failed!",
                    text: message,
                    icon: "error",
                    showConfirmButton: true,
                });
                console.log(error);
            }).finally(() => {
                setLoading(false); // Reset submitting state
            });
    };

    // Function to handle the addition of a payment
    const addPayment = (method) => {
        if (!method) return;

        const trimmedReference = reference.trim();

        if (method.requires_reference && trimmedReference === "") {
            setReferenceError(
                `${method.reference_label || "Reference"} is required for ${method.name}.`
            );
            return;
        }

        const netTotal = reactiveFinalTotal;
        const balance = amountReceived + parseFloat(amount)
        if (netTotal < balance) {
            alert('Payment cannot be exceeded the total amount')
        }
        else if (amount) {
            const newPayment = {
                payment_method: method.key,
                payment_method_name: method.name,
                amount: parseFloat(amount),
                reference: trimmedReference || undefined,
            };
            setPayments([...payments, newPayment]);
            const newBalance = netTotal - balance;
            setAmount(newBalance > 0 ? newBalance : 0);
            setReference("");
            setReferenceError("");
        }
        handlePaymentClose()
    };


    // Function to remove a payment
    const deletePayment = (index) => {
        const newPayments = payments.filter((_, i) => i !== index);
        setPayments(newPayments);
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
        <>
            <Dialog
                fullWidth={true}
                fullScreen={window.innerWidth < 768}
                maxWidth={"sm"}
                open={open}
                onClose={handleClose}
                aria-labelledby="alert-dialog-title"
                slotProps={{
                    paper: {
                        component: "form",
                        onSubmit: handleSubmit,
                    }
                }}
            >
                <DialogTitle id="alert-dialog-title">ADD PAYMENTS</DialogTitle>
                <IconButton
                    aria-label="close"
                    onClick={handleClose}
                    sx={(theme) => ({
                        position: "absolute",
                        right: 8,
                        top: 8,
                        color: theme.palette.grey[600],
                    })}
                >
                    <IconX size={22} stroke={1.8} />
                </IconButton>
                <DialogContent>
                    <Box
                        sx={{
                            display: "grid",
                            gridTemplateColumns: { xs: "1fr", sm: "1fr 1fr" },
                            gap: 2,
                            alignItems: "stretch",
                        }}
                    >
                        <TextField
                            fullWidth
                            type="number"
                            name="discount"
                            label="Discount"
                            variant="outlined"
                            value={discount}
                            onChange={handleDiscountChange}
                            onFocus={(event) => {
                                event.target.select();
                            }}
                            slotProps={{
                                inputLabel: {
                                    shrink: true,
                                },
                                htmlInput: { min: 0, step: "0.01" },
                                input: {
                                    startAdornment: (
                                        <InputAdornment position="start">
                                            {currencySymbol}
                                        </InputAdornment>
                                    ),
                                    endAdornment: (
                                        <InputAdornment position="end">
                                            <IconButton
                                                color="primary"
                                                onClick={discountPercentage}
                                                aria-label="Apply discount as percentage"
                                                size="small"
                                            >
                                                <IconPercentage size={18} stroke={1.8} />
                                            </IconButton>
                                        </InputAdornment>
                                    ),
                                },
                            }}
                        />

                        <Box
                            sx={{
                                display: "flex",
                                alignItems: "center",
                                justifyContent: "space-between",
                                gap: 1.5,
                                height: 56,
                                px: 2,
                                border: 1,
                                borderColor: "primary.light",
                                borderRadius: 1,
                                bgcolor: (theme) => alpha(theme.palette.primary.main, 0.06),
                                minWidth: 0,
                            }}
                        >
                            <Typography
                                variant="body2"
                                color="text.secondary"
                                sx={{ fontWeight: 600, whiteSpace: "nowrap" }}
                            >
                                Total Payable
                            </Typography>
                            <Typography
                                variant="h6"
                                component="div"
                                sx={{
                                    fontWeight: 700,
                                    lineHeight: 1.2,
                                    fontVariantNumeric: "tabular-nums",
                                    color: "primary.main",
                                    whiteSpace: "nowrap",
                                    textAlign: "right",
                                }}
                            >
                                {formatCurrency(reactiveFinalTotal)}
                            </Typography>
                            <input type="hidden" name="net_total" value={reactiveFinalTotal} />
                        </Box>
                    </Box>

                    {loyaltyEligible && (
                        <Box sx={{ mt: 1.5 }}>
                            <LoyaltyRedeemField
                                contact={selectedContact}
                                settings={loyaltySettings}
                                points={loyaltyPointsRedeemed}
                                maxAmount={payableBeforeLoyalty}
                                onChange={handleLoyaltyChange}
                            />
                        </Box>
                    )}

                    <Box sx={{ mt: 2 }}>
                        <TextField
                            autoFocus
                            fullWidth
                            type="number"
                            name="amount"
                            label="Amount"
                            variant="outlined"
                            value={amount}
                            onChange={(e) => setAmount(e.target.value)}
                            onFocus={(event) => {
                                event.target.select();
                            }}
                            sx={{ input: { fontSize: "1.4rem" } }}
                            slotProps={{
                                inputLabel: {
                                    shrink: true,
                                },
                                htmlInput: { min: 0, step: "0.01" },
                                input: {
                                    startAdornment: (
                                        <InputAdornment position="start">
                                            {currencySymbol}
                                        </InputAdornment>
                                    ),
                                },
                            }}
                        />

                        <TextField
                            fullWidth
                            size="small"
                            name="payment_reference"
                            label="Reference (optional)"
                            placeholder="Cheque no., card ref, transaction ID…"
                            value={reference}
                            onChange={(event) => {
                                setReference(event.target.value);
                                if (referenceError) setReferenceError("");
                            }}
                            error={Boolean(referenceError)}
                            helperText={referenceError}
                            sx={{ mt: 1.5 }}
                        />

                        <Box
                            sx={{
                                display: "grid",
                                gridTemplateColumns: {
                                    xs: "repeat(2, minmax(0, 1fr))",
                                    sm: "repeat(3, minmax(0, 1fr))",
                                },
                                gap: 1,
                                mt: 1.5,
                            }}
                        >
                            {posMethods.map((method) => {
                                const Icon = paymentMethodIcon(method, posMethods);
                                const color =
                                    method.color ||
                                    (method.behavior === "cash"
                                        ? "#2e7d32"
                                        : method.behavior === "credit"
                                          ? "#c62828"
                                          : "#1565c0");

                                return (
                                    <Button
                                        key={method.key}
                                        fullWidth
                                        variant="contained"
                                        startIcon={<Icon size={18} stroke={1.8} />}
                                        onClick={() => addPayment(method)}
                                        sx={{
                                            bgcolor: color,
                                            color: "#fff",
                                            "&:hover": { bgcolor: color, filter: "brightness(0.92)" },
                                        }}
                                    >
                                        {method.name.toUpperCase()}
                                    </Button>
                                );
                            })}
                            {posMethods.length === 0 && (
                                <Typography
                                    variant="body2"
                                    color="text.secondary"
                                    sx={{ gridColumn: "1 / -1" }}
                                >
                                    No payment methods are enabled for the POS.
                                </Typography>
                            )}
                        </Box>
                    </Box>

                    <Divider sx={{ py: '0.5rem' }}></Divider>

                    <Table sx={{ width: '100%', bgcolor: 'background.paper' }}>
                        <TableBody>
                            {payments.map((payment, index) => {
                                const method = findPaymentMethod(
                                    payment.payment_method,
                                    allPaymentMethods
                                );
                                const Icon = paymentMethodIcon(
                                    method || payment.payment_method,
                                    allPaymentMethods
                                );
                                const label =
                                    payment.payment_method_name ||
                                    method?.name ||
                                    paymentMethodLabel(
                                        payment.payment_method,
                                        allPaymentMethods
                                    );

                                return (
                                    <TableRow key={index}>
                                        {/* Display Payment Method Icon */}
                                        <TableCell sx={{ padding: '5px 16px' }}>
                                            <Icon size={18} stroke={1.8} />
                                            <span className="ml-2">
                                                <strong>{label}</strong>
                                                {payment.reference ? (
                                                    <span className="ml-2 text-xs text-gray-500">
                                                        ({payment.reference})
                                                    </span>
                                                ) : null}
                                            </span>
                                        </TableCell>

                                        {/* Display Payment Amount */}
                                        <TableCell align="right">
                                            <strong>{formatCurrency(payment.amount)}</strong>
                                        </TableCell>

                                        {/* Action Button to delete payment */}
                                        <TableCell align="center">
                                            <IconButton edge="end" color="error" onClick={() => deletePayment(index)}>
                                                <IconTrash size={18} stroke={1.8} />
                                            </IconButton>
                                        </TableCell>
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>

                    <Grid container size={12} sx={{ mt: "1rem", mb: "1rem" }}>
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

                    <TextField
                        fullWidth
                        variant="outlined"
                        label={"Note"}
                        name="note"
                        multiline
                        sx={{ mt: "1rem" }}
                        size="large"
                    />

                    {entityCustomFields.length > 0 && (
                        <Box sx={{ mt: 2 }}>
                            <Divider sx={{ mb: 2 }} />
                            <Typography variant="subtitle2" sx={{ mb: 1.5 }}>
                                Additional Information
                            </Typography>
                            <CustomFields
                                key={`${customFieldEntity}-${sale_data?.id ?? "new"}`}
                                entity={customFieldEntity}
                                values={
                                    is_sale
                                        ? customFieldValues(sale_data?.meta_data)
                                        : {}
                                }
                                columns={1}
                            />
                        </Box>
                    )}
                </DialogContent>
                <DialogActions>
                    <Button
                        variant="contained"
                        fullWidth
                        sx={{ paddingY: "15px", fontSize: "1.5rem" }}
                        type="submit"
                        disabled={!loyaltyValid || amountReceived - reactiveFinalTotal < 0 || loading || amountReceived > reactiveFinalTotal}
                    >
                        {loading ? 'Loading...' : 'PAY'}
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
        </>
    );
}
