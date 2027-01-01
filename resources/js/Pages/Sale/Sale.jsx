import * as React from "react";
import { useState, useEffect } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, Link, router } from "@inertiajs/react";
import { Autocomplete, Button, Box, IconButton, TextField, MenuItem, Tooltip, Chip, Grid, Menu, ListItemIcon, ListItemText, InputAdornment } from "@mui/material";
import { DataGrid } from "@mui/x-data-grid";
import dayjs from "dayjs";
import Swal from "sweetalert2";
import { useCurrencyFormatter } from '@/lib/currencyFormatter';

import { IconArrowBackUp, IconDotsVertical, IconPencil, IconPrinter, IconTrash } from "@tabler/icons-react";
import SearchIcon from "@mui/icons-material/Search";
import VisibilityIcon from "@mui/icons-material/Visibility";
import PaymentsIcon from "@mui/icons-material/Payments";
import AddPaymentDialog from "@/Components/AddPaymentDialog";
import ViewDetailsDialog from "@/Components/ViewDetailsDialog";
import CustomPagination from "@/Components/CustomPagination";
import DataGridContainer from "@/Components/DataGridContainer";
import SaleSyncBadge from "@/Components/SaleSyncBadge";
import DateRangeFilter from "@/Components/ui/DateRangeFilter";
import FilterDialog from "@/Components/FilterDialog";
import { usePosMode } from "@/hooks/usePosMode";
import useHoverMenu from "@/hooks/useHoverMenu";

import { useTheme } from "@mui/material/styles";
import useMediaQuery from "@mui/material/useMediaQuery";
import SalesList from "./Partials/SalesList";

const columns = (handleRowClick, formatCurrency, isClient, openActionMenu, openActionMenuOnHover, scheduleActionMenuClose) => [
    {
        field: "id",
        headerName: "ID",
        width: 80,
        renderCell: (params) => {
            return "#" + params.value.toString().padStart(4, "0");
        },
    },
    {
        field: "invoice_number",
        headerName: "No",
        width: 170,
        renderCell: (params) => (
            <Tooltip title="View sale details">
                <Button
                    variant="text"
                    size="small"
                    endIcon={<VisibilityIcon fontSize="small" />}
                    onClick={() => handleRowClick(params.row, "view_details")}
                    aria-label={`View sale #${params.value}`}
                    sx={{
                        textTransform: "none",
                        fontWeight: 600,
                        fontSize: "0.875rem",
                        px: 1,
                        minWidth: 0,
                        "& .MuiButton-endIcon": { ml: 0.5 },
                    }}
                >
                    {"#" + params.value.toString().padStart(4, "0")}
                </Button>
            </Tooltip>
        ),
    },
    {
        field: "name", headerName: "Customer Name", width: 200,
        renderCell: (params) => (
            <Tooltip title={'' + params.row.balance} arrow>
                <Button>{params.value}</Button>
            </Tooltip>
        ),
    },
    {
        field: "discount", headerName: "Discount", width: 80, align: 'right', headerAlign: 'right',
        renderCell: (params) => {
            return formatCurrency(params.value, false);
        },
    },
    {
        field: "total_amount", headerName: "Bill Amount", width: 120, align: 'right', headerAlign: 'right',
        renderCell: (params) => {
            return formatCurrency(params.value, false);
        },
    },
    {
        field: "amount_received",
        headerName: "Received",
        width: 150, align: 'right', headerAlign: 'right',
        renderCell: (params) => (
            <Tooltip title="Record a payment">
                <Button
                    onClick={() => handleRowClick(params.row, "add_payment")}
                    variant="text"
                    size="small"
                    endIcon={<PaymentsIcon fontSize="small" />}
                    aria-label={`Record a payment for sale #${params.row.invoice_number}`}
                    fullWidth
                    sx={{
                        textAlign: "right",
                        fontWeight: "bold",
                        justifyContent: "flex-end",
                        textTransform: "none",
                        fontSize: "0.875rem",
                        px: 1,
                        "& .MuiButton-endIcon": { ml: 0.5 },
                    }}
                >
                    {formatCurrency(params.value, false)}
                </Button>
            </Tooltip>
        ),
    },
    {
        field: "change",
        headerName: "Change",
        width: 100, align: 'right', headerAlign: 'right',
        renderCell: (params) => {
            const change = params.row.amount_received - params.row.total_amount;
            return formatCurrency(change, false);
        },
    },
    { field: 'profit_amount', headerName: 'Profit', width: 120 },
    { field: "status", headerName: "Status", width: 100 },
    // On a counter: whether the master has this sale yet. A master owns its
    // sales, so there is nothing to say there.
    ...(isClient
        ? [
              {
                  field: "sync_state",
                  headerName: "Master",
                  width: 140,
                  sortable: false,
                  renderCell: (params) => <SaleSyncBadge sale={params.row} />,
              },
          ]
        : []),
    {
        field: "sale_date",
        headerName: "Date",
        width: 100,
    },
    {
        field: "action",
        headerName: "Actions",
        width: 90,
        sortable: false,
        filterable: false,
        renderCell: (params) => (
            <Tooltip title="Options">
                <IconButton
                    color="primary"
                    aria-label="Sale actions"
                    onClick={(event) => openActionMenu(event.currentTarget, params.row)}
                    onMouseEnter={(event) => openActionMenuOnHover(event.currentTarget, params.row)}
                    onMouseLeave={scheduleActionMenuClose}
                >
                    <IconDotsVertical size={20} stroke={1.8} />
                </IconButton>
            </Tooltip>
        ),
    },
];

