import * as React from "react";
import { useEffect, useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, Link, router } from "@inertiajs/react";
import dayjs from "dayjs";
import {
    Alert,
    Box,
    Button,
    Card,
    CardContent,
    CardHeader,
    Chip,
    Grid,
    InputAdornment,
    MenuItem,
    TextField,
    Typography,
    useMediaQuery,
} from "@mui/material";
import { useTheme } from "@mui/material/styles";
import { DataGrid } from "@mui/x-data-grid";
import SearchIcon from "@mui/icons-material/Search";
import OpenShiftDialog from "@/Components/OpenShiftDialog";
import CloseShiftDialog from "./Partial/CloseShiftDialog";
import DataGridContainer from "@/Components/DataGridContainer";
import CustomPagination from "@/Components/CustomPagination";
import FilterDialog from "@/Components/FilterDialog";
import DateRangeFilter from "@/Components/ui/DateRangeFilter";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";

function shiftTimeLabel(shift) {
    const opened = shift.opened_at ? dayjs(shift.opened_at) : null;
    const closed = shift.closed_at ? dayjs(shift.closed_at) : null;

    if (!opened) return "-";

    const sameDay = closed && opened.isSame(closed, "day");

    const range = closed
        ? sameDay
            ? `${opened.format("HH:mm")} – ${closed.format("HH:mm")}`
            : `${opened.format("HH:mm")} – ${closed.format("DD MMM HH:mm")}`
        : `From ${opened.format("HH:mm")}`;

    return { date: opened.format("DD MMM YYYY"), range };
}

