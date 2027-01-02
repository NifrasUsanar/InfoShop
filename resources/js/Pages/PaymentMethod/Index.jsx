import * as React from "react";
import { useEffect, useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router } from "@inertiajs/react";
import { DataGrid } from "@mui/x-data-grid";
import {
    Box,
    Button,
    Grid,
    IconButton,
    Typography,
} from "@mui/material";
import AddIcon from "@mui/icons-material/Add";
import { IconTrash } from "@tabler/icons-react";
import axios from "axios";
import Swal from "sweetalert2";
import MasterOnly from "@/Components/MasterOnly";
import CustomPagination from "@/Components/CustomPagination";
import DataGridContainer from "@/Components/DataGridContainer";
import PaymentMethodDialog from "./Partials/PaymentMethodDialog";
import { PAYMENT_BEHAVIORS, PAYMENT_ICONS } from "@/lib/paymentMethods";

export default function PaymentMethodIndex({
    payment_methods = [],
    behaviors = {},
    pageLabel = "Payment Methods",
}) {
    const [rows, setRows] = useState(payment_methods);
    const [openDialog, setOpenDialog] = useState(false);
    const [methodToEdit, setMethodToEdit] = useState(null);

    useEffect(() => {
        setRows(payment_methods);
    }, [payment_methods]);

    const handleCreate = () => {
        setMethodToEdit(null);
        setOpenDialog(true);
    };

    const handleEdit = (method) => {
        setMethodToEdit(method);
        setOpenDialog(true);
    };

    const refresh = () => {
        router.reload({ only: ["payment_methods"] });
    };

    const handleDelete = (method) => {
        Swal.fire({
            title: `Delete ${method.name}?`,
            text: "This payment method will be removed from POS and payment dialogs.",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Delete",
            confirmButtonColor: "#d33",
        }).then((result) => {
            if (!result.isConfirmed) return;

            axios
                .delete(`/payment-methods/${method.id}`)
                .then((response) => {
                    Swal.fire({
                        title: "Deleted!",
                        text: response.data.message,
                        icon: "success",
                        showConfirmButton: false,
                        timer: 1800,
                        timerProgressBar: true,
                    });
                    refresh();
                })
                .catch((error) => {
                    Swal.fire({
                        title: "Cannot delete",
                        text:
                            error?.response?.data?.message ||
                            "Failed to delete payment method.",
                        icon: "warning",
                    });
                });
        });
    };

    const columns = [
        {
            field: "name",
            headerName: "Name",
            flex: 1,
            minWidth: 170,
            renderCell: (params) => {
                const Icon = PAYMENT_ICONS[params.row.icon] || PAYMENT_ICONS.other;
                return (
                    <MasterOnly
                        fallback={
                            <Box sx={{ display: "flex", alignItems: "center", gap: 1 }}>
                                <Box
                                    sx={{
                                        width: 26,
                                        height: 26,
                                        borderRadius: "50%",
                                        display: "flex",
                                        alignItems: "center",
                                        justifyContent: "center",
                                        color: "#fff",
                                        bgcolor: params.row.color || "#455a64",
                                    }}
                                >
                                    <Icon size={15} />
                                </Box>
                                <span className="font-semibold">{params.value}</span>
                            </Box>
                        }
                    >
                        <button
                            type="button"
                            onClick={() => handleEdit(params.row)}
                            className="flex items-center gap-2 border-none bg-transparent p-0 font-semibold text-blue-600 hover:underline"
                        >
                            <span
                                className="flex h-6 w-6 items-center justify-center rounded-full text-white"
                                style={{ backgroundColor: params.row.color || "#455a64" }}
                            >
                                <Icon size={15} />
                            </span>
                            {params.value}
                        </button>
                    </MasterOnly>
                );
            },
        },
        {
            field: "key",
            headerName: "Key",
            width: 125,
            renderCell: (params) => (
                <Typography variant="body2" sx={{ fontFamily: "monospace" }}>
                    {params.value}
                </Typography>
            ),
        },
        {
            field: "behavior",
            headerName: "Behaviour",
            width: 170,
            renderCell: (params) => (
                <Typography variant="body2">
                    {behaviors[params.value] || PAYMENT_BEHAVIORS[params.value] || params.value}
                </Typography>
            ),
        },
        {
            field: "requires_reference",
            headerName: "Reference",
            width: 130,
            renderCell: (params) => (
                <Typography variant="body2">
                    {params.value ? params.row.reference_label || "Required" : "Optional"}
                </Typography>
            ),
        },
        {
            field: "show_in_pos",
            headerName: "POS",
            width: 90,
            renderCell: (params) => (
                <Typography variant="body2">{params.value ? "Shown" : "Hidden"}</Typography>
            ),
        },
        {
            field: "is_active",
            headerName: "Status",
            width: 100,
            renderCell: (params) => (
                <Typography
                    variant="body2"
                    sx={{ color: params.value ? "success.main" : "text.secondary" }}
                >
                    {params.value ? "Active" : "Inactive"}
                </Typography>
            ),
        },
        {
            field: "sort_order",
            headerName: "Order",
            width: 85,
            type: "number",
        },
        {
            field: "actions",
            headerName: "Actions",
            width: 85,
            sortable: false,
            renderCell: (params) => (
                <MasterOnly>
                    <IconButton
                        size="small"
                        color="error"
                        title={
                            params.row.is_system
                                ? "System methods can be deactivated but not deleted"
                                : "Delete"
                        }
                        disabled={params.row.is_system}
                        onClick={() => handleDelete(params.row)}
                    >
                        <IconTrash size={19} stroke={1.8} />
                    </IconButton>
                </MasterOnly>
            ),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title={pageLabel} />
            <Grid
                container
                spacing={2}
                sx={{ alignItems: "center", width: "100%", justifyContent: "end" }}
                size={12}
            >
                <Grid size={{ xs: 12, sm: "auto" }}>
                    <MasterOnly>
                        <Button
                            variant="contained"
                            color="success"
                            size="small"
                            startIcon={<AddIcon />}
                            onClick={handleCreate}
                            sx={{ height: 40 }}
                        >
                            Add Payment Method
                        </Button>
                    </MasterOnly>
                </Grid>
            </Grid>

            <DataGridContainer reserveBottom={80}>
                <DataGrid
                    rows={rows.map((row) => ({ id: row.id, ...row }))}
                    columns={columns}
                    hideFooter
                    disableRowSelectionOnClick
                    autoHeight
                />
            </DataGridContainer>

            <Grid size={12} container sx={{ justifyContent: "end", mt: 2 }}>
                <CustomPagination
                    refreshTable={refresh}
                    setSearchTerms={() => {}}
                    searchTerms={{ per_page: 100 }}
                    data={{
                        data: rows,
                        from: rows.length > 0 ? 1 : 0,
                        to: rows.length,
                        total: rows.length,
                        per_page: rows.length || 1,
                        current_page: 1,
                        last_page: 1,
                    }}
                />
            </Grid>

            <PaymentMethodDialog
                open={openDialog}
                setOpen={setOpenDialog}
                methodToEdit={methodToEdit}
                behaviors={behaviors}
                refreshPaymentMethods={refresh}
            />
        </AuthenticatedLayout>
    );
}
