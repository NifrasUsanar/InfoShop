import * as React from "react";

import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router, Link, usePage } from "@inertiajs/react";
import { useState, useEffect } from "react";
import { DataGrid } from "@mui/x-data-grid";
import Grid from "@mui/material/Grid";
import {
    Autocomplete,
    Button,
    Box,
    Chip,
    IconButton,
    MenuItem,
    TextField,
} from "@mui/material";
import AddIcon from "@mui/icons-material/Add";
import VisibilityIcon from '@mui/icons-material/Visibility';
import DeleteIcon from '@mui/icons-material/HighlightOff';
import dayjs from "dayjs";
import numeral from "numeral";
import axios from "axios";
import Swal from "sweetalert2";
import AddPaymentDialog from "@/Components/AddPaymentDialog";
import ViewDetailsDialog from "@/Components/ViewDetailsDialog";
import CustomPagination from "@/Components/CustomPagination";
import DataGridContainer from "@/Components/DataGridContainer";
import MasterOnly from "@/Components/MasterOnly";
import DateRangeFilter from "@/Components/ui/DateRangeFilter";
import FilterDialog from "@/Components/FilterDialog";

const columns = (handleRowClick, canDelete) => [
    { field: "id", headerName: "ID", width: 80 },
    { field: "name", headerName: "Vendor Name", width: 200 },
    {
        field: "discount", headerName: "Discount", width: 100, align: 'right', headerAlign: 'right',
        renderCell: (params) => {
            return numeral(params.value).format('0,0.00');
        },
    },
    {
        field: "total_amount", headerName: "Total Amount", width: 120, align: 'right', headerAlign: 'right',
        renderCell: (params) => {
            return numeral(params.value).format('0,0.00');
        },
    },
    {
        field: "amount_paid",
        headerName: "Amount Paid",
        width: 120, align: 'right', headerAlign: 'right',
        renderCell: (params) => (
            <Button
                onClick={() => handleRowClick(params.row, "add_payment")}
                variant="text"
                fullWidth
                sx={{
                    textAlign: "left",
                    fontWeight: "bold",
                    justifyContent: "flex-end",
                }}
            >
                {numeral(params.value).format('0,0.00')}
            </Button>
        ),
    },
    {
        field: "purchase_date",
        headerName: "Date",
        width: 120,
        renderCell: (params) => {
            // Format the date to 'YYYY-MM-DD'
            return dayjs(params.value).format("YYYY-MM-DD");
        },
    },
    {
        field: "status",
        headerName: "Status",
        width: 100,
    },
    {
        field: "action",
        headerName: "Actions",
        width: 150,
        renderCell: (params) => (
            <>
                <IconButton
                    sx={{ ml: "0.3rem" }}
                    color="primary"
                    onClick={() => handleRowClick(params.row, "view_details")}
                >
                    <VisibilityIcon />
                </IconButton>
                {canDelete && (
                    <IconButton
                        color="error"
                        onClick={() => handleRowClick(params.row, "delete")}
                    >
                        <DeleteIcon />
                    </IconButton>
                )}
            </>
        ),
    },
];

