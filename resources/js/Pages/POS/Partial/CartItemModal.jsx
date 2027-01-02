import React, { useState, useContext, useEffect, useRef } from "react";
import Button from "@mui/material/Button";
import Dialog from "@mui/material/Dialog";
import DialogActions from "@mui/material/DialogActions";
import DialogContent from "@mui/material/DialogContent";
import DialogTitle from "@mui/material/DialogTitle";
import { IconButton, TextField, Grid, Box, Alert, Chip, Typography } from "@mui/material";
import { IconEye, IconEyeOff, IconX } from "@tabler/icons-react";
import InputAdornment from "@mui/material/InputAdornment";
import { usePage } from "@inertiajs/react";

import { useSales } from "@/Context/SalesContext";
import { SharedContext } from "@/Context/SharedContext";
import Commission from "../ProductTypes/Commission";
import { useCurrencyStore } from "@/stores/currencyStore";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";
import { focusPosSearch } from "../posShortcuts";

export default function CartItemModal() {
    const { return_sale, cart_first_focus, misc_settings } = usePage().props ?? {};
    const [showCost, setShowCost] = useState(false);
    const currencySymbol = useCurrencyStore((state) => state.settings.currency_symbol);
    const formatCurrency = useCurrencyFormatter();
    const handleClickShowCost = () => setShowCost((show) => !show);
    const focusInputRef = useRef(null);

    const { updateCartItem } = useSales();
    const {
        cartItemModalOpen,
        setCartItemModalOpen,
        selectedCartItem,
        setSelectedCartItem,
    } = useContext(SharedContext);

    const [formState, setFormState] = useState([]);

    const handleClose = () => {
        setSelectedCartItem(null);
        setFormState([]);
        setShowCost(false);
        setCartItemModalOpen(false);
        focusPosSearch();
    };

    const handleAddToCartSubmit = async (event) => {
        event.preventDefault();
        if (discountInvalid) return;

        if (return_sale) {
            const updatedFormState = {
                ...formState,
                quantity: -Math.abs(formState.quantity), // Ensure quantity is negative
            };
            updateCartItem(updatedFormState);
        } else updateCartItem(formState);
        handleClose();
    };

    // Update selectedBatch when products change
    useEffect(() => {
        if (selectedCartItem) {
            setFormState(selectedCartItem);
        }
    }, [selectedCartItem]);

    useEffect(() => {
        if (!cartItemModalOpen) return;

        const focusField = () => {
            if (!focusInputRef.current) return;
            focusInputRef.current.focus();
            focusInputRef.current.select?.();
        };

        focusField();
        const timeout = window.setTimeout(focusField, 120);
        return () => window.clearTimeout(timeout);
    }, [cartItemModalOpen, selectedCartItem]);

    // Handle form input changes
    const handleInputChange = (e) => {
        const { name, value } = e.target;
        setFormState((prevState) => {
            let newState = { ...prevState };
            if (name === "quantity" && value === "") {
                newState.quantity = 0;
            }

            if (name === "fixed_commission") {
                // We store the percentage value of fixed_commission, but it's only used for calculation
                newState.meta_data = {
                    ...newState.meta_data,
                    fixed_commission: value,
                };
            } else {
                newState[name] = value; // Update fields outside of meta_data
            }

            // 👇 Derive subtotal from price * quantity
            const price = parseFloat(newState.price) || 0;

            if (name === "discount") {
                const discount = parseFloat(value) || 0;
                newState.discount_percentage = ((discount / price) * 100).toFixed(2);
            }
            else if (name === "price") {
                newState.discount = parseFloat(newState.discount) || 0;
                newState.discount_percentage = ((newState.discount / price) * 100).toFixed(2);
            }
            else if (name === "discount_percentage") {
                const discount_percentage = parseFloat(value) || 0;
                newState.discount = ((discount_percentage / 100) * price).toFixed(2);
            }

            if (newState.product_type === "commission") {
                const fixedCommission = parseFloat(newState.meta_data?.fixed_commission) || 0;
                const price = parseFloat(newState.price) || 0;
                newState.cost = price - fixedCommission;
            }

            // If product type is "reload", we need to calculate the cost based on the price and commission
            //Additional commission = customer commissions
            if (newState.product_type === "reload") {
                const fixedCommission = parseFloat(newState.meta_data?.fixed_commission) || 0;
                const price = parseFloat(newState.price) || 0;
                const additionalCommission = parseFloat(newState.additional_commission) || 0;
                const extraCommission = parseFloat(newState.extra_commission) || 0;
                const calculatedCommission = ((price - additionalCommission) * fixedCommission) / 100;
                const totalCommission = additionalCommission + extraCommission + calculatedCommission;
                newState.extra_commission = extraCommission;
                newState.commission = totalCommission;

                if (
                    name === "price" ||
                    name === "fixed_commission" ||
                    name === "extra_commission" ||
                    name === "additional_commission"
                ) {
                    // Recalculate the cost if price or commission changes
                    const calculatedCost =
                        parseFloat(newState.price) -
                        parseFloat(newState.commission) || 0;
                    newState.cost = calculatedCost;
                }
            }
            return newState;
        });
    };

    const clearDiscount = () => {
        setFormState((prevState) => ({
            ...prevState,
            discount: 0,
            discount_percentage: 0,
            flat_discount: 0,
        }));
    };

    const price = Number(formState.price) || 0;
    const quantity = Number(formState.quantity) || 0;
    const unitDiscount = Number(formState.discount) || 0;
    const flatDiscount = Number(formState.flat_discount) || 0;
    const lineTotal = (price - unitDiscount) * quantity - flatDiscount;
    const hasDiscount = unitDiscount > 0 || flatDiscount > 0;
    const discountInvalid =
        unitDiscount < 0 ||
        flatDiscount < 0 ||
        unitDiscount > price ||
        (quantity > 0 && lineTotal < 0);

    return (
        <React.Fragment>
            <Dialog
                fullWidth={true}
                maxWidth={"sm"}
                open={cartItemModalOpen}
                disableRestoreFocus={true}
                onClose={handleClose}
                aria-labelledby="alert-dialog-title"
                component={"form"}
                onSubmit={handleAddToCartSubmit}
                slotProps={{
                    backdrop: {
                        onTransitionEnd: () => {
                            if (focusInputRef.current) {
                                focusInputRef.current.focus();
                            }
                        },
                    },
                }}
                aria-describedby="dialog-description"
            >
                <DialogTitle id="alert-dialog-title">
                    <div>
                        <span className="mr-1.5">{formState.name}</span>
                        {formState.stock_quantity && formState.product_type !== "reload" &&
                            formState.stock_quantity !== "" ? (
                            <Chip
                                variant="outlined"
                                color={
                                    parseFloat(formState.stock_quantity) <= 0
                                        ? "error"
                                        : parseFloat(formState.stock_quantity) <= parseFloat(formState.alert_quantity)
                                            ? "warning"
                                            : "primary"
                                }
                                size="small"
                                label={`QTY. ${formState.stock_quantity}`}
                            />
                        ) : ''}
                    </div>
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
                    <Grid container spacing={2}>
                        <input
                            type="hidden"
                            name="batch_number"
                            value={formState.batch_number}
                            onChange={handleInputChange}
                            inert
                        />
                        <input
                            type="hidden"
                            name="name"
                            value={formState.name}
                            onChange={handleInputChange}
                            inert
                        />
                        <input type="hidden" name="id" value={formState.id} onChange={handleInputChange} inert />

                        <Grid size={6}>
                            {formState.product_type !== "reload" ? (
                                <TextField
                                    fullWidth
                                    type="number"
                                    name="quantity"
                                    label="Quantity"
                                    variant="outlined"
                                    value={formState.quantity}
                                    // onChange={handleInputChange}
                                    onChange={(event) => {
                                        const value = event.target.value;
                                        const numericValue = parseFloat(value); // Convert to number
                                        handleInputChange({
                                            target: {
                                                name: "quantity",
                                                value:
                                                    return_sale && numericValue > 0 ? -numericValue : numericValue,
                                            },
                                        });
                                    }}
                                    inputRef={cart_first_focus === "quantity" ? focusInputRef : undefined}
                                    sx={{
                                        mt: "0.5rem",
                                        input: { fontSize: "1rem" },
                                    }}
                                    required
                                    onFocus={(event) => {
                                        event.target.select();
                                    }}
                                    slotProps={{
                                        inputLabel: {
                                            shrink: true,
                                        },
                                        htmlInput: {
                                            step: Number(formState.unit_allow_decimal) === 1 ? "0.01" : "1",
                                        },
                                    }}
                                />
                            ) : (
                                <TextField
                                    fullWidth
                                    type="text"
                                    name="account_number"
                                    label="Account Number"
                                    variant="outlined"
                                    value={formState.account_number}
                                    onChange={handleInputChange}
                                    sx={{
                                        mt: "0.5rem",
                                        input: { fontSize: "1rem" },
                                    }}
                                    autoFocus
                                    required
                                    onFocus={(event) => {
                                        event.target.select();
                                    }}
                                    slotProps={{
                                        inputLabel: {
                                            shrink: true,
                                        },
                                    }}
                                />
                            )}
                        </Grid>

                                {/* Free quantity on a cart line is opt-in via
                                    Settings > Misc (`enable_free_quantity`).
                                    Hidden for reload lines (always qty 1). */}
                                {misc_settings?.enable_free_quantity === 'yes' && formState.product_type !== "reload" && (
                                    <Grid size={6}>
                                        <TextField
                                            fullWidth
                                            type="number"
                                            name="free_quantity"
                                            label="Free Qty"
                                            variant="outlined"
                                            value={formState.free_quantity ?? 0}
                                            onChange={handleInputChange}
                                            sx={{
                                                mt: "0.5rem",
                                                input: { fontSize: "1rem" },
                                            }}
                                            onFocus={(event) => {
                                                event.target.select();
                                            }}
                                            slotProps={{
                                                inputLabel: {
                                                    shrink: true,
                                                },
                                            }}
                                        />
                                    </Grid>
                                )}

                        {formState.product_type === "simple" && (
                            <>
                                {misc_settings.enable_flat_item_discount === 'yes' && (
                                    <Grid size={6}>
                                        <TextField
                                            fullWidth
                                            type="number"
                                            name="flat_discount"
                                            label="Flat Discount"
                                            variant="outlined"
                                            required
                                            value={formState.flat_discount ?? 0}
                                            onChange={handleInputChange}
                                            sx={{
                                                mt: "0.5rem",
                                                input: { fontSize: "1rem" },
                                            }}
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
                                )}

                                {misc_settings.enable_unit_discount === 'yes' && (
                                    <>
                                        <Grid size={6}>
                                            <TextField
                                                fullWidth
                                                type="number"
                                                name="discount"
                                                label="Unit Discount"
                                                variant="outlined"
                                                required
                                                value={formState.discount}
                                                onChange={handleInputChange}
                                                inputRef={cart_first_focus === "discount" ? focusInputRef : undefined}
                                                sx={{
                                                    mt: "0.5rem",
                                                    input: { fontSize: "1rem" },
                                                }}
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

                                        <Grid size={6}>
                                            <TextField
                                                fullWidth
                                                type="number"
                                                name="discount_percentage"
                                                label="Unit Discount (%)"
                                                variant="outlined"
                                                required
                                                value={formState.discount_percentage || 0}
                                                onChange={handleInputChange}
                                                sx={{
                                                    mt: "0.5rem",
                                                    input: { fontSize: "1rem" },
                                                }}
                                                onFocus={(event) => {
                                                    event.target.select();
                                                }}
                                                slotProps={{
                                                    inputLabel: {
                                                        shrink: true,
                                                    },
                                                    input: {
                                                        endAdornment: (
                                                            <InputAdornment position="start">
                                                                %
                                                            </InputAdornment>
                                                        ),
                                                    },
                                                }}
                                            />
                                        </Grid>
                                    </>
                                )}
                            </>
                        )}

                        <Grid size={6}>
                            <TextField
                                fullWidth
                                type="number"
                                name="price"
                                label="Price"
                                variant="outlined"
                                required
                                value={formState.price}
                                onChange={handleInputChange}
                                sx={{
                                    mt: "0.5rem",
                                    input: { fontSize: "1rem" },
                                }}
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

                        {/* Render Commission component for 'commission' product type */}
                        {formState.product_type === 'commission' && (
                            <Commission handleChange={handleInputChange} formState={formState} />
                        )}

                        {formState.product_type === "reload" && (
                            <Grid size={4}>
                                <TextField
                                    fullWidth
                                    type="number"
                                    name="additional_commission"
                                    label="Customer Commission"
                                    variant="outlined"
                                    required
                                    value={formState.additional_commission}
                                    onChange={handleInputChange}
                                    sx={{
                                        mt: "0.5rem",
                                        input: { fontSize: "1rem" },
                                    }}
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
                        )}

                        {formState.product_type === "reload" && (
                            <Grid size={4}>
                                <TextField
                                    fullWidth
                                    type="number"
                                    name="extra_commission"
                                    label="Extra Commission"
                                    variant="outlined"
                                    required
                                    value={formState.extra_commission}
                                    onChange={handleInputChange}
                                    sx={{
                                        mt: "0.5rem",
                                        input: { fontSize: "1rem" },
                                    }}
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
                        )}
                        {formState.product_type === "reload" && (
                            <Grid size={4}>
                                <TextField
                                    fullWidth
                                    type="number"
                                    name="fixed_commission"
                                    label="Fixed Commission"
                                    variant="outlined"
                                    required
                                    value={formState.meta_data.fixed_commission}
                                    onChange={handleInputChange}
                                    sx={{
                                        mt: "0.5rem",
                                        input: { fontSize: "1rem" },
                                    }}
                                    onFocus={(event) => {
                                        event.target.select();
                                    }}
                                    slotProps={{
                                        inputLabel: {
                                            shrink: true,
                                        },
                                        input: {
                                            endAdornment: (
                                                <InputAdornment position="start">
                                                    %
                                                </InputAdornment>
                                            ),
                                        },
                                    }}
                                />
                            </Grid>
                        )}
                        {formState.product_type === "reload" && (
                            <>
                                <Grid size={4}>
                                    <TextField
                                        fullWidth
                                        type="number"
                                        name="reload"
                                        label="Reload amount"
                                        variant="outlined"
                                        required
                                        value={formState.price - formState.additional_commission}
                                        onChange={handleInputChange}
                                        sx={{
                                            mt: "0.5rem",
                                            input: { fontSize: "1rem", fontWeight: 'bold' },
                                        }}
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
                                        readOnly: true,
                                    },
                                }}
                            />
                        </Grid>
                        <Grid size={4}>
                            <TextField
                                fullWidth
                                type="number"
                                name="commission"
                                label="Total Commission"
                                variant="outlined"
                                required
                                value={formState.commission}
                                onChange={handleInputChange}
                                sx={{
                                    mt: "0.5rem",
                                    input: { fontSize: "1rem" },
                                }}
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
                                        readOnly: true,
                                    },
                                }}
                            />
                        </Grid>
                            </>
                        )}
                        <Grid size={formState.product_type === "simple" ? 6 : { sm: 12, xs: 12, md: 4 }}>
                            <TextField
                                fullWidth
                                type={showCost ? "number" : "text"}
                                style={{
                                    WebkitTextSecurity: showCost ? "none" : "disc",
                                    MozTextSecurity: showCost ? "none" : "disc",
                                    msTextSecurity: showCost ? "none" : "disc",
                                }}
                                disabled={showCost ? false : true}
                                name="cost"
                                label="Cost"
                                variant="outlined"
                                required
                                onChange={handleInputChange}
                                value={formState.cost}
                                // onChange={handleInputChange}
                                sx={{
                                    mt: "0.5rem",
                                    input: { fontSize: "1rem" },
                                }}
                                onFocus={(event) => {
                                    event.target.select();
                                }}
                                slotProps={{
                                    inputLabel: {
                                        shrink: true,
                                    },
                                    input: {
                                        readOnly:
                                            formState.product_type === "reload", //Make cost un editable if reload enabled
                                        startAdornment: (
                                            <InputAdornment position="start">
                                                {currencySymbol}
                                            </InputAdornment>
                                        ),
                                        endAdornment: (
                                            <InputAdornment position="end">
                                                <IconButton
                                                    aria-label="toggle cost visibility"
                                                    onClick={
                                                        handleClickShowCost
                                                    }
                                                    edge="end"
                                                >
                                                    {showCost ? (
                                                        <IconEyeOff size={20} stroke={1.8} />
                                                    ) : (
                                                        <IconEye size={20} stroke={1.8} />
                                                    )}
                                                </IconButton>
                                            </InputAdornment>
                                        ),
                                    },
                                }}
                            />
                        </Grid>
                    </Grid>

                    <Box
                        sx={{
                            mt: 2,
                            pt: 1.5,
                            borderTop: "1px dashed",
                            borderColor: "divider",
                            display: "flex",
                            alignItems: "center",
                            justifyContent: "space-between",
                            gap: 1,
                            flexWrap: "wrap",
                        }}
                    >
                        <Button
                            type="button"
                            size="small"
                            variant="text"
                            color="inherit"
                            startIcon={<IconX size={15} stroke={1.8} />}
                            onClick={clearDiscount}
                            disabled={!hasDiscount}
                            sx={{
                                textTransform: "none",
                                color: "text.secondary",
                            }}
                        >
                            Clear discount
                        </Button>
                        <Box sx={{ display: "flex", alignItems: "baseline", gap: 1, ml: "auto" }}>
                            <Typography variant="body2" color="text.secondary">
                                Line total
                            </Typography>
                            <Typography
                                variant="subtitle1"
                                sx={{
                                    fontWeight: 700,
                                    fontVariantNumeric: "tabular-nums",
                                }}
                            >
                                {formatCurrency(lineTotal)}
                            </Typography>
                        </Box>
                    </Box>

                    {discountInvalid && (
                        <Alert severity="error" sx={{ mt: 1.5 }}>
                            Discount cannot be more than the selling price.
                        </Alert>
                    )}

                    {!discountInvalid && (price - unitDiscount) < Number(formState.cost || 0) && (
                        <Alert severity="error" sx={{ mt: 2 }}>
                            Selling at a <b>lower price</b>. Please be cautious.
                        </Alert>
                    )}

                </DialogContent>
                <DialogActions>
                    <Grid container spacing={1} size={12} sx={{ justifyContent: 'center', width: '100%' }}>


                        {formState.quantity > 0 && (
                            <Grid size={{ xs: 6, sm: 6 }}>
                                <Button
                                    variant="contained"
                                    fullWidth
                                    sx={{
                                        paddingY: "10px",
                                        fontSize: { xs: "1rem", sm: "1.2rem" },
                                    }}
                                    type="button"
                                    color={"error"}
                                    disabled={discountInvalid}
                                    onClick={(e) => {
                                        if (discountInvalid) return;
                                        // Update the quantity to a negative value before submitting the form
                                        const updatedFormState = {
                                            ...formState,
                                            quantity: -Math.abs(formState.quantity), // Ensure quantity is negative
                                        };

                                        // Submit the updated form state
                                        updateCartItem(updatedFormState);

                                        // Close the form or dialog
                                        handleClose();
                                    }}
                                >
                                    RETURN
                                </Button>
                            </Grid>
                        )}
                        <Grid size={{ xs: 6, sm: 6 }}>
                            <Button
                                variant="contained"
                                fullWidth
                                sx={{
                                    paddingY: "10px",
                                    fontSize: { xs: "1rem", sm: "1.2rem" },
                                }}
                                type="submit"
                                disabled={discountInvalid}
                                color={formState.quantity < 0 ? "error" : "primary"}
                            >
                                {formState.quantity < 0 ? "RETURN" : "UPDATE"}
                            </Button>
                        </Grid>
                    </Grid>
                </DialogActions>
            </Dialog>
        </React.Fragment>
    );
}
