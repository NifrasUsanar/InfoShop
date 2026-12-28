import * as React from "react";
import { useState, useEffect } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, Link, router } from "@inertiajs/react";
import { Button, Box, IconButton, TextField, MenuItem, Tooltip, Chip, Grid, Menu, ListItemIcon, ListItemText } from "@mui/material";
import { DataGrid } from "@mui/x-data-grid";
import Select2 from "react-select";
import dayjs from "dayjs";
import Swal from "sweetalert2";
import { useCurrencyFormatter } from '@/lib/currencyFormatter';

import PrintIcon from "@mui/icons-material/Print";
import KeyboardReturnIcon from '@mui/icons-material/KeyboardReturn';
import HighlightOffIcon from '@mui/icons-material/HighlightOff';
import EditIcon from "@mui/icons-material/Edit";
import MoreVertIcon from "@mui/icons-material/MoreVert";
import AddPaymentDialog from "@/Components/AddPaymentDialog";
import ViewDetailsDialog from "@/Components/ViewDetailsDialog";
import CustomPagination from "@/Components/CustomPagination";
import SaleSyncBadge from "@/Components/SaleSyncBadge";
import { usePosMode } from "@/hooks/usePosMode";

import { useTheme } from "@mui/material/styles";
import useMediaQuery from "@mui/material/useMediaQuery";
import SalesList from "./Partials/SalesList";

const columns = (handleRowClick, formatCurrency, isClient, openActionMenu) => [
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
        width: 160,
        renderCell: (params) => (
            <Button
                variant="text"
                onClick={() => handleRowClick(params.row, "view_details")}
            >
                {"#" + params.value.toString().padStart(4, "0")}
            </Button>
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
        width: 130, align: 'right', headerAlign: 'right',
        renderCell: (params) => (
            <Button
                onClick={() => handleRowClick(params.row, "add_payment")}
                variant="text"
                fullWidth
                sx={{
                    textAlign: "right",
                    fontWeight: "bold",
                    justifyContent: "flex-end",
                }}
            >
                {formatCurrency(params.value, false)}
            </Button>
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
                >
                    <MoreVertIcon />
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
    const [actionMenuAnchor, setActionMenuAnchor] = useState(null);
    const [actionSale, setActionSale] = useState(null);

    const openActionMenu = (anchor, sale) => {
        setActionMenuAnchor(anchor);
        setActionSale(sale);
    };

    const closeActionMenu = () => {
        setActionMenuAnchor(null);
        setActionSale(null);
    };

    const [searchTerms, setSearchTerms] = useState({
        start_date: '',
        end_date: '',
        store: 0,
        contact_id: '',
        status: 'all',
        query: '',
        per_page: 100,
    });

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

            <Grid
                container
                spacing={2}
                sx={{ alignItems: "center", justifyContent: "end", width: "100%" }}
                size={12}
            >
                <Grid size={{ xs: 12, sm: 3 }} sx={{ zIndex: 999 }}>
                    <Select2
                        className="w-full"
                        placeholder="Select a contact..."
                        styles={{
                            control: (baseStyles) => ({
                                ...baseStyles,
                                minHeight: "40px",
                                height: "40px",
                            }),
                            valueContainer: (baseStyles) => ({
                                ...baseStyles,
                                paddingTop: 0,
                                paddingBottom: 0,
                            }),
                            indicatorsContainer: (baseStyles) => ({
                                ...baseStyles,
                                height: "40px",
                            }),
                        }}
                        options={contacts} // Options to display in the dropdown
                        onChange={(selectedOption) => handleSearchChange(selectedOption)}
                        isClearable // Allow the user to clear the selected option
                        getOptionLabel={(option) => option.name + ' | ' + option.balance}
                        getOptionValue={(option) => option.id}
                    ></Select2>
                </Grid>

                <Grid size={{ xs: 12, sm: 2 }}>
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

                <Grid size={{ xs: 6, sm: 2 }}>
                    <TextField
                        label="Start Date"
                        name="start_date"
                        placeholder="Start Date"
                        fullWidth
                        size="small"
                        type="date"
                        slotProps={{
                            inputLabel: {
                                shrink: true,
                            },
                        }}
                        value={searchTerms.start_date}
                        onChange={handleSearchChange}
                    />
                </Grid>

                <Grid size={{ xs: 6, sm: 2 }}>
                    <TextField
                        label="End Date"
                        name="end_date"
                        placeholder="End Date"
                        fullWidth
                        size="small"
                        type="date"
                        slotProps={{
                            inputLabel: {
                                shrink: true,
                            },
                        }}
                        value={searchTerms.end_date}
                        onChange={handleSearchChange}
                        required
                    />
                </Grid>
                <Grid size={{ xs: 12, sm: 2 }}>
                    <TextField
                        value={searchTerms.query}
                        label="Search"
                        size="small"
                        onChange={handleSearchChange}
                        name="query"
                        fullWidth
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault(); // Prevents form submission if inside a form
                                refreshSales(window.location.pathname); // Trigger search on Enter
                            }
                        }}
                    />
                </Grid>
            </Grid>

            {!isMobile && (
                <Box
                    className="py-6 w-full"
                    sx={{ display: "grid", gridTemplateColumns: "1fr", height: "calc(100vh - 195px)", }}
                >
                    <DataGrid
                        rows={dataSales.data}
                        columns={columns(handleRowClick, formatCurrency, isClient, openActionMenu)}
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
                </Box>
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
            />

            <Menu
                anchorEl={actionMenuAnchor}
                open={Boolean(actionMenuAnchor)}
                onClose={closeActionMenu}
            >
                {actionSale && [
                    <MenuItem
                        key="print"
                        component={Link}
                        href={"/receipt/" + actionSale.id}
                        onClick={closeActionMenu}
                    >
                        <ListItemIcon><PrintIcon sx={{ fontSize: 22, color: "primary.main" }} /></ListItemIcon>
                        <ListItemText>Print Receipt</ListItemText>
                    </MenuItem>,
                    actionSale.sale_type !== "return" ? (
                        <MenuItem
                            key="return"
                            component={Link}
                            href={`/pos/${actionSale.id}/return`}
                            onClick={closeActionMenu}
                        >
                            <ListItemIcon><KeyboardReturnIcon sx={{ fontSize: 22, color: "info.main" }} /></ListItemIcon>
                            <ListItemText>Return Sale</ListItemText>
                        </MenuItem>
                    ) : (
                        <MenuItem key="return" disabled>
                            <ListItemIcon><KeyboardReturnIcon sx={{ fontSize: 22, color: "info.main" }} /></ListItemIcon>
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
                        <ListItemIcon><EditIcon sx={{ fontSize: 22, color: "warning.main" }} /></ListItemIcon>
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
                                <HighlightOffIcon sx={{ fontSize: 22 }} />
                            </ListItemIcon>
                            <ListItemText>Delete Sale</ListItemText>
                        </MenuItem>
                    ) : null,
                ]}
            </Menu>
        </AuthenticatedLayout>
    );
}
