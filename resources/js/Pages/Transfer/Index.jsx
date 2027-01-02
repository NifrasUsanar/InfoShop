import * as React from "react";
import { useState, useEffect } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, Link, router } from "@inertiajs/react";
import {
    Box,
    Button,
    Chip,
    Grid,
    IconButton,
    InputAdornment,
    MenuItem,
    TextField,
    Tooltip,
    Typography,
} from "@mui/material";
import AddIcon from "@mui/icons-material/Add";
import SearchIcon from "@mui/icons-material/Search";
import { IconEye } from "@tabler/icons-react";
import dayjs from "dayjs";
import numeral from "numeral";

import { DataGrid } from "@mui/x-data-grid";
import FilterDialog from "@/Components/FilterDialog";
import DateRangeFilter from "@/Components/ui/DateRangeFilter";
import CustomPagination from "@/Components/CustomPagination";
import DataGridContainer from "@/Components/DataGridContainer";

const STATUS_LABELS = {
    draft: "Draft",
    in_transit: "In transit",
    received: "Received",
    cancelled: "Cancelled",
};

const STATUS_COLORS = {
    draft: "text.secondary",
    in_transit: "warning.dark",
    received: "success.main",
    cancelled: "error.main",
};

const statusLabel = (value) => STATUS_LABELS[value] || value || "";

const formatQty = (value) => {
    const n = Number(value || 0);
    return numeral(n).format(Number.isInteger(n) ? "0,0" : "0,0.00");
};

const columns = [
    {
        field: "reference_no",
        headerName: "Reference",
        width: 150,
        renderCell: (params) => (
            <Typography
                component={Link}
                href={`/transfers/${params.row.id}`}
                variant="body2"
                sx={{ fontWeight: 600, color: "primary.main", textDecoration: "none" }}
            >
                {params.value}
            </Typography>
        ),
    },
    {
        field: "transfer_date",
        headerName: "Date",
        width: 120,
        renderCell: (params) =>
            params.value ? dayjs(params.value).format("DD MMM YYYY") : "",
    },
    {
        field: "from_store",
        headerName: "From store",
        minWidth: 160,
        flex: 1,
        valueGetter: (value, row) => row.from_store?.name || "",
    },
    {
        field: "to_store",
        headerName: "To store",
        minWidth: 160,
        flex: 1,
        valueGetter: (value, row) => row.to_store?.name || "",
    },
    {
        field: "items_count",
        headerName: "Items",
        width: 90,
        align: "right",
        headerAlign: "right",
    },
    {
        field: "total_quantity",
        headerName: "Qty",
        width: 110,
        align: "right",
        headerAlign: "right",
        renderCell: (params) => formatQty(params.value),
    },
    {
        field: "status",
        headerName: "Status",
        width: 130,
        renderCell: (params) => (
            <Typography variant="body2" sx={{ color: STATUS_COLORS[params.value] || "text.primary" }}>
                {statusLabel(params.value)}
            </Typography>
        ),
    },
    {
        field: "created_by",
        headerName: "Created by",
        width: 160,
        valueGetter: (value, row) => row.creator?.name || "",
    },
    {
        field: "action",
        headerName: "Action",
        width: 80,
        align: "right",
        headerAlign: "right",
        sortable: false,
        filterable: false,
        renderCell: (params) => (
            <Tooltip title="View transfer">
                <IconButton
                    component={Link}
                    href={`/transfers/${params.row.id}`}
                    size="small"
                    aria-label={`View ${params.row.reference_no}`}
                >
                    <IconEye size={18} stroke={1.8} />
                </IconButton>
            </Tooltip>
        ),
    },
];

const emptyFilters = (perPage = 50) => ({
    search_query: "",
    status: "",
    from_store_id: "0",
    to_store_id: "0",
    start_date: "",
    end_date: "",
    per_page: perPage,
});

