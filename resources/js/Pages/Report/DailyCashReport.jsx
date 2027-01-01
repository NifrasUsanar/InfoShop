import * as React from "react";
import { useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router, usePage } from "@inertiajs/react";
import {
    Box,
    Button,
    Grid,
    IconButton,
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
import AddCircleOutlinedIcon from "@mui/icons-material/AddCircleOutlined";
import ChevronLeftIcon from "@mui/icons-material/ChevronLeft";
import ChevronRightIcon from "@mui/icons-material/ChevronRight";
import ReceiptLongOutlinedIcon from "@mui/icons-material/ReceiptLongOutlined";
import { DatePicker } from "@mui/x-date-pickers/DatePicker";
import CalendarPickerIcon from "@/Components/ui/CalendarPickerIcon";
import { LocalizationProvider } from "@mui/x-date-pickers/LocalizationProvider";
import { AdapterDayjs } from "@mui/x-date-pickers/AdapterDayjs";
import dayjs from "dayjs";
import { Receipt, TrendingDown, TrendingUp, Wallet } from "lucide-react";

import DailyCashDialog from "./Partial/DailyCashDialog";
import KpiCard from "@/Components/ui/KpiCard";
import ViewDetailsDialog from "@/Components/ViewDetailsDialog";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";

const SOURCE_META = {
    sales: { label: "Sale", color: "primary" },
    purchases: { label: "Purchase", color: "info" },
    deposit: { label: "Deposit", color: "success" },
    withdrawal: { label: "Withdrawal", color: "warning" },
    expenses: { label: "Expense", color: "error" },
    expense: { label: "Expense", color: "error" },
    salary: { label: "Salary", color: "secondary" },
    other: { label: "Other", color: "default" },
};

function sourceMeta(source) {
    const key = String(source || "other").toLowerCase();

    return (
        SOURCE_META[key] ?? {
            label: key.charAt(0).toUpperCase() + key.slice(1),
            color: "default",
        }
    );
}

function registerCode(row) {
    if (row.register_code) return row.register_code;
    if (row.register_no != null) return String(row.register_no).padStart(2, "0");
    return null;
}

function rowReference(row) {
    if (row.invoice_number) return row.invoice_number;
    if (row.sales_id != null) return `#${row.sales_id}`;
    return null;
}

function CounterCode({ code }) {
    if (!code) {
        return (
            <Typography variant="body2" color="text.disabled">
                -
            </Typography>
        );
    }

    return (
        <Typography
            variant="body2"
            sx={{
                fontFamily: "monospace",
                fontWeight: 600,
                color: "text.secondary",
            }}
        >
            {code}
        </Typography>
    );
}

export default function DailyReport({ logs, stores, users, registers = [], shifts = [] }) {
    const auth = usePage().props.auth.user;
    const formatMoney = useCurrencyFormatter();
    const rows = logs ?? [];

    const [dataLogs, setDataLogs] = useState(rows);
    const [modalOpen, setModalOpen] = useState(false);
    const [viewDetailsModalOpen, setViewDetailsModalOpen] = useState(false);
    const [selectedTransaction, setSelectedTransaction] = useState(null);
    const [formState, setFormState] = useState({
        user_id: auth.user_role === "admin" ? "All" : auth.id,
        transaction_date: dayjs().format("YYYY-MM-DD"),
        store_id: auth.user_role === "admin" ? "All" : auth.store_id,
        shift_id: "All",
    });

    const refreshLogs = (
        url = window.location.pathname,
        transaction_date = formState.transaction_date,
        user = formState.user_id,
        store_id = formState.store_id,
        shift_id = formState.shift_id
    ) => {
        const options = {
            preserveState: true,
            preserveScroll: true,
            only: ["logs", "shifts"],
            onSuccess: (response) => {
                setDataLogs(response.props.logs);
            },
        };

        router.get(
            url,
            {
                transaction_date,
                user,
                store_id,
                shift_id,
            },
            options
        );
    };

    const handleFieldChange = (event) => {
        const { name, value } = event.target;

        setFormState((prevState) => {
            const updatedFormState = {
                ...prevState,
                [name]: value,
            };

            // A shift belongs to one cashier, store and date. Changing those
            // filters resets the shift selection so it cannot point at a
            // shift that is no longer in the dropdown.
            if (name === 'user_id' || name === 'store_id') {
                updatedFormState.shift_id = 'All';
            }

            refreshLogs(
                window.location.pathname,
                updatedFormState.transaction_date,
                updatedFormState.user_id,
                updatedFormState.store_id,
                updatedFormState.shift_id
            );

            return updatedFormState;
        });
    };

    const changeDate = (newDate) => {
        if (!newDate || newDate === formState.transaction_date) return;

        setFormState((prevState) => {
            const updatedFormState = {
                ...prevState,
                transaction_date: newDate,
                shift_id: 'All',
            };

            refreshLogs(
                window.location.pathname,
                newDate,
                prevState.user_id,
                prevState.store_id,
                'All'
            );

            return updatedFormState;
        });
    };

    const shiftDate = (days) => {
        changeDate(
            dayjs(formState.transaction_date).add(days, "day").format("YYYY-MM-DD")
        );
    };

    const openSale = (row) => {
        if (row.sales_id == null) return;

        setSelectedTransaction(row.sales_id);
        setViewDetailsModalOpen(true);
    };

    const totalCashIn = dataLogs.reduce(
        (sum, row) => sum + parseFloat(row.cash_in || 0),
        0
    );
    const totalCashOut = dataLogs.reduce(
        (sum, row) => sum + parseFloat(row.cash_out || 0),
        0
    );
    const netBalance = totalCashIn - totalCashOut;
    const cashInCount = dataLogs.filter((row) => Number(row.cash_in) > 0).length;
    const cashOutCount = dataLogs.filter((row) => Number(row.cash_out) > 0).length;

    const summaryCards = [
        {
            label: "Cash In",
            value: formatMoney(totalCashIn),
            note: `${cashInCount} ${cashInCount === 1 ? "entry" : "entries"}`,
            icon: TrendingUp,
            tone: "green",
        },
        {
            label: "Cash Out",
            value: formatMoney(totalCashOut),
            note: `${cashOutCount} ${cashOutCount === 1 ? "entry" : "entries"}`,
            icon: TrendingDown,
            tone: "red",
        },
        {
            label: "Net Balance",
            value: formatMoney(netBalance),
            note: "Cash in minus cash out",
            icon: Wallet,
            tone: netBalance < 0 ? "red" : "blue",
        },
        {
            label: "Movements",
            value: String(dataLogs.length),
            note: "Cash movements for the selected day",
            icon: Receipt,
            tone: "yellow",
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Daily Cash Report" />
            <LocalizationProvider dateAdapter={AdapterDayjs}>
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
                            <Grid size={{ xs: 12, sm: 6, md: 3 }}>
                                <Stack
                                    direction="row"
                                    spacing={0.75}
                                    alignItems="center"
                                >
                                    <IconButton
                                        size="small"
                                        aria-label="Previous day"
                                        onClick={() => shiftDate(-1)}
                                        sx={{
                                            width: 40,
                                            height: 40,
                                            border: 1,
                                            borderColor: "divider",
                                            borderRadius: 1.5,
                                            flexShrink: 0,
                                        }}
                                    >
                                        <ChevronLeftIcon fontSize="small" />
                                    </IconButton>

                                    <Box sx={{ flex: 1, minWidth: 0 }}>
                                        <DatePicker
                                            label="Date"
                                            value={dayjs(formState.transaction_date)}
                                            onChange={(date) => {
                                                if (date) {
                                                    changeDate(
                                                        date.format("YYYY-MM-DD")
                                                    );
                                                }
                                            }}
                                            slots={{ openPickerIcon: CalendarPickerIcon }}
                                            slotProps={{
                                                textField: {
                                                    fullWidth: true,
                                                    size: "small",
                                                },
                                            }}
                                        />
                                    </Box>

                                    <IconButton
                                        size="small"
                                        aria-label="Next day"
                                        onClick={() => shiftDate(1)}
                                        sx={{
                                            width: 40,
                                            height: 40,
                                            border: 1,
                                            borderColor: "divider",
                                            borderRadius: 1.5,
                                            flexShrink: 0,
                                        }}
                                    >
                                        <ChevronRightIcon fontSize="small" />
                                    </IconButton>
                                </Stack>
                            </Grid>

                            <Grid size={{ xs: 12, sm: 6, md: 3 }}>
                                <TextField
                                    fullWidth
                                    select
                                    value={formState.store_id}
                                    label="Store"
                                    sx={{ minWidth: 0 }}
                                    size="small"
                                    onChange={handleFieldChange}
                                    required
                                    name="store_id"
                                >
                                    {auth.user_role === "admin" ||
                                    auth.user_role === "super-admin" ? (
                                        <MenuItem value="All">All</MenuItem>
                                    ) : null}
                                    {stores?.map((store) => (
                                        <MenuItem key={store.id} value={store.id}>
                                            {store.name}
                                        </MenuItem>
                                    ))}
                                </TextField>
                            </Grid>

                            <Grid size={{ xs: 12, sm: 6, md: 2 }}>
                                <TextField
                                    value={formState.user_id}
                                    fullWidth
                                    name="user_id"
                                    size="small"
                                    label="Cashier"
                                    onChange={handleFieldChange}
                                    select
                                >
                                    <MenuItem value="All">All</MenuItem>
                                    {users.map((user) => (
                                        <MenuItem key={user.id} value={user.id}>
                                            {user.name}
                                        </MenuItem>
                                    ))}
                                </TextField>
                            </Grid>

                            <Grid size={{ xs: 12, sm: 6, md: 2 }}>
                                <TextField
                                    value={formState.shift_id}
                                    fullWidth
                                    name="shift_id"
                                    size="small"
                                    label="Shift"
                                    onChange={handleFieldChange}
                                    select
                                >
                                    <MenuItem value="All">All shifts</MenuItem>
                                    {shifts.map((shift) => (
                                        <MenuItem key={shift.id} value={shift.id}>
                                            {shift.label}
                                        </MenuItem>
                                    ))}
                                </TextField>
                            </Grid>

                            <Grid size={{ xs: 12, sm: 6, md: 2 }}>
                                <Button
                                    variant="contained"
                                    size="small"
                                    fullWidth
                                    startIcon={<AddCircleOutlinedIcon />}
                                    onClick={() => setModalOpen(true)}
                                    sx={{
                                        height: 40,
                                        borderRadius: 1.5,
                                        fontWeight: 600,
                                        textTransform: "none",
                                    }}
                                >
                                    Manual entry
                                </Button>
                            </Grid>
                        </Grid>
                    </Paper>

                    <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {summaryCards.map((card) => (
                            <KpiCard
                                key={card.label}
                                label={card.label}
                                value={card.value}
                                note={card.note}
                                tone={card.tone}
                                icon={card.icon}
                            />
                        ))}
                    </dl>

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
                                            align="center"
                                            sx={{
                                                width: 100,
                                                py: 1.5,
                                                fontWeight: 600,
                                                color: "text.secondary",
                                            }}
                                        >
                                            Counter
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
                                            Cash In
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
                                            Cash Out
                                        </TableCell>
                                    </TableRow>
                                </TableHead>

                                <TableBody>
                                    {dataLogs.length === 0 ? (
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
                                                        No cash movements
                                                    </Typography>
                                                    <Typography
                                                        variant="caption"
                                                        color="text.secondary"
                                                    >
                                                        Nothing matches the selected
                                                        date and filters.
                                                    </Typography>
                                                </Stack>
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        dataLogs.map((row, index) => {
                                            const meta = sourceMeta(row.source);
                                            const code = registerCode(row);
                                            const reference = rowReference(row);
                                            const clickable = row.sales_id != null;

                                            return (
                                                <TableRow
                                                    key={index}
                                                    onClick={() => openSale(row)}
                                                    sx={{
                                                        cursor: clickable
                                                            ? "pointer"
                                                            : "default",
                                                        "&:last-child td": {
                                                            borderBottom: 0,
                                                        },
                                                        "&:hover": clickable
                                                            ? {
                                                                  bgcolor:
                                                                      "action.hover",
                                                              }
                                                            : {},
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
                                                    <TableCell align="center">
                                                        <CounterCode code={code} />
                                                    </TableCell>
                                                    <TableCell sx={{ py: 1.25 }}>
                                                        <Stack spacing={0.35}>
                                                            <Stack
                                                                direction="row"
                                                                spacing={1}
                                                                alignItems="center"
                                                                useFlexGap
                                                                flexWrap="wrap"
                                                            >
                                                                <Typography
                                                                    variant="body2"
                                                                    color="text.secondary"
                                                                >
                                                                    {meta.label}
                                                                </Typography>
                                                                {reference ? (
                                                                    <Typography
                                                                        variant="body2"
                                                                        sx={{
                                                                            fontWeight: 600,
                                                                            color: clickable
                                                                                ? "primary.main"
                                                                                : "text.primary",
                                                                        }}
                                                                    >
                                                                        {reference}
                                                                    </Typography>
                                                                ) : null}
                                                                {row.name ? (
                                                                    <Typography
                                                                        variant="body2"
                                                                        color="text.secondary"
                                                                    >
                                                                        - {row.name}
                                                                    </Typography>
                                                                ) : null}
                                                                {row.description ? (
                                                                    <Typography
                                                                        variant="body2"
                                                                        color="text.secondary"
                                                                    >
                                                                        - {row.description}
                                                                    </Typography>
                                                                ) : null}
                                                                {row.transaction_type ===
                                                                "account" ? (
                                                                    <Typography
                                                                        variant="body2"
                                                                        color="text.secondary"
                                                                    >
                                                                        (Balance
                                                                        update)
                                                                    </Typography>
                                                                ) : null}
                                                            </Stack>
                                                        </Stack>
                                                    </TableCell>
                                                    <TableCell align="right">
                                                        {Number(row.cash_in) > 0 ? (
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
                                                                    row.cash_in,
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
                                                        {Number(row.cash_out) > 0 ? (
                                                            <Typography
                                                                variant="body2"
                                                                sx={{
                                                                    fontWeight: 600,
                                                                    fontVariantNumeric:
                                                                        "tabular-nums",
                                                                    color: "error.main",
                                                                }}
                                                            >
                                                                {formatMoney(
                                                                    row.cash_out,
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

                                {dataLogs.length > 0 ? (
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
                                                        color:
                                                            totalCashIn > 0
                                                                ? "success.main"
                                                                : "text.secondary",
                                                    }}
                                                >
                                                    {formatMoney(
                                                        totalCashIn,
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
                                                        color:
                                                            totalCashOut > 0
                                                                ? "error.main"
                                                                : "text.secondary",
                                                    }}
                                                >
                                                    {formatMoney(
                                                        totalCashOut,
                                                        false
                                                    )}
                                                </Typography>
                                            </TableCell>
                                        </TableRow>
                                    </TableFooter>
                                ) : null}
                            </Table>
                        </TableContainer>

                        <Box
                            sx={{
                                display: { xs: "flex", md: "none" },
                                flexDirection: "column",
                            }}
                        >
                            {dataLogs.length === 0 ? (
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
                                        No cash movements
                                    </Typography>
                                    <Typography
                                        variant="caption"
                                        color="text.secondary"
                                        textAlign="center"
                                    >
                                        Nothing matches the selected date and
                                        filters.
                                    </Typography>
                                </Stack>
                            ) : (
                                dataLogs.map((row, index) => {
                                    const meta = sourceMeta(row.source);
                                    const code = registerCode(row);
                                    const reference = rowReference(row);
                                    const clickable = row.sales_id != null;
                                    const isCashIn = Number(row.cash_in) > 0;

                                    return (
                                        <Box
                                            key={index}
                                            onClick={() => openSale(row)}
                                            sx={{
                                                px: 2,
                                                py: 1.25,
                                                borderBottom: 1,
                                                borderColor: "divider",
                                                cursor: clickable
                                                    ? "pointer"
                                                    : "default",
                                                display: "flex",
                                                alignItems: "flex-start",
                                                gap: 1.5,
                                                "&:last-of-type": {
                                                    borderBottom: 0,
                                                },
                                            }}
                                        >
                                            {/* Left: reference + details, wraps within its own column */}
                                            <Stack spacing={0.25} sx={{ flex: 1, minWidth: 0 }}>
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
                                                    <CounterCode code={code} />
                                                    <Typography
                                                        variant="caption"
                                                        color="text.secondary"
                                                    >
                                                        · {meta.label}
                                                    </Typography>
                                                </Stack>

                                                <Stack
                                                    direction="row"
                                                    spacing={0.75}
                                                    alignItems="baseline"
                                                    useFlexGap
                                                    flexWrap="wrap"
                                                >
                                                    {reference ? (
                                                        <Typography
                                                            variant="body2"
                                                            sx={{
                                                                fontWeight: 600,
                                                                color: clickable
                                                                    ? "primary.main"
                                                                    : "text.primary",
                                                                wordBreak:
                                                                    "break-word",
                                                            }}
                                                        >
                                                            {reference}
                                                        </Typography>
                                                    ) : null}
                                                    {row.name ? (
                                                        <Typography
                                                            variant="body2"
                                                            color="text.secondary"
                                                            sx={{
                                                                wordBreak:
                                                                    "break-word",
                                                            }}
                                                        >
                                                            {reference ? "· " : ""}
                                                            {row.name}
                                                        </Typography>
                                                    ) : null}
                                                </Stack>

                                                {row.description ? (
                                                    <Typography
                                                        variant="caption"
                                                        color="text.secondary"
                                                        sx={{
                                                            wordBreak:
                                                                "break-word",
                                                        }}
                                                    >
                                                        {row.description}
                                                    </Typography>
                                                ) : null}
                                                {row.transaction_type ===
                                                "account" ? (
                                                    <Typography
                                                        variant="caption"
                                                        color="text.secondary"
                                                    >
                                                        (Balance update)
                                                    </Typography>
                                                ) : null}
                                            </Stack>

                                            {/* Right: fixed amount column, never wraps */}
                                            <Stack
                                                alignItems="flex-end"
                                                sx={{
                                                    flexShrink: 0,
                                                    pl: 0.5,
                                                    textAlign: "right",
                                                }}
                                            >
                                                <Typography
                                                    variant="caption"
                                                    color="text.secondary"
                                                    sx={{
                                                        display: "block",
                                                        width: "100%",
                                                        whiteSpace: "nowrap",
                                                        textAlign: "right",
                                                    }}
                                                >
                                                    {isCashIn
                                                        ? "Cash in"
                                                        : "Cash out"}
                                                </Typography>
                                                <Typography
                                                    variant="body2"
                                                    sx={{
                                                        display: "block",
                                                        width: "100%",
                                                        fontWeight: 600,
                                                        fontVariantNumeric:
                                                            "tabular-nums",
                                                        whiteSpace: "nowrap",
                                                        textAlign: "right",
                                                        color: isCashIn
                                                            ? "success.main"
                                                            : "error.main",
                                                    }}
                                                >
                                                    {isCashIn
                                                        ? `+ ${formatMoney(
                                                              row.cash_in,
                                                              false
                                                          )}`
                                                        : `- ${formatMoney(
                                                              row.cash_out,
                                                              false
                                                          )}`}
                                                </Typography>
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
                                    alpha(theme.palette.primary.main, 0.04),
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
                                Net Balance
                            </Typography>
                            <Typography
                                variant="subtitle1"
                                sx={{
                                    fontWeight: 600,
                                    fontVariantNumeric: "tabular-nums",
                                    color:
                                        netBalance < 0
                                            ? "error.main"
                                            : "text.primary",
                                }}
                            >
                                {formatMoney(netBalance)}
                            </Typography>
                        </Box>
                    </Paper>
                </Box>
            </LocalizationProvider>

            <DailyCashDialog
                open={modalOpen}
                setOpen={setModalOpen}
                stores={stores}
                registers={registers}
                auth={auth}
                refreshTransactions={refreshLogs}
            />

            {selectedTransaction && (
                <ViewDetailsDialog
                    open={viewDetailsModalOpen}
                    setOpen={setViewDetailsModalOpen}
                    type={"sale"}
                    selectedTransaction={selectedTransaction}
                />
            )}
        </AuthenticatedLayout>
    );
}
