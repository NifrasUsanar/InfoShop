import * as React from "react";
import {
    Box,
    Button,
    Divider,
    Paper,
    Stack,
    Tooltip,
    Typography,
} from "@mui/material";
import AutorenewIcon from "@mui/icons-material/Autorenew";
import BlockIcon from "@mui/icons-material/Block";
import CheckCircleIcon from "@mui/icons-material/CheckCircle";
import LockOutlinedIcon from "@mui/icons-material/LockOutlined";

/**
 * One counter as a card.
 *
 * The card is quiet on purpose: the name (click it to edit) and a plain state
 * dot at the top, one line for the code and the store, then the facts as a
 * label/value list and the two actions as equally sized buttons so their
 * edges line up.
 */

const formatWhen = (iso) => {
    if (!iso) {
        return "Never";
    }

    return new Date(iso).toLocaleString([], {
        month: "short",
        day: "numeric",
        hour: "numeric",
        minute: "2-digit",
    });
};

const formatAgo = (iso) => {
    if (!iso) {
        return "Never";
    }

    const seconds = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 1000));

    if (seconds < 60) {
        return "Just now";
    }

    const minutes = Math.floor(seconds / 60);

    if (minutes < 60) {
        return `${minutes} min ago`;
    }

    const hours = Math.floor(minutes / 60);

    if (hours < 24) {
        return `${hours} h ago`;
    }

    return formatWhen(iso);
};

// MUI's warning colour is too light for small text on white (3.5:1), so the
// warning notes use a darker amber.
const warningText = { color: "#8a4b00" };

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

