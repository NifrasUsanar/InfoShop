import React, { useEffect, useMemo, useRef, useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router } from "@inertiajs/react";
import {
    Alert,
    Autocomplete,
    Box,
    Button,
    Grid,
    IconButton,
    MenuItem,
    Paper,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableHead,
    TableRow,
    TextField,
    Typography,
} from "@mui/material";
import SaveIcon from "@mui/icons-material/Save";
import { IconTrash } from "@tabler/icons-react";
import dayjs from "dayjs";
import numeral from "numeral";
import axios from "axios";
import Swal from "sweetalert2";

import MUIDatePicker from "@/Components/ui/MUIDatePicker";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";

const formatQty = (value) => {
    const n = Number(value || 0);
    return numeral(n).format(Number.isInteger(n) ? "0,0" : "0,0.00");
};

const parseDate = (value) => {
    if (!value) return dayjs().format("YYYY-MM-DD");
    const parsed = dayjs(value);
    return parsed.isValid() ? parsed.format("YYYY-MM-DD") : dayjs().format("YYYY-MM-DD");
};

export default function TransferForm({ transfer, stores, defaultFromStoreId }) {
    const formatCurrency = useCurrencyFormatter();
    const isEdit = Boolean(transfer?.id);

    const [fromStoreId, setFromStoreId] = useState(
        transfer?.from_store_id ?? defaultFromStoreId ?? ""
    );
    const [toStoreId, setToStoreId] = useState(transfer?.to_store_id ?? "");
    const [transferDate, setTransferDate] = useState(parseDate(transfer?.transfer_date));
    const [note, setNote] = useState(transfer?.note ?? "");
    const [items, setItems] = useState(() =>
        (transfer?.items ?? []).map((item) => ({
            product_id: item.product_id,
            batch_id: item.batch_id,
            product_name: item.product_name,
            batch_number: item.batch_number,
            unit: item.unit,
            unit_type_id: item.unit_type_id,
            allow_decimal: Boolean(item.unit_type?.allow_decimal ?? item.allow_decimal),
            available_quantity:
                item.available_quantity !== undefined && item.available_quantity !== null
                    ? Number(item.available_quantity)
                    : null,
            quantity: Number(item.quantity),
            unit_cost: Number(item.unit_cost ?? 0),
            note: item.note ?? "",
        }))
    );

    const [searchQuery, setSearchQuery] = useState("");
    const [stockOptions, setStockOptions] = useState([]);
    const [loadingOptions, setLoadingOptions] = useState(false);
    const [selectedStock, setSelectedStock] = useState(null);
    const [errors, setErrors] = useState({});
    const [processing, setProcessing] = useState(null);
    const debounceTimer = useRef(null);

    const fetchStockOptions = (query = "") => {
        if (!fromStoreId) {
            setStockOptions([]);
            return;
        }

        setLoadingOptions(true);
        axios
            .get("/transfers/stock-search", {
                params: { store_id: fromStoreId, search_query: query || undefined },
            })
            .then((response) => {
                setStockOptions(response.data.products || []);
            })
            .catch(() => {
                setStockOptions([]);
            })
            .finally(() => setLoadingOptions(false));
    };

    useEffect(() => {
        fetchStockOptions("");
    }, [fromStoreId]);

    const handleSearchInput = (value) => {
        setSearchQuery(value);
        if (debounceTimer.current) {
            clearTimeout(debounceTimer.current);
        }
        debounceTimer.current = setTimeout(() => fetchStockOptions(value.trim()), 250);
    };

    useEffect(() => {
        return () => {
            if (debounceTimer.current) clearTimeout(debounceTimer.current);
        };
    }, []);

    const handleFromStoreChange = (event) => {
        const nextValue = event.target.value;
        if (items.length > 0 && String(nextValue) !== String(fromStoreId)) {
            Swal.fire({
                title: "Change source store?",
                text: "Changing the source store clears the selected items.",
                showDenyButton: true,
                confirmButtonText: "Change",
                denyButtonText: "Cancel",
            }).then((result) => {
                if (result.isConfirmed) {
                    setFromStoreId(nextValue);
                    setItems([]);
                    setSelectedStock(null);
                    if (String(toStoreId) === String(nextValue)) {
                        setToStoreId("");
                    }
                }
            });
            return;
        }

        setFromStoreId(nextValue);
        setSelectedStock(null);
        if (String(toStoreId) === String(nextValue)) {
            setToStoreId("");
        }
    };

    const addStockOption = (option) => {
        if (!option) return;
        if (items.some((item) => item.batch_id === option.batch_id)) {
            Swal.fire("Already added", "This batch is already in the transfer list.", "info");
            setSelectedStock(null);
            return;
        }

        setItems((prev) => [
            ...prev,
            {
                product_id: option.product_id,
                batch_id: option.batch_id,
                product_name: option.name,
                batch_number: option.batch_number,
                unit: option.unit,
                unit_type_id: option.unit_type_id,
                allow_decimal: Boolean(option.allow_decimal),
                available_quantity: Number(option.available_quantity ?? 0),
                quantity: 1,
                unit_cost: Number(option.unit_cost ?? 0),
                note: "",
            },
        ]);
        setSelectedStock(null);
        setSearchQuery("");
        setErrors((prev) => ({ ...prev, items: undefined }));
    };

    const updateItem = (batchId, field, value) => {
        setItems((prev) =>
            prev.map((item) =>
                item.batch_id === batchId ? { ...item, [field]: value } : item
            )
        );
    };

    const removeItem = (batchId) => {
        setItems((prev) => prev.filter((item) => item.batch_id !== batchId));
    };

    const totalQuantity = useMemo(
        () => items.reduce((sum, item) => sum + (Number(item.quantity) || 0), 0),
        [items]
    );
    const totalCost = useMemo(
        () =>
            items.reduce(
                (sum, item) =>
                    sum + (Number(item.quantity) || 0) * (Number(item.unit_cost) || 0),
                0
            ),
        [items]
    );

    const validate = () => {
        const nextErrors = {};
        if (!fromStoreId) nextErrors.from_store_id = "Select a source store.";
        if (!toStoreId) nextErrors.to_store_id = "Select a destination store.";
        if (String(fromStoreId) === String(toStoreId) && fromStoreId) {
            nextErrors.to_store_id = "Destination store must be different from the source store.";
        }
        if (!transferDate) nextErrors.transfer_date = "Transfer date is required.";
        if (items.length === 0) nextErrors.items = "Add at least one product batch.";

        items.forEach((item, index) => {
            const quantity = Number(item.quantity);
            if (!Number.isFinite(quantity) || quantity <= 0) {
                nextErrors[`items.${index}.quantity`] = "Quantity must be greater than zero.";
            } else if (!item.allow_decimal && Math.abs(quantity - Math.round(quantity)) > 0.00001) {
                nextErrors[`items.${index}.quantity`] = `The unit ${item.unit} does not allow decimals.`;
            } else if (
                item.available_quantity !== null &&
                quantity > Number(item.available_quantity) + 0.00001
            ) {
                nextErrors[`items.${index}.quantity`] =
                    `Only ${formatQty(item.available_quantity)} ${item.unit} available.`;
            }
        });

        setErrors(nextErrors);
        return Object.keys(nextErrors).length === 0;
    };

    const submit = (dispatch = false) => {
        if (processing) return;
        if (!validate()) {
            Swal.fire("Check the transfer", "Please fix the highlighted fields.", "warning");
            return;
        }

        setProcessing(dispatch ? "dispatch" : "save");
        setErrors({});
        const payload = {
            from_store_id: fromStoreId,
            to_store_id: toStoreId,
            transfer_date: transferDate,
            note,
            dispatch: dispatch ? 1 : 0,
            items: items.map((item) => ({
                product_id: item.product_id,
                batch_id: item.batch_id,
                quantity: Number(item.quantity),
                note: item.note || null,
            })),
        };

        router.post(isEdit ? `/transfers/${transfer.id}` : "/transfers", payload, {
            preserveScroll: true,
            onError: (serverErrors) => {
                setErrors(serverErrors || {});
                const first = serverErrors ? Object.values(serverErrors)[0] : null;
                Swal.fire("Could not save transfer", first || "Please check the form.", "error");
            },
            onFinish: () => setProcessing(null),
        });
    };

    const errorFor = (key) => errors?.[key];
    const firstError = Object.values(errors || {}).flat().find(Boolean);

    return (
        <AuthenticatedLayout>
            <Head title={isEdit ? `Edit ${transfer.reference_no}` : "New Stock Transfer"} />

            <Box sx={{ display: "flex", justifyContent: "space-between", alignItems: "center", mb: 2, gap: 1, flexWrap: "wrap" }}>
                <Typography variant="h6" component="h1">
                    {isEdit ? `Edit ${transfer.reference_no}` : "New Stock Transfer"}
                </Typography>
                <Button variant="outlined" onClick={() => router.visit(isEdit ? `/transfers/${transfer.id}` : "/transfers")}>
                    Cancel
                </Button>
            </Box>

            {firstError && (
                <Alert severity="error" sx={{ mb: 2 }}>
                    {Array.isArray(firstError) ? firstError[0] : firstError}
                </Alert>
            )}

            <Paper elevation={1} sx={{ p: 2, mb: 2 }}>
                <Grid container spacing={2}>
                    <Grid size={{ xs: 12, sm: 4 }}>
                        <TextField
                            select
                            fullWidth
                            size="small"
                            label="From store"
                            value={fromStoreId}
                            onChange={handleFromStoreChange}
                            error={Boolean(errorFor("from_store_id"))}
                            helperText={errorFor("from_store_id")}
                            slotProps={{ inputLabel: { shrink: true } }}
                        >
                            {stores?.map((store) => (
                                <MenuItem key={store.id} value={store.id}>
                                    {store.name}
                                </MenuItem>
                            ))}
                        </TextField>
                    </Grid>
                    <Grid size={{ xs: 12, sm: 4 }}>
                        <TextField
                            select
                            fullWidth
                            size="small"
                            label="To store"
                            value={toStoreId}
                            onChange={(event) => setToStoreId(event.target.value)}
                            error={Boolean(errorFor("to_store_id"))}
                            helperText={errorFor("to_store_id")}
                            slotProps={{ inputLabel: { shrink: true } }}
                        >
                            {stores
                                ?.filter((store) => String(store.id) !== String(fromStoreId))
                                .map((store) => (
                                    <MenuItem key={store.id} value={store.id}>
                                        {store.name}
                                    </MenuItem>
                                ))}
                        </TextField>
                    </Grid>
                    <Grid size={{ xs: 12, sm: 4 }}>
                        <MUIDatePicker
                            name="transfer_date"
                            label="Transfer Date"
                            value={transferDate}
                            onChange={setTransferDate}
                            size="small"
                        />
                    </Grid>
                    <Grid size={12}>
                        <TextField
                            fullWidth
                            size="small"
                            multiline
                            minRows={2}
                            label="Note"
                            value={note}
                            onChange={(event) => setNote(event.target.value)}
                        />
                    </Grid>
                </Grid>
            </Paper>

            <Paper elevation={1} sx={{ p: 2, mb: 2 }}>
                <Typography variant="subtitle1" sx={{ fontWeight: 600, mb: 1.5 }}>
                    Add products
                </Typography>
                <Autocomplete
                    options={stockOptions}
                    value={selectedStock}
                    onChange={(event, value) => addStockOption(value)}
                    inputValue={searchQuery}
                    onInputChange={(event, value) => handleSearchInput(value)}
                    loading={loadingOptions}
                    disabled={!fromStoreId}
                    fullWidth
                    getOptionLabel={(option) =>
                        option
                            ? `${option.name} | ${option.batch_number || "—"} | ${formatQty(option.available_quantity)} ${option.unit || ""}`
                            : ""
                    }
                    isOptionEqualToValue={(option, value) => option.batch_id === value?.batch_id}
                    renderOption={(props, option) => {
                        const { key, ...rest } = props;
                        return (
                            <Box
                                key={key}
                                component="li"
                                {...rest}
                                sx={{ display: "flex", justifyContent: "space-between", gap: 2 }}
                            >
                                <span>
                                    {option.name}
                                    {option.batch_number ? ` · ${option.batch_number}` : ""}
                                </span>
                                <Typography component="span" variant="body2" color="text.secondary">
                                    {formatQty(option.available_quantity)} {option.unit} available
                                </Typography>
                            </Box>
                        );
                    }}
                    noOptionsText={
                        !fromStoreId
                            ? "Select a source store first"
                            : loadingOptions
                              ? "Searching..."
                              : "No stock found at this store"
                    }
                    renderInput={(params) => (
                        <TextField
                            {...params}
                            size="small"
                            label="Search product, barcode, SKU or batch"
                        />
                    )}
                />
            </Paper>

            <Paper elevation={1}>
                <TableContainer>
                    <Table size="small" aria-label="Transfer items">
                        <TableHead>
                            <TableRow>
                                <TableCell sx={{ fontWeight: 700 }}>Product</TableCell>
                                <TableCell sx={{ fontWeight: 700 }}>Batch</TableCell>
                                <TableCell align="right" sx={{ fontWeight: 700 }}>Available</TableCell>
                                <TableCell align="right" sx={{ fontWeight: 700 }}>Quantity</TableCell>
                                <TableCell sx={{ fontWeight: 700 }}>Unit</TableCell>
                                <TableCell align="right" sx={{ fontWeight: 700 }}>Unit cost</TableCell>
                                <TableCell align="right" sx={{ fontWeight: 700 }}>Line cost</TableCell>
                                <TableCell align="right" sx={{ fontWeight: 700 }} />
                            </TableRow>
                        </TableHead>
                        <TableBody>
                            {items.length === 0 && (
                                <TableRow>
                                    <TableCell colSpan={8} align="center" sx={{ py: 4, color: "text.secondary" }}>
                                        No items yet. Search and add stock above.
                                    </TableCell>
                                </TableRow>
                            )}
                            {items.map((item, index) => {
                                const qtyError = errorFor(`items.${index}.quantity`);
                                return (
                                    <TableRow key={item.batch_id} hover>
                                        <TableCell>{item.product_name}</TableCell>
                                        <TableCell>{item.batch_number || "—"}</TableCell>
                                        <TableCell align="right">
                                            {item.available_quantity !== null
                                                ? `${formatQty(item.available_quantity)} ${item.unit || ""}`
                                                : "—"}
                                        </TableCell>
                                        <TableCell align="right" sx={{ width: 150 }}>
                                            <TextField
                                                size="small"
                                                type="number"
                                                value={item.quantity}
                                                error={Boolean(qtyError)}
                                                helperText={Array.isArray(qtyError) ? qtyError[0] : qtyError}
                                                onChange={(event) =>
                                                    updateItem(item.batch_id, "quantity", event.target.value)
                                                }
                                                slotProps={{
                                                    htmlInput: {
                                                        min: 0,
                                                        step: item.allow_decimal ? "0.01" : "1",
                                                        max: item.available_quantity ?? undefined,
                                                    },
                                                }}
                                                sx={{ width: 120 }}
                                            />
                                        </TableCell>
                                        <TableCell>{item.unit || "—"}</TableCell>
                                        <TableCell align="right">
                                            {formatCurrency(item.unit_cost, false)}
                                        </TableCell>
                                        <TableCell align="right">
                                            {formatCurrency(
                                                (Number(item.quantity) || 0) * (Number(item.unit_cost) || 0),
                                                false
                                            )}
                                        </TableCell>
                                        <TableCell align="right">
                                            <IconButton
                                                size="small"
                                                color="error"
                                                aria-label={`Remove ${item.product_name}`}
                                                onClick={() => removeItem(item.batch_id)}
                                            >
                                                <IconTrash size={17} stroke={1.8} />
                                            </IconButton>
                                        </TableCell>
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>
                </TableContainer>
                <Box
                    sx={{
                        display: "flex",
                        justifyContent: "flex-end",
                        gap: 3,
                        flexWrap: "wrap",
                        p: 2,
                        borderTop: "1px solid",
                        borderColor: "divider",
                    }}
                >
                    <Typography variant="body2">
                        Items: <strong>{items.length}</strong>
                    </Typography>
                    <Typography variant="body2">
                        Total qty: <strong>{formatQty(totalQuantity)}</strong>
                    </Typography>
                    <Typography variant="body2">
                        Total cost: <strong>{formatCurrency(totalCost, false)}</strong>
                    </Typography>
                </Box>
            </Paper>

            <Box sx={{ display: "flex", justifyContent: "flex-end", gap: 1, mt: 2, flexWrap: "wrap" }}>
                <Button
                    variant="outlined"
                    onClick={() => router.visit(isEdit ? `/transfers/${transfer.id}` : "/transfers")}
                    disabled={Boolean(processing)}
                >
                    Cancel
                </Button>
                <Button
                    variant="contained"
                    startIcon={<SaveIcon />}
                    onClick={() => submit(false)}
                    disabled={Boolean(processing)}
                >
                    {processing === "save" ? "Saving..." : "Save Draft"}
                </Button>
                {!isEdit && (
                    <Button
                        variant="contained"
                        color="success"
                        onClick={() => submit(true)}
                        disabled={Boolean(processing)}
                    >
                        {processing === "dispatch" ? "Dispatching..." : "Save & Dispatch"}
                    </Button>
                )}
            </Box>
        </AuthenticatedLayout>
    );
}
