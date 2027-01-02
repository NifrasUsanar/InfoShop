import * as React from "react";
import { useState, useEffect } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router } from "@inertiajs/react";
import Grid from "@mui/material/Grid";
import {
    Autocomplete,
    Button,
    Box,
    MenuItem,
    TextField,
    Chip,
    IconButton
} from "@mui/material";
import dayjs from "dayjs";
import { IconTrash } from '@tabler/icons-react';
import Swal from "sweetalert2";
import { useCurrencyFormatter } from '@/lib/currencyFormatter';

import { DataGrid } from "@mui/x-data-grid";
import CustomPagination from "@/Components/CustomPagination";
import DataGridContainer from "@/Components/DataGridContainer";
import ViewDetailsDialog from "@/Components/ViewDetailsDialog";
import DateRangeFilter from "@/Components/ui/DateRangeFilter";
import FilterDialog from "@/Components/FilterDialog";
import { paymentMethodBehavior, paymentMethodLabel } from "@/lib/paymentMethods";

const columns = (handleRowClick, formatCurrency, paymentMethods = []) => [
    {
        field: "id", headerName: "ID", width: 80,
        renderCell: (params) => {
            return params.value.toString().padStart(4, "0");
        },
    },
    {
        field: "transaction_date",
        headerName: "Date",
        width: 100,
        renderCell: (params) => {
            // Format the date to 'YYYY-MM-DD'
            return dayjs(params.value).format("YYYY-MM-DD");
        },
    },
    {
        field: "transaction_type", headerName: "Type", width: 100,
        renderCell: (params) => {
            return params.value.toUpperCase();
        },
    },
    { field: "contact_name", headerName: "Customer Name", width: 200 },
    {
        field: "reference_number",
        headerName: "Reference",
        width: 170,
        headerAlign: "left",
        align: "left",
        renderCell: (params) => {
            const row = params.row;

            if (row.reference_id === null) {
                return "N/A";
            }

            return (
                <Button variant="text" onClick={() => handleRowClick("view_details", row.reference_id)}>
                    {row.reference_number || "#" + row.reference_id.toString().padStart(4, "0")}
                </Button>
            );
        },
    },
    {
        field: "payment_method",
        headerName: "Payment Method",
        width: 180,
        renderCell: (params) => {
            const label =
                params.row.payment_method_label ||
                paymentMethodLabel(params.value, paymentMethods);
            const reference = params.row.reference ? ` · ${params.row.reference}` : "";
            return `${label}${reference}`;
        },
    },
    { field: "note", headerName: "Note", width: 100 },
    {
        field: "amount", headerName: "Total Amount", width: 120, align: 'right', headerAlign: 'right',
        renderCell: (params) => {
            return formatCurrency(params.value, false);
        },
    },
    {
        field: "actions",
        headerName: "Actions",
        width: 100,
        renderCell: (params) => {
            // Format the date to 'YYYY-MM-DD'
            return (
                <>
                    <IconButton
                        disabled={
                            (params.row.payment_method_behavior ||
                                paymentMethodBehavior(
                                    params.row.payment_method,
                                    paymentMethods
                                )) === 'credit' ||
                            params.row.parent_id !== null
                        }
                        color="error"
                        onClick={() => handleRowClick('delete', params.row.id)}
                    >
                        <IconTrash size={19} stroke={1.8} />
                    </IconButton>
                </>
            )
        },
    },
];