export default function Sale({ sales, contacts }) {
    const formatCurrency = useCurrencyFormatter();
    const theme = useTheme();
    const isMobile = useMediaQuery(theme.breakpoints.down("sm"));
    const { isClient } = usePosMode();
    const [selectedTransaction, setSelectedTransaction] = useState(null);
    const [paymentModalOpen, setPaymentModalOpen] = useState(false);
    const [viewDetailsModalOpen, setViewDetailsModalOpen] = useState(false);
    const [selectedContact, setSelectedContact] = useState(null);
    const [amountLimit, setAmountLimit] = useState(0);
    const [dataSales, setDataSales] = useState(sales);
    const [initialized, setInitialized] = useState(false); //To avoid re fetch data on page load
    const [actionSale, setActionSale] = useState(null);
    const actionMenu = useHoverMenu({
        onClose: () => setActionSale(null),
    });

    const openActionMenu = (anchor, sale) => {
        setActionSale(sale);
        actionMenu.openOnClick(anchor);
    };

    const openActionMenuOnHover = (anchor, sale) => {
        setActionSale(sale);
        actionMenu.openOnHover(anchor);
    };

    const closeActionMenu = actionMenu.close;

    const [searchTerms, setSearchTerms] = useState({
        start_date: '',
        end_date: '',
        store: 0,
        contact_id: '',
        status: 'all',
        query: '',
        per_page: 100,
    });
    const filterContact =
        contacts?.find((contact) => String(contact.id) === String(searchTerms.contact_id)) ?? null;

    const activeFilterCount = [
        Boolean(searchTerms.contact_id),
        searchTerms.status && searchTerms.status !== "all",
        Boolean(searchTerms.start_date || searchTerms.end_date),
    ].filter(Boolean).length;

    const clearFilters = () => {
        setSearchTerms((prev) => ({
            start_date: "",
            end_date: "",
            store: 0,
            contact_id: "",
            status: "all",
            query: prev.query,
            per_page: 100,
        }));
    };

    const handleRowClick = (sale, action) => {
        setSelectedTransaction(sale);
        switch (action) {
            case "add_payment":
                const amountLimit = Math.max(
                    0,
                    parseFloat(sale.total_amount) - parseFloat(sale.amount_received)
                );
                setSelectedContact(sale.contact_id);
                setAmountLimit(amountLimit);
                setPaymentModalOpen(true);
                break;
            case "view_details":
                setViewDetailsModalOpen(true);
                break;
            case "delete":
                deleteSale(sale.id);
                break;
            case "edit":
                router.get("/pos/" + sale.id + "/edit");
                break;
            default:
        }
    };

    const deleteSale = (id) => {
        Swal.fire({
            title: 'Are you sure?',
            text: "You won't be able to revert this!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete it!',
            cancelButtonText: 'No, cancel!',
            reverseButtons: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
        }).then((result) => {
            if (result.isConfirmed) {
                axios
                    .delete(`/sales/${id}`)
                    .then(response => {
                        Swal.fire('Deleted!', 'The sale has been deleted.', 'success');
                        refreshSales(window.location.pathname)
                        // Optionally refresh the sales data or update the UI here
                    })
                    .catch(error => {
                        Swal.fire('Error!', error.response.data.error, 'error');
                    });

            }
        });
    };

    const refreshSales = (url) => {
        const options = {
            preserveState: true, // Preserves the current component's state
            preserveScroll: true, // Preserves the current scroll position
            only: ["sales"], // Only reload specified properties
            onSuccess: (response) => {
                setDataSales(response.props.sales);
            },
        };
        router.get(
            url, { ...searchTerms },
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
        if (!initialized) {
            setInitialized(true);
            return;
        }
        refreshSales(window.location.pathname);
    }, [searchTerms]);

    return (
        <AuthenticatedLayout>
            <Head title="Sales" />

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
                        title="Filter sales"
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
                                getOptionLabel={(option) =>
                                    option.name
                                        ? `${option.name} | ${option.balance ?? 0}`
                                        : ""
                                }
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
                                label="Status"
                                name="status"
                                size="small"
                                fullWidth
                                select
                                value={searchTerms.status}
                                onChange={handleSearchChange}
                            >
                                <MenuItem value={"all"}>All</MenuItem>
                                <MenuItem value={"completed"}>Completed</MenuItem>
                                <MenuItem value={"pending"}>Pending</MenuItem>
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
                            size="small"
                        />

                        <Grid size={12}>
                            <TextField
                                label="Invoice number"
                                name="query"
                                size="small"
                                fullWidth
                                value={searchTerms.query}
                                onChange={handleSearchChange}
                            />
                        </Grid>
                    </FilterDialog>

                    <TextField
                        name="query"
                        placeholder="Search by invoice number"
                        size="small"
                        value={searchTerms.query}
                        onChange={handleSearchChange}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault(); // Prevents form submission if inside a form
                                refreshSales(window.location.pathname); // Trigger search on Enter
                            }
                        }}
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

            {!isMobile && (
                <DataGridContainer reserveBottom={80}>
                    <DataGrid
                        rows={dataSales.data}
                        columns={columns(handleRowClick, formatCurrency, isClient, openActionMenu, openActionMenuOnHover, actionMenu.scheduleClose)}
                        initialState={{
                            columns: {
                                columnVisibilityModel: {
                                    profit_amount: false,
                                },
                            },
                        }}
                        hideFooter
                        showToolbar
                    />
                </DataGridContainer>
            )}
            {isMobile && (
                <SalesList sales={dataSales.data} handleRowClick={handleRowClick} />
            )}
            <Grid size={12} container spacing={2} sx={{ justifyContent: "end", alignItems: "center", mt: 2 }}>
                <Chip size="large" label={'Total results : ' + dataSales.total} color="primary" />
                <CustomPagination
                    refreshTable={refreshSales}
                    setSearchTerms={setSearchTerms}
                    searchTerms={searchTerms}
                    data={dataSales}
                ></CustomPagination>
            </Grid>

            <AddPaymentDialog
                open={paymentModalOpen}
                setOpen={setPaymentModalOpen}
                selectedTransaction={selectedTransaction}
                selectedContact={selectedContact}
                amountLimit={amountLimit}
                is_customer={true}
                refreshTable={refreshSales}
            />
            <ViewDetailsDialog
                open={viewDetailsModalOpen}
                setOpen={setViewDetailsModalOpen}
                type={"sale"}
                selectedTransaction={selectedTransaction?.id}
                sale={selectedTransaction}
                onEdit={(sale) => handleRowClick(sale, "edit")}
                onDelete={(sale) => handleRowClick(sale, "delete")}
            />

            <Menu
                anchorEl={actionMenu.anchorEl}
                open={actionMenu.open}
                onClose={closeActionMenu}
                disableScrollLock
                disableAutoFocusItem={actionMenu.openedByHover}
                slotProps={actionMenu.slotProps}
            >
                {actionSale && [
                    <MenuItem
                        key="print"
                        component={Link}
                        href={"/receipt/" + actionSale.id}
                        onClick={closeActionMenu}
                    >
                        <ListItemIcon><IconPrinter size={18} stroke={1.8} color="#1976d2" /></ListItemIcon>
                        <ListItemText>Print Receipt</ListItemText>
                    </MenuItem>,
                    <MenuItem
                        key="print-new"
                        component={Link}
                        href={"/receipt-new/" + actionSale.id}
                        onClick={closeActionMenu}
                    >
                        <ListItemIcon><IconPrinter size={18} stroke={1.8} color="#2e7d32" /></ListItemIcon>
                        <ListItemText>Print New Receipt</ListItemText>
                    </MenuItem>,
                    actionSale.sale_type !== "return" ? (
                        <MenuItem
                            key="return"
                            component={Link}
                            href={`/pos/${actionSale.id}/return`}
                            onClick={closeActionMenu}
                        >
                            <ListItemIcon><IconArrowBackUp size={18} stroke={1.8} color="#0288d1" /></ListItemIcon>
                            <ListItemText>Return Sale</ListItemText>
                        </MenuItem>
                    ) : (
                        <MenuItem key="return" disabled>
                            <ListItemIcon><IconArrowBackUp size={18} stroke={1.8} color="#0288d1" /></ListItemIcon>
                            <ListItemText>Return Sale</ListItemText>
                        </MenuItem>
                    ),
                    <MenuItem
                        key="edit"
                        onClick={() => {
                            const sale = actionSale;
                            closeActionMenu();
                            handleRowClick(sale, "edit");
                        }}
                    >
                        <ListItemIcon><IconPencil size={18} stroke={1.8} color="#ed6c02" /></ListItemIcon>
                        <ListItemText>Edit Sale</ListItemText>
                    </MenuItem>,
                    dayjs(actionSale.created_at).subtract(7, 'day') ? (
                        <MenuItem
                            key="delete"
                            onClick={() => {
                                const sale = actionSale;
                                closeActionMenu();
                                handleRowClick(sale, "delete");
                            }}
                            sx={{ color: "error.main" }}
                        >
                            <ListItemIcon sx={{ color: "error.main" }}>
                                <IconTrash size={18} stroke={1.8} />
                            </ListItemIcon>
                            <ListItemText>Delete Sale</ListItemText>
                        </MenuItem>
                    ) : null,
                ]}
            </Menu>
        </AuthenticatedLayout>
    );
}
