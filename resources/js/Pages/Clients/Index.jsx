import * as React from "react";
import { useEffect, useState } from "react";
import { Head, router } from "@inertiajs/react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import {
    Box,
    Button,
    Grid,
    Paper,
    TextField,
    Typography,
} from "@mui/material";
import axios from "axios";
import Swal from "sweetalert2";

import AddCounterCard from "./Partial/AddCounterCard";
import CounterCard from "./Partial/CounterCard";
import TillDialog from "./Partial/TillDialog";
import TokenDialog from "./Partial/TokenDialog";

/**
 * The master's page of its counters.
 *
 * A counter is a register with a token. This page adds the counter, hands
 * out the token (once) and takes it away again when a counter is lost.
 *
 * Each counter is a card: name and state at the top, then the facts (store,
 * id, invoice series, clock, last sync) and the actions that change it.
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

    const rotate = (till) =>
        act(
            `/clients/${till.id}/rotate`,
            {},
            {
                title: "Give this counter a new token?",
                text: "The token it has now stops working at once.",
                confirm: "Give a new token",
            },
            till
        );

    const revoke = (till) =>
        act(
            `/clients/${till.id}/revoke`,
            {},
            {
                title: "Take this counter off the books?",
                text: "Its token stops working. The counter keeps selling, but it cannot reach the master any more.",
                confirm: "Take it off",
            }
        );

    const restore = (till) => act(`/clients/${till.id}/restore`);

    return (
        <AuthenticatedLayout>
            <Head title="Counters" />

            <Grid container spacing={2} sx={{ alignItems: "center", width: "100%" }}>
                <Grid size={12}>
                    <Paper variant="outlined" sx={{ p: 2, borderRadius: 2 }}>
                        <Typography component="h2" variant="subtitle1" sx={{ fontWeight: 600 }}>
                            Counter address
                        </Typography>
                        <Typography variant="body2" color="text.secondary" sx={{ mt: 0.25 }}>
                            {shop_url_saved
                                ? "Setup codes carry the public address set here."
                                : "Setup codes carry this computer's local address."}
                        </Typography>

                        <Box
                            sx={{
                                mt: 1.5,
                                display: "flex",
                                gap: 1,
                                flexWrap: { xs: "wrap", sm: "nowrap" },
                            }}
                        >
                            <TextField
                                type="url"
                                size="small"
                                value={address}
                                onChange={(event) => setAddress(event.target.value)}
                                placeholder="https://shop.example.com"
                                inputProps={{ "aria-label": "Counter address" }}
                                sx={{ flex: 1, minWidth: { xs: 0, sm: 360 } }}
                            />
                            <Button
                                variant="outlined"
                                onClick={saveAddress}
                                disabled={savingAddress || address.trim() === (shop_url ?? "")}
                                sx={{ minHeight: 40, flexShrink: 0, width: { xs: "100%", sm: "auto" } }}
                            >
                                Save address
                            </Button>
                        </Box>

                        <Typography variant="caption" color="text.secondary" component="p" sx={{ mt: 1 }}>
                            Use your public https:// address when the shop runs online. Keep the local
                            address when the counters are on the same network.
                        </Typography>
                    </Paper>
                </Grid>

                <Grid size={12}>
                    <Typography variant="subtitle1" component="h2" sx={{ fontWeight: 600 }}>
                        {tills.length === 0
                            ? "No counters yet"
                            : `${tills.length} counter${tills.length === 1 ? "" : "s"}`}
                    </Typography>

                    <Box
                        sx={{
                            mt: 1.5,
                            display: "grid",
                            gap: 2,
                            alignItems: "stretch",
                            gridTemplateColumns: {
                                xs: "minmax(0, 1fr)",
                                sm: "repeat(auto-fill, minmax(320px, 1fr))",
                            },
                        }}
                    >
                        {tills.map((till) => (
                            <CounterCard
                                key={till.id}
                                till={till}
                                masterTimezone={master_timezone}
                                onEdit={() => rename(till)}
                                onRotate={() => rotate(till)}
                                onRevoke={() => revoke(till)}
                                onRestore={() => restore(till)}
                            />
                        ))}

                        <AddCounterCard
                            onClick={() => {
                                setSelected(null);
                                setOpen(true);
                            }}
                        />
                    </Box>
                </Grid>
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