export default function Payment({ payments, transactionType, contacts, selected_contact, payment_methods = [] }) {
    const formatCurrency = useCurrencyFormatter();
    const [dataPayments, setDataPayments] = useState(payments);
    const [paymentSelect, setPaymentSelect] = useState(transactionType);
    const [totalAmount, setTotalAmount] = useState(0)
    const [viewDetailsModalOpen, setViewDetailsModalOpen] = useState(false);
    const [selectedTransaction, setSelectedTransaction] = useState(null);

    const [searchTerms, setSearchTerms] = useState({
        start_date: '',
        end_date: '',
        payment_method: 'All',
        store: 0,
        per_page: 100,
        contact_id: selected_contact
    });

    const handleRowClick = (type, id) => {
        if (type == 'delete') {
            Swal.fire({
                title: "Do you want to remove the payment?",
                showDenyButton: true,
                confirmButtonText: "YES",
                denyButtonText: `NO`,
            }).then((result) => {
                if (result.isConfirmed) {
                    axios.post(`/delete-payment/${transactionType}`, { transaction_id: id })
                        .then((response) => {
                            const updatedData = dataPayments.data.filter((item) => item.id !== id);
                            setDataPayments({ ...dataPayments, data: updatedData });
                            Swal.fire({
                                title: "Success!",
                                text: response.data.message,
                                icon: "success",
                                showConfirmButton: false,
                                timer: 2000,
                                timerProgressBar: true,
                            });
                        })
                        .catch((error) => {
                            Swal.fire({ title: error.response.data.error, showConfirmButton: true, icon: "error", })
                            console.error("Deletion failed with errors:", error);
                        });
                }
            });
        } else if (type == 'view_details') {
            setSelectedTransaction(id);
            setViewDetailsModalOpen(true);
        }
    };

    const refreshPayments = (url) => {
        const options = {
            preserveState: true, // Preserves the current component's state
            preserveScroll: true, // Preserves the current scroll position
            only: ["payments"], // Only reload specified properties
            onSuccess: (response) => {
                setDataPayments(response.props.payments);
            },
        };
        router.get(url, searchTerms,
            options);
    };

    const handleSelectPayments = (type) => {
        setPaymentSelect(type);
        if (type == "sales") router.get("/payments/sales?page=1");
        if (type == "purchases") router.get("/payments/purchases?page=1");
    };

    useEffect(() => {
        const total = Object.values(dataPayments.data).reduce((accumulator, current) => {
            return accumulator + parseFloat(current.amount);
        }, 0);
        setTotalAmount(total);
    }, [dataPayments]);

    const handleSearchChange = (input) => {
        if (input?.target) {
            // Handle regular inputs (e.g., TextField)
            const { name, value } = input.target;
            setSearchTerms((prev) => ({ ...prev, [name]: value }));
        } else {
            // Handle Select2 inputs (e.g., contact selection)
            setSearchTerms((prev) => ({
                ...prev,
                contact_id: input?.id, // Store selected contact or null
            }));
        }
    };

    useEffect(() => {
        refreshPayments(window.location.pathname);
    }, [searchTerms]);

    const filterContact =
        contacts?.find((contact) => String(contact.id) === String(searchTerms.contact_id)) ?? null;

    const activeFilterCount = [
        Boolean(searchTerms.contact_id),
        searchTerms.payment_method !== "All",
        Boolean(searchTerms.start_date || searchTerms.end_date),
    ].filter(Boolean).length;

    const clearFilters = () => {
        setSearchTerms((prev) => ({
            ...prev,
            start_date: "",
            end_date: "",
            payment_method: "All",
            contact_id: "",
        }));
    };

    return (
        <AuthenticatedLayout>
            <Head title="Payments" />
            <Box
                sx={{
                    display: "flex",
                    alignItems: "center",
                    justifyContent: "flex-end",
                    flexWrap: "wrap",
                    gap: 1.5,
                    mt: 1,
                    mb: 1,
                }}
            >
                {activeFilterCount > 0 && (
                    <Box
                        sx={{
                            display: "flex",
                            alignItems: "center",
                            flexWrap: { xs: "nowrap", sm: "wrap" },
                            gap: 1,
                            width: { xs: "100%", sm: "auto" },
                            overflowX: { xs: "auto", sm: "visible" },
                            "& .MuiChip-root": { flexShrink: 0 },
                        }}
                    >
                        {(searchTerms.start_date || searchTerms.end_date) && (
                            <Chip
                                size="small"
                                label={`Date: ${searchTerms.start_date || "Any"} → ${searchTerms.end_date || "Any"}`}
                                onDelete={() =>
                                    setSearchTerms((prev) => ({
                                        ...prev,
                                        start_date: "",
                                        end_date: "",
                                    }))
                                }
                            />
                        )}

                        {filterContact && (
                            <Chip
                                size="small"
                                label={`Customer: ${filterContact.name}`}
                                onDelete={() =>
                                    setSearchTerms((prev) => ({ ...prev, contact_id: "" }))
                                }
                            />
                        )}

                        {searchTerms.payment_method !== "All" && (
                            <Chip
                                size="small"
                                label={`Method: ${paymentMethodLabel(searchTerms.payment_method, payment_methods)}`}
                                onDelete={() =>
                                    setSearchTerms((prev) => ({
                                        ...prev,
                                        payment_method: "All",
                                    }))
                                }
                            />
                        )}
                    </Box>
                )}

                <Box
                    sx={{
                        display: "flex",
                        alignItems: "center",
                        flexWrap: "wrap",
                        gap: 1,
                        width: { xs: "100%", sm: "auto" },
                        flex: { xs: "1 1 100%", sm: "0 0 auto" },
                    }}
                >
                    <TextField
                        value={paymentSelect}
                        label="Select payments"
                        onChange={(e) => handleSelectPayments(e.target.value)}
                        required
                        name="payment_type"
                        select
                        size="small"
                        sx={{
                            flex: { xs: "1 1 200px", sm: "0 0 auto" },
                            minWidth: { xs: 0, sm: 240 },
                        }}
                    >
                        <MenuItem value={"sales"}>Sales Payment</MenuItem>
                        <MenuItem value={"purchases"}>
                            Purchase Payment
                        </MenuItem>
                    </TextField>

                    <FilterDialog
                        title="Filter payments"
                        activeFilterCount={activeFilterCount}
                        onClear={clearFilters}
                    >
                        <Grid size={12}>
                            <Autocomplete
                                options={contacts ?? []}
                                value={filterContact}
                                onChange={(event, contact) =>
                                    setSearchTerms((prev) => ({
                                        ...prev,
                                        contact_id: contact?.id ?? "",
                                    }))
                                }
                                getOptionLabel={(option) => option.name ?? ""}
                                isOptionEqualToValue={(option, value) =>
                                    String(option.id) === String(value.id)
                                }
                                renderInput={(params) => (
                                    <TextField {...params} label="Customer" size="small" />
                                )}
                            />
                        </Grid>

                        <Grid size={{ xs: 12, sm: 6 }}>
                            <TextField
                                value={searchTerms.payment_method}
                                label="Payment Method"
                                onChange={handleSearchChange}
                                name="payment_method"
                                size="small"
                                select
                                fullWidth
                            >
                                <MenuItem value={"All"}>All</MenuItem>
                                {payment_methods.map((method) => (
                                    <MenuItem key={method.key} value={method.key}>
                                        {method.name}
                                    </MenuItem>
                                ))}
                                {payment_methods.length === 0 && (
                                    <>
                                        <MenuItem value={"Cash"}>Cash</MenuItem>
                                        <MenuItem value={"Card"}>Card</MenuItem>
                                        <MenuItem value={"Cheque"}>Cheque</MenuItem>
                                    </>
                                )}
                            </TextField>
                        </Grid>

                        <DateRangeFilter
                            startDate={searchTerms.start_date}
                            endDate={searchTerms.end_date}
                            onChange={(start, end) =>
                                setSearchTerms((prev) => ({
                                    ...prev,
                                    start_date: start,
                                    end_date: end,
                                }))
                            }
                            periodSize={{ xs: 12, sm: 6 }}
                            startSize={{ xs: 12, sm: 6 }}
                            endSize={{ xs: 12, sm: 6 }}
                        />
                    </FilterDialog>
                </Box>
            </Box>

            <DataGridContainer reserveBottom={80}>
                <DataGrid
                    rows={dataPayments?.data}
                    columns={columns(handleRowClick, formatCurrency, payment_methods)}
                    hideFooter
                />
            </DataGridContainer>
            <Grid size={12} container spacing={2} sx={{ justifyContent: "end", alignItems: "center", mt: 2 }}>
                <Chip size="large" label={'Total: ' + formatCurrency(totalAmount, false)} color="primary" />
                <CustomPagination
                    refreshTable={refreshPayments}
                    setSearchTerms={setSearchTerms}
                    searchTerms={searchTerms}
                    data={dataPayments}
                ></CustomPagination>
            </Grid>

            {viewDetailsModalOpen && (
                <ViewDetailsDialog
                    open={viewDetailsModalOpen}
                    setOpen={setViewDetailsModalOpen}
                    type={"sale"}
                    selectedTransaction={selectedTransaction}
                />
            )}
        </AuthenticatedLayout>
    );
}