export default function TransferIndex({ transfers, stores }) {
    const [dataTransfers, setDataTransfers] = useState(transfers);
    const [searchTerms, setSearchTerms] = useState(emptyFilters());

    const refreshTransfers = (url = window.location.pathname) => {
        router.get(url, { ...searchTerms }, {
            preserveState: true,
            preserveScroll: true,
            only: ["transfers"],
            onSuccess: (response) => setDataTransfers(response.props.transfers),
        });
    };

    const [initialized, setInitialized] = useState(false);
    useEffect(() => {
        if (!initialized) {
            setInitialized(true);
            return;
        }
        refreshTransfers(window.location.pathname);
    }, [searchTerms]);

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
        Boolean(searchTerms.status),
        Number(searchTerms.from_store_id) !== 0,
        Number(searchTerms.to_store_id) !== 0,
        Boolean(searchTerms.start_date || searchTerms.end_date),
    ].filter(Boolean).length;

    const selectedFrom =
        stores?.find((store) => String(store.id) === String(searchTerms.from_store_id)) ?? null;
    const selectedTo =
        stores?.find((store) => String(store.id) === String(searchTerms.to_store_id)) ?? null;

    return (
        <AuthenticatedLayout>
            <Head title="Stock Transfers" />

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
                                    setSearchTerms((prev) => ({ ...prev, start_date: "", end_date: "" }))
                                }
                            />
                        )}
                        {selectedFrom && (
                            <Chip
                                size="small"
                                label={`From: ${selectedFrom.name}`}
                                onDelete={() =>
                                    setSearchTerms((prev) => ({ ...prev, from_store_id: "0" }))
                                }
                            />
                        )}
                        {selectedTo && (
                            <Chip
                                size="small"
                                label={`To: ${selectedTo.name}`}
                                onDelete={() =>
                                    setSearchTerms((prev) => ({ ...prev, to_store_id: "0" }))
                                }
                            />
                        )}
                        {searchTerms.status && (
                            <Chip
                                size="small"
                                label={`Status: ${statusLabel(searchTerms.status)}`}
                                onDelete={() =>
                                    setSearchTerms((prev) => ({ ...prev, status: "" }))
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
                        title="Filter stock transfers"
                        activeFilterCount={activeFilterCount}
                        onClear={clearFilters}
                    >
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <TextField
                                select
                                fullWidth
                                size="small"
                                label="Status"
                                name="status"
                                value={searchTerms.status}
                                onChange={handleDraftChange}
                            >
                                <MenuItem value="">All</MenuItem>
                                <MenuItem value="draft">Draft</MenuItem>
                                <MenuItem value="in_transit">In transit</MenuItem>
                                <MenuItem value="received">Received</MenuItem>
                                <MenuItem value="cancelled">Cancelled</MenuItem>
                            </TextField>
                        </Grid>
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <TextField
                                select
                                fullWidth
                                size="small"
                                label="From store"
                                name="from_store_id"
                                value={searchTerms.from_store_id}
                                onChange={handleDraftChange}
                            >
                                <MenuItem value="0">All</MenuItem>
                                {stores?.map((store) => (
                                    <MenuItem key={store.id} value={String(store.id)}>
                                        {store.name}
                                    </MenuItem>
                                ))}
                            </TextField>
                        </Grid>
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <TextField
                                select
                                fullWidth
                                size="small"
                                label="To store"
                                name="to_store_id"
                                value={searchTerms.to_store_id}
                                onChange={handleDraftChange}
                            >
                                <MenuItem value="0">All</MenuItem>
                                {stores?.map((store) => (
                                    <MenuItem key={store.id} value={String(store.id)}>
                                        {store.name}
                                    </MenuItem>
                                ))}
                            </TextField>
                        </Grid>
                        <DateRangeFilter
                            startDate={searchTerms.start_date}
                            endDate={searchTerms.end_date}
                            onChange={(startDate, endDate) =>
                                setSearchTerms((prev) => ({
                                    ...prev,
                                    start_date: startDate,
                                    end_date: endDate,
                                }))
                            }
                            startSize={{ xs: 12, sm: 6 }}
                            endSize={{ xs: 12, sm: 6 }}
                            periodSize={{ xs: 12, sm: 6 }}
                        />
                    </FilterDialog>

                    <TextField
                        name="search_query"
                        placeholder="Reference, product or batch"
                        size="small"
                        value={searchTerms.search_query}
                        onChange={handleDraftChange}
                        sx={{
                            flex: { xs: "1 1 170px", sm: "0 0 320px" },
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
                        onClick={() => router.visit("/transfers/create")}
                    >
                        New Transfer
                    </Button>
                </Box>
            </Box>

            <DataGridContainer reserveBottom={80}>
                <DataGrid
                    rows={dataTransfers?.data ?? []}
                    columns={columns}
                    getRowId={(row) => row.id}
                    hideFooter
                />
            </DataGridContainer>

            <Grid size={12} container sx={{ justifyContent: "end", alignItems: "center", mt: 2 }}>
                <CustomPagination
                    refreshTable={refreshTransfers}
                    setSearchTerms={setSearchTerms}
                    searchTerms={searchTerms}
                    data={dataTransfers ?? { data: [], total: 0 }}
                />
            </Grid>
        </AuthenticatedLayout>
    );
}