export default function Purchases({ purchases, contacts }) {
    const auth = usePage().props.auth.user;
    const canDelete = ["admin", "super-admin"].includes(auth?.user_role);
    const [selectedTransaction, setSelectedTransaction] = useState(null);
    const [paymentModalOpen, setPaymentModalOpen] = useState(false);
    const [viewPaymentsModalOpen, setViewPaymentsModalOpen] = useState(false);
    const [selectedContact, setSelectedContact] = useState(null);
    const [amountLimit, setAmountLimit] = useState(0);

    const [dataPurchases, setDataPurchases] = useState(purchases);

    const [searchTerms, setSearchTerms] = useState({
        start_date: '',
        search_query: '',
        end_date: '',
        status: 'all',
        store: 0,
        per_page: 100,
        contact_id: ''
    });

    const handleRowClick = (purchase, action) => {
        setSelectedTransaction(purchase);
        if (action == "add_payment") {
            const amountLimit =
                parseFloat(purchase.total_amount) -
                parseFloat(purchase.amount_paid);
            setSelectedContact(purchase.contact_id);
            setAmountLimit(amountLimit);
            setPaymentModalOpen(true);
        } else if (action == "view_details") {
            setViewPaymentsModalOpen(true);
        } else if (action == "delete") {
            Swal.fire({
                title: "Delete this purchase?",
                text: "Stock, payments and vendor balance will be reversed for today's purchase. This cannot be undone from the UI.",
                icon: "warning",
                showCancelButton: true,
                confirmButtonText: "Yes, delete it!",
                cancelButtonText: "Cancel",
                confirmButtonColor: "#d33",
            }).then((result) => {
                if (!result.isConfirmed) return;
                axios
                    .delete(`/purchases/${purchase.id}`)
                    .then((response) => {
                        Swal.fire({
                            icon: "success",
                            title: response.data.success || "Purchase deleted",
                            timer: 1500,
                            showConfirmButton: false,
                        });
                        refreshPurchases(window.location.pathname);
                    })
                    .catch((error) => {
                        Swal.fire({
                            icon: "error",
                            title: "Delete failed",
                            text: error.response?.data?.error || "Something went wrong.",
                        });
                    });
            });
        }
    };

    const refreshPurchases = (url) => {
        const options = {
            preserveState: true, // Preserves the current component's state
            preserveScroll: true, // Preserves the current scroll position
            only: ["purchases"], // Only reload specified properties
            onSuccess: (response) => {
                setDataPurchases(response.props.purchases);
            },
        };
        router.get(
            url, searchTerms,
            options
        );
    };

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
        refreshPurchases(window.location.pathname);
    }, [searchTerms]);

    const filterContact =
        contacts?.find((contact) => String(contact.id) === String(searchTerms.contact_id)) ?? null;

    const activeFilterCount = [
        Boolean(searchTerms.contact_id),
        searchTerms.status !== "all",
        Boolean(searchTerms.start_date || searchTerms.end_date),
    ].filter(Boolean).length;

    const clearFilters = () => {
        setSearchTerms((prev) => ({
            ...prev,
            start_date: "",
            end_date: "",
            status: "all",
            contact_id: "",
        }));
    };

    return (
        <AuthenticatedLayout>
            <Head title="Purchases" />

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
                                label={`Supplier: ${filterContact.name}`}
                                onDelete={() =>
                                    setSearchTerms((prev) => ({ ...prev, contact_id: "" }))
                                }
                            />
                        )}

                        {searchTerms.status !== "all" && (
                            <Chip
                                size="small"
                                label={`Status: ${searchTerms.status === "completed" ? "Completed" : "Pending"}`}
                                onDelete={() =>
                                    setSearchTerms((prev) => ({ ...prev, status: "all" }))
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
                    <FilterDialog
                        title="Filter purchases"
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
                                    <TextField {...params} label="Supplier" size="small" />
                                )}
                            />
                        </Grid>

                        <Grid size={{ xs: 12, sm: 6 }}>
                            <TextField
                                value={searchTerms.status}
                                label="Status"
                                onChange={handleSearchChange}
                                name="status"
                                select
                                fullWidth
                                size="small"
                            >
                                <MenuItem value={"all"}>All</MenuItem>
                                <MenuItem value={"completed"}>Completed</MenuItem>
                                <MenuItem value={"pending"}>Pending</MenuItem>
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

                    <MasterOnly>
                        <Link href="/purchase/create">
                            <Button
                                variant="contained"
                                color="success"
                                size="small"
                                startIcon={<AddIcon />}
                                sx={{ height: 40, whiteSpace: "nowrap" }}
                            >
                                Add Purchase
                            </Button>
                        </Link>
                    </MasterOnly>
                </Box>
            </Box>

            <DataGridContainer reserveBottom={80}>
                <DataGrid
                    rowHeight={50}
                    rows={dataPurchases.data}
                    columns={columns(handleRowClick, canDelete)}
                    hideFooter
                />
            </DataGridContainer>
            <Grid size={12} container sx={{ justifyContent: "end", mt: 2 }}>
                <CustomPagination
                    refreshTable={refreshPurchases}
                    setSearchTerms={setSearchTerms}
                    searchTerms={searchTerms}
                    data={dataPurchases}
                ></CustomPagination>
            </Grid>
            <AddPaymentDialog
                open={paymentModalOpen}
                setOpen={setPaymentModalOpen}
                selectedTransaction={selectedTransaction}
                selectedContact={selectedContact}
                amountLimit={amountLimit}
                is_customer={false}
                refreshTable={refreshPurchases}
            />
            <ViewDetailsDialog
                open={viewPaymentsModalOpen}
                setOpen={setViewPaymentsModalOpen}
                type={"purchase"}
                selectedTransaction={selectedTransaction?.id}
            />
        </AuthenticatedLayout>
    );
}
