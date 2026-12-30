import * as React from "react";
import { useState, useEffect } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router } from "@inertiajs/react";
import Grid from "@mui/material/Grid";
import {
    Button,
    Box,
    TextField,
    IconButton,
    Chip,
    InputAdornment
} from "@mui/material";
import FindReplaceIcon from "@mui/icons-material/FindReplace";
import SearchIcon from "@mui/icons-material/Search";
import DeleteIcon from '@mui/icons-material/Delete';
import dayjs from "dayjs";
import Swal from "sweetalert2";
import axios from "axios";
import numeral from "numeral";

import { DataGrid, GridToolbar } from "@mui/x-data-grid";
import CustomPagination from "@/Components/CustomPagination";
import DataGridContainer from "@/Components/DataGridContainer";

const columns = (handleRowClick) => [
    { field: 'id', headerName: 'ID', width: 90 },
    {
        field: 'transaction_date', headerName: 'Date', width: 150,
        renderCell: (params) => dayjs(params.value).format('DD MMM YYYY')
    },
    {
        field: 'name', headerName: 'Name', width: 150,
        renderCell: (params) => <span className="hover:underline cursor-pointer font-bold" onClick={() => handleRowClick(params.row, 'edit_inventory_item')}>{params.value}</span>
    },
    {
        field: "reason", headerName:'Description', width: 300
    },
    {
        field: 'quantity',
        headerName: 'Quantity',
        width: 150,
        renderCell: (params) => (
            <span className="hover:underline cursor-pointer font-bold" onClick={() => handleRowClick(params.row, 'inventory_transaction')}>
                {numeral(params.value).format('0,0.00')} <span className="italic">{params.row.unit_type}</span>
            </span>
        )
    },
    // {
    //     field: 'actions',
    //     type: 'actions',
    //     headerName: 'Actions',
    //     width: 100,
    //     getActions: (params) => [
    //         <Grid size={12}>
    //             <IconButton
    //                 color="error"
    //                 onClick={() => { handleRowClick(params.row, "delete_inventory_item") }}
    //             >
    //                 <DeleteIcon />
    //             </IconButton>
    //         </Grid>
    //     ]
    // },
];

const InventoryLog = ({ inventory_log, stores }) => {
    const [dataInventoryLog, setDataInventoryLog] = useState(inventory_log);
    const [selectedInventoryItem, setSelectedInventoryItem] = useState({});
    const [searchTerms, setSearchTerms] = useState({
        search_query: "",
        per_page: 100,
    });

    const refreshInventoryItems = (url = window.location.pathname) => {
        const options = {
            preserveState: true,
            preserveScroll: true,
            only: ["inventory_log"],
            onSuccess: (response) => {
                setDataInventoryLog(response.props.inventory_log);
            },
        };
        router.get(url, searchTerms, options);
    };

    const [initialized, setInitialized] = useState(false);
    useEffect(() => {
        if (!initialized) {
            setInitialized(true);
            return;
        }
        refreshInventoryItems(window.location.pathname);
    }, [searchTerms]);

    const handleRowClick = (inventory_item, action) => {
        if (action === 'delete_inventory_item') {
            deleteInventoryItem(inventory_item.id);
        } else if (action === 'edit_inventory_item') {
            setSelectedInventoryItem(inventory_item);
            setInventoryItemModalOpen(true);
        }
        else if (action === 'inventory_transaction') {
            setSelectedInventoryItem(inventory_item);
            setInventoryTransactionModalOpen(true);
        }
    };

    const deleteInventoryItem = (inventory_item_id) => {
        Swal.fire({
            title: 'Are you sure?',
            text: "You won't be able to revert this!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Yes, delete it!'
        }).then((result) => {
            if (result.isConfirmed) {
                axios.post(`/inventory-items/${inventory_item_id}`, {
                    _method: 'DELETE'
                }).then((response) => {
                    Swal.fire(
                        'Deleted!',
                        'Inventory item has been deleted.',
                        'success'
                    );
                    refreshInventoryItems(window.location.href);
                }).catch((error) => {
                    Swal.fire(
                        'Error!',
                        'Something went wrong.',
                        'error'
                    );
                });
            }
        });
    }

    return (
        <AuthenticatedLayout>
            <Head title="Inventory" />
            <Grid
                container
                spacing={2}
                sx={{ alignItems: "center", width: "100%", justifyContent: "end" }}
                size={12}
            >

                <Grid size={{ xs: 12, sm: 3 }}>
                    <TextField
                        name="search_query"
                        placeholder="Search inventory log"
                        value={searchTerms.search_query}
                        onChange={(event) =>
                            setSearchTerms((prev) => ({
                                ...prev,
                                search_query: event.target.value,
                            }))
                        }
                        size="small"
                        fullWidth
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
                </Grid>
                <Grid size={{ xs: 4, sm: 1 }}>
                    <Button
                        variant="contained"
                        sx={{ height: 40 }}
                        size="small"
                        fullWidth
                        aria-label="Refresh inventory log"
                        onClick={() =>
                            refreshInventoryItems(window.location.pathname)
                        }
                    >
                        <FindReplaceIcon />
                    </Button>
                </Grid>
            </Grid>

            <DataGridContainer reserveBottom={80}>
                <DataGrid
                    rows={dataInventoryLog?.data ?? []} //.}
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
            <Grid size={12} container sx={{ justifyContent: "end", mt: 2 }}>
                {/* <Chip size="large" label={'Total:' + numeral(totalExpense).format('0,0')} color="primary" /> */}
                <CustomPagination
                    refreshTable={refreshInventoryItems}
                    setSearchTerms={setSearchTerms}
                    searchTerms={searchTerms}
                    data={dataInventoryLog}
                ></CustomPagination>
            </Grid>
        </AuthenticatedLayout>
    );
};

export default InventoryLog;
