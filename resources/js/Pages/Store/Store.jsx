import * as React from "react";
import { useState, useEffect } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router } from "@inertiajs/react";
import {
    Box,
    Button,
    Card,
    CardContent,
    Divider,
    Grid,
    Stack,
    Typography,
} from "@mui/material";
import AddIcon from "@mui/icons-material/Add";
import CheckCircleOutlinedIcon from "@mui/icons-material/CheckCircleOutlined";
import EditOutlinedIcon from "@mui/icons-material/EditOutlined";
import StorefrontOutlinedIcon from "@mui/icons-material/StorefrontOutlined";
import dayjs from "dayjs";
import axios from "axios";
import Swal from "sweetalert2";

import FormDialog from "./Partial/FormDialog";

function Fact({ label, children }) {
    return (
        <>
            <Box component="dt">
                <Typography variant="caption" color="text.secondary">
                    {label}
                </Typography>
            </Box>
            <Box component="dd" sx={{ m: 0, minWidth: 0 }}>
                {children}
            </Box>
        </>
    );
}

export default function Store({ stores, current_store_id }) {
    const [open, setOpen] = useState(false);
    const [selectedStore, setSelectedStore] = useState(null);
    const [selectingId, setSelectingId] = useState(null);

    const handleClickOpen = () => {
        setSelectedStore(null);
        setOpen(true);
    };

    const handleEdit = (store) => {
        setSelectedStore(store);
        setOpen(true);
    };

    const handleClose = () => {
        setSelectedStore(null);
        setOpen(false);
    };

    const changeSelectedStore = async (newStoreId) => {
        setSelectingId(newStoreId);

        try {
            await axios.post("/change-store", {
                store_id: newStoreId,
            });
            router.reload({ only: ["stores", "current_store_id"] });
        } catch (error) {
            Swal.fire({
                title: "Could not switch store",
                text: error.response?.data?.message ?? "Please try again.",
                icon: "error",
            });
        } finally {
            setSelectingId(null);
        }
    };

    useEffect(() => {
        if (current_store_id == null) {
            Swal.fire({
                title: "Please select a store",
                icon: "info",
                confirmButtonText: "Okay",
            });
        }
    }, []);

    return (
        <AuthenticatedLayout>
            <Head title="Store" />

            <Box
                sx={{
                    display: "flex",
                    alignItems: "center",
                    justifyContent: "flex-end",
                    width: "100%",
                    mt: 2,
                }}
            >
                <Button
                    variant="contained"
                    color="success"
                    size="small"
                    startIcon={<AddIcon />}
                    onClick={handleClickOpen}
                    sx={{ height: 40 }}
                >
                    Add Store
                </Button>
            </Box>

            {stores.length === 0 ? (
                <Box
                    sx={{
                        mt: 3,
                        p: { xs: 3, sm: 5 },
                        textAlign: "center",
                        border: "1px dashed",
                        borderColor: "divider",
                        borderRadius: 2,
                    }}
                >
                    <StorefrontOutlinedIcon
                        sx={{ fontSize: 36, color: "text.disabled", mb: 1 }}
                    />
                    <Typography variant="subtitle1" sx={{ fontWeight: 600 }}>
                        No stores yet
                    </Typography>
                    <Typography
                        variant="body2"
                        color="text.secondary"
                        sx={{ mb: 2 }}
                    >
                        Add a store to start recording sales and stock against it.
                    </Typography>
                    <Button
                        variant="contained"
                        color="success"
                        size="small"
                        startIcon={<AddIcon />}
                        onClick={handleClickOpen}
                        sx={{ height: 40 }}
                    >
                        Add Store
                    </Button>
                </Box>
            ) : (
                <Box sx={{ pt: 2 }}>
                    <Grid container spacing={2}>
                        {stores.map((store) => {
                            const isSelected =
                                Number(store.id) === Number(current_store_id);

                            return (
                                <Grid
                                    key={store.id}
                                    size={{ xs: 12, sm: 6, xl: 4 }}
                                    sx={{ display: "flex" }}
                                >
                                    <Card
                                        variant="outlined"
                                        sx={{
                                            width: "100%",
                                            height: "100%",
                                            display: "flex",
                                            flexDirection: "column",
                                            borderRadius: 2,
                                            borderColor: isSelected
                                                ? "success.main"
                                                : "divider",
                                        }}
                                    >
                                        <CardContent
                                            sx={{
                                                flexGrow: 1,
                                                p: { xs: 2, sm: 2.5 },
                                                "&:last-child": { pb: 2 },
                                            }}
                                        >
                                            <Box sx={{ minWidth: 0 }}>
                                                <Typography
                                                    component="h2"
                                                    variant="subtitle1"
                                                    sx={{
                                                        fontWeight: 700,
                                                        lineHeight: 1.3,
                                                        overflowWrap:
                                                            "anywhere",
                                                    }}
                                                >
                                                    <Box
                                                        component="button"
                                                        type="button"
                                                        onClick={() =>
                                                            handleEdit(store)
                                                        }
                                                        aria-label={`Edit ${store.name}`}
                                                        sx={{
                                                            p: 0,
                                                            border: 0,
                                                            background: "none",
                                                            color: "inherit",
                                                            cursor: "pointer",
                                                            fontFamily: "inherit",
                                                            fontSize: "inherit",
                                                            fontWeight: "inherit",
                                                            lineHeight: "inherit",
                                                            textAlign: "left",
                                                            display: "inline-flex",
                                                            alignItems: "center",
                                                            gap: 0.75,
                                                            overflowWrap:
                                                                "anywhere",
                                                            "&:hover": {
                                                                color: "primary.main",
                                                                "& .store-edit-icon":
                                                                    {
                                                                        opacity: 1,
                                                                    },
                                                            },
                                                            "&:focus-visible": {
                                                                outline:
                                                                    "2px solid",
                                                                outlineOffset: 2,
                                                                borderRadius: 0.5,
                                                            },
                                                        }}
                                                    >
                                                        {store.name}
                                                        <EditOutlinedIcon
                                                            className="store-edit-icon"
                                                            sx={{
                                                                fontSize: 16,
                                                                opacity: 0.5,
                                                                flexShrink: 0,
                                                            }}
                                                        />
                                                    </Box>
                                                </Typography>
                                                <Typography
                                                    variant="caption"
                                                    color="text.secondary"
                                                >
                                                    Store #{store.id}
                                                </Typography>
                                            </Box>

                                            <Divider sx={{ my: 1.5 }} />

                                            <Box
                                                component="dl"
                                                sx={{
                                                    m: 0,
                                                    display: "grid",
                                                    gridTemplateColumns:
                                                        "max-content minmax(0, 1fr)",
                                                    columnGap: 2,
                                                    rowGap: 0.75,
                                                    alignItems: "baseline",
                                                }}
                                            >
                                                <Fact label="Address">
                                                    <Typography
                                                        variant="body2"
                                                        sx={{
                                                            overflowWrap:
                                                                "anywhere",
                                                        }}
                                                    >
                                                        {store.address ||
                                                            "Not added"}
                                                    </Typography>
                                                </Fact>

                                                <Fact label="Contact">
                                                    <Typography variant="body2">
                                                        {store.contact_number ||
                                                            "Not added"}
                                                    </Typography>
                                                </Fact>

                                                <Fact label="Sale prefix">
                                                    <Typography variant="body2">
                                                        {store.sale_prefix ||
                                                            "Not set"}
                                                    </Typography>
                                                </Fact>

                                                <Fact label="Added">
                                                    <Typography
                                                        variant="body2"
                                                        color="text.secondary"
                                                    >
                                                        {store.created_at
                                                            ? dayjs(
                                                                  store.created_at
                                                              ).format(
                                                                  "DD MMM YYYY"
                                                              )
                                                            : "N/A"}
                                                    </Typography>
                                                </Fact>
                                            </Box>
                                        </CardContent>

                                        <Divider />

                                        <Box
                                            sx={{
                                                px: { xs: 2, sm: 2.5 },
                                                py: 1.5,
                                                display: "flex",
                                                alignItems: "center",
                                                justifyContent: "space-between",
                                                gap: 1.5,
                                            }}
                                        >
                                            {isSelected ? (
                                                <Stack
                                                    direction="row"
                                                    spacing={0.75}
                                                    alignItems="center"
                                                    sx={{
                                                        color: "success.main",
                                                    }}
                                                >
                                                    <CheckCircleOutlinedIcon
                                                        sx={{ fontSize: 18 }}
                                                    />
                                                    <Typography
                                                        variant="body2"
                                                        sx={{ fontWeight: 600 }}
                                                    >
                                                        Current store
                                                    </Typography>
                                                </Stack>
                                            ) : (
                                                <Typography
                                                    variant="body2"
                                                    color="text.secondary"
                                                >
                                                    Not active
                                                </Typography>
                                            )}

                                            {!isSelected && (
                                                <Button
                                                    size="small"
                                                    variant="outlined"
                                                    startIcon={
                                                        <CheckCircleOutlinedIcon />
                                                    }
                                                    disabled={
                                                        selectingId === store.id
                                                    }
                                                    onClick={() =>
                                                        changeSelectedStore(
                                                            store.id
                                                        )
                                                    }
                                                    sx={{
                                                        minHeight: 36,
                                                        textTransform: "none",
                                                        fontWeight: 600,
                                                    }}
                                                >
                                                    {selectingId === store.id
                                                        ? "Switching..."
                                                        : "Use store"}
                                                </Button>
                                            )}
                                        </Box>
                                    </Card>
                                </Grid>
                            );
                        })}
                    </Grid>
                </Box>
            )}

            <FormDialog
                open={open}
                handleClose={handleClose}
                store={selectedStore}
            />
        </AuthenticatedLayout>
    );
}
