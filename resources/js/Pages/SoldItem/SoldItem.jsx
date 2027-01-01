import * as React from "react";
import { useState, useEffect } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, Link, router } from "@inertiajs/react";
import Grid from "@mui/material/Grid";
import {
    Autocomplete,
    Box,
    Button,
    Chip,
    IconButton,
    InputAdornment,
    MenuItem,
    TextField,
    Tooltip,
} from "@mui/material";
import FilterDialog from "@/Components/FilterDialog";
import SearchIcon from "@mui/icons-material/Search";
import numeral from "numeral";
import { DataGrid } from "@mui/x-data-grid";

import { IconArrowBackUp } from "@tabler/icons-react";
import CustomPagination from "@/Components/CustomPagination";
import DataGridContainer from "@/Components/DataGridContainer";
import DateRangeFilter from "@/Components/ui/DateRangeFilter";

const columns = () => [
    {
        field: "id",
        headerName: "ID",
        width: 80,
        renderCell: (params) => {
            // Format the date to 'YYYY-MM-DD'
            return "#" + params.value.toString().padStart(4, "0");
        },
    },
    {
        field: "contact_name",
        headerName: "Customer Name",
        width: 200,
        renderCell: (params) => (
            <Tooltip title={"" + params.row.balance} arrow>
                <Button>{params.value}</Button>
            </Tooltip>
        ),
    },
    { field: "barcode", headerName: "Barcode", width: 200, selector: (row) => row.barcode, sortable: true, hideable: true },
    { field: "product_name", headerName: "Product Name", width: 200 },
    {
        field: "quantity",
        headerName: "Quantity",
        width: 100,
        align: "right",
        headerAlign: "right",
        renderCell: (params) => {
            return numeral(params.value).format("0,0.00");
        },
    },
    {
        field: "discount",
        headerName: "Unit Disc.",
        width: 100,
        align: "right",
        headerAlign: "right",
        renderCell: (params) => {
            return numeral(params.value).format("0,0.00");
        },
    },
    {
        field: "unit_cost",
        headerName: "Unit Cost",
        width: 100,
        align: "right",
        headerAlign: "right",
        renderCell: (params) => {
            return numeral(params.value).format("0,0.00");
        },
    },
    {
        field: "unit_price",
        headerName: "Unit Price",
        width: 100,
        align: "right",
        headerAlign: "right",
        renderCell: (params) => {
            return numeral(params.value).format("0,0.00");
        },
    },
    {
        field: "profit",
        headerName: "Profit",
        width: 100,
        align: "right",
        headerAlign: "right",
        renderCell: (params) => {
            return numeral(params.value).format("0,0.00");
        },
    },
    {
        field: "total",
        headerName: "Total",
        width: 120,
        align: "right",
        headerAlign: "right",
        renderCell: (params) => {
            const total = (params.row.unit_price - params.row.discount) * params.row.quantity;

            if (total === 0) {
                return (
                    <span className="bg-green-600 text-white px-2 py-1 rounded-md">
                        Free
                    </span>
                );
            }

            return numeral(total).format("0,0.00");
        },
    },
    {
        field: "sale_date",
        headerName: "Date",
        width: 100,
    },
    {
        field: "action",
        headerName: "Action",
        width: 80,
        renderCell: (params) => {
            if (params.row.quantity < 0) return null;
            return (
                <Link href={`/pos/${params.row.sale_id}/return`}>
                    <IconButton color="primary">
                        <IconArrowBackUp size={20} stroke={1.8} />
                    </IconButton>
                </Link>
            );
        },
    },
];

const emptyFilters = (perPage = 100) => ({
    start_date: "",
    end_date: "",
    store: 0,
    contact_id: "",
    product_id: "",
    status: "all",
    query: "",
    order_by: "default",
    item_type: "all",
    per_page: perPage,
});

const itemTypeLabel = (value) => {
    if (value === "regular") return "Regular";
    if (value === "free") return "Free";
    if (value === "return") return "Return";
    return "All";
};

