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
    MenuItem,
    Link,
    InputAdornment
} from "@mui/material";
import SearchIcon from "@mui/icons-material/Search";
import dayjs from "dayjs";
import numeral from "numeral";

import { DataGrid, GridToolbar } from "@mui/x-data-grid";
import CustomPagination from "@/Components/CustomPagination";
import DataGridContainer from "@/Components/DataGridContainer";
import ReloadAccountPopover from "./ReloadAccountPopover";
import DateRangeFilter from "@/Components/ui/DateRangeFilter";
import FilterDialog from "@/Components/FilterDialog";

const columns = (handleRowClick) => [
    {
        field: "id", headerName: "ID", width: 80,
        renderCell: (params) => {
            return params.value.toString().padStart(4, "0");
        },
    },
    {
        field: "sale_date", headerName: "Date", width: 120,
        renderCell: (params) => dayjs(params.value).format("YYYY-MM-DD"),
    },
    { field: "contact_name", headerName: "Customer", width: 150 },
    { field: "account_number", headerName: "Account Number", width: 200,
        renderCell: (params) => (
            <Link underline="hover" href='#' className='hover:underline' onClick={(event) => { event.preventDefault(); handleRowClick(params.row, 'account_edit', event.currentTarget); }}>
                <p className='font-bold'>{params.value}</p>
            </Link>
        ),
     },
    { field: "product_name", headerName: "Product Name", width: 150 },
    {
        field: "reload_amount", headerName: "Reload", width: 100,
        renderCell: (params) => numeral(params.row.unit_price - params.row.additional_commission).format('0,0.00'),
    },
    {
        field: "additional_commission", headerName: "Addl. Comm", width: 150, align: "right", headerAlign: "right",
        renderCell: (params) => numeral(params.value).format('0,0.00'),
    },
    {
        field: "commission", headerName: "Comm", width: 100, align: "right", headerAlign: "right",
        renderCell: (params) => numeral(params.value).format('0,0.00'),
    },
    // { field: "description", headerName: "Description", width: 250 },
];

export default function Reload({ reloads, transactionType }) {
    const [dataReloads, setDataReloads] = useState(reloads);
    const [totalCommission, setTotalCommission] = useState(0);
    const [reloadEditorOpen, setReloadEditorOpen] = useState(false);
    const [reloadEditorAnchor, setReloadEditorAnchor] = useState(null);
    const [selectedReload, setSelectedReload] = useState(null);
    const [searchTerms, setSearchTerms] = useState({
        search_query: '',
        start_date: '',
        end_date: '',
        store: 0,
        per_page: 100,
    });

    const refreshReloads = (url) => {
        const options = {
            preserveState: true, // Preserves the current component's state
            preserveScroll: true, // Preserves the current scroll position
            only: ["reloads"], // Only reload specified properties
            onSuccess: (response) => {
                setDataReloads(response.props.reloads || []);
            },
        };
        router.get(url, searchTerms, options);
    };

    const handleSearchChange = (e) => {
        const { name, value } = e.target;
        setSearchTerms((prev) => ({ ...prev, [name]: value }));
    };

    const [initialized, setInitialized] = useState(false);
    useEffect(() => {
        if (!initialized) {
            setInitialized(true);
            return; // Skip first run
        }
        refreshReloads(window.location.pathname);
    }, [searchTerms]);

    const activeFilterCount = [
        Boolean(searchTerms.start_date || searchTerms.end_date),
    ].filter(Boolean).length;

    const clearFilters = () => {
        setSearchTerms((prev) => ({
            ...prev,
            start_date: "",
            end_date: "",
            search_query: prev.search_query,
        }));
    };

    useEffect(() => {
        const reloadData = dataReloads?.data || [];
        const total = reloadData.reduce((acc, curr) => acc + parseFloat(curr.commission || 0), 0);
        setTotalCommission(total);
    }, [dataReloads]);

    const handleRowClick = (reload, action, anchor = null) => {
        setSelectedReload(reload);
        if (action === 'account_edit') {
            setReloadEditorAnchor(anchor);
            setReloadEditorOpen(true);
        }
    };

    const closeReloadEditor = () => {
        setReloadEditorOpen(false);
        setReloadEditorAnchor(null);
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
                        title="Filter reloads"
                        activeFilterCount={activeFilterCount}
                        onClear={clearFilters}
                    >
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
                        placeholder="Search by account or product name"
                        value={searchTerms.search_query}
                        onChange={handleSearchChange}
                        size="small"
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
                </Box>
            </Box>

            <DataGridContainer reserveBottom={80}>
                <DataGrid
                    rows={dataReloads?.data || []}
                    columns={columns(handleRowClick)}
                    slots={{ toolbar: GridToolbar }}
                    slotProps={{
                        toolbar: {
                            showQuickFilter: true,
                        },
                    }}
                    hideFooter
                />
            </DataGridContainer>
            <Grid size={12} spacing={2} container sx={{ justifyContent: 'end', mt: 2 }}>
                <Chip size="large" label={`Total Commission: ${numeral(totalCommission).format('0,0.00')}`} color="primary" />
                <CustomPagination
                    data={dataReloads}
                    searchTerms={searchTerms}
                    setSearchTerms={setSearchTerms}
                    refreshTable={refreshReloads}
                />
            </Grid>

            <ReloadAccountPopover
                open={reloadEditorOpen && Boolean(selectedReload)}
                anchorEl={reloadEditorAnchor}
                onClose={closeReloadEditor}
                reloadData={selectedReload}
                refreshReloads={refreshReloads}
            />
        </AuthenticatedLayout>
    );
}
