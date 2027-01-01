import * as React from "react";

import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, usePage } from "@inertiajs/react";
import { DataGrid } from "@mui/x-data-grid";
import {
    Autocomplete,
    Button,
    Box,
    Grid,
    MenuItem,
    TextField,
    Chip,
    CircularProgress,
    IconButton,
    InputAdornment,
    Tooltip,
    Typography,
} from "@mui/material";
import AddIcon from "@mui/icons-material/Add";
import SearchIcon from "@mui/icons-material/Search";
import { IconArchiveOff, IconArchiveRestore, IconBarcode, IconHistory } from "@tabler/icons-react";
import ErrorOutlineIcon from "@mui/icons-material/ErrorOutlined";
import WarningAmberIcon from "@mui/icons-material/WarningAmber";
import EditIcon from "@mui/icons-material/Edit";
import { Link, router } from "@inertiajs/react";
import FindReplaceIcon from "@mui/icons-material/FindReplace";
import StarIcon from "@mui/icons-material/Star";
import StarBorderIcon from "@mui/icons-material/StarBorder";
import BatchModal from "./Partials/BatchModal";
import QuantityModal from "./Partials/QuantityModal";
import CustomPagination from "@/Components/CustomPagination";
import DataGridContainer from "@/Components/DataGridContainer";
import MasterOnly from "@/Components/MasterOnly";
import FilterDialog from "@/Components/FilterDialog";
import { usePosMode } from "@/hooks/usePosMode";
import { useState } from "react";
import numeral from "numeral";
import { useEffect } from "react";
import axios from "axios";
import Swal from "sweetalert2";

import { useTheme } from "@mui/material/styles";
import useMediaQuery from "@mui/material/useMediaQuery";
import ProductsList from "./Partials/ProductsList";
import MUIDatePicker from "@/Components/ui/MUIDatePicker";

const emptyFilters = (perPage = 100) => ({
    store: 0,
    status: "1",
    search_query: "",
    alert_quantity: "",
    sortBy: "default",
    per_page: perPage,
    contact_id: "",
    sleeping_date: "",
});

const statusLabel = (value) => {
    if (String(value) === "0") return "Inactive";
    if (value === "alert") return "Alert";
    if (value === "out_of_stock") return "Out of stock";
    return "Active";
};

const sortLabel = (value) => {
    const labels = {
        default: "Default",
        name_asc: "Name (A to Z)",
        name_desc: "Name (Z to A)",
        quantity_low: "Quantity (Low to High)",
        quantity_high: "Quantity (High to Low)",
        sleeping_most: "Sleeping First",
        active_most: "Active First",
    };
    return labels[value] ?? value;
};