export default function CounterCard({
    till,
    masterTimezone,
    onEdit,
    onRotate,
    onRevoke,
    onRestore,
}) {
    const editable = Boolean(till.editable);
    const revoked = till.status === "revoked";

    const skewSeconds = till.clock_skew_seconds;
    const skewed =
        skewSeconds !== null && skewSeconds !== undefined && Math.abs(skewSeconds) > 120;
    const mismatch = till.timezone_matches === false;
    const skewMinutes = skewed ? Math.max(1, Math.round(Math.abs(skewSeconds) / 60)) : 0;

    const syncState =
        till.sync_state ??
        (!editable
            ? "store"
            : revoked
              ? "revoked"
              : till.has_token === false
                ? "no_token"
                : till.last_seen_at
                  ? "stale"
                  : "never");

    const status =
        syncState === "store"
            ? { label: "Store register", dot: "text.disabled", text: "text.secondary" }
            : syncState === "revoked"
              ? { label: "Token revoked", dot: "error.main", text: "error.main" }
              : syncState === "no_token"
                ? { label: "Token missing", dot: "warning.main", text: warningText }
                : syncState === "synced"
                  ? { label: "Synced", dot: "success.main", text: "success.main" }
                  : syncState === "stale"
                    ? { label: "Sync stale", dot: "warning.main", text: warningText }
                    : { label: "Never synced", dot: "text.disabled", text: "text.secondary" };

    return (
        <Paper
            component="article"
            variant="outlined"
            aria-labelledby={`counter-${till.id}-name`}
            sx={{
                p: 2,
                borderRadius: 2,
                display: "flex",
                flexDirection: "column",
                gap: 1.25,
                minWidth: 0,
            }}
        >
            <Stack
                direction="row"
                spacing={1}
                sx={{ alignItems: "flex-start", justifyContent: "space-between", minWidth: 0 }}
            >
                <Box sx={{ minWidth: 0 }}>
                    <Typography
                        id={`counter-${till.id}-name`}
                        component="h2"
                        variant="subtitle1"
                        sx={{ m: 0, fontWeight: 700, lineHeight: 1.3, overflowWrap: "anywhere" }}
                    >
                        {editable ? (
                            <Tooltip title="Edit counter">
                                <Box
                                    component="button"
                                    type="button"
                                    onClick={onEdit}
                                    aria-label={`Edit ${till.label}`}
                                    aria-haspopup="dialog"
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
                                        overflowWrap: "anywhere",
                                        "&:hover": {
                                            color: "primary.main",
                                            textDecoration: "underline",
                                        },
                                        "&:focus-visible": {
                                            outline: "2px solid",
                                            outlineOffset: 2,
                                            borderRadius: 0.5,
                                        },
                                    }}
                                >
                                    {till.label}
                                </Box>
                            </Tooltip>
                        ) : (
                            till.label
                        )}
                    </Typography>
                    <Typography variant="body2" color="text.secondary" sx={{ mt: 0.25 }}>
                        <Box component="span" sx={{ fontFamily: "monospace", fontWeight: 600 }}>
                            {till.code ?? "No code"}
                        </Box>
                        {" · "}
                        {till.store_name ?? "No store"}
                    </Typography>
                </Box>

                <Stack
                    direction="row"
                    spacing={0.75}
                    sx={{ alignItems: "center", flexShrink: 0, pt: 0.5 }}
                >
                    <Box
                        aria-hidden="true"
                        sx={{
                            width: 8,
                            height: 8,
                            borderRadius: "50%",
                            bgcolor: status.dot,
                        }}
                    />
                    <Typography variant="body2" sx={{ color: status.text, fontWeight: 600 }}>
                        {status.label}
                    </Typography>
                </Stack>
            </Stack>

            <Divider />

            <Box
                component="dl"
                sx={{
                    m: 0,
                    display: "grid",
                    gridTemplateColumns: "max-content minmax(0, 1fr)",
                    columnGap: 2,
                    rowGap: 0.75,
                    alignItems: "baseline",
                }}
            >
                <Fact label="Counter id">
                    {editable ? (
                        <Typography
                            variant="body2"
                            title={till.client_id ?? ""}
                            sx={{
                                fontFamily: "monospace",
                                fontSize: "0.78rem",
                                overflow: "hidden",
                                textOverflow: "ellipsis",
                                whiteSpace: "nowrap",
                            }}
                        >
                            {till.client_id ?? "Not issued yet"}
                        </Typography>
                    ) : (
                        <Typography variant="body2" color="text.secondary">
                            This register
                        </Typography>
                    )}
                </Fact>

                <Fact label="Invoice series">
                    <Typography variant="body2" sx={{ fontVariantNumeric: "tabular-nums" }}>
                        Series #{till.register_no}
                    </Typography>
                </Fact>

                {editable && (
                    <Fact label="Token">
                        <Typography
                            variant="body2"
                            sx={till.has_token ? undefined : warningText}
                        >
                            {till.has_token ? "Issued" : "Not issued"}
                        </Typography>
                    </Fact>
                )}

                <Fact label="Clock">
                    {!editable ? (
                        <Typography variant="body2" color="text.secondary">
                            This computer
                        </Typography>
                    ) : !till.timezone ? (
                        <Typography variant="body2" color="text.secondary">
                            Not reported yet
                        </Typography>
                    ) : (
                        <Box>
                            <Typography variant="body2">{till.timezone}</Typography>
                            {mismatch && (
                                <Typography
                                    variant="caption"
                                    component="div"
                                    title={`The master runs in ${masterTimezone ?? "UTC"}. A sale made around midnight falls on a different day in the two reports.`}
                                    sx={warningText}
                                >
                                    Master runs in {masterTimezone ?? "UTC"}
                                </Typography>
                            )}
                            {skewed && (
                                <Typography
                                    variant="caption"
                                    component="div"
                                    title={`This computer's clock is about ${skewMinutes} minute${skewMinutes === 1 ? "" : "s"} ${skewSeconds > 0 ? "ahead of" : "behind"} the master's.`}
                                    sx={warningText}
                                >
                                    Clock is {skewMinutes}m {skewSeconds > 0 ? "ahead" : "behind"}
                                </Typography>
                            )}
                        </Box>
                    )}
                </Fact>

                <Fact label="Last seen">
                    <Typography
                        variant="body2"
                        title={till.last_seen_at ? formatWhen(till.last_seen_at) : "Never"}
                        sx={{ fontVariantNumeric: "tabular-nums" }}
                    >
                        {editable ? formatAgo(till.last_seen_at) : "Not synced"}
                    </Typography>
                </Fact>

                <Fact label="Last pull">
                    <Typography
                        variant="body2"
                        title={till.last_pull_at ? formatWhen(till.last_pull_at) : "Never"}
                        sx={{ fontVariantNumeric: "tabular-nums" }}
                    >
                        {editable ? formatAgo(till.last_pull_at) : "Not synced"}
                    </Typography>
                </Fact>

                <Fact label="Last push">
                    <Typography
                        variant="body2"
                        title={till.last_push_at ? formatWhen(till.last_push_at) : "Never"}
                        sx={{ fontVariantNumeric: "tabular-nums" }}
                    >
                        {editable ? formatAgo(till.last_push_at) : "Not synced"}
                    </Typography>
                </Fact>
            </Box>

            <Box sx={{ mt: "auto", pt: 0.5 }}>
                {editable ? (
                    <>
                        <Divider sx={{ mb: 1.5 }} />
                        <Box
                            sx={{
                                display: "grid",
                                gridTemplateColumns: "repeat(2, minmax(0, 1fr))",
                                gap: 1,
                            }}
                        >
                            <Button
                                size="small"
                                variant="outlined"
                                startIcon={<AutorenewIcon fontSize="small" />}
                                onClick={onRotate}
                                sx={{
                                    minHeight: 36,
                                    px: 1,
                                    textTransform: "none",
                                    fontWeight: 600,
                                    "& .MuiButton-startIcon": { mr: 0.5, ml: 0 },
                                }}
                            >
                                New token
                            </Button>
                            {revoked ? (
                                <Button
                                    size="small"
                                    variant="outlined"
                                    color="success"
                                    startIcon={<CheckCircleIcon fontSize="small" />}
                                    onClick={onRestore}
                                    sx={{
                                        minHeight: 36,
                                        px: 1,
                                        textTransform: "none",
                                        fontWeight: 600,
                                        "& .MuiButton-startIcon": { mr: 0.5, ml: 0 },
                                    }}
                                >
                                    Put back
                                </Button>
                            ) : (
                                <Button
                                    size="small"
                                    variant="outlined"
                                    color="error"
                                    startIcon={<BlockIcon fontSize="small" />}
                                    onClick={onRevoke}
                                    sx={{
                                        minHeight: 36,
                                        px: 1,
                                        textTransform: "none",
                                        fontWeight: 600,
                                        "& .MuiButton-startIcon": { mr: 0.5, ml: 0 },
                                    }}
                                >
                                    Take off
                                </Button>
                            )}
                        </Box>
                    </>
                ) : (
                    <>
                        <Divider sx={{ mb: 1.5 }} />
                        <Stack
                            direction="row"
                            spacing={1}
                            sx={{ alignItems: "center", color: "text.secondary" }}
                        >
                            <LockOutlinedIcon fontSize="small" />
                            <Typography variant="body2" color="text.secondary">
                                This register belongs to the store. It cannot be changed here.
                            </Typography>
                        </Stack>
                    </>
                )}
            </Box>
        </Paper>
    );
}
