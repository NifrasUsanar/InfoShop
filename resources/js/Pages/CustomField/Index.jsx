import * as React from "react";
import { useEffect, useMemo, useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router } from "@inertiajs/react";
import { DataGrid } from "@mui/x-data-grid";
import {
    Alert,
    Box,
    Button,
    Grid,
    IconButton,
    MenuItem,
    TextField,
    Typography,
} from "@mui/material";
import AddIcon from "@mui/icons-material/Add";
import { IconTrash } from "@tabler/icons-react";
import axios from "axios";
import Swal from "sweetalert2";
import MasterOnly from "@/Components/MasterOnly";
import CustomPagination from "@/Components/CustomPagination";
import DataGridContainer from "@/Components/DataGridContainer";
import CustomFieldDialog from "./Partials/CustomFieldDialog";

export default function CustomFieldIndex({
    custom_fields = [],
    entities = {},
    types = {},
    pageLabel = "Custom Fields",
}) {
    const [rows, setRows] = useState(custom_fields);
    const [entityFilter, setEntityFilter] = useState("all");
    const [openDialog, setOpenDialog] = useState(false);
    const [fieldToEdit, setFieldToEdit] = useState(null);

    useEffect(() => {
        setRows(custom_fields);
    }, [custom_fields]);

    const filteredRows = useMemo(
        () =>
            entityFilter === "all"
                ? rows
                : rows.filter((field) => field.entity === entityFilter),
        [rows, entityFilter]
    );

    const handleCreate = () => {
        setFieldToEdit(null);
        setOpenDialog(true);
    };

    const handleEdit = (field) => {
        setFieldToEdit(field);
        setOpenDialog(true);
    };

    const refresh = () => {
        router.reload({ only: ["custom_fields"] });
    };

    const handleDelete = (field) => {
        Swal.fire({
            title: `Delete ${field.label}?`,
            text: "The field will disappear from forms. Values already saved on existing records stay in their meta data.",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Delete",
            confirmButtonColor: "#d33",
        }).then((result) => {
            if (!result.isConfirmed) return;

            axios
                .delete(`/custom-fields/${field.id}`)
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
                            "Failed to delete custom field.",
                        icon: "warning",
                    });
                });
        });
    };

    const columns = [
        {
            field: "label",
            headerName: "Field",
            flex: 1,
            minWidth: 200,
            renderCell: (params) => (
                <MasterOnly
                    fallback={
                        <Box sx={{ display: "flex", flexDirection: "column", py: 0.5 }}>
                            <span className="font-semibold">
                                {params.value}
                                {params.row.is_required ? " *" : ""}
                            </span>
                            <Typography variant="caption" color="text.secondary">
                                {params.row.help_text || params.row.placeholder || ""}
                            </Typography>
                        </Box>
                    }
                >
                    <button
                        type="button"
                        onClick={() => handleEdit(params.row)}
                        className="flex flex-col items-start border-none bg-transparent p-0 text-left text-blue-600 hover:underline"
                    >
                        <span className="font-semibold">
                            {params.value}
                            {params.row.is_required ? " *" : ""}
                        </span>
                        <Typography
                            component="span"
                            variant="caption"
                            color="text.secondary"
                        >
                            {params.row.help_text || params.row.placeholder || ""}
                        </Typography>
                    </button>
                </MasterOnly>
            ),
        },
        {
            field: "entity",
            headerName: "Section",
            width: 130,
            renderCell: (params) => (
                <Typography variant="body2">
                    {entities[params.value] || params.value}
                </Typography>
            ),
        },
        {
            field: "key",
            headerName: "Key",
            width: 150,
            renderCell: (params) => (
                <Typography variant="body2" sx={{ fontFamily: "monospace" }}>
                    {params.value}
                </Typography>
            ),
        },
        {
            field: "type",
            headerName: "Type",
            width: 120,
            renderCell: (params) => (
                <Typography variant="body2">
                    {types[params.value] || params.value}
                </Typography>
            ),
        },
        {
            field: "is_required",
            headerName: "Required",
            width: 100,
            renderCell: (params) => (
                <Typography variant="body2">
                    {params.value ? "Yes" : "No"}
                </Typography>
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
                        title="Delete"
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

            <Alert severity="info" sx={{ mb: 2 }}>
                Custom fields appear on the forms of the selected section. On a
                counter the master&apos;s fields are mirrored; cashiers fill them
                in and the values sync back with sales and customers.
            </Alert>

            <Grid
                container
                spacing={2}
                sx={{ alignItems: "center", justifyContent: "space-between", mb: 1 }}
            >
                <Grid size={{ xs: 12, sm: "auto" }}>
                    <TextField
                        select
                        size="small"
                        label="Section"
                        value={entityFilter}
                        onChange={(event) => setEntityFilter(event.target.value)}
                        sx={{ minWidth: 200 }}
                    >
                        <MenuItem value="all">
                            All sections ({rows.length})
                        </MenuItem>
                        {Object.entries(entities).map(([value, label]) => (
                            <MenuItem key={value} value={value}>
                                {label} (
                                {rows.filter((row) => row.entity === value).length})
                            </MenuItem>
                        ))}
                    </TextField>
                </Grid>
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
                            Add Custom Field
                        </Button>
                    </MasterOnly>
                </Grid>
            </Grid>

            <DataGridContainer reserveBottom={80}>
                <DataGrid
                    rows={filteredRows.map((row) => ({ id: row.id, ...row }))}
                    columns={columns}
                    hideFooter
                    disableRowSelectionOnClick
                    autoHeight
                    sx={{
                        "& .MuiDataGrid-cell": {
                            display: "flex",
                            alignItems: "center",
                        },
                    }}
                />
            </DataGridContainer>

            <Grid size={12} container sx={{ justifyContent: "end", mt: 2 }}>
                <CustomPagination
                    refreshTable={refresh}
                    setSearchTerms={() => {}}
                    searchTerms={{ per_page: 100 }}
                    data={{
                        data: filteredRows,
                        from: filteredRows.length > 0 ? 1 : 0,
                        to: filteredRows.length,
                        total: filteredRows.length,
                        per_page: filteredRows.length || 1,
                        current_page: 1,
                        last_page: 1,
                    }}
                />
            </Grid>

            <CustomFieldDialog
                open={openDialog}
                setOpen={setOpenDialog}
                fieldToEdit={fieldToEdit}
                entities={entities}
                types={types}
                refreshCustomFields={refresh}
            />
        </AuthenticatedLayout>
    );
}
