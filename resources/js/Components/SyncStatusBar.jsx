import React, { useCallback, useEffect, useState } from "react";
import { usePage, router } from "@inertiajs/react";
import { Box, Button, CircularProgress, Tooltip } from "@mui/material";
import SyncIcon from "@mui/icons-material/Sync";
import CloudOffIcon from "@mui/icons-material/CloudOff";
import ErrorOutlineIcon from "@mui/icons-material/ErrorOutlined";
import CheckCircleOutlineIcon from "@mui/icons-material/CheckCircleOutlined";
import axios from "axios";

import { usePosMode } from "@/hooks/usePosMode";

const REFRESH_EVERY = 15000;

const formatWhen = (iso) => {
    if (!iso) {
        return "Never";
    }

    const date = new Date(iso);

    if (Number.isNaN(date.getTime())) {
        return "Never";
    }

    return date.toLocaleString();
};

/**
 * The state of the replication in the top bar of the counter.
 *
 * The short text names the state; clicking it opens the full sync page with
 * the waiting items, refused sales, last error and a Sync now button.
 */
export default function SyncStatusBar({ sx }) {
    const { isClient } = usePosMode();
    const page = usePage();

    const [status, setStatus] = useState(page.props.posSync ?? null);
    const [loading, setLoading] = useState(!page.props.posSync);

    const refresh = useCallback(async () => {
        try {
            const response = await axios.get("/pos-sync/status");
            setStatus(response.data.data ?? null);
        } catch (error) {
            // Keep the last known answer when the local request fails.
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        if (!isClient) {
            return;
        }

        refresh();
        const timer = setInterval(refresh, REFRESH_EVERY);
        window.addEventListener("focus", refresh);

        return () => {
            clearInterval(timer);
            window.removeEventListener("focus", refresh);
        };
    }, [isClient, refresh]);

    if (!isClient) {
        return null;
    }

    const configured = Boolean(status?.configured);
    const pending = status?.pending_total ??
        ((status?.pending_sales ?? 0) +
            (status?.pending_contacts ?? 0) +
            (status?.pending_cash_logs ?? 0));
    const failed = status?.failed_sales ?? 0;
    const state =
        status?.state ??
        (!configured
            ? "not_configured"
            : failed > 0 || status?.last_error
              ? "error"
              : pending > 0
                ? "pending"
                : status?.last_success_at || status?.last_pull || status?.last_push
                  ? "synced"
                  : "not_synced");

    const view =
        state === "not_configured"
            ? {
                  label: "No master",
                  dot: "grey.400",
                  icon: <CloudOffIcon sx={{ fontSize: 22 }} />,
                  hint: "No master is configured for this counter.",
              }
            : state === "error"
              ? {
                    label: "Sync issue",
                    dot: "error.light",
                    icon: <ErrorOutlineIcon sx={{ fontSize: 22 }} />,
                    hint:
                        status?.last_error ||
                        `${failed} sale${failed === 1 ? "" : "s"} refused by the master.`,
                }
              : state === "pending"
                ? {
                      label: `${pending} waiting`,
                      dot: "warning.light",
                      icon: <SyncIcon sx={{ fontSize: 22 }} />,
                      hint:
                          `${pending} item${pending === 1 ? "" : "s"} still waiting to sync` +
                          ` (sales ${status?.pending_sales ?? 0}, contacts ${status?.pending_contacts ?? 0}, cash logs ${status?.pending_cash_logs ?? 0}).`,
                  }
                : state === "synced"
                  ? {
                        label: "Synced",
                        dot: "success.light",
                        icon: <CheckCircleOutlineIcon sx={{ fontSize: 22 }} />,
                        hint: "Everything is up to date with the master.",
                    }
                  : {
                        label: "Not synced",
                        dot: "grey.400",
                        icon: <SyncIcon sx={{ fontSize: 22 }} />,
                        hint: "No sync round has completed yet.",
                    };

    const tooltip = (
        <Box>
            <Box sx={{ fontWeight: 600 }}>{view.label}</Box>
            <Box>{view.hint}</Box>
            <Box sx={{ mt: 0.5 }}>
                Last successful sync: {formatWhen(status?.last_success_at)}
            </Box>
            <Box sx={{ mt: 0.5 }}>Click to open sync details.</Box>
        </Box>
    );

    return (
        <Box sx={{ display: "flex", alignItems: "center", ml: "auto", ...sx }}>
            <Tooltip title={tooltip}>
                <span>
                    <Button
                        color="inherit"
                        size="small"
                        onClick={() => router.visit("/sync")}
                        aria-label={`${view.label}, open sync status`}
                        sx={{
                            minWidth: 0,
                            px: 1,
                            py: 0.5,
                            textTransform: "none",
                            color: "inherit",
                            gap: 0.75,
                        }}
                    >
                        {loading ? (
                            <CircularProgress size={20} color="inherit" />
                        ) : (
                            <Box
                                component="span"
                                sx={{ display: "inline-flex", alignItems: "center" }}
                            >
                                {view.icon}
                            </Box>
                        )}
                        <Box
                            component="span"
                            sx={{
                                display: { xs: "none", sm: "inline-flex" },
                                alignItems: "center",
                                gap: 0.75,
                                fontSize: "0.8rem",
                                fontWeight: 600,
                                whiteSpace: "nowrap",
                            }}
                        >
                            <Box
                                component="span"
                                aria-hidden="true"
                                sx={{
                                    width: 7,
                                    height: 7,
                                    borderRadius: "50%",
                                    bgcolor: view.dot,
                                    display: "inline-block",
                                }}
                            />
                            {view.label}
                        </Box>
                    </Button>
                </span>
            </Tooltip>
        </Box>
    );
}
