import React, { useState, useContext, useMemo, useEffect } from "react";
import {
    IconButton,
    TextField,
    Grid,
    Divider,
    MenuItem,
    Button,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    InputAdornment
} from "@mui/material";
import CloseIcon from "@mui/icons-material/Close";
import axios from "axios";
import Swal from "sweetalert2";
import dayjs from "dayjs";
import { useCurrencyStore } from "../stores/currencyStore";
import MUIDatePicker from "@/Components/ui/MUIDatePicker";
import { usePage } from "@inertiajs/react";
import { findPaymentMethod, paymentMethodKey } from "@/lib/paymentMethods";

const initialPaymentFormState = {
    amount: 0,
    payment_method: 'Cash',
    reference: '',
    transaction_date: dayjs().format("YYYY-MM-DD"), // Today's date in 'YYYY-MM-DD' format
    note: '',
    store_id: 1,
};

export default function AddPaymentDialog({
    open,
    setOpen,
    selectedContact,
    selectedTransaction = null,
    amountLimit,
    is_customer = false,
    stores = null,
    refreshTable
}) {
    const [loading, setLoading] = useState(false);
    const [paymentForm, setPaymentFormState] = useState(initialPaymentFormState);
    const currencySymbol = useCurrencyStore((state) => state.settings.currency_symbol);
    const sharedPaymentMethods = usePage().props.paymentMethods ?? [];
    const paymentMethods = useMemo(
        () =>
            sharedPaymentMethods.filter(
                (method) =>
                    method.is_active && method.behavior !== "credit"
            ),
        [sharedPaymentMethods]
    );

    const selectedMethod = useMemo(
        () => findPaymentMethod(paymentForm.payment_method, paymentMethods),
        [paymentForm.payment_method, paymentMethods]
    );

    useEffect(() => {
        if (!open || paymentMethods.length === 0) return;

        if (!findPaymentMethod(paymentForm.payment_method, paymentMethods)) {
            setPaymentFormState((prev) => ({
                ...prev,
                payment_method: paymentMethods[0].key,
            }));
        }
    }, [open, paymentMethods]);

    useEffect(() => {
        setPaymentFormState((prev) => {
            if (prev.payment_method) return prev;
            return {
                ...prev,
                payment_method: paymentMethods[0]?.key || "Cash",
            };
        });
    }, [paymentMethods]);

    const getButtonText = () => {
        if (loading) {
            return 'Loading...';
        }
        if (selectedMethod?.behavior === 'account') {
            return paymentForm.amount < 0 ? 'CREDIT' : 'UPDATE BALANCE';
        }
        if (
            selectedMethod?.behavior === 'cash' ||
            ['cheque', 'bank'].includes(selectedMethod?.behavior)
        ) {
            return paymentForm.amount < 0 ? 'REFUND' : 'PAY';
        }
        return paymentForm.amount < 0 ? 'REFUND' : 'ADD PAYMENT';
    };

    const handleClose = () => {
        setPaymentFormState(initialPaymentFormState)
        setOpen(false);
    };

    const handleFieldChange = (event) => {
        const { name, value } = event.target;
        setPaymentFormState({
            ...paymentForm,
            [name]: value,
        });
    };

    const handleSubmit = (event) => {
        event.preventDefault();

        if (loading) return;
        setLoading(true);

        const submittedFormData = new FormData(event.currentTarget);
        let formJson = Object.fromEntries(submittedFormData.entries());
        formJson.contact_id = selectedContact

        const submitter = event.nativeEvent.submitter.name;
        if(submitter=='credit') formJson.amount = -Math.abs(paymentForm.amount)

        if (selectedTransaction !== null) {
            formJson.transaction_id = selectedTransaction.id
            formJson.store_id = selectedTransaction.store_id
        }

        let url = '/customer-transaction';
        if (!is_customer) url = "/vendor-transaction"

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
                refreshTable(window.location.pathname)
                handleClose()
            })
            .catch((error) => {
                Swal.fire({
                    title: "Failed!",
                    text: error.response.data.error,
                    icon: "error",
                    showConfirmButton: true,
                });
                console.log(error);
            }).finally(() => {
                setLoading(false); // Reset submitting state
            });
    };

    return (
        <React.Fragment>
            <Dialog
                fullWidth={true}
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
                        color: theme.palette.grey[500],
                    })}
                >
                    <CloseIcon />
                </IconButton>
                <DialogContent>
                    <Grid container spacing={2}>
                        <Grid size={{ xs: 12, sm: 4 }}>
                            <TextField
                                fullWidth
                                type="number"
                                name="amount"
                                label="Amount"
                                variant="outlined"
                                autoFocus
                                sx={{ input: { fontWeight: 'bold' } }}
                                value={paymentForm.amount}
                                onChange={handleFieldChange}
                                onFocus={(event) => {
                                    event.target.select();
                                }}
                                slotProps={{
                                    inputLabel: {
                                        shrink: true,
                                    },
                                    input: {
                                        startAdornment: (
                                            <InputAdornment position="start">
                                                {currencySymbol}
                                            </InputAdornment>
                                        ),
                                    },
                                }}
                            />
                        </Grid>

                        <Grid size={{ xs: 12, sm: 4 }}>
                                <TextField
                                    name="payment_method"
                                    value={paymentForm.payment_method}
                                    onChange={handleFieldChange}
                                    label="Payment Method"
                                    select
                                    fullWidth
                                >
                                    {paymentMethods.map((method) => (
                                        <MenuItem key={method.key} value={method.key}>
                                            {method.name}
                                        </MenuItem>
                                    ))}
                                </TextField>
                        </Grid>

                        {selectedMethod?.requires_reference && (
                            <Grid size={12}>
                                <TextField
                                    fullWidth
                                    required
                                    name="reference"
                                    label={selectedMethod.reference_label || "Reference"}
                                    value={paymentForm.reference}
                                    onChange={handleFieldChange}
                                />
                            </Grid>
                        )}

                        <Grid size={{ xs: 12, sm: 4 }}>
                            <MUIDatePicker
                                label="Date"
                                name="transaction_date"
                                value={paymentForm.transaction_date}
                                onChange={(value) =>
                                    handleFieldChange({
                                        target: { name: "transaction_date", value },
                                    })
                                }
                            />
                        </Grid>

                        {(selectedTransaction === null || amountLimit === undefined) && (
                            <Grid size={{ xs: 12, sm: 12 }}>
                                    <TextField
                                        value={paymentForm.store_id}
                                        label="Store"
                                        onChange={handleFieldChange}
                                        required
                                        name="store_id"
                                        select
                                        fullWidth
                                    >
                                        {stores?.map((store) => (
                                            <MenuItem key={store.id} value={store.id}>
                                                {store.name}
                                            </MenuItem>
                                        ))}
                                    </TextField>
                            </Grid>
                        )}
                    </Grid>

                    <Divider sx={{ py: '0.5rem' }}></Divider>

                    <TextField
                        fullWidth
                        variant="outlined"
                        label={"Note"}
                        name="note"
                        multiline
                        sx={{ mt: "1rem" }}
                        value={paymentForm.note}
                        onChange={handleFieldChange}
                    />
                </DialogContent>
                <DialogActions>
                    <Button
                        variant="contained"
                        fullWidth
                        sx={{ paddingY: "15px", fontSize: "1.5rem" }}
                        type="submit"
                        color={paymentForm.amount < 0 ? "error" : "primary"}
                        disabled={paymentForm.amount == 0 || (amountLimit !== undefined && paymentForm.amount > amountLimit) || loading}
                    >
                        {/* {loading ? 'Loading...' : 'ADD PAYMENT'} */}
                        {getButtonText()}
                    </Button>

                    {(selectedTransaction === null && paymentForm.amount >= 0) && (
                        <Button
                            variant="contained"
                            fullWidth
                            sx={{ paddingY: "15px", fontSize: "1.5rem" }}
                            type="submit"
                            color={"error"}
                            name={"credit"}
                            value={'credit'}
                            disabled={paymentForm.amount == 0 || (amountLimit !== undefined && paymentForm.amount > amountLimit) || loading}
                        >
                            {loading
                                ? 'Loading...'
                                : selectedMethod?.behavior === 'cash'
                                  ? 'REFUND'
                                  : 'CREDIT'}
                        </Button>
                    )}
                </DialogActions>
            </Dialog>
        </React.Fragment>
    );
}
