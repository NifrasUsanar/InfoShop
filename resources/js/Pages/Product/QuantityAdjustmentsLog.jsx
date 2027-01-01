import * as React from "react";
import { useState, useEffect } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router } from "@inertiajs/react";
import {
    Box,
    Chip,
    Grid,
    InputAdornment,
    MenuItem,
    TextField,
    Typography,
} from "@mui/material";
import SearchIcon from "@mui/icons-material/Search";
import dayjs from "dayjs";
import numeral from "numeral";

import { DataGrid } from "@mui/x-data-grid";
import FilterDialog from "@/Components/FilterDialog";
import DateRangeFilter from "@/Components/ui/DateRangeFilter";
import CustomPagination from "@/Components/CustomPagination";
import DataGridContainer from "@/Components/DataGridContainer";

const formatQuantity = (value) => numeral(value ?? 0).format("0,0.00");

const columns = [
    {
        field: "created_at",
        headerName: "Date",
        width: 170,
        renderCell: (params) => dayjs(params.value).format("DD MMM YYYY HH:mm"),
    },
    {
        field: "name",
        headerName: "Product",
        minWidth: 200,
        flex: 1,
    },
    {
        field: "type",
        headerName: "Type",
        width: 130,
        renderCell: (params) => (
            <Typography variant="body2">
                {params.value === "sale" ? "Sale" : "Adjustment"}
            </Typography>
        ),
    },
    {
        field: "adjusted_quantity",
        headerName: "Adjusted Qty",
        width: 140,
        align: "right",
        headerAlign: "right",
        renderCell: (params) => {
            const quantity = Number(params.value ?? 0);
            const formatted = formatQuantity(Math.abs(quantity));
            const label =
                quantity > 0 ? `+${formatted}` : quantity < 0 ? `-${formatted}` : formatted;

            return (
                <Typography
                    variant="body2"
                    sx={{
                        color: quantity < 0 ? "error.main" : quantity > 0 ? "success.main" : "text.secondary",
                    }}
                >
                    {label}
                </Typography>
            );
        },
    },
    {
        field: "resulting_stock",
        headerName: "Stock",
        width: 180,
        align: "right",
        headerAlign: "right",
        renderCell: (params) => {
            const previous = Number(params.row.previous_stock ?? 0);
            const resulting = Number(params.row.resulting_stock ?? 0);

            return (
                <Typography variant="body2">
                    {formatQuantity(previous)} → {formatQuantity(resulting)}
                </Typography>
            );
        },
    },
    {
        field: "reason",
        headerName: "Reason",
        minWidth: 220,
        flex: 1,
    },
];

const emptyFilters = (perPage = 50) => ({
    search_query: "",
    type: "all",
    start_date: "",
    end_date: "",
    per_page: perPage,
});

const typeLabel = (value) => {
    if (value === "sale") return "Sale";
    if (value === "adjustment") return "Adjustment";
    return "All";
};

export default function QuantityAdjustmentsLog({ adjustments }) {
    const [dataAdjustments, setDataAdjustments] = useState(adjustments);
    const [searchTerms, setSearchTerms] = useState(emptyFilters());

    const refreshAdjustments = (url = window.location.pathname) => {
        const options = {
            preserveState: true,
            preserveScroll: true,
            only: ["adjustments"],
            onSuccess: (response) => {
                setDataAdjustments(response.props.adjustments);
            },
        };
        router.get(url, { ...searchTerms }, options);
    };

    const [initialized, setInitialized] = useState(false);
    useEffect(() => {
        if (!initialized) {
            setInitialized(true);
            return;
        }
        refreshAdjustments(window.location.pathname);
    }, [searchTerms]);

    const handleFilterChange = (event) => {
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
        searchTerms.type !== "all",
        Boolean(searchTerms.start_date || searchTerms.end_date),
    ].filter(Boolean).length;

    return (
        <AuthenticatedLayout>
            <Head title="Adjustment Log" />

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

                        {searchTerms.type !== "all" && (
                            <Chip
                                size="small"
                                label={`Type: ${typeLabel(searchTerms.type)}`}
                                onDelete={() =>
                                    setSearchTerms((prev) => ({ ...prev, type: "all" }))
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
                        title="Filter quantity log"
                        activeFilterCount={activeFilterCount}
                        onClear={clearFilters}
                    >
                        <Grid size={{ xs: 12, sm: 6 }}>
                            <TextField
                                label="Type"
                                name="type"
                                size="small"
                                fullWidth
                                select
                                value={searchTerms.type}
                                onChange={handleFilterChange}
                            >
                                <MenuItem value="all">All</MenuItem>
                                <MenuItem value="adjustment">Adjustment</MenuItem>
                                <MenuItem value="sale">Sale</MenuItem>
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
                            startLabel="Start Date"
                            endLabel="End Date"
                            startName="start_date"
                            endName="end_date"
                            startSize={{ xs: 12, sm: 6 }}
                            endSize={{ xs: 12, sm: 6 }}
                            periodSize={{ xs: 12, sm: 6 }}
                        />
                    </FilterDialog>

                    <TextField
                        name="search_query"
                        placeholder="Product or reason"
                        size="small"
                        value={searchTerms.search_query}
                        onChange={handleFilterChange}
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
                    rows={dataAdjustments?.data ?? []}
                    getRowId={(row) => row.row_key}
                    columns={columns}
                    hideFooter
                />
            </DataGridContainer>

            <Grid size={12} container sx={{ justifyContent: "end", alignItems: "center", mt: 2 }}>
                <CustomPagination
                    refreshTable={refreshAdjustments}
                    setSearchTerms={setSearchTerms}
                    searchTerms={searchTerms}
                    data={dataAdjustments ?? { data: [], total: 0 }}
                />
            </Grid>
        </AuthenticatedLayout>
    );
}