const productColumns = (handleProductEdit, onToggleFeatured, onToggleActive, loadingBatchId) => [
    {
        field: "image_url",
        headerName: "Image",
        width: 100,
        filterable: false,
        sortable: false,
        renderCell: (params) =>
            params.value ? ( // Check if params.value is not null
                <img
                    src={params.value} // Use the value from the image_url field
                    style={{
                        width: "75px",
                        height: "51px",
                        objectFit: "cover",
                        padding: "5px",
                        paddingBottom: "5px",
                        paddingLeft: "0",
                    }} // Adjust the size as needed
                    alt="Product Image" // Alt text for accessibility
                    loading="lazy" // Lazy load the image
                />
            ) : (
                <span
                    style={{
                        width: "100%",
                        height: "100%",
                        objectFit: "cover",
                        padding: "5px",
                        paddingBottom: "5px",
                        paddingLeft: "0",
                    }}
                    className="text-center"
                >
                    No Image
                </span> // Render fallback if no image URL
            ),
    },
    {
        field: "name",
        headerName: "Product Name",
        width: 200,
        renderCell: (params) => (
            <MasterOnly
                fallback={<p className="font-bold">{params.value}</p>}
            >
                <Link
                    underline="hover"
                    className="hover:underline"
                    href={"/products/" + params.row.id + "/edit"}
                >
                    <p className="font-bold">{params.value}</p>
                </Link>
            </MasterOnly>
        ),
    },
    {
        field: "contact_name",
        headerName: "Supplier",
        width: 100,
    },
    { field: "barcode", headerName: "Barcode", width: 170 },
    {
        field: "batch_number",
        headerName: "Batch",
        width: 120,
        renderCell: (params) => (
            <MasterOnly fallback={params.value}>
                <Button
                    onClick={() => handleProductEdit(params.row, "batch")}
                    variant="text"
                    fullWidth
                    sx={{
                        textAlign: "left",
                        fontWeight: "bold",
                        justifyContent: "flex-start",
                    }}
                >
                    {params.value}
                </Button>
            </MasterOnly>
        ),
    },
    {
        field: "cost",
        headerName: "Cost",
        width: 100,
        align: "right",
        headerAlign: "right",
    },
    {
        field: "price",
        headerName: "Price",
        width: 100,
        align: "right",
        headerAlign: "right",
        renderCell: (params) => {
            return numeral(params.value).format("0,0.00");
        },
    },
    {
        field: "valuation",
        headerName: "Valuation",
        width: 100,
        align: "right",
        headerAlign: "right",
        renderCell: (params) => {
            const price = params.row.cost;
            const quantity = params.row.quantity;
            return numeral(price * quantity).format("0,0.00");
        },
    },
    {
        field: "quantity",
        headerName: "Qty",
        width: 130,
        align: "right",
        headerAlign: "right",
        valueGetter: (value) => parseFloat(value),
        renderCell: (params) => {
            const row = params.row;
            const quantity = Number(params.value ?? 0);
            const alertQuantity = Number(row.alert_quantity ?? 0);
            const managed = row.is_stock_managed === undefined ? true : Number(row.is_stock_managed) === 1;

            if (!managed) {
                return (
                    <Tooltip title="Stock is not counted for this product">
                        <Typography
                            variant="body2"
                            color="text.secondary"
                            sx={{ width: "100%", pr: 1, textAlign: "right" }}
                        >
                            Not tracked
                        </Typography>
                    </Tooltip>
                );
            }

            const out = quantity <= 0;
            const low = !out && alertQuantity > 0 && quantity <= alertQuantity;

            const formatQty = (value) => {
                const rounded = Math.round(Number(value) * 100) / 100;

                return Number.isInteger(rounded)
                    ? numeral(rounded).format("0,0")
                    : numeral(rounded).format("0,0.00").replace(/\.?0+$/, "");
            };

            const quantityText = formatQty(quantity);

            const tooltipLines = [
                `Stock ${quantityText}`,
                alertQuantity > 0
                    ? `alert at ${formatQty(alertQuantity)}`
                    : null,
                row.updated_at
                    ? `updated ${new Date(row.updated_at).toLocaleDateString("en-GB", {
                          day: "numeric",
                          month: "short",
                          year: "numeric",
                      })}`
                    : null,
                "click to adjust",
            ].filter(Boolean);

            return (
                <Tooltip title={tooltipLines.join(" · ")}>
                    <Button
                        variant="text"
                        size="small"
                        endIcon={
                            out ? (
                                <ErrorOutlineIcon fontSize="small" />
                            ) : low ? (
                                <WarningAmberIcon fontSize="small" />
                            ) : (
                                <EditIcon fontSize="small" />
                            )
                        }
                        aria-label={`Adjust stock for ${row.name}: ${quantityText}`}
                        onClick={() => handleProductEdit(row, "qty")}
                        sx={{
                            textAlign: "right",
                            fontWeight: "bold",
                            justifyContent: "flex-end",
                            textTransform: "none",
                            fontSize: "0.875rem",
                            minWidth: 0,
                            px: 1,
                            fontVariantNumeric: "tabular-nums",
                            ...(out ? { color: "error.main" } : {}),
                            // The MUI warning colour is too light for text on white.
                            ...(low ? { color: "#8a4b00" } : {}),
                            "& .MuiButton-endIcon": { ml: 0.5 },
                        }}
                    >
                        {quantityText}
                    </Button>
                </Tooltip>
            );
        },
    },
    {
        field: "updated_at",
        headerName: "Last Updated",
        width: 200,
        renderCell: (params) => {
            if (!params.value) return "N/A";
            const date = new Date(params.value);
            return date.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
        },
    },

    {
        field: "action",
        headerName: "Action",
        align: "right",
        headerAlign: "right",
        width: 200,
        renderCell: (params) => {
            return (
                <Box
                    sx={{
                        display: "flex",
                        gap: 1,
                        justifyContent: "flex-end",
                        alignItems: "center",
                        flexWrap: "nowrap",
                        width: "100%",
                    }}
                >
                    {/* <Link href={`/product/${params.row.batch_id}/barcode`}>
                        <QrCode2Icon color="primary" />
                    </Link> */}
                    <Link href={`/product/${params.row.batch_id}/barcode-v2`}>
                        <IconBarcode size={20} stroke={1.8} color="#1976d2" />
                    </Link>
                    {params.row.stock_id &&
                        (params.row.is_stock_managed === undefined ||
                            Number(params.row.is_stock_managed) === 1) && (
                            <Link href={`/quantity/${params.row.stock_id}/log`}>
                                <IconHistory size={20} stroke={1.8} color="#1976d2" />
                            </Link>
                        )}
                    {params.row.is_active === 1 && (
                        <MasterOnly>
                            <IconButton
                                size="small"
                                onClick={() => onToggleActive(params.row.batch_id)}
                                sx={{ cursor: 'pointer' }}
                            >
                                <IconArchiveOff size={20} stroke={1.8} color="#d32f2f" />
                            </IconButton>
                        </MasterOnly>
                    )}
                    {params.row.is_active === 0 && (
                        <MasterOnly>
                            <IconButton
                                size="small"
                                onClick={() => onToggleActive(params.row.batch_id)}
                                sx={{ cursor: 'pointer' }}
                            >
                                <IconArchiveRestore size={20} stroke={1.8} color="#4caf50" />
                            </IconButton>
                        </MasterOnly>
                    )}
                </Box>
            );
        },
    },
    {
        field: "is_featured",
        headerName: "Featured",
        headerAlign: "center",
        renderCell: (params) => {
            const isLoading = loadingBatchId === params.row.batch_id;
            return (
                <MasterOnly fallback={params.value === 1 ? <StarIcon color="primary" /> : <StarBorderIcon color="primary" />}>
                    <IconButton
                        size="small"
                        disabled={isLoading}
                        onClick={() => !isLoading && onToggleFeatured(params.row.batch_id, params.value === 1)}
                    >
                        {isLoading ? (
                            <CircularProgress size={24} />
                        ) : params.value === 1 ? (
                            <StarIcon color="primary" />
                        ) : (
                            <StarBorderIcon color="primary" />
                        )}
                    </IconButton>
                </MasterOnly>
            );
        },
    },
];

