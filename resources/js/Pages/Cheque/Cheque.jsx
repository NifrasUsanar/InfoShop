import * as React from "react";
import { useState, useEffect } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router } from "@inertiajs/react";
import Grid from "@mui/material/Grid";
import {
    Button,
    Box,
    TextField,
    Chip,
    InputAdornment,
    MenuItem,
    Link,
} from "@mui/material";
import FilterDialog from "@/Components/FilterDialog";
import SearchIcon from "@mui/icons-material/Search";
import AddIcon from "@mui/icons-material/Add";
import dayjs from "dayjs";
import numeral from "numeral";

import { DataGrid } from "@mui/x-data-grid";
import CustomPagination from "@/Components/CustomPagination";
import DataGridContainer from "@/Components/DataGridContainer";
import ChequeFormDialog from "./ChequeFormDialog";
import DateRangeFilter from "@/Components/ui/DateRangeFilter";

const columns = (handleRowClick) => [
    {
        field: "id", headerName: "ID", width: 80,
        renderCell: (params) => {
            return params.value.toString().padStart(4, "0"); // Formats ID as 4-digit padded number
        },
    },
    {
        field: "cheque_date", headerName: "Cheque Date", width: 120,
        renderCell: (params) => dayjs(params.value).format("YYYY-MM-DD"), // Formats the date
    },
    {
        field: "cheque_number", headerName: "Cheque Number", width: 200,
        renderCell: (params) => (
            <Link underline="hover" href="#" className="hover:underline" onClick={(event) => {
                event.preventDefault();
                handleRowClick(params.row, 'cheque_edit'); // Updated action to reflect cheque editing
            }}>
                <p className="font-bold">{params.value}</p>
            </Link>
        ),
    },
    {
        field: "name", headerName: "Payee/Drawer", width: 150 // Updated to reflect the "name" column (payee or drawer)
    },
    {
        field: "amount", headerName: "Amount", width: 150, align: "right", headerAlign: "right",
        renderCell: (params) => numeral(params.value).format('0,0.00'), // Formats amount with commas and 2 decimal places
    },
    {
        field: "bank", headerName: "Bank", width: 200 // Added a column for the bank name
    },
    {
        field: "status", headerName: "Status", width: 150, align: "right", headerAlign: "right",
        renderCell: (params) => (
            <span className={`status-${params.value.toLowerCase()}`}>
                {params.value.toUpperCase()}
            </span>
        ),
    },
    {
        field: "days", headerName: "Days", width: 150,
        renderCell: (params) => {
            const chequeDate = dayjs(params.row.cheque_date).startOf('day');
            const today = dayjs().startOf('day');
            const remainingDays = chequeDate.diff(today, 'day');
            const isPending = params.row.status === 'pending';

            return (
                <span
                    style={{
                        color: isPending && remainingDays < 0 ? "red" : "inherit", // Red if remainingDays < 0 and status is pending
                    }}
                >
                    {isPending
                        ? remainingDays >= 0
                            ? `${remainingDays} days remaining`
                            : `${remainingDays} days passed`
                        : "---"}
                </span>
            );
        },
    },
    {
        field: "direction", headerName: "Direction", width: 120,
        renderCell: (params) => (
            params.value === "issued" ? "Issued" : "Received" // Converts direction to readable text
        ),
    },
    {
        field: "remark", headerName: "Remark", width: 200,
        renderCell: (params) => (
            <span title={params.value}>{params.value}</span> // Displays remark with a tooltip
        ),
    },
];

const emptyFilters = (perPage = 100) => ({
    start_date: "",
    end_date: "",
    search_query: "",
    status: "pending",
    direction: "all",
    store: 0,
    per_page: perPage,
});

const directionLabel = (value) => {
    if (value === "issued") return "Issued";
    if (value === "received") return "Received";
    return "All";
};

const statusLabel = (value) => {
    if (!value) return "All";
    return value.charAt(0).toUpperCase() + value.slice(1);
};

