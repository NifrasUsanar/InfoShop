import * as React from "react";
import { useState } from "react";
import { Head, router } from "@inertiajs/react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import {
    Alert,
    Box,
    Button,
    Chip,
    CircularProgress,
    Divider,
    Paper,
    Stack,
    Typography,
} from "@mui/material";
import { alpha, useTheme } from "@mui/material/styles";
import SyncIcon from "@mui/icons-material/Sync";
import ReplayIcon from "@mui/icons-material/Replay";
import CheckCircleIcon from "@mui/icons-material/CheckCircle";
import ErrorOutlineIcon from "@mui/icons-material/ErrorOutlined";
import CloudOffIcon from "@mui/icons-material/CloudOff";
import ScheduleIcon from "@mui/icons-material/Schedule";
import axios from "axios";
import Swal from "sweetalert2";

import { useCurrencyFormatter } from "@/lib/currencyFormatter";

const formatClock = (iso) => {
    if (!iso) return "Never";
    return new Date(iso).toLocaleTimeString([], {
        hour: "numeric",
        minute: "2-digit",
    });
};

const formatDay = (iso) => {
    if (!iso) return null;
    return new Date(iso).toLocaleDateString([], {
        month: "short",
        day: "numeric",
        year: "numeric",
    });
};

const formatDateTime = (iso) => {
    if (!iso) return "Never";
    return new Date(iso).toLocaleString([], {
        month: "short",
        day: "numeric",
        year: "numeric",
        hour: "numeric",
        minute: "2-digit",
    });
};

const TABLE_LABELS = {
    stores: "Stores",
    settings: "Settings",
    charges: "Charges",
    collections: "Collections",
    products: "Products",
    contacts: "Contacts",
    batches: "Product batches",
    stocks: "Stocks",
    collection_product: "Collection products",
    registers: "Registers",
    users: "Users",
    roles: "Roles",
    permissions: "Permissions",
    role_has_permissions: "Role permissions",
    model_has_roles: "Staff roles",
    cash_logs: "Cash logs",
    sales: "Sales",
};

const tableLabel = (table) => TABLE_LABELS[table] ?? String(table).replace(/_/g, " ");

function StatTile({ icon, label, value, hint, tone }) {
    const theme = useTheme();
    const color = theme.palette[tone]?.main ?? theme.palette.text.secondary;

    return (
        <Paper
            variant="outlined"
            sx={{
                p: { xs: 1.5, sm: 2 },
                borderRadius: 2,
                minWidth: 0,
                display: "flex",
                flexDirection: "column",
                gap: 1,
            }}
        >
            <Stack
                direction="row"
                spacing={1}
                sx={{ minWidth: 0, alignItems: "center" }}
            >
                <Box
                    sx={{
                        width: 28,
                        height: 28,
                        borderRadius: 1.25,
                        display: "grid",
                        placeItems: "center",
                        flexShrink: 0,
                        color,
                        bgcolor: alpha(color, 0.12),
                        "& svg": { fontSize: 17 },
                    }}
                >
                    {icon}
                </Box>
                <Typography
                    variant="caption"
                    color="text.secondary"
                    sx={{ fontWeight: 600, lineHeight: 1.25 }}
                >
                    {label}
                </Typography>
            </Stack>

            <Box sx={{ minWidth: 0 }}>
                <Typography
                    component="div"
                    sx={{
                        fontWeight: 600,
                        fontSize: { xs: "1rem", sm: "1.15rem" },
                        lineHeight: 1.3,
                        overflowWrap: "anywhere",
                    }}
                >
                    {value}
                </Typography>
                {hint && (
                    <Typography
                        variant="caption"
                        component="div"
                        color="text.secondary"
                        sx={{ mt: 0.25, lineHeight: 1.35 }}
                    >
                        {hint}
                    </Typography>
                )}
            </Box>
        </Paper>
    );
}

