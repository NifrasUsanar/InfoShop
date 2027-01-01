import * as React from 'react';
import { useState, useEffect } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import DataGridContainer from '@/Components/DataGridContainer';
import CustomPagination from '@/Components/CustomPagination';
import { Head, usePage, router } from '@inertiajs/react';
import Grid from '@mui/material/Grid';
import { Button, IconButton } from '@mui/material';
import AddIcon from '@mui/icons-material/Add';
import { DataGrid } from '@mui/x-data-grid';
import axios from 'axios';
import dayjs from 'dayjs';
import Swal from 'sweetalert2';
import { IconTrash } from '@tabler/icons-react';

import FormDialog from './UserFormDialog';
import MasterOnly from '@/Components/MasterOnly';

const columns = (handleAction) => [
    {
        field: 'name',
        headerName: 'Profile Name',
        width: 200,
        renderCell: (params) => (
            <p
                onClick={() => handleAction(params.row, 'edit')}
                className="cursor-pointer font-bold"
            >
                {params.value}
            </p>
        ),
    },
    { field: 'user_name', headerName: 'User Name', width: 150 },
    { field: 'user_role', headerName: 'User Role', width: 150 },
    { field: 'email', headerName: 'Email', width: 150 },
    { field: 'store_name', headerName: 'Store', width: 150 },
    {
        field: 'created_at',
        headerName: 'Created At',
        width: 200,
        renderCell: (params) => (
            <p>{params.value ? dayjs(params.value).format('YYYY-MM-DD hh:mm A') : '-'}</p>
        ),
    },
    {
        field: 'action',
        headerName: 'Actions',
        width: 100,
        renderCell: (params) => (
            <MasterOnly>
                <IconButton
                    onClick={() => handleAction(params.row, 'deactivate')}
                    color="error"
                    sx={{ ml: '0.3rem' }}
                >
                    <IconTrash size={19} stroke={1.8} />
                </IconButton>
            </MasterOnly>
        ),
    },
];

export default function User({ users, stores, roles }) {
    const [dataUsers, setDataUsers] = useState(users);
    const [searchTerms, setSearchTerms] = useState({ per_page: 100 });
    const [open, setOpen] = useState(false);
    const [selectedUser, setSelectedUser] = useState(null);

    const refreshUsers = (url = window.location.pathname) => {
        const options = {
            preserveState: true,
            preserveScroll: true,
            only: ['users'],
            onSuccess: (response) => {
                setDataUsers(response.props.users);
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
        refreshUsers(window.location.pathname);
    }, [searchTerms]);

    const handleClickOpen = () => {
        setSelectedUser(null);
        setOpen(true);
    };

    const handleAction = (user, action) => {
        if (action === 'edit') {
            setSelectedUser(user);
            setOpen(true);
        } else if (action === 'deactivate') {
            Swal.fire({
                title: 'Are you sure?',
                text: `You won't be able to revert this action!`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Yes, deactivate!',
            }).then((result) => {
                if (result.isConfirmed) {
                    axios
                        .post(`/users/${user.id}/deactivate`)
                        .then((response) => {
                            Swal.fire(
                                'Deactivated!',
                                `User ${user.name} has been deactivated.`,
                                'success'
                            );
                            refreshUsers();
                        })
                        .catch((error) => {
                            Swal.fire(
                                'Failed',
                                error.response?.data?.message ?? 'Please try again.',
                                'error'
                            );
                        });
                }
            });
        }
    };

    const handleClose = () => {
        setSelectedUser(null);
        setOpen(false);
    };

    return (
        <AuthenticatedLayout>
            <Head title="User" />

            <Grid
                container
                spacing={2}
                sx={{ alignItems: 'center', width: '100%', justifyContent: 'end' }}
            >
                <Grid size={{ xs: 12, sm: 'auto' }}>
                    <MasterOnly>
                        <Button
                            variant="contained"
                            color="success"
                            size="small"
                            startIcon={<AddIcon />}
                            onClick={handleClickOpen}
                            sx={{ height: 40 }}
                        >
                            Add User
                        </Button>
                    </MasterOnly>
                </Grid>
            </Grid>

            <DataGridContainer reserveBottom={80}>
                <DataGrid
                    rows={dataUsers?.data ?? []}
                    columns={columns(handleAction)}
                    hideFooter
                    slotProps={{
                        toolbar: {
                            showQuickFilter: true,
                        },
                    }}
                />
            </DataGridContainer>

            <Grid
                size={12}
                container
                sx={{ justifyContent: 'end', alignItems: 'center', mt: 2 }}
            >
                <CustomPagination
                    refreshTable={refreshUsers}
                    setSearchTerms={setSearchTerms}
                    searchTerms={searchTerms}
                    data={dataUsers}
                />
            </Grid>

            <FormDialog
                open={open}
                handleClose={handleClose}
                stores={stores}
                user={selectedUser}
                roles={roles}
            />
        </AuthenticatedLayout>
    );
}
