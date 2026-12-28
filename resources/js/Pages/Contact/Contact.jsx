import * as React from 'react';
import { useState, useEffect } from 'react';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import Grid from '@mui/material/Grid';
import { Button, Box, TextField, IconButton, Alert, AlertTitle, Tooltip, Menu, MenuItem, ListItemIcon, ListItemText } from '@mui/material';
import AddIcon from '@mui/icons-material/Add';
import PrintIcon from "@mui/icons-material/Print";
import HourglassTopIcon from '@mui/icons-material/HourglassTop';
import numeral from 'numeral';
import { DataGrid } from '@mui/x-data-grid';
import FormDialog from './Partial/FormDialog';
import CustomPagination from '@/Components/CustomPagination';
import AddPaymentDialog from '@/Components/AddPaymentDialog';
import PaymentsIcon from "@mui/icons-material/Payments";
import DeleteIcon from '@mui/icons-material/HighlightOff';
import MoreVertIcon from '@mui/icons-material/MoreVert';
import PendingActionsIcon from '@mui/icons-material/PendingActions';
import Swal from 'sweetalert2';

import { useTheme } from "@mui/material/styles";
import useMediaQuery from "@mui/material/useMediaQuery";
import MobileContactsList from './Partial/MobileContactsList';
import { usePosMode } from '@/hooks/usePosMode';

const columns = (handleRowClick, handleDelete, isClient, openMenu) => [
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
        field: 'balance', headerName: 'Balance', width: 160,
        valueGetter: (value) => parseFloat(value),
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
                {numeral(params.value).format('0,00.00')}
            </Button>
        ),
    }, // Added balance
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
                >
                    <MoreVertIcon />
                </IconButton>
            </Tooltip>
        ),
    },
];

export default function Contact({ contacts, type, stores }) {
    const [open, setOpen] = useState(false);
    const [selectedContact, setSelectedContact] = useState(null);
    const [paymentModalOpen, setPaymentModalOpen] = useState(false)

    const [dataContacts, setDataContacts] = useState(contacts);
    const [totalBalance, setTotalBalance] = useState(0);
    const [menuAnchor, setMenuAnchor] = useState(null);
    const [menuContact, setMenuContact] = useState(null);

    const openMenu = (anchor, contact) => {
        setMenuAnchor(anchor);
        setMenuContact(contact);
    };

    const closeMenu = () => {
        setMenuAnchor(null);
        setMenuContact(null);
    };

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
            only: ["contacts"], // Only reload specified properties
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

    useEffect(() => {
        if (dataContacts) {
            // Calculate the total balance from dataContacts
            const sum = Object.values(dataContacts.data).reduce(
                (acc, contact) => acc + parseFloat(contact.balance),
                0
            );
            setTotalBalance(sum);
        }
    }, [dataContacts]);

    return (
        <AuthenticatedLayout>
            {/* Capitalize first letter of type and add s at the end */}
            <Head title={type[0].toUpperCase() + type.slice(1) + "s"} />

            <Menu
                anchorEl={menuAnchor}
                open={Boolean(menuAnchor)}
                onClose={closeMenu}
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
                            <ListItemIcon><PrintIcon sx={{ fontSize: 22, color: "primary.main" }} /></ListItemIcon>
                            <ListItemText>Report</ListItemText>
                        </MenuItem>,
                        menuContact.type === "customer" ? (
                            <MenuItem
                                key="pending-receipt"
                                component={Link}
                                href={"/pending-sales-receipt/" + menuContact.id}
                                onClick={closeMenu}
                            >
                                <ListItemIcon><PendingActionsIcon sx={{ fontSize: 22, color: "warning.main" }} /></ListItemIcon>
                                <ListItemText>Pending Receipt</ListItemText>
                            </MenuItem>
                        ) : null,
                        <MenuItem
                            key="credit-sale"
                            component={Link}
                            href={`${basePath}?contact_id=${menuContact.id}&end_date=&query=&start_date=&status=pending&store=0`}
                            onClick={closeMenu}
                        >
                            <ListItemIcon><HourglassTopIcon sx={{ fontSize: 22, color: "info.main" }} /></ListItemIcon>
                            <ListItemText>Credit Sale</ListItemText>
                        </MenuItem>,
                        <MenuItem
                            key="payments"
                            component={Link}
                            href={`/payments${basePath}?contact_id=${menuContact.id}&store=0`}
                            onClick={closeMenu}
                        >
                            <ListItemIcon><PaymentsIcon sx={{ fontSize: 22, color: "success.main" }} /></ListItemIcon>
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
                            <ListItemIcon sx={{ color: "error.main" }}><DeleteIcon sx={{ fontSize: 22, color: "error.main" }} /></ListItemIcon>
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
                <Grid size={{ xs: 12, sm: 2, md: 3 }}>
                    <div className="bg-red-200 p-4 rounded text-red-950 text-sm">
                        <div className="flex items-center justify-between">
                            <div>Balance:</div> <div className="font-bold">{numeral(totalBalance).format('0,00.00')}</div>
                        </div>
                    </div>
                </Grid>

                <Grid size={{ xs: 12, sm: 10, md: 9 }} spacing={2} container sx={{ justifyContent: "end", alignItems: 'center', flexDirection: { xs: 'column', sm: 'row' } }}>
                    <Grid size={{ xs: 12, sm: 8 }}>
                        <TextField
                            name="search_query"
                            label="Search"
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
                                inputLabel: {
                                    shrink: true,
                                },
                            }}
                        />
                    </Grid>

                    <Grid size={{ xs: 12, sm: 3 }}>
                        <Button
                            variant="contained"
                            startIcon={<AddIcon />}
                            onClick={handleClickOpen}
                            fullWidth
                            size="small"
                            sx={{ height: 40 }}
                            color="success"
                        >
                            Add {type[0].toUpperCase() + type.slice(1)}
                        </Button>
                    </Grid>

                </Grid>

                {!isMobile && (
                    <Box
                        className="py-6 w-full"
                        sx={{ display: "grid", gridTemplateColumns: "1fr", height: "calc(100vh - 240px)", }}
                    >
                        <DataGrid
                            rows={dataContacts.data}
                            columns={columns(handleRowClick, handleDelete, isClient, openMenu)}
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
                    </Box>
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
        </AuthenticatedLayout>
    );
}
