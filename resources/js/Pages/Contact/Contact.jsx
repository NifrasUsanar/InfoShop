import * as React from 'react';
import { useState, useEffect } from 'react';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import Grid from '@mui/material/Grid';
import { Button, Box, TextField, IconButton, Alert, AlertTitle, Tooltip, Menu, MenuItem, ListItemIcon, ListItemText, InputAdornment, Paper, Stack, Typography } from '@mui/material';
import AddIcon from '@mui/icons-material/Add';
import SearchIcon from '@mui/icons-material/Search';
import { IconClock, IconCreditCard, IconDotsVertical, IconFileText, IconHourglass, IconStar, IconTrash } from "@tabler/icons-react";
import { DataGrid } from '@mui/x-data-grid';
import FormDialog from './Partial/FormDialog';
import CustomPagination from '@/Components/CustomPagination';
import DataGridContainer from '@/Components/DataGridContainer';
import AddPaymentDialog from '@/Components/AddPaymentDialog';
import PaymentsIcon from "@mui/icons-material/Payments";
import Swal from 'sweetalert2';

import { useTheme } from "@mui/material/styles";
import useMediaQuery from "@mui/material/useMediaQuery";
import MobileContactsList from './Partial/MobileContactsList';
import LoyaltyDialog from './Partial/LoyaltyDialog';
import { usePosMode } from '@/hooks/usePosMode';
import useHoverMenu from '@/hooks/useHoverMenu';
import { useCurrencyFormatter } from '@/lib/currencyFormatter';
import { balanceMeaning, totalBalanceLabel } from '@/lib/contactBalance';

const columns = (handleRowClick, handleDelete, isClient, openMenu, openMenuOnHover, scheduleMenuClose, type, formatCurrency) => [
    // A counter's own customers use a local id (1000000000...) until the master
    // has them. That number means nothing to the shop, so it is not shown there.
    ...(isClient ? [] : [{ field: 'id', headerName: 'ID', width: 80 }]),
    {
        field: 'name', headerName: 'Name', width: 200,
        renderCell: (params) => (
            <Link underline="hover" href='#' className='hover:underline' onClick={(event) => { event.preventDefault(); handleRowClick(params.row, 'contact_edit'); }}>
                <p className='font-bold'>{params.value}</p>
            </Link>
        ),
    },
    {
        field: 'balance', headerName: 'Balance', width: 190,
        align: 'right',
        headerAlign: 'right',
        valueGetter: (value) => parseFloat(value),
        renderCell: (params) => {
            const value = Number(params.value ?? 0);

            return (
                <Tooltip title={`${balanceMeaning(type, value)} · click to record a payment`}>
                    <Button
                        onClick={() => handleRowClick(params.row, "add_payment")}
                        variant="text"
                        size="small"
                        endIcon={<PaymentsIcon fontSize="small" />}
                        aria-label={`Record a payment for ${params.row.name}`}
                        sx={{
                            fontWeight: 700,
                            justifyContent: "flex-end",
                            minWidth: 0,
                            px: 1,
                            textTransform: "none",
                            fontSize: "0.875rem",
                            "& .MuiButton-endIcon": { ml: 0.5 },
                        }}
                    >
                        {formatCurrency(value)}
                    </Button>
                </Tooltip>
            );
        },
    },
    { field: 'phone', headerName: 'Phone', width: 120 },
    { field: 'whatsapp', headerName: 'Whatsapp', width: 120 },
    { field: 'email', headerName: 'Email', width: 100 },
    { field: 'address', headerName: 'Address', width: 200 }, // Changed from collection_type to address
    { field: 'created_at', headerName: 'Created At', width: 100 },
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
                    aria-label="Contact actions"
                    onClick={(event) => openMenu(event.currentTarget, params.row)}
                    onMouseEnter={(event) => openMenuOnHover(event.currentTarget, params.row)}
                    onMouseLeave={scheduleMenuClose}
                >
                    <IconDotsVertical size={20} stroke={1.8} />
                </IconButton>
            </Tooltip>
        ),
    },
];