export default function Cheque({ cheques, stores }) {
    const [dataCheques, setDataCheques] = useState(cheques);
    const [totalAmount, setTotalAmount] = useState(0);
    const [chequeModalOpen, setChequeModalOpen] = useState(false);
    const [selectedCheque, setSelectedCheque] = useState(0);
    const [searchTerms, setSearchTerms] = useState(emptyFilters());


    const refreshCheques = (url = window.location.pathname) => {
        const options = {
            preserveState: true,
            preserveScroll: true,
            only: ["cheques"],
            onSuccess: (response) => {
                setDataCheques(response.props.cheques || []);
            },
        };
        router.get(url, { ...searchTerms }, options);
    };

    const [initialized, setInitialized] = useState(false);
    useEffect(() => {
        if (!initialized) {
            setInitialized(true);
            return; // Skip first run
        }
        refreshCheques(window.location.pathname);
    }, [searchTerms]);

    useEffect(() => {
        const total = dataCheques.data.reduce((acc, curr) => acc + (parseFloat(curr.amount) || 0), 0);
        setTotalAmount(total);
    }, [dataCheques]);

    // Filter dialog changes apply live; there is no Apply button.
    const handleDraftChange = (event) => {
        const { name, value } = event.target;
        setSearchTerms((prev) => ({ ...prev, [name]: value }));
    };

    const clearFilters = () => {
        setSearchTerms({
            ...emptyFilters(searchTerms.per_page),
            search_query: searchTerms.search_query,
        });
    };

    const activeFilterCount = [
        Boolean(searchTerms.store && Number(searchTerms.store) !== 0),
        searchTerms.direction !== "all",
        searchTerms.status !== "pending",
        Boolean(searchTerms.start_date || searchTerms.end_date),
    ].filter(Boolean).length;

    const selectedStore =
        stores?.find((store) => String(store.id) === String(searchTerms.store)) ?? null;

    const handleRowClick = (cheque, action) => {
        setSelectedCheque(cheque);
        if (action == 'cheque_edit') {
            setChequeModalOpen(true);
        }
    };

    return (
        <AuthenticatedLayout>
            <Head title="Cheques" />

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
                                label={`Date: ${searchTerms.start_date || "Any"} to ${searchTerms.end_date || "Any"}`}
                                onDelete={() =>
                                    setSearchTerms((prev) => ({
                                        ...prev,
                                        start_date: "",
                                        end_date: "",
                                    }))
                                }
                            />
                        )}

                        {selectedStore && (
                            <Chip
                                size="small"
                                label={`Store: ${selectedStore.name}`}
                                onDelete={() =>
                                    setSearchTerms((prev) => ({ ...prev, store: 0 }))
                                }
                            />
                        )}

                        {searchTerms.direction !== "all" && (
                            <Chip
                                size="small"
                                label={`Direction: ${directionLabel(searchTerms.direction)}`}
                                onDelete={() =>
                                    setSearchTerms((prev) => ({ ...prev, direction: "all" }))
                                }
                            />
                        )}

                        {searchTerms.status !== "pending" && (
                            <Chip
                                size="small"
                                label={`Status: ${statusLabel(searchTerms.status)}`}
                                onDelete={() =>
                                    setSearchTerms((prev) => ({ ...prev, status: "pending" }))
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
                        title="Filter cheques"
                        activeFilterCount={activeFilterCount}
                        onClear={clearFilters}
                    >
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <TextField
                                label="Store"
                                name="store"
                                size="small"
                                fullWidth
                                select
                                value={searchTerms.store}
                                onChange={handleDraftChange}
                            >
                                <MenuItem value={0}>All</MenuItem>
                                {stores?.map((store) => (
                                    <MenuItem key={store.id} value={store.id}>
                                        {store.name}
                                    </MenuItem>
                                ))}
                            </TextField>
                        </Grid>

                        <Grid size={{ xs: 12, sm: 6 }}>
                            <TextField
                                label="Direction"
                                name="direction"
                                size="small"
                                fullWidth
                                select
                                value={searchTerms.direction}
                                onChange={handleDraftChange}
                            >
                                <MenuItem value={"all"}>All</MenuItem>
                                <MenuItem value={"issued"}>Issued</MenuItem>
                                <MenuItem value={"received"}>Received</MenuItem>
                            </TextField>
                        </Grid>

                        <Grid size={{ xs: 12, sm: 6 }}>
                            <TextField
                                label="Status"
                                name="status"
                                size="small"
                                fullWidth
                                select
                                value={searchTerms.status}
                                onChange={handleDraftChange}
                            >
                                <MenuItem value={"all"}>All</MenuItem>
                                <MenuItem value={"pending"}>Pending</MenuItem>
                                <MenuItem value={"completed"}>Completed</MenuItem>
                                <MenuItem value={"alert"}>Alert</MenuItem>
                                <MenuItem value={"bounced"}>Bounced</MenuItem>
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

                    <TextField
                        name="search_query"
                        placeholder="Cheque number, payee, or bank"
                        size="small"
                        value={searchTerms.search_query}
                        onChange={(event) =>
                            setSearchTerms((prev) => ({
                                ...prev,
                                search_query: event.target.value,
                            }))
                        }
                        sx={{
                            flex: { xs: "1 1 170px", sm: "0 0 340px" },
                            minWidth: 0,
                            height: 40,
                        }}
                        slotProps={{
                            input: {
                                startAdornment: (
                                    <InputAdornment position="start">
                                        <SearchIcon fontSize="small" />
                                    </InputAdornment>
                                ),
                            },
                        }}
                    />

                    <Button
                        variant="contained"
                        color="success"
                        size="small"
                        startIcon={<AddIcon />}
                        sx={{ height: 40, whiteSpace: "nowrap" }}
                        onClick={() => {
                            setSelectedCheque(null);
                            setChequeModalOpen(true);
                        }}
                    >
                        Add Cheque
                    </Button>
                </Box>
            </Box>

            <DataGridContainer reserveBottom={80}>
                <DataGrid
                    rows={dataCheques?.data}
                    columns={columns(handleRowClick)}
                    hideFooter
                />
            </DataGridContainer>

            <Grid size={12} spacing={2} container sx={{ justifyContent: "end", alignItems: "center", mt: 2 }}>
                <Chip size="large" label={`Total Amount: ${numeral(totalAmount).format('0,0.00')}`} color="primary" />
                <CustomPagination
                    refreshTable={refreshCheques}
                    setSearchTerms={setSearchTerms}
                    searchTerms={searchTerms}
                    data={dataCheques}
                />
            </Grid>

            {/* Cheque Form Dialog */}
            <ChequeFormDialog
                open={chequeModalOpen}
                selectedCheque={selectedCheque}
                refreshCheques={refreshCheques}
                setOpen={setChequeModalOpen}
                stores={stores}
            />
        </AuthenticatedLayout>
    );
}