function Section({ title, summary, children }) {
    return (
        <Paper variant="outlined" sx={{ borderRadius: 2, overflow: "hidden" }}>
            <Stack
                direction="row"
                spacing={1}
                sx={{
                    px: { xs: 2, sm: 2.5 },
                    py: 1.5,
                    alignItems: "center",
                    justifyContent: "space-between",
                }}
            >
                <Typography variant="subtitle1" component="h2" sx={{ fontWeight: 600 }}>
                    {title}
                </Typography>
                {summary && (
                    <Typography variant="caption" color="text.secondary" sx={{ textAlign: "right" }}>
                        {summary}
                    </Typography>
                )}
            </Stack>
            <Divider />
            <Box sx={{ px: { xs: 2, sm: 2.5 } }}>{children}</Box>
        </Paper>
    );
}

function EmptyState({ children }) {
    return (
        <Typography
            variant="body2"
            color="text.secondary"
            sx={{ py: 3, textAlign: "center" }}
        >
            {children}
        </Typography>
    );
}

/**
 * The counter's own page on the replication.
 *
 * What is still waiting to go up, what the master refused and why, and what
 * the rounds did. A counter that cannot reach its master says so here
 * instead of failing silently at the checkout.
 */
export default function SyncStatus({ status, rounds, tables, pending, failed }) {
    const formatCurrency = useCurrencyFormatter();

    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState(null);
    const [visibleRounds, setVisibleRounds] = useState(5);
    const [visibleTables, setVisibleTables] = useState(5);

    const syncNow = async () => {
        setBusy(true);
        setMessage(null);

        try {
            const response = await axios.post("/pos-sync/sync");

            const pulled = response.data.data?.pull?.counts ?? {};
            const pushed = response.data.data?.push;

            const down = Object.values(pulled).reduce((a, b) => a + (b || 0), 0);
            const up =
                (pushed?.sales?.pushed ?? 0) +
                (pushed?.contacts?.pushed ?? 0) +
                (pushed?.cash_logs?.pushed ?? 0);

            setMessage({ severity: "success", text: `Synced. ${down} received, ${up} sent.` });

            router.reload({ only: ["status", "rounds", "tables", "pending", "failed"] });
        } catch (error) {
            setMessage({
                severity: "error",
                text:
                    error.response?.data?.data?.pull?.error ??
                    error.response?.data?.data?.push?.error ??
                    error.response?.data?.message ??
                    "The master could not be reached.",
            });
        } finally {
            setBusy(false);
        }
    };

    const retry = async () => {
        setBusy(true);

        try {
            const response = await axios.post("/sync/retry");

            Swal.fire({
                title: response.data.message,
                icon: "success",
                timer: 2500,
                timerProgressBar: true,
                showConfirmButton: false,
                toast: true,
                position: "bottom-start",
            });

            router.reload({ only: ["status", "rounds", "tables", "pending", "failed"] });
        } catch (error) {
            Swal.fire({
                title: error.response?.data?.message ?? "The refused sales could not be retried.",
                icon: "error",
            });
        } finally {
            setBusy(false);
        }
    };

    const waiting =
        (status?.pending_sales ?? 0) +
        (status?.pending_contacts ?? 0) +
        (status?.pending_cash_logs ?? 0);
    const refused = status?.failed_sales ?? 0;
    const configured = Boolean(status?.configured);

    // The two machines have to agree on the clock, or the same sale lands on
    // a different day in the reports of the master and of the counter.
    const timezoneMismatch = Boolean(
        status?.master_timezone && status.master_timezone !== status.timezone
    );
    const skewSeconds = status?.clock_skew_seconds;
    const clockSkewed =
        skewSeconds !== null && skewSeconds !== undefined && Math.abs(skewSeconds) > 120;
    const skewMinutes = clockSkewed
        ? Math.max(1, Math.round(Math.abs(skewSeconds) / 60))
        : 0;

    const tiles = [
        {
            label: "Master",
            value: status?.master_url ?? "Not set",
            hint: configured ? "Connection configured" : "Not configured yet",
            tone: configured ? "success" : "error",
            icon: configured ? <CheckCircleIcon /> : <CloudOffIcon />,
        },
        {
            label: "Shop clock",
            value: status?.timezone ?? "UTC",
            hint: clockSkewed
                ? `Computer clock is ${skewMinutes}m ${skewSeconds > 0 ? "ahead" : "behind"}`
                : timezoneMismatch
                  ? `Master runs in ${status.master_timezone}`
                  : "Agrees with the master",
            tone: timezoneMismatch || clockSkewed ? "warning" : "success",
            icon: <ScheduleIcon />,
        },
        {
            label: "Last pulled",
            value: formatClock(status?.last_pull),
            hint: formatDay(status?.last_pull) ?? "No round has pulled yet",
            tone: status?.last_pull ? "success" : "warning",
            icon: <SyncIcon />,
        },
        {
            label: "Last pushed",
            value: formatClock(status?.last_push),
            hint: formatDay(status?.last_push) ?? "No round has pushed yet",
            tone: status?.last_push ? "success" : "warning",
            icon: <SyncIcon />,
        },
        {
            label: "Waiting to go up",
            value: waiting,
            hint: waiting > 0 ? "sales not on the master yet" : "Nothing waiting",
            tone: waiting > 0 ? "warning" : "success",
            icon: <SyncIcon />,
        },
        {
            label: "Refused",
            value: refused,
            hint: refused > 0 ? "sales need a look" : "None refused",
            tone: refused > 0 ? "error" : "success",
            icon: <ErrorOutlineIcon />,
        },
    ];

    const pendingRows = pending ?? [];
    const failedRows = failed ?? [];
    const roundRows = rounds ?? [];
    const shownRounds = roundRows.slice(0, visibleRounds);
    const moreRounds = roundRows.length - shownRounds.length;

    const tableRows = tables ?? [];
    const shownTables = tableRows.slice(0, visibleTables);
    const moreTables = tableRows.length - shownTables.length;

    return (
        <AuthenticatedLayout>
            <Head title="Sync" />

            <Box
                sx={{
                    width: "100%",
                    maxWidth: 1400,
                    mx: "auto",
                    py: { xs: 1, sm: 2 },
                    display: "flex",
                    flexDirection: "column",
                    gap: { xs: 2, sm: 2.5 },
                }}
            >
                {/* Header */}
                <Box
                    sx={{
                        display: "flex",
                        flexDirection: { xs: "column", md: "row" },
                        alignItems: { xs: "stretch", md: "center" },
                        justifyContent: "flex-end",
                        gap: 2,
                    }}
                >
                    <Stack
                        direction={{ xs: "column", md: "row" }}
                        spacing={1.5}
                        sx={{ width: { xs: "100%", md: "auto" }, flexShrink: 0 }}
                    >
                        <Button
                            variant="contained"
                            startIcon={
                                busy ? <CircularProgress size={16} color="inherit" /> : <SyncIcon />
                            }
                            onClick={syncNow}
                            disabled={busy || !configured}
                            sx={{ minHeight: 44, whiteSpace: "nowrap" }}
                        >
                            Sync now
                        </Button>

                        <Button
                            variant="outlined"
                            color="warning"
                            startIcon={<ReplayIcon />}
                            onClick={retry}
                            disabled={busy || refused === 0}
                            sx={{ minHeight: 44, whiteSpace: "nowrap" }}
                        >
                            Retry refused sales
                        </Button>
                    </Stack>
                </Box>

                {/* Status messages */}
                {message && (
                    <Alert severity={message.severity} sx={{ borderRadius: 2 }}>
                        {message.text}
                    </Alert>
                )}

                {status?.last_error && (
                    <Alert severity="error" sx={{ borderRadius: 2 }}>
                        The last round failed: {status.last_error}
                    </Alert>
                )}

                {timezoneMismatch && (
                    <Alert severity="warning" sx={{ borderRadius: 2 }}>
                        The master runs in <strong>{status.master_timezone}</strong>, this counter in{" "}
                        <strong>{status.timezone}</strong>. A sale made around midnight will fall on a
                        different day in the master's reports. Set the same timezone on both machines
                        (TIMEZONE in data/pos.conf).
                    </Alert>
                )}

                {clockSkewed && (
                    <Alert severity="warning" sx={{ borderRadius: 2 }}>
                        This counter's clock is about {skewMinutes} minute
                        {skewMinutes === 1 ? "" : "s"} {skewSeconds > 0 ? "ahead of" : "behind"} the
                        master's. Correct the clock of this computer, or its sales will be booked at
                        the wrong time.
                    </Alert>
                )}

                {/* Summary tiles */}
                <Box
                    sx={{
                        display: "grid",
                        gridTemplateColumns: {
                            xs: "repeat(2, minmax(0, 1fr))",
                            md: "repeat(3, minmax(0, 1fr))",
                            xl: "repeat(6, minmax(0, 1fr))",
                        },
                        gap: { xs: 1.5, sm: 2 },
                    }}
                >
                    {tiles.map((tile) => (
                        <StatTile key={tile.label} {...tile} />
                    ))}
                </Box>

                {/* The rounds */}
                <Section
                    title="The rounds"
                    summary={
                        roundRows.length > 0
                            ? `${roundRows.length} most recent`
                            : null
                    }
                >
                    {roundRows.length === 0 ? (
                        <EmptyState>No round has run yet.</EmptyState>
                    ) : (
                        <>
                            <Box
                                sx={{
                                    display: { xs: "none", md: "grid" },
                                    gridTemplateColumns:
                                        "minmax(0, 1.6fr) 100px 100px minmax(0, 1fr)",
                                    columnGap: 2,
                                    py: 1,
                                    borderBottom: 1,
                                    borderColor: "divider",
                                }}
                            >
                                {["When", "Received", "Sent", "How it went"].map(
                                    (label, index) => (
                                        <Typography
                                            key={label}
                                            variant="caption"
                                            color="text.secondary"
                                            sx={{
                                                fontWeight: 600,
                                                textAlign: index === 1 || index === 2 ? "right" : "left",
                                            }}
                                        >
                                            {label}
                                        </Typography>
                                    )
                                )}
                            </Box>

                            {shownRounds.map((round, index) => (
                                <Box
                                    key={`${round.at}-${index}`}
                                    sx={{
                                        display: "grid",
                                        gridTemplateColumns: {
                                            xs: "minmax(0, 1fr) auto",
                                            md: "minmax(0, 1.6fr) 100px 100px minmax(0, 1fr)",
                                        },
                                        gridTemplateAreas: {
                                            xs: '"when status" "counts counts"',
                                            md: '"when down up status"',
                                        },
                                        columnGap: { xs: 1, md: 2 },
                                        rowGap: { xs: 0.5, md: 0 },
                                        alignItems: "center",
                                        py: { xs: 1.25, md: 1.5 },
                                        borderBottom: 1,
                                        borderColor: "divider",
                                        "&:last-child": { borderBottom: 0 },
                                    }}
                                >
                                    <Typography
                                        variant="body2"
                                        sx={{
                                            gridArea: "when",
                                            fontWeight: 500,
                                            fontVariantNumeric: "tabular-nums",
                                        }}
                                    >
                                        {formatDateTime(round.at)}
                                    </Typography>

                                    <Stack
                                        direction="row"
                                        spacing={2}
                                        sx={{
                                            gridArea: "counts",
                                            display: { xs: "flex", md: "none" },
                                        }}
                                    >
                                        <Typography variant="caption" color="text.secondary">
                                            Received:{" "}
                                            <Box
                                                component="span"
                                                sx={{
                                                    color: "text.primary",
                                                    fontWeight: 600,
                                                    fontVariantNumeric: "tabular-nums",
                                                }}
                                            >
                                                {round.pulled}
                                            </Box>
                                        </Typography>
                                        <Typography variant="caption" color="text.secondary">
                                            Sent:{" "}
                                            <Box
                                                component="span"
                                                sx={{
                                                    color: "text.primary",
                                                    fontWeight: 600,
                                                    fontVariantNumeric: "tabular-nums",
                                                }}
                                            >
                                                {round.pushed}
                                            </Box>
                                        </Typography>
                                    </Stack>

                                    <Typography
                                        variant="body2"
                                        sx={{
                                            gridArea: "down",
                                            display: { xs: "none", md: "block" },
                                            textAlign: "right",
                                            fontVariantNumeric: "tabular-nums",
                                        }}
                                    >
                                        {round.pulled}
                                    </Typography>
                                    <Typography
                                        variant="body2"
                                        sx={{
                                            gridArea: "up",
                                            display: { xs: "none", md: "block" },
                                            textAlign: "right",
                                            fontVariantNumeric: "tabular-nums",
                                        }}
                                    >
                                        {round.pushed}
                                    </Typography>

                                    <Box sx={{ gridArea: "status", justifySelf: "end" }}>
                                        {round.ok ? (
                                            <Chip
                                                size="small"
                                                color="success"
                                                variant="outlined"
                                                label="Well"
                                            />
                                        ) : (
                                            <Chip
                                                size="small"
                                                color="error"
                                                variant="outlined"
                                                label={round.error ?? "Failed"}
                                                sx={{ maxWidth: { xs: 150, md: 240 } }}
                                            />
                                        )}
                                    </Box>
                                </Box>
                            ))}

                            {moreRounds > 0 && (
                                <Box sx={{ display: "flex", justifyContent: "center", pt: 1, pb: 1.5 }}>
                                    <Button
                                        size="small"
                                        variant="text"
                                        onClick={() => setVisibleRounds((count) => count + 5)}
                                    >
                                        Show more ({moreRounds} remaining)
                                    </Button>
                                </Box>
                            )}
                        </>
                    )}
                </Section>

                {/* Tables updated recently */}
                <Section
                    title="Tables updated recently"
                    summary={
                        tableRows.length > 0
                            ? `${tableRows.length} updated`
                            : null
                    }
                >
                    {tableRows.length === 0 ? (
                        <EmptyState>No table has changed in sync yet.</EmptyState>
                    ) : (
                        <>
                            <Box
                                sx={{
                                    display: { xs: "none", md: "grid" },
                                    gridTemplateColumns: "minmax(0, 1.6fr) 110px 90px 200px",
                                    columnGap: 2,
                                    py: 1,
                                    borderBottom: 1,
                                    borderColor: "divider",
                                }}
                            >
                                {["Table", "Direction", "Rows", "Updated at"].map((label, index) => (
                                    <Typography
                                        key={label}
                                        variant="caption"
                                        color="text.secondary"
                                        sx={{
                                            fontWeight: 600,
                                            textAlign: index >= 2 ? "right" : "left",
                                        }}
                                    >
                                        {label}
                                    </Typography>
                                ))}
                            </Box>

                            {shownTables.map((row) => (
                                <Box
                                    key={`${row.direction}:${row.table}`}
                                    sx={{
                                        display: "grid",
                                        gridTemplateColumns: {
                                            xs: "minmax(0, 1fr) auto",
                                            md: "minmax(0, 1.6fr) 110px 90px 200px",
                                        },
                                        gridTemplateAreas: {
                                            xs: '"table direction" "meta meta"',
                                            md: '"table direction rows when"',
                                        },
                                        columnGap: 2,
                                        rowGap: { xs: 0.5, md: 0 },
                                        alignItems: "center",
                                        py: { xs: 1.25, md: 1.5 },
                                        borderBottom: 1,
                                        borderColor: "divider",
                                        "&:last-child": { borderBottom: 0 },
                                    }}
                                >
                                    <Typography
                                        variant="body2"
                                        sx={{ gridArea: "table", fontWeight: 600 }}
                                    >
                                        {tableLabel(row.table)}
                                    </Typography>

                                    <Box
                                        sx={{
                                            gridArea: "direction",
                                            justifySelf: { xs: "end", md: "start" },
                                        }}
                                    >
                                        <Chip
                                            size="small"
                                            variant="outlined"
                                            color={row.direction === "pull" ? "primary" : "success"}
                                            label={row.direction === "pull" ? "Received" : "Sent"}
                                        />
                                    </Box>

                                    <Typography
                                        variant="body2"
                                        sx={{
                                            gridArea: "rows",
                                            display: { xs: "none", md: "block" },
                                            textAlign: "right",
                                            fontVariantNumeric: "tabular-nums",
                                        }}
                                    >
                                        {row.rows}
                                    </Typography>

                                    <Typography
                                        variant="body2"
                                        sx={{
                                            gridArea: "when",
                                            display: { xs: "none", md: "block" },
                                            textAlign: "right",
                                            fontVariantNumeric: "tabular-nums",
                                        }}
                                    >
                                        {formatDateTime(row.at)}
                                    </Typography>

                                    <Typography
                                        variant="caption"
                                        color="text.secondary"
                                        sx={{
                                            gridArea: "meta",
                                            display: { xs: "block", md: "none" },
                                        }}
                                    >
                                        {row.rows} row{row.rows === 1 ? "" : "s"} · {formatDateTime(row.at)}
                                    </Typography>
                                </Box>
                            ))}

                            {moreTables > 0 && (
                                <Box sx={{ display: "flex", justifyContent: "center", pt: 1, pb: 1.5 }}>
                                    <Button
                                        size="small"
                                        variant="text"
                                        onClick={() => setVisibleTables((count) => count + 5)}
                                    >
                                        Show more ({moreTables} remaining)
                                    </Button>
                                </Box>
                            )}
                        </>
                    )}
                </Section>

                {/* Waiting to go up */}
                <Section
                    title="Waiting for the master"
                    summary={
                        pendingRows.length > 0
                            ? `${pendingRows.length} sale${pendingRows.length === 1 ? "" : "s"}`
                            : null
                    }
                >
                    {pendingRows.length === 0 ? (
                        <EmptyState>Nothing is waiting. Every sale has reached the master.</EmptyState>
                    ) : (
                        <>
                            <Box
                                sx={{
                                    display: { xs: "none", md: "grid" },
                                    gridTemplateColumns: "minmax(0, 1.5fr) 140px 200px",
                                    columnGap: 2,
                                    py: 1,
                                    borderBottom: 1,
                                    borderColor: "divider",
                                }}
                            >
                                <Typography variant="caption" color="text.secondary" sx={{ fontWeight: 600 }}>
                                    Invoice
                                </Typography>
                                <Typography
                                    variant="caption"
                                    color="text.secondary"
                                    sx={{ fontWeight: 600, textAlign: "right" }}
                                >
                                    Total
                                </Typography>
                                <Typography
                                    variant="caption"
                                    color="text.secondary"
                                    sx={{ fontWeight: 600, textAlign: "right" }}
                                >
                                    Sold at
                                </Typography>
                            </Box>

                            {pendingRows.map((row) => (
                                <Box
                                    key={row.id}
                                    sx={{
                                        display: "grid",
                                        gridTemplateColumns: {
                                            xs: "minmax(0, 1fr) auto",
                                            md: "minmax(0, 1.5fr) 140px 200px",
                                        },
                                        columnGap: 2,
                                        rowGap: 0.25,
                                        alignItems: "center",
                                        py: 1.25,
                                        borderBottom: 1,
                                        borderColor: "divider",
                                        "&:last-child": { borderBottom: 0 },
                                    }}
                                >
                                    <Typography
                                        variant="body2"
                                        sx={{ fontWeight: 600, overflowWrap: "anywhere" }}
                                    >
                                        {row.invoice_number}
                                    </Typography>
                                    <Typography
                                        variant="body2"
                                        sx={{
                                            textAlign: "right",
                                            fontWeight: 500,
                                            fontVariantNumeric: "tabular-nums",
                                            whiteSpace: "nowrap",
                                        }}
                                    >
                                        {formatCurrency(row.total_amount)}
                                    </Typography>
                                    <Typography
                                        variant="caption"
                                        color="text.secondary"
                                        sx={{
                                            gridColumn: { xs: "1 / -1", md: "auto" },
                                            textAlign: { xs: "left", md: "right" },
                                            fontVariantNumeric: "tabular-nums",
                                        }}
                                    >
                                        {formatDateTime(row.created_at)}
                                    </Typography>
                                </Box>
                            ))}
                        </>
                    )}
                </Section>

                {/* Refused */}
                <Section
                    title="Refused by the master"
                    summary={
                        failedRows.length > 0
                            ? `${failedRows.length} sale${failedRows.length === 1 ? "" : "s"}`
                            : null
                    }
                >
                    {failedRows.length === 0 ? (
                        <EmptyState>No sale has been refused.</EmptyState>
                    ) : (
                        <>
                            <Box
                                sx={{
                                    display: { xs: "none", md: "grid" },
                                    gridTemplateColumns:
                                        "minmax(0, 1.1fr) 110px 60px minmax(0, 2fr)",
                                    columnGap: 2,
                                    py: 1,
                                    borderBottom: 1,
                                    borderColor: "divider",
                                }}
                            >
                                <Typography variant="caption" color="text.secondary" sx={{ fontWeight: 600 }}>
                                    Invoice
                                </Typography>
                                <Typography
                                    variant="caption"
                                    color="text.secondary"
                                    sx={{ fontWeight: 600, textAlign: "right" }}
                                >
                                    Total
                                </Typography>
                                <Typography
                                    variant="caption"
                                    color="text.secondary"
                                    sx={{ fontWeight: 600, textAlign: "right" }}
                                >
                                    Tries
                                </Typography>
                                <Typography variant="caption" color="text.secondary" sx={{ fontWeight: 600 }}>
                                    Why the master refused it
                                </Typography>
                            </Box>

                            {failedRows.map((row) => (
                                <Box
                                    key={row.id}
                                    sx={{
                                        display: "grid",
                                        gridTemplateColumns: {
                                            xs: "minmax(0, 1fr) auto",
                                            md: "minmax(0, 1.1fr) 110px 60px minmax(0, 2fr)",
                                        },
                                        gridTemplateAreas: {
                                            xs: '"invoice total" "error error" "meta meta"',
                                            md: '"invoice total tries error"',
                                        },
                                        columnGap: 2,
                                        rowGap: { xs: 0.75, md: 0 },
                                        alignItems: "center",
                                        py: { xs: 1.5, md: 1.25 },
                                        borderBottom: 1,
                                        borderColor: "divider",
                                        "&:last-child": { borderBottom: 0 },
                                    }}
                                >
                                    <Typography
                                        variant="body2"
                                        sx={{
                                            gridArea: "invoice",
                                            fontWeight: 600,
                                            overflowWrap: "anywhere",
                                        }}
                                    >
                                        {row.invoice_number}
                                    </Typography>
                                    <Typography
                                        variant="body2"
                                        sx={{
                                            gridArea: "total",
                                            textAlign: "right",
                                            fontWeight: 500,
                                            fontVariantNumeric: "tabular-nums",
                                            whiteSpace: "nowrap",
                                        }}
                                    >
                                        {formatCurrency(row.total_amount)}
                                    </Typography>
                                    <Typography
                                        variant="body2"
                                        color="error.main"
                                        sx={{
                                            gridArea: "error",
                                            overflowWrap: "anywhere",
                                        }}
                                    >
                                        {row.error ?? "No reason given."}
                                    </Typography>
                                    <Typography
                                        variant="body2"
                                        sx={{
                                            gridArea: "tries",
                                            display: { xs: "none", md: "block" },
                                            textAlign: "right",
                                            fontVariantNumeric: "tabular-nums",
                                        }}
                                    >
                                        {row.attempts}
                                    </Typography>
                                    <Typography
                                        variant="caption"
                                        color="text.secondary"
                                        sx={{
                                            gridArea: "meta",
                                            display: { xs: "block", md: "none" },
                                        }}
                                    >
                                        {row.attempts} {row.attempts === 1 ? "try" : "tries"}
                                        {row.created_at
                                            ? ` · Sold ${formatDateTime(row.created_at)}`
                                            : ""}
                                    </Typography>
                                </Box>
                            ))}
                        </>
                    )}
                </Section>
            </Box>
        </AuthenticatedLayout>
    );
}