export default function Contact({ contacts, type, stores, total_balance }) {
    const [open, setOpen] = useState(false);
    const [selectedContact, setSelectedContact] = useState(null);
    const [paymentModalOpen, setPaymentModalOpen] = useState(false)
    const [loyaltyOpen, setLoyaltyOpen] = useState(false)
    const [loyaltyContact, setLoyaltyContact] = useState(null)

    const [dataContacts, setDataContacts] = useState(contacts);
    const [menuContact, setMenuContact] = useState(null);
    const contactMenu = useHoverMenu({
        onClose: () => setMenuContact(null),
    });
    const formatCurrency = useCurrencyFormatter();

    const openMenu = (anchor, contact) => {
        setMenuContact(contact);
        contactMenu.openOnClick(anchor);
    };

    const openMenuOnHover = (anchor, contact) => {
        setMenuContact(contact);
        contactMenu.openOnHover(anchor);
    };

    const closeMenu = contactMenu.close;

    const theme = useTheme();
    const isMobile = useMediaQuery(theme.breakpoints.down("sm"));
    const { isClient } = usePosMode();

    const [searchTerms, setSearchTerms] = useState({
        per_page: 100,
        search_query: "",
    });

    const handleClickOpen = () => {
        setSelectedContact(null);
        setOpen(true);
    };

    const handleRowClick = (contact, funcmethod) => {
        setSelectedContact(contact);
        if (funcmethod == 'contact_edit') setOpen(true);
        else if (funcmethod == 'add_payment') {
            setPaymentModalOpen(true)
        }
    };

    const handleClose = () => {
        setSelectedContact(null);
        setOpen(false);
    };

    const handleDelete = async (contactId, contactName) => {
        const result = await Swal.fire({
            title: 'Delete Contact?',
            text: `Are you sure you want to delete "${contactName}"?`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#6b7280',
            confirmButtonText: 'Yes, delete it!',
            cancelButtonText: 'Cancel'
        });

        if (result.isConfirmed) {
            try {
                const response = await axios.delete(`/contact/${contactId}`);

                if (response.data.status === 'success') {
                    Swal.fire(
                        'Deleted!',
                        'Contact has been deleted successfully.',
                        'success'
                    );
                    refreshContacts(window.location.pathname);
                } else {
                    Swal.fire(
                        'Error!',
                        response.data.message || 'Failed to delete contact.',
                        'error'
                    );
                }
            } catch (error) {
                const errorMessage = error.response?.data?.message || 'An error occurred while deleting the contact.';
                Swal.fire(
                    'Error!',
                    errorMessage,
                    'error'
                );
            }
        }
    };

    const refreshContacts = (url) => {
        const options = {
            preserveState: true, // Preserves the current component's state
            preserveScroll: true, // Preserves the current scroll position
            only: ["contacts", "total_balance"], // Only reload specified properties
            onSuccess: (response) => {
                setDataContacts(response.props.contacts);
            },
        };
        router.get(url, { ...searchTerms }, options);
    };

    useEffect(() => {
        refreshContacts(window.location.pathname);
    }, [searchTerms]);

    //   Reload the table after form success
    const handleFormSuccess = (contact) => {
        refreshContacts(window.location.pathname)
    };

    return (
        <AuthenticatedLayout>
            {/* Capitalize first letter of type and add s at the end */}
            <Head title={type[0].toUpperCase() + type.slice(1) + "s"} />

            <Menu
                anchorEl={contactMenu.anchorEl}
                open={contactMenu.open}
                onClose={closeMenu}
                disableScrollLock
                disableAutoFocusItem={contactMenu.openedByHover}
                slotProps={contactMenu.slotProps}
            >
                {menuContact && (() => {
                    const basePath = menuContact.type === "vendor" ? "/purchases" : "/sales";

                    return [
                        <MenuItem
                            key="report"
                            component={Link}
                            href={"/reports/" + menuContact.id + "/" + menuContact.type}
                            onClick={closeMenu}
                        >
                            <ListItemIcon><IconFileText size={18} stroke={1.8} color="#1976d2" /></ListItemIcon>
                            <ListItemText>Report</ListItemText>
                        </MenuItem>,
                        menuContact.type === "customer" ? (
                            <MenuItem
                                key="pending-receipt"
                                component={Link}
                                href={"/pending-sales-receipt/" + menuContact.id}
                                onClick={closeMenu}
                            >
                                <ListItemIcon><IconHourglass size={18} stroke={1.8} color="#ed6c02" /></ListItemIcon>
                                <ListItemText>Pending Receipt</ListItemText>
                            </MenuItem>
                        ) : null,
                        menuContact.type === "customer" ? (
                            <MenuItem
                                key="loyalty"
                                onClick={() => {
                                    const contact = menuContact;
                                    closeMenu();
                                    setLoyaltyContact(contact);
                                    setLoyaltyOpen(true);
                                }}
                            >
                                <ListItemIcon><IconStar size={18} stroke={1.8} color="#ed6c02" /></ListItemIcon>
                                <ListItemText>Loyalty Points</ListItemText>
                            </MenuItem>
                        ) : null,
                        <MenuItem
                            key="credit-sale"
                            component={Link}
                            href={`${basePath}?contact_id=${menuContact.id}&end_date=&query=&start_date=&status=pending&store=0`}
                            onClick={closeMenu}
                        >
                            <ListItemIcon><IconClock size={18} stroke={1.8} color="#0288d1" /></ListItemIcon>
                            <ListItemText>Credit Sale</ListItemText>
                        </MenuItem>,
                        <MenuItem
                            key="payments"
                            component={Link}
                            href={`/payments${basePath}?contact_id=${menuContact.id}&store=0`}
                            onClick={closeMenu}
                        >
                            <ListItemIcon><IconCreditCard size={18} stroke={1.8} color="#2e7d32" /></ListItemIcon>
                            <ListItemText>Payments</ListItemText>
                        </MenuItem>,
                        <MenuItem
                            key="delete"
                            onClick={() => {
                                const contact = menuContact;
                                closeMenu();
                                handleDelete(contact.id, contact.name);
                            }}
                            sx={{ color: "error.main" }}
                        >
                            <ListItemIcon sx={{ color: "error.main" }}><IconTrash size={18} stroke={1.8} /></ListItemIcon>
                            <ListItemText>Delete</ListItemText>
                        </MenuItem>,
                    ];
                })()}
            </Menu>

            <Grid
                container
                spacing={2}
                sx={{ alignItems: "center", width: "100%" }}
            >
                <Grid size={{ xs: 12, md: 4 }}>
                    <Paper variant="outlined" sx={{ px: 2, py: 1.5, borderRadius: 2 }}>
                        <Typography variant="caption" color="text.secondary">
                            {totalBalanceLabel(type, total_balance)}
                        </Typography>
                        <Typography
                            component="div"
                            sx={{
                                fontWeight: 700,
                                fontSize: "1.25rem",
                                lineHeight: 1.3,
                                fontVariantNumeric: "tabular-nums",
                            }}
                        >
                            {formatCurrency(Math.abs(Number(total_balance ?? 0)))}
                        </Typography>
                        <Typography variant="caption" color="text.secondary">
                            Across {contacts.total ?? 0}{" "}
                            {type === "vendor"
                                ? contacts.total === 1 ? "supplier" : "suppliers"
                                : contacts.total === 1 ? "customer" : "customers"}
                        </Typography>
                    </Paper>
                </Grid>

                <Grid size={{ xs: 12, md: 8 }}>
                    <Stack
                        direction={{ xs: "column", sm: "row" }}
                        spacing={1.5}
                        sx={{ alignItems: { xs: "stretch", sm: "center" }, justifyContent: "flex-end" }}
                    >
                        <TextField
                            name="search_query"
                            placeholder="Name, phone or email"
                            variant="outlined"
                            size="small"
                            value={searchTerms?.search_query}
                            onChange={(e) => setSearchTerms((prev) => ({ ...prev, search_query: e.target.value }))}
                            required
                            fullWidth
                            onFocus={(event) => {
                                event.target.select();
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
                            sx={{ flex: 1, minWidth: 0, maxWidth: 280 }}
                        />

                        <Button
                            variant="contained"
                            startIcon={<AddIcon />}
                            onClick={handleClickOpen}
                            fullWidth
                            size="small"
                            sx={{ height: 40, flexShrink: 0, width: { xs: "100%", sm: "auto" } }}
                            color="success"
                        >
                            Add {type[0].toUpperCase() + type.slice(1)}
                        </Button>
                    </Stack>
                </Grid>

                {!isMobile && (
                    <DataGridContainer reserveBottom={80}>
                        <DataGrid
                            rows={dataContacts.data}
                            columns={columns(handleRowClick, handleDelete, isClient, openMenu, openMenuOnHover, contactMenu.scheduleClose, type, formatCurrency)}
                            getRowId={(row) => row.id}
                            slotProps={{
                                toolbar: {
                                    showQuickFilter: true,
                                },
                            }}
                            initialState={{
                                columns: {
                                    columnVisibilityModel: {
                                        // Hide columns status and traderName, the other columns will remain visible
                                        address: false,
                                        email: false,
                                        created_at: false,
                                    },
                                },
                            }}
                            hideFooter
                        />
                    </DataGridContainer>
                )}

                {isMobile && (
                    <MobileContactsList contacts={dataContacts.data} handleContactEdit={handleRowClick} handleDelete={handleDelete} />
                )}

                <Grid size={12} container sx={{ justifyContent: "end" }}>
                    <CustomPagination
                        refreshTable={refreshContacts}
                        setSearchTerms={setSearchTerms}
                        searchTerms={searchTerms}
                        data={dataContacts}
                    ></CustomPagination>
                </Grid>
            </Grid>

            <FormDialog
                open={open}
                handleClose={handleClose}
                contact={selectedContact}
                contactType={type}
                onSuccess={handleFormSuccess}
            />
            <AddPaymentDialog
                open={paymentModalOpen}
                setOpen={setPaymentModalOpen}
                selectedContact={selectedContact?.id}
                is_customer={type === "customer" ? true : false}
                stores={stores}
                refreshTable={refreshContacts}
            />
            <LoyaltyDialog
                open={loyaltyOpen}
                onClose={() => setLoyaltyOpen(false)}
                contact={loyaltyContact}
                onChanged={() => refreshContacts(window.location.pathname)}
            />
        </AuthenticatedLayout>
    );
}