export default function SoldItem({ sold_items, totals, contacts, products }) {
    const [dataSoldItems, setDataSoldItems] = useState(sold_items);
    const [dataTotals, setDataTotals] = useState(totals ?? {});
    const [searchTerms, setSearchTerms] = useState(emptyFilters());


    const refreshSoldItems = (url = window.location.pathname) => {
        const options = {
            preserveState: true, // Preserves the current component's state
            preserveScroll: true, // Preserves the current scroll position
            only: ["sold_items", "totals"], // Only reload specified properties
            onSuccess: (response) => {
                setDataSoldItems(response.props.sold_items);
                setDataTotals(response.props.totals ?? {});
            },
        };
        router.get(url, { ...searchTerms }, options);
    };

    const [initialized, setInitialized] = useState(false); // To avoid re fetch data on page load
    useEffect(() => {
        if (!initialized) {
            setInitialized(true);
            return; // Skip first run
        }
        refreshSoldItems(window.location.pathname);
    }, [searchTerms]);

    // Filter dialog changes apply live; there is no Apply button.
    const handleDraftChange = (event) => {
        const { name, value } = event.target;
        setSearchTerms((prev) => ({ ...prev, [name]: value }));
    };

    const clearFilters = () => {
        setSearchTerms({
            ...emptyFilters(searchTerms.per_page),
            query: searchTerms.query,
        });
    };

    const activeFilterCount = [
        Boolean(searchTerms.contact_id),
        Boolean(searchTerms.product_id),
        Boolean(searchTerms.start_date || searchTerms.end_date),
        searchTerms.item_type !== "all",
    ].filter(Boolean).length;

    const selectedContact =
        contacts?.find((contact) => String(contact.id) === String(searchTerms.contact_id)) ?? null;
    const selectedProduct =
        products?.find((product) => String(product.id) === String(searchTerms.product_id)) ?? null;

    return (
        <AuthenticatedLayout>
            <Head title="Sold Items" />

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

                    {selectedContact && (
                        <Chip
                            size="small"
                            label={`Customer: ${selectedContact.name}`}
                            onDelete={() =>
                                setSearchTerms((prev) => ({ ...prev, contact_id: "" }))
                            }
                        />
                    )}

                    {selectedProduct && (
                        <Chip
                            size="small"
                            label={`Product: ${selectedProduct.name}`}
                            onDelete={() =>
                                setSearchTerms((prev) => ({ ...prev, product_id: "" }))
                            }
                        />
                    )}

                    {searchTerms.item_type !== "all" && (
                        <Chip
                            size="small"
                            label={`Type: ${itemTypeLabel(searchTerms.item_type)}`}
                            onDelete={() =>
                                setSearchTerms((prev) => ({ ...prev, item_type: "all" }))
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
                        title="Filter sold items"
                        activeFilterCount={activeFilterCount}
                        onClear={clearFilters}
                    >
                        <Grid size={12}>
                            <Autocomplete
                                options={contacts ?? []}
                                value={selectedContact}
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

                        <Grid size={12}>
                            <Autocomplete
                                options={products ?? []}
                                value={selectedProduct}
                                onChange={(event, product) =>
                                    setSearchTerms((prev) => ({
                                        ...prev,
                                        product_id: product?.id ?? "",
                                    }))
                                }
                                getOptionLabel={(option) =>
                                    option.barcode ? `${option.name} — ${option.barcode}` : option.name ?? ""
                                }
                                isOptionEqualToValue={(option, value) =>
                                    String(option.id) === String(value.id)
                                }
                                renderInput={(params) => (
                                    <TextField {...params} label="Product" size="small" />
                                )}
                            />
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
                            size="small"
                        />

                        <Grid size={{ xs: 12, sm: 6 }}>
                            <TextField
                                label="Item type"
                                name="item_type"
                                size="small"
                                fullWidth
                                select
                                value={searchTerms.item_type}
                                onChange={handleDraftChange}
                            >
                                <MenuItem value={"all"}>All</MenuItem>
                                <MenuItem value={"regular"}>Regular</MenuItem>
                                <MenuItem value={"free"}>Free</MenuItem>
                                <MenuItem value={"return"}>Return</MenuItem>
                            </TextField>
                        </Grid>
                    </FilterDialog>

                    <TextField
                        name="query"
                        placeholder="Product name or barcode"
                        size="small"
                        value={searchTerms.query}
                        onChange={(event) =>
                            setSearchTerms((prev) => ({
                                ...prev,
                                query: event.target.value,
                            }))
                        }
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
                    rows={dataSoldItems.data}
                    getRowId={(row) => row.id}
                    columns={columns()}
                    initialState={{
                        columns: {
                            columnVisibilityModel: {
                                barcode: false,
                                profit: false,
                            },
                        },
                    }}
                    hideFooter
                />
            </DataGridContainer>
            <Grid size={12} spacing={2} container sx={{ justifyContent: "end", mt: 2 }}>
                <Chip size="large" label={"Total results : " + dataSoldItems.total} color="primary" />
                <Chip
                    size="large"
                    label={
                        "Total Quantity : " +
                        numeral(dataTotals.total_quantity ?? 0).format("0,0.00")
                    }
                    color="primary"
                />
                <Chip
                    size="large"
                    label={
                        "Total Unit Disc. : " +
                        numeral(dataTotals.total_discount ?? 0).format("0,0.00")
                    }
                    color="primary"
                />
                <Chip
                    size="large"
                    label={
                        "Total Unit Cost : " +
                        numeral(dataTotals.total_unit_cost ?? 0).format("0,0.00")
                    }
                    color="primary"
                />
                <Chip
                    size="large"
                    label={
                        "Total Unit Price : " +
                        numeral(dataTotals.total_unit_price ?? 0).format("0,0.00")
                    }
                    color="primary"
                />
                <Chip
                    size="large"
                    label={
                        "Total Profit : " +
                        numeral(dataTotals.total_profit ?? 0).format("0,0.00")
                    }
                    color="success"
                />

                <CustomPagination
                    refreshTable={refreshSoldItems}
                    setSearchTerms={setSearchTerms}
                    searchTerms={searchTerms}
                    data={dataSoldItems}
                ></CustomPagination>
            </Grid>

        </AuthenticatedLayout>
    );
}
