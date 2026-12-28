import * as React from "react";
import { useEffect, useState } from "react";
import {
    Alert,
    Box,
    Button,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    IconButton,
    Stack,
    Typography,
} from "@mui/material";
import { alpha } from "@mui/material/styles";
import CheckRoundedIcon from "@mui/icons-material/CheckRounded";
import CloseRoundedIcon from "@mui/icons-material/CloseRounded";
import ContentCopyRoundedIcon from "@mui/icons-material/ContentCopyRounded";
import DevicesRoundedIcon from "@mui/icons-material/DevicesRounded";
import WarningAmberRoundedIcon from "@mui/icons-material/WarningAmberRounded";
import QRCode from "react-qr-code";

const MONO_FONT =
    '"SFMono-Regular", Consolas, "Liberation Mono", Menlo, monospace';

/**
 * Shows a counter's token and setup code - once.
 *
 * The master does not keep the token in the clear: it only keeps the hash.
 * This is the one time the counter's owner sees it, so the setup code has to
 * be copied (or scanned) before the dialog is closed.
 */
export default function TokenDialog({ token, onClose }) {
    const [copied, setCopied] = useState(false);
    const [copiedCode, setCopiedCode] = useState(false);

    useEffect(() => {
        setCopied(false);
        setCopiedCode(false);
    }, [token?.token, token?.setup_code]);

    if (!token) {
        return null;
    }

    const setupCode = token.setup_code ?? null;

    let masterAddress = null;
    if (setupCode) {
        try {
            const query = setupCode.split("?")[1] ?? "";
            masterAddress = new URLSearchParams(query).get("m");
        } catch (error) {
            masterAddress = null;
        }
    }

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(token.token);
            setCopied(true);
        } catch (error) {
            setCopied(false);
        }
    };

    const copySetupCode = async () => {
        if (!setupCode) return;

        try {
            await navigator.clipboard.writeText(setupCode);
            setCopiedCode(true);
        } catch (error) {
            setCopiedCode(false);
        }
    };

    return (
        <Dialog
            open
            onClose={onClose}
            fullWidth
            maxWidth="sm"
            PaperProps={{
                sx: {
                    borderRadius: 3,
                    backgroundImage: "none",
                },
            }}
        >
            <DialogTitle
                component="div"
                sx={{ position: "relative", p: 3, pb: 0, pr: 6 }}
            >
                <Stack
                    direction={{ xs: "column-reverse", sm: "row" }}
                    spacing={2}
                    alignItems={{ xs: "flex-start", sm: "flex-start" }}
                >
                    <Stack
                        direction="row"
                        spacing={1.5}
                        alignItems="flex-start"
                        sx={{ flex: 1, minWidth: 0 }}
                    >
                        <Box
                            sx={{
                                width: 40,
                                height: 40,
                                borderRadius: 2,
                                display: "grid",
                                placeItems: "center",
                                bgcolor: (theme) =>
                                    alpha(theme.palette.primary.main, 0.1),
                                color: "primary.main",
                                flexShrink: 0,
                            }}
                        >
                            <DevicesRoundedIcon fontSize="small" />
                        </Box>

                        <Box sx={{ minWidth: 0 }}>
                            <Typography
                                variant="overline"
                                sx={{
                                    display: "block",
                                    color: "text.secondary",
                                    fontWeight: 700,
                                    letterSpacing: "0.08em",
                                    lineHeight: 1.4,
                                }}
                            >
                                Counter setup
                            </Typography>
                            <Typography
                                variant="h6"
                                component="h2"
                                sx={{
                                    fontWeight: 700,
                                    lineHeight: 1.3,
                                    letterSpacing: "-0.01em",
                                }}
                            >
                                The setup code of the counter
                            </Typography>
                            <Typography
                                variant="body2"
                                color="text.secondary"
                                sx={{ mt: 0.5, lineHeight: 1.55 }}
                            >
                                Connect this counter to the master. The code
                                carries the master&apos;s address, the counter
                                and its token.
                            </Typography>
                        </Box>
                    </Stack>

                    {setupCode ? (
                        <Stack
                            spacing={0.75}
                            alignItems="center"
                            sx={{
                                flexShrink: 0,
                                alignSelf: { xs: "center", sm: "flex-start" },
                            }}
                        >
                            <Box
                                sx={{
                                    p: 1.25,
                                    bgcolor: "#ffffff",
                                    borderRadius: 2,
                                    border: 1,
                                    borderColor: "divider",
                                    lineHeight: 0,
                                }}
                            >
                                <QRCode
                                    value={setupCode}
                                    size={104}
                                    bgColor="#FFFFFF"
                                    fgColor="#111827"
                                />
                            </Box>
                            <Typography
                                variant="caption"
                                color="text.secondary"
                                sx={{ fontWeight: 500 }}
                            >
                                Scan to set up
                            </Typography>
                        </Stack>
                    ) : null}
                </Stack>

                <IconButton
                    aria-label="Close"
                    size="small"
                    onClick={onClose}
                    sx={{
                        position: "absolute",
                        top: 14,
                        right: 14,
                        color: "text.secondary",
                    }}
                >
                    <CloseRoundedIcon fontSize="small" />
                </IconButton>
            </DialogTitle>

            <DialogContent sx={{ px: 3, pt: 2.5 }}>
                <Alert
                    severity="warning"
                    icon={<WarningAmberRoundedIcon fontSize="inherit" />}
                    sx={{
                        mb: 2.5,
                        borderRadius: 2,
                        alignItems: "center",
                        border: 1,
                        borderColor: (theme) =>
                            alpha(theme.palette.warning.main, 0.35),
                        bgcolor: (theme) =>
                            alpha(
                                theme.palette.warning.main,
                                theme.palette.mode === "dark" ? 0.12 : 0.08
                            ),
                        color: "text.primary",
                        py: 0.75,
                        "& .MuiAlert-icon": {
                            color: "warning.main",
                            py: 0,
                        },
                        "& .MuiAlert-message": {
                            fontSize: 14,
                            lineHeight: 1.5,
                            py: 0,
                        },
                    }}
                >
                    <strong>Copy it now.</strong> This code is shown once and
                    cannot be recovered after you close this window.
                </Alert>

                {setupCode ? (
                    <Box sx={{ mb: 2 }}>
                        <Box
                            sx={{
                                border: 1,
                                borderColor: "divider",
                                borderRadius: 2,
                                overflow: "hidden",
                            }}
                        >
                            <Stack
                                direction="row"
                                alignItems="center"
                                justifyContent="space-between"
                                spacing={2}
                                sx={{
                                    px: 2,
                                    py: 1,
                                    bgcolor: (theme) =>
                                        alpha(
                                            theme.palette.text.primary,
                                            0.03
                                        ),
                                }}
                            >
                                <Typography
                                    variant="caption"
                                    sx={{
                                        fontWeight: 700,
                                        letterSpacing: "0.06em",
                                        textTransform: "uppercase",
                                        color: "text.secondary",
                                    }}
                                >
                                    Setup code
                                </Typography>

                                <Button
                                    size="small"
                                    variant="contained"
                                    disableElevation
                                    onClick={copySetupCode}
                                    color={copiedCode ? "success" : "primary"}
                                    startIcon={
                                        copiedCode ? (
                                            <CheckRoundedIcon fontSize="small" />
                                        ) : (
                                            <ContentCopyRoundedIcon fontSize="small" />
                                        )
                                    }
                                    sx={{
                                        borderRadius: 1.5,
                                        px: 1.5,
                                        minHeight: 30,
                                        fontSize: 12.5,
                                        fontWeight: 600,
                                        textTransform: "none",
                                        flexShrink: 0,
                                    }}
                                >
                                    {copiedCode ? "Copied" : "Copy code"}
                                </Button>
                            </Stack>

                            <Box
                                sx={{
                                    px: 2,
                                    py: 1.75,
                                    borderTop: 1,
                                    borderColor: "divider",
                                    bgcolor: "background.default",
                                    fontFamily: MONO_FONT,
                                    fontSize: 12.5,
                                    lineHeight: 1.75,
                                    wordBreak: "break-all",
                                    userSelect: "all",
                                }}
                            >
                                {setupCode}
                            </Box>
                        </Box>

                        <Typography
                            variant="body2"
                            color="text.secondary"
                            sx={{ mt: 1.25, lineHeight: 1.55 }}
                        >
                            Paste it into the setup window of the counter, or
                            scan the code above. It carries the master&apos;s
                            address
                            {masterAddress ? ` (${masterAddress})` : ""}, the
                            counter and its token - the counter needs no
                            password of yours.
                        </Typography>
                    </Box>
                ) : null}

                <Box
                    sx={{
                        border: 1,
                        borderColor: "divider",
                        borderRadius: 2,
                        overflow: "hidden",
                    }}
                >
                    <Stack
                        direction="row"
                        alignItems="center"
                        justifyContent="space-between"
                        spacing={2}
                        sx={{
                            px: 2,
                            py: 1,
                            bgcolor: (theme) =>
                                alpha(theme.palette.text.primary, 0.03),
                        }}
                    >
                        <Box sx={{ minWidth: 0 }}>
                            <Typography
                                variant="caption"
                                sx={{
                                    display: "block",
                                    fontWeight: 700,
                                    letterSpacing: "0.06em",
                                    textTransform: "uppercase",
                                    color: "text.secondary",
                                }}
                            >
                                Token
                            </Typography>
                            <Typography
                                variant="caption"
                                color="text.secondary"
                            >
                                Already included in the setup code.
                            </Typography>
                        </Box>

                        <Button
                            size="small"
                            variant="outlined"
                            onClick={copy}
                            color={copied ? "success" : "primary"}
                            startIcon={
                                copied ? (
                                    <CheckRoundedIcon fontSize="small" />
                                ) : (
                                    <ContentCopyRoundedIcon fontSize="small" />
                                )
                            }
                            sx={{
                                borderRadius: 1.5,
                                px: 1.5,
                                minHeight: 30,
                                fontSize: 12.5,
                                fontWeight: 600,
                                textTransform: "none",
                                flexShrink: 0,
                            }}
                        >
                            {copied ? "Copied" : "Copy"}
                        </Button>
                    </Stack>

                    <Box
                        sx={{
                            px: 2,
                            py: 1.5,
                            borderTop: 1,
                            borderColor: "divider",
                            fontFamily: MONO_FONT,
                            fontSize: 12.5,
                            lineHeight: 1.65,
                            wordBreak: "break-all",
                            userSelect: "all",
                        }}
                    >
                        {token.token}
                    </Box>
                </Box>
            </DialogContent>

            <DialogActions sx={{ px: 3, pb: 2.5, pt: 0 }}>
                <Button
                    onClick={onClose}
                    variant="contained"
                    disableElevation
                    sx={{
                        borderRadius: 1.5,
                        px: 3,
                        fontWeight: 600,
                        textTransform: "none",
                    }}
                >
                    Done
                </Button>
            </DialogActions>
        </Dialog>
    );
}