export default function Product({ products, stores, contacts }) {
    const theme = useTheme();
    const isMobile = useMediaQuery(theme.breakpoints.down("sm"));
    const auth = usePage().props.auth.user;
    const { isClient } = usePosMode();
    const [batchModalOpen, setBatchModalOpen] = useState(false);
    const [quantityModalOpen, setQuantityModalOpen] = useState(false);
    const [selectedBatch, setSelectedBatch] = useState(null);
    const [selectedProductObj, setSelectedProductObj] = useState(null);
    const [dataProducts, setDataProducts] = useState(products);
    const [dataContacts, setContacts] = useState(contacts);
    const [totalValuation, setTotalValuation] = useState(0);
    const [loadingBatchId, setLoadingBatchId] = useState(null);



    const [filters, setFilters] = useState(() => {
        const urlParams = new URLSearchParams(window.location.search);
        return {
            ...emptyFilters(),
            status: urlParams.get("status") ?? "1",
            sortBy: urlParams.get("sortBy") ?? "default",
        };
    });


    const handleProductEdit = (batchRow, type) => {
        if (type === "batch") {
            // The batch belongs to the master: a client may look at the
            // product, but not change its batch.
            if (isClient) {
                return;
            }

            // Find the parent product object from the flattened batch row
            const parentProduct = dataProducts.data.find(p => p.id === batchRow.id);
            setSelectedBatch(batchRow);
            setSelectedProductObj(parentProduct);
            setBatchModalOpen(true);
        } else if (type === "qty") {
            setSelectedBatch(batchRow);
            setQuantityModalOpen(true);
        }
    };

    const onToggleFeatured = async (batchId, currentIsFeatured) => {
        setLoadingBatchId(batchId);
        try {
            const response = await axios.post(`/productbatch/${batchId}/toggle-featured`);

            if (response.data.success) {
                setDataProducts((prevData) => ({
                    ...prevData,
                    data: prevData.data.map((product) =>
                        product.batch_id === batchId
                            ? { ...product, is_featured: response.data.is_featured ? 1 : 0 }
                            : product
                    ),
                }));

                Swal.fire({
                    icon: 'success',
                    title: response.data.message,
                    position: 'bottom',
                    toast: true,
                    timer: 1500,
                    showConfirmButton: false,
                });
            }
        } catch (error) {
            Swal.fire({
                icon: 'error',
                title: error.response?.data?.message || 'Failed to toggle featured status',
                position: 'bottom',
                toast: true,
                timer: 1500,
                showConfirmButton: false,
            });
        } finally {
            setLoadingBatchId(null);
        }
    };

    const onToggleActive = async (batchId) => {
        setLoadingBatchId(batchId);
        try {
            const response = await axios.post(`/productbatch/${batchId}/toggle-active`);

            if (response.data.success) {
                setDataProducts((prevData) => ({
                    ...prevData,
                    data: prevData.data.map((product) =>
                        product.batch_id === batchId
                            ? { ...product, is_active: response.data.is_active ? 1 : 0 }
                            : product
                    ),
                }));

                Swal.fire({
                    icon: 'success',
                    title: response.data.message,
                    position: 'bottom',
                    toast: true,
                    timer: 1500,
                    showConfirmButton: false,
                });
            }
        } catch (error) {
            Swal.fire({
                icon: 'error',
                title: error.response?.data?.message || 'Failed to toggle active status',
                position: 'bottom',
                toast: true,
                timer: 1500,
                showConfirmButton: false,
            });
        } finally {
            setLoadingBatchId(null);
        }
    };

    const refreshProducts = (urlOrBatch = window.location.pathname) => {
        // Handle both URL string and batch object parameters
        // If a batch object is passed (from BatchModal), use default URL
        const url = typeof urlOrBatch === 'string' ? urlOrBatch : window.location.pathname;

        const options = {
            preserveState: true, // Preserves the current component's state
            preserveScroll: true, // Preserves the current scroll position
            only: ["products"], // Only reload specified properties
            onSuccess: (response) => {
                setDataProducts(response.props.products);
            },
        };
        router.get(url, { ...filters }, options);
    };

    // Filter dialog changes apply live; there is no Apply button.
    const handleDraftChange = (event) => {
        const { name, value } = event.target;
        setFilters((prev) => ({ ...prev, [name]: value }));
    };

    const clearFilters = () => {
        setFilters({
            ...emptyFilters(filters.per_page),
            search_query: filters.search_query,
        });
    };

    const activeFilterCount = [
        Number(filters.store) !== 0,
        Boolean(filters.contact_id),
        Boolean(filters.sleeping_date),
        String(filters.status) !== "1",
        Boolean(filters.alert_quantity),
        filters.sortBy !== "default",
    ].filter(Boolean).length;

    const selectedStore =
        stores?.find((store) => String(store.id) === String(filters.store)) ?? null;
    const selectedContact =
        dataContacts?.find((contact) => String(contact.id) === String(filters.contact_id)) ?? null;


    useEffect(() => {
        const total = Object.values(dataProducts.data).reduce(
            (total, product) => {
                return total + product.cost * product.quantity;
            },
            0
        );
        setTotalValuation(total);
    }, [dataProducts]);

    const [initialized, setInitialized] = useState(false); //To avoid re fetch data on page load
    useEffect(() => {
        if (!initialized) {
            setInitialized(true);
            return; // Skip first run
        }
        refreshProducts(window.location.pathname);
    }, [filters]);

    return (
        <AuthenticatedLayout>
            <Head title="Products" />
            <Grid
                container
                spacing={1}
                sx={{ alignItems: "center" }}
            >
                <Box
                    sx={{
                        display: "flex",
                        alignItems: "center",
                        justifyContent: "flex-end",
                        flexWrap: "wrap",
                        gap: 1.5,
                        mt: 1,
                        mb: 1,
                        width: "100%",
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
                        {selectedStore && (
                            <Chip
                                size="small"
                                label={`Store: ${selectedStore.name}`}
                                onDelete={() =>
                                    setFilters((prev) => ({ ...prev, store: 0 }))
                                }
                            />
                        )}

                        {selectedContact && (
                            <Chip
                                size="small"
                                label={`Supplier: ${selectedContact.name}`}
                                onDelete={() =>
                                    setFilters((prev) => ({ ...prev, contact_id: "" }))
                                }
                            />
                        )}

                        {filters.sleeping_date && (
                            <Chip
                                size="small"
                                label={`Sleeping before: ${filters.sleeping_date}`}
                                onDelete={() =>
                                    setFilters((prev) => ({ ...prev, sleeping_date: "" }))
                                }
                            />
                        )}

                        {String(filters.status) !== "1" && (
                            <Chip
                                size="small"
                                label={`Status: ${statusLabel(filters.status)}`}
                                onDelete={() =>
                                    setFilters((prev) => ({ ...prev, status: "1" }))
                                }
                            />
                        )}

                        {filters.alert_quantity && (
                            <Chip
                                size="small"
                                label={`Alert qty <= ${filters.alert_quantity}`}
                                onDelete={() =>
                                    setFilters((prev) => ({ ...prev, alert_quantity: "" }))
                                }
                            />
                        )}

                        {filters.sortBy !== "default" && (
                            <Chip
                                size="small"
                                label={`Sort: ${sortLabel(filters.sortBy)}`}
                                onDelete={() =>
                                    setFilters((prev) => ({ ...prev, sortBy: "default" }))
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
                            title="Filter products"
                            activeFilterCount={activeFilterCount}
                            onClear={clearFilters}
                        >
                            <Grid size={12}>
                                <Autocomplete
                                    options={dataContacts ?? []}
                                    value={selectedContact}
                                    onChange={(event, contact) =>
                                        setFilters((prev) => ({
                                            ...prev,
                                            contact_id: contact?.id ?? "",
                                        }))
                                    }
                                    getOptionLabel={(option) =>
                                        option.name ? `${option.name} | ${option.balance ?? 0}` : ""
                                    }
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
                                    label="Store"
                                    name="store"
                                    size="small"
                                    fullWidth
                                    select
                                    value={String(filters.store ?? 0)}
                                    onChange={handleDraftChange}
                                >
                                    <MenuItem value="0">All stores</MenuItem>
                                    {(stores ?? []).map((store) => (
                                        <MenuItem key={store.id} value={String(store.id)}>
                                            {store.name}
                                        </MenuItem>
                                    ))}
                                </TextField>
                            </Grid>

                            <Grid size={{ xs: 12, sm: 6 }}>
                                <TextField
                                    label="Status"
                                    name="status"
                                    size="small"
                                    fullWidth
                                    select
                                    value={String(filters.status ?? "1")}
                                    onChange={handleDraftChange}
                                >
                                    <MenuItem value="1">Active</MenuItem>
                                    <MenuItem value="0">Inactive</MenuItem>
                                    <MenuItem value="alert">Alert</MenuItem>
                                    <MenuItem value="out_of_stock">Out of stock</MenuItem>
                                </TextField>
                            </Grid>

                            <Grid size={{ xs: 12, sm: 6 }}>
                                <TextField
                                    label="Alert qty"
                                    name="alert_quantity"
                                    type="number"
                                    size="small"
                                    fullWidth
                                    value={filters.alert_quantity}
                                    onChange={handleDraftChange}
                                />
                            </Grid>

                            <Grid size={{ xs: 12, sm: 6 }}>
                                <MUIDatePicker
                                    label="Sleeping before"
                                    name="sleeping_date"
                                    size="small"
                                    value={filters.sleeping_date}
                                    onChange={(value) =>
                                        handleDraftChange({
                                            target: { name: "sleeping_date", value },
                                        })
                                    }
                                />
                            </Grid>

                            <Grid size={{ xs: 12, sm: 6 }}>
                                <TextField
                                    label="Sort by"
                                    name="sortBy"
                                    size="small"
                                    fullWidth
                                    select
                                    value={filters.sortBy ?? "default"}
                                    onChange={handleDraftChange}
                                >
                                    <MenuItem value="default">Default</MenuItem>
                                    <MenuItem value="name_asc">Name (A to Z)</MenuItem>
                                    <MenuItem value="name_desc">Name (Z to A)</MenuItem>
                                    <MenuItem value="quantity_low">Quantity (Low to High)</MenuItem>
                                    <MenuItem value="quantity_high">Quantity (High to Low)</MenuItem>
                                    <MenuItem value="sleeping_most">Sleeping First</MenuItem>
                                    <MenuItem value="active_most">Active First</MenuItem>
                                </TextField>
                            </Grid>
                        </FilterDialog>

                        <TextField
                            name="search_query"
                            placeholder="Product name or barcode"
                            size="small"
                            value={filters.search_query}
                            onChange={(event) =>
                                setFilters((prev) => ({
                                    ...prev,
                                    search_query: event.target.value,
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

                        <MasterOnly>
                            <Link href="/products/create">
                                <Button
                                    size="small"
                                    variant="contained"
                                    color="success"
                                    startIcon={<AddIcon />}
                                    sx={{ height: 40, whiteSpace: "nowrap" }}
                                >
                                    Add Product
                                </Button>
                            </Link>
                        </MasterOnly>
                    </Box>
                </Box>

                {!isMobile && (
                    <DataGridContainer reserveBottom={80}>
                        <DataGrid
                            rows={dataProducts.data}
                            columns={productColumns(handleProductEdit, onToggleFeatured, onToggleActive, loadingBatchId)}
                            getRowId={(row) =>
                                row.id + row.batch_number + row.store_id
                            }
                            slotProps={{
                                toolbar: {
                                    showQuickFilter: true,
                                    csvOptions: {
                                        fields: productColumns(handleProductEdit, onToggleFeatured, onToggleActive, loadingBatchId)
                                            .filter(col => col.field !== 'image_url' && col.field !== 'valuation' && col.field !== 'action')
                                            .map(col => col.field),
                                    },
                                },
                            }}
                            initialState={{
                                columns: {
                                    columnVisibilityModel: {
                                        cost: false,
                                        created_at: false,
                                        updated_at: false,
                                    },
                                },
                            }}
                            showToolbar
                            hideFooter={true}
                        />
                    </DataGridContainer>
                )}
                {isMobile && (
                    <ProductsList products={dataProducts.data} handleProductEdit={handleProductEdit} />
                )}
                <Grid
                    size={12}
                    spacing={2}
                    container
                    sx={{ justifyContent: "end", alignItems: "center" }}
                >
                    <Chip
                        size="large"
                        label={"Total results : " + dataProducts.total}
                        color="primary"
                    />
                    <Chip
                        size="large"
                        label={
                            "Total valuation : " +
                            numeral(totalValuation).format("0,00.00")
                        }
                        color="primary"
                    />

                    <CustomPagination
                        refreshTable={refreshProducts}
                        setSearchTerms={setFilters}
                        searchTerms={filters}
                        data={dataProducts}
                    ></CustomPagination>
                </Grid>
            </Grid>
            <BatchModal
                batchModalOpen={batchModalOpen}
                setBatchModalOpen={setBatchModalOpen}
                selectedBatch={selectedBatch}
                selectedProduct={selectedProductObj}
                contacts={dataContacts}
                refreshProducts={refreshProducts}
                initialIsNew={!selectedBatch}
            />
            <QuantityModal
                modalOpen={quantityModalOpen}
                setModalOpen={setQuantityModalOpen}
                selectedStock={selectedBatch}
                products={dataProducts.data}
                setProducts={setDataProducts}
                refreshProducts={refreshProducts}
                stores={stores}
            />

        </AuthenticatedLayout>
    );
}
