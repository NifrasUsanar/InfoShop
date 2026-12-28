import * as React from "react";
import { useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router } from "@inertiajs/react";
import {
    Box,
    Button,
    Grid,
    MenuItem,
    Paper,
    Stack,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableFooter,
    TableHead,
    TableRow,
    TextField,
    Typography,
} from "@mui/material";
import { alpha } from "@mui/material/styles";
import AccountBalanceWalletOutlinedIcon from "@mui/icons-material/AccountBalanceWalletOutlined";
import PaymentsOutlinedIcon from "@mui/icons-material/PaymentsOutlined";
import PersonOutlinedIcon from "@mui/icons-material/PersonOutlined";
import ReceiptLongOutlinedIcon from "@mui/icons-material/ReceiptLongOutlined";
import RefreshIcon from "@mui/icons-material/Refresh";
import dayjs from "dayjs";

import { useCurrencyFormatter } from "@/lib/currencyFormatter";

export default function ContactReport({
    stores,
    report,
    contacts,
    type,
    contact,
}) {
    const formatMoney = useCurrencyFormatter();
    const isVendor = type === "vendor";

    const [dataReport, setDataReport] = useState(report ?? []);
    const [searchTerms, setSearchTerms] = useState({
        start_date: dayjs().startOf("month").format("YYYY-MM-DD"),
        end_date: dayjs().format("YYYY-MM-DD"),
        store: 0,
    });

    const handleFieldChange = ({ target: { name, value } }) => {
        setSearchTerms({
            ...searchTerms,
            [name]: value,
        });
    };

    const refreshReport = (url) => {
        const options = {
            preserveState: true,
            preserveScroll: true,
            only: ["report"],
            onSuccess: (response) => {
                setDataReport(response.props.report);
            },
        };
        router.get(url, searchTerms, options);
    };

    const totals = dataReport.reduce(
        (acc, row) => {
            const debit = parseFloat(row.debit) || 0;
            const credit = parseFloat(row.credit) || 0;

            acc.totalDebit += debit;
            acc.totalCredit += credit;
            acc.totalBalance += debit - credit;

            return acc;
        },
        { totalDebit: 0, totalCredit: 0, totalBalance: 0 }
    );

    const contactBalance = parseFloat(contact?.balance) || 0;
    const balanceLabel = isVendor ? "Balance / To be paid" : "Balance / Receivable";
    const contactLabel = isVendor ? "Supplier" : "Customer";
    const balanceTone =
        totals.totalBalance > 0
            ? "error"
            : totals.totalBalance < 0
              ? "success"
              : "primary";

    const summaryCards = [
        {
            label: contactLabel,
            value: contact?.name || "-",
            hint: `Current balance: ${formatMoney(contactBalance)}`,
            icon: PersonOutlinedIcon,
            tone: "primary",
        },
        {
            label: "Debit (Owed)",
            value: formatMoney(totals.totalDebit),
            hint: "This period",
            icon: ReceiptLongOutlinedIcon,
            tone: "primary",
        },
        {
            label: "Credit (Paid)",
            value: formatMoney(totals.totalCredit),
            hint: "This period",
            icon: PaymentsOutlinedIcon,
            tone: "success",
        },
        {
            label: balanceLabel,
            value: formatMoney(totals.totalBalance),
            hint: "This period",
            icon: AccountBalanceWalletOutlinedIcon,
            tone: balanceTone,
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title={isVendor ? "Vendor Report" : "Customer Report"} />
            <Box
                sx={{
                    width: "100%",
                    maxWidth: 1280,
                    mx: "auto",
                    py: { xs: 1, sm: 2 },
                    display: "flex",
                    flexDirection: "column",
                    gap: 2,
                }}
            >
                <Paper
                    variant="outlined"
                    sx={{
                        p: { xs: 1.5, sm: 2 },
                        borderRadius: 2,
                    }}
                >
                    <Grid container spacing={1.5} alignItems="center">
                        <Grid size={{ xs: 12, sm: 4, md: 3 }}>
                            <TextField
                                label="Store"
                                name="store"
                                fullWidth
                                size="small"
                                select
                                slotProps={{
                                    inputLabel: {
                                        shrink: true,
                                    },
                                }}
                                value={searchTerms.store}
                                onChange={handleFieldChange}
                                required
                            >
                                <MenuItem value={0}>All</MenuItem>
                                {stores.map((store) => (
                                    <MenuItem key={store.id} value={store.id}>
                                        {store.name}
                                    </MenuItem>
                                ))}
                            </TextField>
                        </Grid>

                        <Grid size={{ xs: 6, sm: 3, md: 2 }}>
                            <TextField
                                label="Start Date"
                                name="start_date"
                                placeholder="Start Date"
                                fullWidth
                                size="small"
                                type="date"
                                slotProps={{
                                    inputLabel: {
                                        shrink: true,
                                    },
                                }}
                                value={searchTerms.start_date}
                                onChange={handleFieldChange}
                                required
                            />
                        </Grid>

                        <Grid size={{ xs: 6, sm: 3, md: 2 }}>
                            <TextField
                                label="End Date"
                                name="end_date"
                                placeholder="End Date"
                                fullWidth
                                size="small"
                                type="date"
                                slotProps={{
                                    inputLabel: {
                                        shrink: true,
                                    },
                                }}
                                value={searchTerms.end_date}
                                onChange={handleFieldChange}
                                required
                            />
                        </Grid>

                        <Grid size={{ xs: 12, sm: 2 }}>
                            <Button
                                variant="contained"
                                onClick={() =>
                                    refreshReport(window.location.pathname)
                                }
                                startIcon={<RefreshIcon />}
                                size="small"
                                fullWidth
                                sx={{
                                    height: 40,
                                    borderRadius: 1.5,
                                    fontWeight: 600,
                                    textTransform: "none",
                                }}
                            >
                                Apply
                            </Button>
                        </Grid>
                    </Grid>
                </Paper>

                <Grid container spacing={1.5}>
                    {summaryCards.map((card) => {
                        const Icon = card.icon;

                        return (
                            <Grid key={card.label} size={{ xs: 12, sm: 6, md: 3 }}>
                                <Paper
                                    variant="outlined"
                                    sx={{
                                        p: { xs: 1.5, sm: 2 },
                                        borderRadius: 2,
                                        height: "100%",
                                    }}
                                >
                                    <Stack
                                        direction="row"
                                        spacing={1.5}
                                        alignItems="center"
                                    >
                                        <Box
                                            sx={{
                                                width: 40,
                                                height: 40,
                                                borderRadius: 2,
                                                display: "grid",
                                                placeItems: "center",
                                                color: `${card.tone}.main`,
                                                bgcolor: (theme) =>
                                                    alpha(
                                                        theme.palette[card.tone]
                                                            .main,
                                                        0.1
                                                    ),
                                                flexShrink: 0,
                                            }}
                                        >
                                            <Icon fontSize="small" />
                                        </Box>

                                        <Box sx={{ minWidth: 0 }}>
                                            <Typography
                                                variant="body2"
                                                sx={{
                                                    display: "block",
                                                    color: "text.secondary",
                                                }}
                                            >
                                                {card.label}
                                            </Typography>
                                            <Typography
                                                variant="h6"
                                                sx={{
                                                    fontWeight: 600,
                                                    fontVariantNumeric:
                                                        "tabular-nums",
                                                    overflow: "hidden",
                                                    textOverflow: "ellipsis",
                                                    whiteSpace: "nowrap",
                                                }}
                                            >
                                                {card.value}
                                            </Typography>
                                            <Typography
                                                variant="caption"
                                                color="text.secondary"
                                                sx={{
                                                    display: "block",
                                                    overflow: "hidden",
                                                    textOverflow: "ellipsis",
                                                    whiteSpace: "nowrap",
                                                }}
                                            >
                                                {card.hint}
                                            </Typography>
                                        </Box>
                                    </Stack>
                                </Paper>
                            </Grid>
                        );
                    })}
                </Grid>

                <Paper
                    variant="outlined"
                    sx={{
                        borderRadius: 2,
                        overflow: "hidden",
                    }}
                >
                    {/* Desktop table */}
                    <TableContainer sx={{ display: { xs: "none", md: "block" } }}>
                        <Table size="small">
                            <TableHead>
                                <TableRow
                                    sx={{
                                        bgcolor: (theme) =>
                                            alpha(
                                                theme.palette.text.primary,
                                                0.03
                                            ),
                                    }}
                                >
                                    <TableCell
                                        align="center"
                                        sx={{
                                            width: 56,
                                            py: 1.5,
                                            fontWeight: 600,
                                            color: "text.secondary",
                                        }}
                                    >
                                        #
                                    </TableCell>
                                    <TableCell
                                        sx={{
                                            width: 130,
                                            py: 1.5,
                                            fontWeight: 600,
                                            color: "text.secondary",
                                        }}
                                    >
                                        Date
                                    </TableCell>
                                    <TableCell
                                        sx={{
                                            py: 1.5,
                                            fontWeight: 600,
                                            color: "text.secondary",
                                        }}
                                    >
                                        Description
                                    </TableCell>
                                    <TableCell
                                        align="right"
                                        sx={{
                                            width: 150,
                                            py: 1.5,
                                            fontWeight: 600,
                                            color: "text.secondary",
                                        }}
                                    >
                                        Debit (Owed)
                                    </TableCell>
                                    <TableCell
                                        align="right"
                                        sx={{
                                            width: 150,
                                            py: 1.5,
                                            fontWeight: 600,
                                            color: "text.secondary",
                                        }}
                                    >
                                        Credit (Paid)
                                    </TableCell>
                                </TableRow>
                            </TableHead>

                            <TableBody>
                                {dataReport.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={5}>
                                            <Stack
                                                spacing={1}
                                                alignItems="center"
                                                justifyContent="center"
                                                sx={{ py: 6 }}
                                            >
                                                <ReceiptLongOutlinedIcon
                                                    fontSize="large"
                                                    color="disabled"
                                                />
                                                <Typography
                                                    variant="body2"
                                                    color="text.secondary"
                                                    fontWeight={600}
                                                >
                                                    No transactions
                                                </Typography>
                                                <Typography
                                                    variant="caption"
                                                    color="text.secondary"
                                                >
                                                    Nothing matches the selected
                                                    period.
                                                </Typography>
                                            </Stack>
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    dataReport.map((row, index) => {
                                        const isPrevious =
                                            row.description ===
                                            "Previous Balance";

                                        return (
                                            <TableRow
                                                key={index}
                                                sx={{
                                                    bgcolor: isPrevious
                                                        ? (theme) =>
                                                              alpha(
                                                                  theme.palette
                                                                      .text
                                                                      .primary,
                                                                  0.02
                                                              )
                                                        : "inherit",
                                                    "&:last-child td": {
                                                        borderBottom: 0,
                                                    },
                                                }}
                                            >
                                                <TableCell
                                                    align="center"
                                                    sx={{
                                                        color: "text.secondary",
                                                        fontVariantNumeric:
                                                            "tabular-nums",
                                                    }}
                                                >
                                                    {index + 1}
                                                </TableCell>
                                                <TableCell
                                                    sx={{
                                                        whiteSpace: "nowrap",
                                                        color: isPrevious
                                                            ? "text.secondary"
                                                            : "inherit",
                                                    }}
                                                >
                                                    {row.date}
                                                </TableCell>
                                                <TableCell
                                                    sx={{
                                                        color: isPrevious
                                                            ? "text.secondary"
                                                            : "inherit",
                                                    }}
                                                >
                                                    {row.description}
                                                </TableCell>
                                                <TableCell align="right">
                                                    {Number(row.debit) > 0 ? (
                                                        <Typography
                                                            variant="body2"
                                                            sx={{
                                                                fontVariantNumeric:
                                                                    "tabular-nums",
                                                            }}
                                                        >
                                                            {formatMoney(
                                                                row.debit,
                                                                false
                                                            )}
                                                        </Typography>
                                                    ) : (
                                                        <Typography
                                                            variant="body2"
                                                            color="text.disabled"
                                                        >
                                                            -
                                                        </Typography>
                                                    )}
                                                </TableCell>
                                                <TableCell align="right">
                                                    {Number(row.credit) > 0 ? (
                                                        <Typography
                                                            variant="body2"
                                                            sx={{
                                                                fontVariantNumeric:
                                                                    "tabular-nums",
                                                                color: "success.main",
                                                            }}
                                                        >
                                                            {formatMoney(
                                                                row.credit,
                                                                false
                                                            )}
                                                        </Typography>
                                                    ) : (
                                                        <Typography
                                                            variant="body2"
                                                            color="text.disabled"
                                                        >
                                                            -
                                                        </Typography>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })
                                )}
                            </TableBody>

                            {dataReport.length > 0 ? (
                                <TableFooter>
                                    <TableRow
                                        sx={{
                                            bgcolor: (theme) =>
                                                alpha(
                                                    theme.palette.text.primary,
                                                    0.04
                                                ),
                                            "& td": {
                                                borderTop: 1,
                                                borderColor: "divider",
                                                borderBottom: 0,
                                                py: 1.5,
                                            },
                                        }}
                                    >
                                        <TableCell colSpan={3} align="right">
                                            <Typography
                                                variant="body2"
                                                sx={{ fontWeight: 600 }}
                                            >
                                                Total
                                            </Typography>
                                        </TableCell>
                                        <TableCell align="right">
                                            <Typography
                                                variant="body2"
                                                sx={{
                                                    fontWeight: 600,
                                                    fontVariantNumeric:
                                                        "tabular-nums",
                                                }}
                                            >
                                                {formatMoney(
                                                    totals.totalDebit,
                                                    false
                                                )}
                                            </Typography>
                                        </TableCell>
                                        <TableCell align="right">
                                            <Typography
                                                variant="body2"
                                                sx={{
                                                    fontWeight: 600,
                                                    fontVariantNumeric:
                                                        "tabular-nums",
                                                    color: "success.main",
                                                }}
                                            >
                                                {formatMoney(
                                                    totals.totalCredit,
                                                    false
                                                )}
                                            </Typography>
                                        </TableCell>
                                    </TableRow>
                                </TableFooter>
                            ) : null}
                        </Table>
                    </TableContainer>

                    {/* Mobile cards */}
                    <Box
                        sx={{
                            display: { xs: "flex", md: "none" },
                            flexDirection: "column",
                        }}
                    >
                        {dataReport.length === 0 ? (
                            <Stack
                                spacing={1}
                                alignItems="center"
                                justifyContent="center"
                                sx={{ py: 6, px: 2 }}
                            >
                                <ReceiptLongOutlinedIcon
                                    fontSize="large"
                                    color="disabled"
                                />
                                <Typography
                                    variant="body2"
                                    color="text.secondary"
                                    fontWeight={600}
                                >
                                    No transactions
                                </Typography>
                                <Typography
                                    variant="caption"
                                    color="text.secondary"
                                    textAlign="center"
                                >
                                    Nothing matches the selected period.
                                </Typography>
                            </Stack>
                        ) : (
                            dataReport.map((row, index) => {
                                const isPrevious =
                                    row.description === "Previous Balance";
                                const debit = parseFloat(row.debit) || 0;
                                const credit = parseFloat(row.credit) || 0;

                                return (
                                    <Box
                                        key={index}
                                        sx={{
                                            px: 2,
                                            py: 1.5,
                                            borderBottom: 1,
                                            borderColor: "divider",
                                            bgcolor: isPrevious
                                                ? (theme) =>
                                                      alpha(
                                                          theme.palette.text
                                                              .primary,
                                                          0.02
                                                      )
                                                : "inherit",
                                            "&:last-of-type": {
                                                borderBottom: 0,
                                            },
                                        }}
                                    >
                                        <Stack
                                            direction="row"
                                            justifyContent="space-between"
                                            alignItems="flex-start"
                                            spacing={1.5}
                                        >
                                            <Stack spacing={0.35} sx={{ minWidth: 0 }}>
                                                <Stack
                                                    direction="row"
                                                    spacing={1}
                                                    alignItems="center"
                                                    useFlexGap
                                                    flexWrap="wrap"
                                                >
                                                    <Typography
                                                        variant="caption"
                                                        color="text.secondary"
                                                        sx={{
                                                            fontVariantNumeric:
                                                                "tabular-nums",
                                                        }}
                                                    >
                                                        #{index + 1}
                                                    </Typography>
                                                    <Typography
                                                        variant="body2"
                                                        color={
                                                            isPrevious
                                                                ? "text.secondary"
                                                                : "text.primary"
                                                        }
                                                        sx={{
                                                            fontWeight: 600,
                                                            wordBreak:
                                                                "break-word",
                                                        }}
                                                    >
                                                        {row.description}
                                                    </Typography>
                                                </Stack>
                                                <Typography
                                                    variant="caption"
                                                    color="text.secondary"
                                                >
                                                    {row.date}
                                                </Typography>
                                            </Stack>

                                            <Stack
                                                alignItems="flex-end"
                                                spacing={0.25}
                                                sx={{ flexShrink: 0 }}
                                            >
                                                {debit > 0 ? (
                                                    <Typography
                                                        variant="body2"
                                                        sx={{
                                                            fontVariantNumeric:
                                                                "tabular-nums",
                                                        }}
                                                    >
                                                        Debit{" "}
                                                        {formatMoney(
                                                            debit,
                                                            false
                                                        )}
                                                    </Typography>
                                                ) : null}
                                                {credit > 0 ? (
                                                    <Typography
                                                        variant="body2"
                                                        sx={{
                                                            fontVariantNumeric:
                                                                "tabular-nums",
                                                            color: "success.main",
                                                        }}
                                                    >
                                                        Credit{" "}
                                                        {formatMoney(
                                                            credit,
                                                            false
                                                        )}
                                                    </Typography>
                                                ) : null}
                                                {debit === 0 && credit === 0 ? (
                                                    <Typography
                                                        variant="body2"
                                                        color="text.disabled"
                                                    >
                                                        -
                                                    </Typography>
                                                ) : null}
                                            </Stack>
                                        </Stack>
                                    </Box>
                                );
                            })
                        )}
                    </Box>

                    <Box
                        sx={{
                            px: 2,
                            py: 1.5,
                            borderTop: 1,
                            borderColor: "divider",
                            bgcolor: (theme) =>
                                alpha(theme.palette[balanceTone].main, 0.04),
                            display: "flex",
                            justifyContent: "space-between",
                            alignItems: "center",
                            gap: 2,
                        }}
                    >
                        <Typography
                            variant="body2"
                            color="text.secondary"
                            sx={{ fontWeight: 600 }}
                        >
                            {balanceLabel}
                        </Typography>
                        <Typography
                            variant="subtitle1"
                            sx={{
                                fontWeight: 600,
                                fontVariantNumeric: "tabular-nums",
                                color: `${balanceTone}.main`,
                            }}
                        >
                            {formatMoney(totals.totalBalance)}
                        </Typography>
                    </Box>
                </Paper>
            </Box>
        </AuthenticatedLayout>
    );
}