function shiftColumns(formatCurrency) {
    return [
        {
            field: "cashier",
            headerName: "Cashier",
            width: 190,
            renderCell: (params) => {
                const shift = params.row;
                const register = shift.register && shift.register !== shift.store ? shift.register : null;

                return (
                    <Box sx={{ py: 0.5, lineHeight: 1.25 }}>
                        <div className="whitespace-nowrap font-medium">{shift.cashier}</div>
                        {(shift.store || register) && (
                            <div className="mt-0.5 whitespace-nowrap text-xs text-[var(--muted-foreground)]">
                                {shift.store}{register ? ` · ${register}` : ""}
                            </div>
                        )}
                    </Box>
                );
            },
        },
        {
            field: "opened_at",
            headerName: "Shift",
            width: 190,
            renderCell: (params) => {
                const label = shiftTimeLabel(params.row);

                if (typeof label === "string") return label;

                return (
                    <Box sx={{ py: 0.5, lineHeight: 1.25 }}>
                        <div>{label.date}</div>
                        <div className="mt-0.5 text-xs text-[var(--muted-foreground)] tabular-nums">
                            {label.range}
                        </div>
                    </Box>
                );
            },
        },
        {
            field: "opening_float",
            headerName: "Opening",
            description: "Opening cashier balance",
            width: 130,
            align: "right",
            headerAlign: "right",
            renderCell: (params) => (
                <span className="tabular-nums">{formatCurrency(params.value)}</span>
            ),
        },
        {
            field: "expected_cash",
            headerName: "Expected",
            description: "Expected cash",
            width: 130,
            align: "right",
            headerAlign: "right",
            renderCell: (params) => (
                <span className="tabular-nums">{formatCurrency(params.value)}</span>
            ),
        },
        {
            field: "counted_cash",
            headerName: "Closing",
            description: "Closing cashier balance",
            width: 130,
            align: "right",
            headerAlign: "right",
            renderCell: (params) => (
                <span className="tabular-nums">
                    {params.value !== null && params.value !== undefined ? formatCurrency(params.value) : "-"}
                </span>
            ),
        },
        {
            field: "variance",
            headerName: "Variance",
            width: 125,
            align: "right",
            headerAlign: "right",
            renderCell: (params) => {
                const variance = params.value !== null && params.value !== undefined ? Number(params.value) : null;

                if (variance === null) return "-";

                const label = variance > 0
                    ? `+${formatCurrency(Math.abs(variance))}`
                    : variance < 0
                        ? `-${formatCurrency(Math.abs(variance))}`
                        : formatCurrency(0);

                return (
                    <span className={`tabular-nums ${variance < 0 ? "text-[var(--destructive)]" : variance > 0 ? "text-green-700" : ""}`}>
                        {label}
                    </span>
                );
            },
        },
        {
            field: "sales_total",
            headerName: "Sales",
            width: 130,
            align: "right",
            headerAlign: "right",
            renderCell: (params) => (
                <span className="tabular-nums">{formatCurrency(params.value)}</span>
            ),
        },
        {
            field: "status",
            headerName: "Status",
            width: 100,
            renderCell: (params) => (
                <span className={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ${params.value === "open" ? "bg-green-100 text-green-800" : "bg-[var(--muted)] text-[var(--muted-foreground)]"}`}>
                    {params.value === "open" ? "Open" : "Closed"}
                </span>
            ),
        },
        {
            field: "report",
            headerName: "Report",
            width: 90,
            sortable: false,
            filterable: false,
            renderCell: (params) => (
                <Button component={Link} href={`/shifts/${params.row.id}/report`} size="small">
                    View
                </Button>
            ),
        },
    ];
}

export default function ShiftIndex({
    shifts = { data: [], total: 0 },
    activeShift = null,
    stores = [],
    cashiers = [],
    registers = [],
    currentStoreId = null,
    requiresShift = false,
    isAdmin = false,
    filters = {},
    openRequested = false,
}) {
    const formatCurrency = useCurrencyFormatter();
    const theme = useTheme();
    const isMobile = useMediaQuery(theme.breakpoints.down("sm"));
    const [openDialog, setOpenDialog] = useState(Boolean(openRequested));
    const [closeTarget, setCloseTarget] = useState(null);
    const [dataShifts, setDataShifts] = useState(shifts);

    const [searchTerms, setSearchTerms] = useState({
        query: filters?.query ?? "",
        status: filters?.status ?? "all",
        start_date: filters?.start_date ?? "",
        end_date: filters?.end_date ?? "",
        user_id: filters?.user_id ?? "",
        store_id: filters?.store_id ?? "",
        per_page: filters?.per_page ?? 100,
    });

    const refreshShifts = (url = window.location.pathname) => {
        router.get(url, { ...searchTerms }, {
            preserveState: true,
            preserveScroll: true,
            only: ["shifts"],
            onSuccess: (response) => {
                setDataShifts(response.props.shifts);
            },
        });
    };

    const [initialized, setInitialized] = useState(false);
    useEffect(() => {
        if (!initialized) {
            setInitialized(true);
            return;
        }
        refreshShifts(window.location.pathname);
    }, [searchTerms]);

    const handleSearchChange = (event) => {
        const { name, value } = event.target;
        setSearchTerms((prev) => ({
            ...prev,
            [name]: value,
        }));
    };

    const activeFilterCount = [
        Boolean(searchTerms.user_id),
        Boolean(searchTerms.store_id) && isAdmin,
        searchTerms.status && searchTerms.status !== "all",
        Boolean(searchTerms.start_date || searchTerms.end_date),
    ].filter(Boolean).length;

    const clearFilters = () => {
        setSearchTerms((prev) => ({
            ...prev,
            query: prev.query,
            status: "all",
            start_date: "",
            end_date: "",
            user_id: "",
            store_id: "",
        }));
    };

    const currentStore = stores.find((store) => Number(store.id) === Number(currentStoreId));
    const active = activeShift?.shift ? activeShift : null;
    const rows = dataShifts?.data ?? [];
    const cashierName = cashiers.find((cashier) => String(cashier.id) === String(searchTerms.user_id))?.name;
    const storeName = stores.find((store) => String(store.id) === String(searchTerms.store_id))?.name;

    return (
        <AuthenticatedLayout>
            <Head title="Shifts" />

            {requiresShift && !active && (
                <Alert severity="info" sx={{ mb: 2 }}>
                    Your role requires an open shift before you can use the POS and checkout.
                </Alert>
            )}

            <Box sx={{ display: "flex", flexDirection: "column", gap: 2 }}>
                <Card>
                    <CardHeader
                        title="Current Shift"
                        action={
                            active ? (
                                <Button component={Link} href={`/shifts/${active.shift.id}/report`} variant="outlined" size="small">
                                    X Report
                                </Button>
                            ) : (
                                <Button variant="contained" size="small" onClick={() => setOpenDialog(true)}>
                                    Open Shift
                                </Button>
                            )
                        }
                    />
                    <CardContent>
                        {active ? (
                            <Grid container spacing={2}>
                                <Grid size={{ xs: 12, sm: 6, md: 3 }}>
                                    <Typography variant="caption" color="text.secondary">Cashier</Typography>
                                    <Typography variant="body1" fontWeight={600}>{active.shift.cashier}</Typography>
                                    <Typography variant="caption" color="text.secondary">
                                        {active.shift.store}{active.shift.register ? ` · ${active.shift.register}` : ""}
                                    </Typography>
                                </Grid>
                                <Grid size={{ xs: 6, sm: 3, md: 2 }}>
                                    <Typography variant="caption" color="text.secondary">Opened</Typography>
                                    <Typography variant="body2" fontWeight={600}>
                                        {active.shift.opened_at ? dayjs(active.shift.opened_at).format("DD MMM, HH:mm") : "-"}
                                    </Typography>
                                </Grid>
                                <Grid size={{ xs: 6, sm: 3, md: 2 }}>
                                    <Typography variant="caption" color="text.secondary">Opening Cashier Balance</Typography>
                                    <Typography variant="body2" fontWeight={600}>{formatCurrency(active.opening_float)}</Typography>
                                </Grid>
                                <Grid size={{ xs: 6, sm: 3, md: 2 }}>
                                    <Typography variant="caption" color="text.secondary">Expected cash</Typography>
                                    <Typography variant="body2" fontWeight={600}>{formatCurrency(active.expected_cash)}</Typography>
                                </Grid>
                                <Grid size={{ xs: 6, sm: 3, md: 2 }}>
                                    <Typography variant="caption" color="text.secondary">Sales</Typography>
                                    <Typography variant="body2" fontWeight={600}>
                                        {formatCurrency(active.sales_total)} ({active.sales_count})
                                    </Typography>
                                </Grid>
                                <Grid size={{ xs: 12 }} sx={{ display: "flex", gap: 1, flexWrap: "wrap" }}>
                                    <Button
                                        variant="contained"
                                        color="error"
                                        size="small"
                                        onClick={() => setCloseTarget(active)}
                                    >
                                        Close Shift
                                    </Button>
                                </Grid>
                            </Grid>
                        ) : (
                            <Typography variant="body2" color="text.secondary">
                                No open shift for your user in this store. Open a shift to track the cash drawer and sales for this session.
                            </Typography>
                        )}
                    </CardContent>
                </Card>

                <Box
                    sx={{
                        display: "flex",
                        alignItems: "center",
                        justifyContent: "flex-end",
                        flexWrap: "wrap",
                        gap: 1.5,
                        mt: 1,
                    }}
                >
                    <Typography variant="h6" sx={{ mr: "auto", fontWeight: 600 }}>
                        Shift History
                    </Typography>

                    {activeFilterCount > 0 && (
                        <Box
                            sx={{
                                display: "flex",
                                alignItems: "center",
                                flexWrap: { xs: "nowrap", sm: "wrap" },
                                gap: 1,
                                width: { xs: "100%", sm: "auto" },
                                overflowX: { xs: "auto", sm: "visible" },
                                "& .MuiChip-root": { flexShrink: 0 },
                            }}
                        >
                            {(searchTerms.start_date || searchTerms.end_date) && (
                                <Chip
                                    size="small"
                                    label={`Date: ${searchTerms.start_date || "Any"} → ${searchTerms.end_date || "Any"}`}
                                    onDelete={() => setSearchTerms((prev) => ({ ...prev, start_date: "", end_date: "" }))}
                                />
                            )}
                            {cashierName && (
                                <Chip
                                    size="small"
                                    label={`Cashier: ${cashierName}`}
                                    onDelete={() => setSearchTerms((prev) => ({ ...prev, user_id: "" }))}
                                />
                            )}
                            {isAdmin && storeName && (
                                <Chip
                                    size="small"
                                    label={`Store: ${storeName}`}
                                    onDelete={() => setSearchTerms((prev) => ({ ...prev, store_id: "" }))}
                                />
                            )}
                            {searchTerms.status !== "all" && (
                                <Chip
                                    size="small"
                                    label={`Status: ${searchTerms.status === "open" ? "Open" : "Closed"}`}
                                    onDelete={() => setSearchTerms((prev) => ({ ...prev, status: "all" }))}
                                />
                            )}
                        </Box>
                    )}

                    <Box
                        sx={{
                            display: "flex",
                            alignItems: "center",
                            flexWrap: "wrap",
                            gap: 1,
                            width: { xs: "100%", sm: "auto" },
                            flex: { xs: "1 1 100%", sm: "0 0 auto" },
                        }}
                    >
                        <FilterDialog
                            title="Filter shifts"
                            activeFilterCount={activeFilterCount}
                            onClear={clearFilters}
                        >
                            <Grid size={{ xs: 12, sm: 6 }}>
                                <TextField
                                    select
                                    label="Cashier"
                                    name="user_id"
                                    size="small"
                                    fullWidth
                                    value={searchTerms.user_id}
                                    onChange={handleSearchChange}
                                >
                                    <MenuItem value="">All</MenuItem>
                                    {cashiers.map((cashier) => (
                                        <MenuItem key={cashier.id} value={String(cashier.id)}>
                                            {cashier.name}
                                        </MenuItem>
                                    ))}
                                </TextField>
                            </Grid>

                            {isAdmin && (
                                <Grid size={{ xs: 12, sm: 6 }}>
                                    <TextField
                                        select
                                        label="Store"
                                        name="store_id"
                                        size="small"
                                        fullWidth
                                        value={searchTerms.store_id}
                                        onChange={handleSearchChange}
                                    >
                                        <MenuItem value="">All</MenuItem>
                                        {stores.map((store) => (
                                            <MenuItem key={store.id} value={String(store.id)}>
                                                {store.name}
                                            </MenuItem>
                                        ))}
                                    </TextField>
                                </Grid>
                            )}

                            <Grid size={{ xs: 12, sm: 6 }}>
                                <TextField
                                    select
                                    label="Status"
                                    name="status"
                                    size="small"
                                    fullWidth
                                    value={searchTerms.status}
                                    onChange={handleSearchChange}
                                >
                                    <MenuItem value="all">All</MenuItem>
                                    <MenuItem value="open">Open</MenuItem>
                                    <MenuItem value="closed">Closed</MenuItem>
                                </TextField>
                            </Grid>

                            <DateRangeFilter
                                allowAllTime
                                startDate={searchTerms.start_date}
                                endDate={searchTerms.end_date}
                                onChange={(startDate, endDate) =>
                                    setSearchTerms((prev) => ({
                                        ...prev,
                                        start_date: startDate,
                                        end_date: endDate,
                                    }))
                                }
                                startLabel="Opened from"
                                endLabel="Opened to"
                                startSize={{ xs: 12, sm: 6 }}
                                endSize={{ xs: 12, sm: 6 }}
                                periodSize={{ xs: 12, sm: 6 }}
                                size="small"
                            />
                        </FilterDialog>

                        <TextField
                            name="query"
                            placeholder="Search cashier, store, register or shift #"
                            size="small"
                            value={searchTerms.query}
                            onChange={handleSearchChange}
                            onKeyDown={(event) => {
                                if (event.key === "Enter") {
                                    event.preventDefault();
                                    refreshShifts(window.location.pathname);
                                }
                            }}
                            sx={{
                                flex: { xs: "1 1 200px", sm: "0 0 320px" },
                                minWidth: 0,
                                height: 40,
                            }}
                            slotProps={{
                                input: {
                                    startAdornment: (
                                        <InputAdornment position="start">
                                            <SearchIcon fontSize="small" />
                                        </InputAdornment>
                                    ),
                                },
                            }}
                        />
                    </Box>
                </Box>

                {!isMobile ? (
                    <DataGridContainer reserveBottom={80}>
                        <DataGrid
                            rows={rows}
                            columns={shiftColumns(formatCurrency)}
                            getRowId={(row) => row.id}
                            hideFooter
                            showToolbar
                            disableRowSelectionOnClick
                            sx={{
                                "& .MuiDataGrid-cell:focus, & .MuiDataGrid-columnHeader:focus": {
                                    outline: "none",
                                },
                            }}
                        />
                    </DataGridContainer>
                ) : (
                    <Box sx={{ display: "flex", flexDirection: "column", gap: 1.5 }}>
                        {rows.length === 0 ? (
                            <Card>
                                <CardContent>
                                    <Typography variant="body2" color="text.secondary" textAlign="center">
                                        No shifts found.
                                    </Typography>
                                </CardContent>
                            </Card>
                        ) : (
                            rows.map((shift) => {
                                const time = shiftTimeLabel(shift);
                                const register = shift.register && shift.register !== shift.store ? shift.register : null;

                                return (
                                    <Card key={shift.id} variant="outlined">
                                        <CardContent>
                                            <Box sx={{ display: "flex", justifyContent: "space-between", gap: 1 }}>
                                                <Box>
                                                    <Typography fontWeight={600}>{shift.cashier}</Typography>
                                                    <Typography variant="caption" color="text.secondary">
                                                        {shift.store}{register ? ` · ${register}` : ""}
                                                    </Typography>
                                                </Box>
                                                <span className={`h-fit rounded-full px-2 py-0.5 text-xs font-medium ${shift.status === "open" ? "bg-green-100 text-green-800" : "bg-[var(--muted)] text-[var(--muted-foreground)]"}`}>
                                                    {shift.status === "open" ? "Open" : "Closed"}
                                                </span>
                                            </Box>
                                            <Typography variant="body2" sx={{ mt: 1 }}>
                                                {typeof time === "string" ? time : `${time.date} · ${time.range}`}
                                            </Typography>
                                            <Grid container spacing={1} sx={{ mt: 1 }}>
                                                <Grid size={6}>
                                                    <Typography variant="caption" color="text.secondary">Opening</Typography>
                                                    <Typography variant="body2">{formatCurrency(shift.opening_float)}</Typography>
                                                </Grid>
                                                <Grid size={6}>
                                                    <Typography variant="caption" color="text.secondary">Expected</Typography>
                                                    <Typography variant="body2">{formatCurrency(shift.expected_cash)}</Typography>
                                                </Grid>
                                                <Grid size={6}>
                                                    <Typography variant="caption" color="text.secondary">Closing</Typography>
                                                    <Typography variant="body2">
                                                        {shift.counted_cash !== null && shift.counted_cash !== undefined ? formatCurrency(shift.counted_cash) : "-"}
                                                    </Typography>
                                                </Grid>
                                                <Grid size={6}>
                                                    <Typography variant="caption" color="text.secondary">Variance</Typography>
                                                    <Typography
                                                        variant="body2"
                                                        className={Number(shift.variance) < 0 ? "text-[var(--destructive)]" : Number(shift.variance) > 0 ? "text-green-700" : ""}
                                                    >
                                                        {shift.variance === null || shift.variance === undefined
                                                            ? "-"
                                                            : formatCurrency(shift.variance)}
                                                    </Typography>
                                                </Grid>
                                                <Grid size={6}>
                                                    <Typography variant="caption" color="text.secondary">Sales</Typography>
                                                    <Typography variant="body2">{formatCurrency(shift.sales_total)}</Typography>
                                                </Grid>
                                            </Grid>
                                            <Button component={Link} href={`/shifts/${shift.id}/report`} size="small" fullWidth sx={{ mt: 1 }}>
                                                View Report
                                            </Button>
                                        </CardContent>
                                    </Card>
                                );
                            })
                        )}
                    </Box>
                )}

                <Grid size={12} container spacing={2} sx={{ justifyContent: "end", alignItems: "center", mt: 1 }}>
                    <Chip size="large" label={"Total results : " + (dataShifts?.total ?? 0)} color="primary" />
                    <CustomPagination
                        refreshTable={refreshShifts}
                        setSearchTerms={setSearchTerms}
                        searchTerms={searchTerms}
                        data={dataShifts}
                    />
                </Grid>
            </Box>

            <OpenShiftDialog
                open={openDialog}
                currentStoreId={currentStoreId}
                storeName={currentStore?.name || "Current store"}
                registers={registers.filter((register) => !currentStoreId || Number(register.store_id) === Number(currentStoreId))}
                onClose={() => setOpenDialog(false)}
            />

            <CloseShiftDialog
                open={Boolean(closeTarget)}
                shift={closeTarget}
                onClose={() => setCloseTarget(null)}
            />
        </AuthenticatedLayout>
    );
}
