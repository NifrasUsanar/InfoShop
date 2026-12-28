import * as React from "react";
import { useEffect, useState } from "react";
import { Head, router } from "@inertiajs/react";
import { DataGrid } from "@mui/x-data-grid";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import {
    Box,
    Button,
    Chip,
    Grid,
    IconButton,
    Stack,
    TextField,
    Tooltip,
    Typography,
} from "@mui/material";
import AddIcon from "@mui/icons-material/Add";
import AutorenewIcon from "@mui/icons-material/Autorenew";
import BlockIcon from "@mui/icons-material/Block";
import CheckCircleIcon from "@mui/icons-material/CheckCircle";
import DevicesIcon from "@mui/icons-material/Devices";
import LockOutlinedIcon from "@mui/icons-material/LockOutlined";
import axios from "axios";
import Swal from "sweetalert2";

import TillDialog from "./Partial/TillDialog";
import TokenDialog from "./Partial/TokenDialog";

/**
 * The master's page of its counters.
 *
 * A counter is a register with a token. This page adds the counter, hands
 * out the token (once) and takes it away again when a counter is lost.
 *
 * The names of the code still say "till" - the client, the token, the
 * table. What a person reads says "counter".
 */
export default function Clients({ tills, stores, master_timezone, shop_url, shop_url_saved }) {
    const [open, setOpen] = useState(false);
    const [selected, setSelected] = useState(null);
    const [token, setToken] = useState(null);
    const [address, setAddress] = useState(shop_url ?? "");
    const [savingAddress, setSavingAddress] = useState(false);

    useEffect(() => {
        setAddress(shop_url ?? "");
    }, [shop_url]);

    const refresh = () => router.reload({ only: ["tills"] });

    const saveAddress = async () => {
        setSavingAddress(true);

        try {
            const response = await axios.post("/clients/shop-url", { shop_url: address });

            Swal.fire({
                title: response.data?.message ?? "Saved.",
                icon: "success",
                timer: 2500,
                timerProgressBar: true,
                showConfirmButton: false,
                toast: true,
                position: "bottom-start",
            });

            router.reload({ only: ["tills", "shop_url", "shop_url_saved"] });
        } catch (error) {
            Swal.fire({
                title:
                    error.response?.data?.message ??
                    "The address could not be saved.",
                icon: "error",
            });
        } finally {
            setSavingAddress(false);
        }
    };

    const act = async (url, payload, question, till = null) => {
        if (question) {
            const answer = await Swal.fire({
                title: question.title,
                text: question.text,
                icon: "warning",
                showCancelButton: true,
                confirmButtonText: question.confirm ?? "Yes",
                cancelButtonText: "Cancel",
            });

            if (!answer.isConfirmed) {
                return;
            }
        }

        try {
            const response = await axios.post(url, payload ?? {});

            if (response.data?.token) {
                setToken({
                    token: response.data.token,
                    setup_code: response.data.setup_code ?? null,
                    till: till?.label ?? selected?.label ?? null,
                });
            }

            if (response.data?.message) {
                Swal.fire({
                    title: response.data.message,
                    icon: response.data.status === "error" ? "error" : "success",
                    timer: 2500,
                    timerProgressBar: true,
                    showConfirmButton: false,
                    toast: true,
                    position: "bottom-start",
                });
            }

            refresh();
        } catch (error) {
            Swal.fire({
                title:
                    error.response?.data?.message ??
                    error.response?.data?.errors?.[Object.keys(error.response?.data?.errors ?? {})[0]]?.[0] ??
                    "The counter could not be changed.",
                icon: "error",
            });
        }
    };

    const rename = (till) => {
        setSelected(till);
        setOpen(true);
    };

    const columns = [
        {
            field: "label",
            headerName: "Counter",
            flex: 1,
            minWidth: 180,
            renderCell: (params) => (
                <Stack direction="row" spacing={1} sx={{ alignItems: "center", minWidth: 0 }}>
                    <DevicesIcon fontSize="small" color="action" />
                    {params.row.editable ? (
                        <Tooltip title="Edit counter">
                            <Typography
                                component="button"
                                type="button"
                                onClick={(event) => {
                                    event.stopPropagation();
                                    rename(params.row);
                                }}
                                sx={{
                                    p: 0,
                                    border: 0,
                                    background: "none",
                                    font: "inherit",
                                    color: "inherit",
                                    fontWeight: "bold",
                                    textAlign: "left",
                                    cursor: "pointer",
                                    "&:hover": {
                                        color: "primary.main",
                                        textDecoration: "underline",
                                    },
                                }}
                            >
                                {params.value}
                            </Typography>
                        </Tooltip>
                    ) : (
                        <Tooltip title="Store's own register — read only">
                            <Typography sx={{ fontWeight: "bold" }}>
                                {params.value}
                            </Typography>
                        </Tooltip>
                    )}
                </Stack>
            ),
        },
        {
            field: "code",
            headerName: "Counter code",
            width: 120,
            renderCell: (params) => (
                <Typography variant="body2" sx={{ fontFamily: "monospace", fontWeight: 600 }}>
                    {params.value ?? "—"}
                </Typography>
            ),
        },
        {
            field: "client_id",
            headerName: "Counter id",
            flex: 1,
            minWidth: 200,
            renderCell: (params) => (
                <Tooltip title={params.row.editable ? (params.value ?? "") : "Store's own register"}>
                    <Typography
                        variant="body2"
                        color={params.row.editable ? "inherit" : "text.secondary"}
                        sx={{ fontFamily: params.row.editable ? "monospace" : "inherit", overflow: "hidden", textOverflow: "ellipsis" }}
                    >
                        {params.row.editable ? (params.value ?? "—") : "Store register"}
                    </Typography>
                </Tooltip>
            ),
        },
        { field: "store_name", headerName: "Store", flex: 1, minWidth: 140 },
        { field: "register_no", headerName: "Invoices", width: 110 },
        {
            field: "status",
            headerName: "Status",
            width: 130,
            renderCell: (params) =>
                params.row.editable ? (
                    <Chip
                        size="small"
                        label={params.value === "revoked" ? "Taken off" : "On the books"}
                        color={params.value === "revoked" ? "error" : "success"}
                        variant="outlined"
                    />
                ) : (
                    <Tooltip title="This register belongs to the store and cannot be changed here.">
                        <Chip size="small" label="Read-only" variant="outlined" />
                    </Tooltip>
                ),
        },
        {
            field: "has_token",
            headerName: "Token",
            width: 120,
            renderCell: (params) =>
                params.row.editable ? (
                    <Chip
                        size="small"
                        label={params.value ? "Issued" : "None"}
                        color={params.value ? "success" : "warning"}
                        variant="outlined"
                    />
                ) : (
                    <Typography variant="body2" color="text.secondary">
                        —
                    </Typography>
                ),
        },
        {
            field: "timezone",
            headerName: "Clock",
            width: 200,
            sortable: false,
            filterable: false,
            renderCell: (params) => {
                const till = params.row;

                if (!till.editable) {
                    return (
                        <Typography variant="body2" color="text.secondary">
                            This computer
                        </Typography>
                    );
                }

                // A counter that never pushed has not told the master its clock.
                if (!till.timezone) {
                    return (
                        <Typography variant="body2" color="text.secondary">
                            Not reported yet
                        </Typography>
                    );
                }

                const skew = till.clock_skew_seconds;
                const skewed = skew !== null && skew !== undefined && Math.abs(skew) > 120;
                const mismatch = till.timezone_matches === false;

                const label = skewed
                    ? `${till.timezone} · ${Math.max(1, Math.round(Math.abs(skew) / 60))}m ${
                          skew > 0 ? "ahead" : "behind"
                      }`
                    : till.timezone;

                const why = [
                    mismatch
                        ? `This counter runs in ${till.timezone}, the master in ${master_timezone ?? "UTC"}. The same sale falls on a different day in their reports.`
                        : null,
                    skewed ? "The clock of this computer is off. Correct it, or its sales are booked at the wrong time." : null,
                ]
                    .filter(Boolean)
                    .join(" ");

                return (
                    <Tooltip title={why || `Times of this counter agree with the master (${master_timezone ?? "UTC"}).`}>
                        <Chip
                            size="small"
                            variant="outlined"
                            color={mismatch || skewed ? "warning" : "success"}
                            label={label}
                        />
                    </Tooltip>
                );
            },
        },
        {
            field: "last_seen_at",
            headerName: "Last seen",
            width: 170,
            renderCell: (params) => (
                <Typography variant="body2" color={params.row.editable ? "inherit" : "text.secondary"}>
                    {!params.row.editable
                        ? "—"
                        : params.value
                          ? new Date(params.value).toLocaleString()
                          : "Never"}
                </Typography>
            ),
        },
        {
            field: "last_pull_at",
            headerName: "Last pulled",
            width: 170,
            renderCell: (params) => (
                <Typography variant="body2" color={params.row.editable ? "inherit" : "text.secondary"}>
                    {!params.row.editable
                        ? "—"
                        : params.value
                          ? new Date(params.value).toLocaleString()
                          : "Never"}
                </Typography>
            ),
        },
        {
            field: "last_push_at",
            headerName: "Last pushed",
            width: 170,
            renderCell: (params) => (
                <Typography variant="body2" color={params.row.editable ? "inherit" : "text.secondary"}>
                    {!params.row.editable
                        ? "—"
                        : params.value
                          ? new Date(params.value).toLocaleString()
                          : "Never"}
                </Typography>
            ),
        },
        {
            field: "actions",
            headerName: "",
            width: 110,
            sortable: false,
            filterable: false,
            renderCell: (params) => {
                const till = params.row;

                if (!till.editable) {
                    return (
                        <Tooltip title="This register belongs to the store and cannot be changed here.">
                            <LockOutlinedIcon fontSize="small" color="disabled" />
                        </Tooltip>
                    );
                }

                return (
                    <Stack direction="row" spacing={0.5}>
                        <Tooltip title="Give a new token">
                            <IconButton
                                size="small"
                                onClick={() =>
                                    act(
                                        `/clients/${till.id}/rotate`,
                                        {},
                                        {
                                            title: "Give this counter a new token?",
                                            text: "The token it has now stops working at once.",
                                            confirm: "Give a new token",
                                        },
                                        till
                                    )
                                }
                            >
                                <AutorenewIcon fontSize="small" />
                            </IconButton>
                        </Tooltip>
                        {till.status === "revoked" ? (
                            <Tooltip title="Put back on the books">
                                <IconButton
                                    size="small"
                                    color="success"
                                    onClick={() => act(`/clients/${till.id}/restore`)}
                                >
                                    <CheckCircleIcon fontSize="small" />
                                </IconButton>
                            </Tooltip>
                        ) : (
                            <Tooltip title="Take off the books">
                                <IconButton
                                    size="small"
                                    color="error"
                                    onClick={() =>
                                        act(
                                            `/clients/${till.id}/revoke`,
                                            {},
                                            {
                                                title: "Take this counter off the books?",
                                                text: "Its token stops working. The counter keeps selling, but it cannot reach the master any more.",
                                                confirm: "Take it off",
                                            }
                                        )
                                    }
                                >
                                    <BlockIcon fontSize="small" />
                                </IconButton>
                            </Tooltip>
                        )}
                    </Stack>
                );
            },
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Counters" />

            <Grid container spacing={2} sx={{ alignItems: "center", width: "100%" }}>
                <Grid size={12}>
                    <Box
                        sx={{
                            p: 2,
                            mb: 1,
                            borderRadius: 1,
                            border: 1,
                            borderColor: "divider",
                            display: "flex",
                            gap: 2,
                            alignItems: "flex-start",
                            flexWrap: "wrap",
                        }}
                    >
                        <TextField
                            label="The address your counters use"
                            type="text"
                            size="small"
                            value={address}
                            onChange={(event) => setAddress(event.target.value)}
                            placeholder="http://192.168.1.10:8080"
                            helperText={
                                (shop_url_saved
                                    ? "Using the public address set here. "
                                    : "Using the local address of the master. ") +
                                "The setup codes below carry this address. If the shop runs online, put its public address here - https://shop.example.com"
                            }
                            sx={{ flex: 1, minWidth: 360 }}
                        />
                        <Button
                            variant="outlined"
                            onClick={saveAddress}
                            disabled={savingAddress || address.trim() === (shop_url ?? "")}
                            sx={{ height: 40, flexShrink: 0 }}
                        >
                            Save address
                        </Button>
                    </Box>
                </Grid>

                <Grid size={12} container sx={{ justifyContent: "end" }}>
                    <Button
                        variant="contained"
                        startIcon={<AddIcon />}
                        onClick={() => {
                            setSelected(null);
                            setOpen(true);
                        }}
                    >
                        Add counter
                    </Button>
                </Grid>

                <Box className="py-6 w-full" sx={{ display: "grid", gridTemplateColumns: "1fr" }}>
                    <DataGrid
                        rows={tills}
                        columns={columns}
                        pageSize={10}
                        slotProps={{
                            toolbar: {
                                showQuickFilter: true,
                            },
                        }}
                    />
                </Box>
            </Grid>

            <TillDialog
                open={open}
                handleClose={() => {
                    setOpen(false);
                    setSelected(null);
                }}
                till={selected}
                stores={stores}
                onSaved={(message, newToken, ok, setupCode = null) => {
                    if (newToken) {
                        setToken({ token: newToken, setup_code: setupCode });
                    }

                    Swal.fire({
                        title: message,
                        icon: ok ? "success" : "error",
                        timer: ok ? 2500 : undefined,
                        timerProgressBar: true,
                        showConfirmButton: !ok,
                        toast: ok,
                        position: "bottom-start",
                    });

                    refresh();
                }}
            />

            <TokenDialog token={token} onClose={() => setToken(null)} />
        </AuthenticatedLayout>
    );
}
