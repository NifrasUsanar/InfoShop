import * as React from 'react';
import { useState, useEffect } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import DataGridContainer from '@/Components/DataGridContainer';
import CustomPagination from '@/Components/CustomPagination';
import { Head, router } from '@inertiajs/react';
import Grid from '@mui/material/Grid';
import { Button, Chip } from '@mui/material';
import AddIcon from '@mui/icons-material/Add';
import { DataGrid, GridToolbar } from '@mui/x-data-grid';

import UserRoleDialog from './UserRoleDialog';
import MasterOnly from '@/Components/MasterOnly';

const columns = (handleEdit) => [
    { field: 'id', headerName: 'ID', width: 100 },
    {
        field: 'name',
        headerName: 'Profile Name',
        width: 200,
        renderCell: (params) => (
            <MasterOnly fallback={<p style={{ fontWeight: 'bold' }}>{params.value}</p>}>
                <Button
                    onClick={() => handleEdit(params.row)}
                    variant="text"
                    sx={{ fontWeight: 'bold' }}
                >
                    {params.value}
                </Button>
            </MasterOnly>
        ),
    },
    { field: 'permissions_list', headerName: 'User Name', width: 500 },
    {
        field: 'requires_open_shift',
        headerName: 'Needs Shift',
        width: 130,
        renderCell: (params) => (
            <Chip
                size="small"
                label={params.value ? 'Yes' : 'No'}
                color={params.value ? 'success' : 'default'}
                variant={params.value ? 'filled' : 'outlined'}
            />
        ),
    },
];

export default function UserRole({ roles, permissions }) {
    const [dataRoles, setDataRoles] = useState(roles);
    const [searchTerms, setSearchTerms] = useState({ per_page: 100 });
    const [open, setOpen] = useState(false);
    const [selectedRole, setSelectedRole] = useState(null);

    const refreshRoles = (url = window.location.pathname) => {
        const options = {
            preserveState: true,
            preserveScroll: true,
            only: ['roles'],
            onSuccess: (response) => {
                setDataRoles(response.props.roles);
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
        refreshRoles(window.location.pathname);
    }, [searchTerms]);

    const handleClickOpen = () => {
        setSelectedRole(null);
        setOpen(true);
    };

    const handleEdit = (role) => {
        setSelectedRole(role);
        setOpen(true);
    };

    const handleClose = () => {
        setSelectedRole(null);
        setOpen(false);
    };

    return (
        <AuthenticatedLayout>
            <Head title="User Roles" />

            <Grid
                container
                spacing={2}
                sx={{ alignItems: 'center', justifyContent: 'end' }}
            >
                <Grid size={{ xs: 12, sm: 4, md: 3 }}>
                    <MasterOnly>
                        <Button
                            fullWidth
                            variant="contained"
                            color="success"
                            size="small"
                            startIcon={<AddIcon />}
                            onClick={handleClickOpen}
                            sx={{ height: 40 }}
                        >
                            Add Role
                        </Button>
                    </MasterOnly>
                </Grid>
            </Grid>

            <DataGridContainer reserveBottom={80}>
                <DataGrid
                    rows={dataRoles?.data ?? []}
                    columns={columns(handleEdit)}
                    hideFooter
                    slots={{ toolbar: GridToolbar }}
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
                    refreshTable={refreshRoles}
                    setSearchTerms={setSearchTerms}
                    searchTerms={searchTerms}
                    data={dataRoles}
                />
            </Grid>

            <UserRoleDialog
                open={open}
                handleClose={handleClose}
                user_role={selectedRole}
                permissions={permissions}
                onSaved={() => refreshRoles(window.location.pathname)}
            />
        </AuthenticatedLayout>
    );
}
