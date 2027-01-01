import * as React from "react";
import { useEffect, useRef, useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router } from "@inertiajs/react";
import Grid from "@mui/material/Grid";
import { TextField, MenuItem } from "@mui/material";
import dayjs from "dayjs";
import { ChartLine, TrendingDown, TrendingUp, User, Wallet } from "lucide-react";

import ViewDetailsDialog from "@/Components/ViewDetailsDialog";
import DateRangeFilter from "@/Components/ui/DateRangeFilter";
import KpiCard from "@/Components/ui/KpiCard";
import { Card, CardContent, CardDescription, CardHeader } from "@/Components/ui/card";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";

// Soft tinted surface and readable toned text for the table header and the
// summary bar. The text is mixed towards the foreground so it keeps contrast
// in both light and dark themes.
const toneBackground = (tone, percent = 12) => ({
    backgroundColor: `color-mix(in oklab, ${tone} ${percent}%, var(--card))`,
});

const toneText = (tone) => ({
    color: `color-mix(in oklab, ${tone} 45%, var(--foreground))`,
});

export default function SalesReport({ stores, report = [], filters }) {
    const formatCurrency = useCurrencyFormatter();

    const [viewDetailsModalOpen, setViewDetailsModalOpen] = useState(false);
    const [selectedTransaction, setSelectedTransaction] = useState(null);
    const [isLoading, setIsLoading] = useState(false);

    const [searchTerms, setSearchTerms] = useState({
        start_date: filters?.start_date ?? dayjs().format("YYYY-MM-DD"),
        end_date: filters?.end_date ?? dayjs().format("YYYY-MM-DD"),
        store: filters?.store ?? "All",
    });

    const isFirstRender = useRef(true);

    // Reload the report whenever a filter changes. The first render already
    // carries the report for those values.
    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        router.get(window.location.pathname, searchTerms, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ["report"],
            onStart: () => setIsLoading(true),
            onFinish: () => setIsLoading(false),
        });
    }, [searchTerms]);

    const handleFieldChange = ({ target: { name, value } }) => {
        setSearchTerms((prev) => ({
            ...prev,
            [name]: value,
        }));
    };

    const totals = report.reduce(
        (acc, row) => {
            const receivable = Number(row.receivable) || 0;
            const settled = Number(row.settled) || 0;
            const profit = Number(row.profit) || 0;

            acc.receivable += receivable;
            acc.settled += settled;
            acc.profit += profit;
            if (row.type === "sale") {
                acc.salesCount += 1;
            }

            return acc;
        },
        { receivable: 0, settled: 0, profit: 0, salesCount: 0 }
    );

    const outstanding = totals.receivable - totals.settled;
    const profitMargin = totals.receivable > 0 ? (totals.profit / totals.receivable) * 100 : null;

    const formatAmount = (value, dashWhenZero = false) => {
        const amount = Number(value) || 0;
        if (dashWhenZero && amount === 0) {
            return "-";
        }
        return formatCurrency(amount, false);
    };

    const openDetails = (saleId) => {
        setSelectedTransaction(saleId);
        setViewDetailsModalOpen(true);
    };

    return (
        <AuthenticatedLayout>
            <Head title="Sales Report" />

            {/* Filters */}
            <Grid
                container
                spacing={2}
                sx={{ alignItems: "center", width: "100%", mt: "1rem", justifyContent: "center" }}
            >
                <Grid size={{ xs: 12, sm: 3 }} sx={{ maxWidth: 300 }}>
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
                        <MenuItem value={"All"}>All</MenuItem>
                        {stores.map((store) => (
                            <MenuItem key={store.id} value={store.id}>
                                {store.name}
                            </MenuItem>
                        ))}
                    </TextField>
                </Grid>

                <DateRangeFilter
                    startDate={searchTerms.start_date}
                    endDate={searchTerms.end_date}
                    onChange={(start, end) =>
                        setSearchTerms((prev) => ({
                            ...prev,
                            start_date: start,
                            end_date: end,
                        }))
                    }
                    periodSize={{ xs: 12, sm: 3 }}
                    itemSx={{ maxWidth: 220 }}
                />
            </Grid>

            {/* Key figures for the selected period */}
            <Grid container spacing={2} sx={{ width: "100%", justifyContent: "center", mt: 2 }}>
                <Grid size={{ xs: 12 }}>
                    <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <KpiCard
                            label="Sales"
                            value={formatCurrency(totals.receivable)}
                            tone="blue"
                            icon={ChartLine}
                            note={`${totals.salesCount} ${totals.salesCount === 1 ? "sale" : "sales"}`}
                        />
                        <KpiCard
                            label="Collected"
                            value={formatCurrency(totals.settled)}
                            tone="yellow"
                            icon={Wallet}
                        />
                        <KpiCard
                            label="Outstanding"
                            value={formatCurrency(outstanding)}
                            tone="red"
                            icon={User}
                        />
                        <KpiCard
                            label="Profit"
                            value={formatCurrency(totals.profit)}
                            tone={totals.profit < 0 ? "red" : "green"}
                            icon={totals.profit < 0 ? TrendingDown : TrendingUp}
                            note={profitMargin !== null ? `${profitMargin.toFixed(1)}% margin` : null}
                        />
                    </dl>
                </Grid>
            </Grid>

            {/* Sales and payments ledger */}
            <Grid container spacing={2} sx={{ width: "100%", justifyContent: "center", mt: 2 }}>
                <Grid size={{ xs: 12 }} sx={{ maxWidth: 960, width: "100%" }}>
                    <Card className="overflow-hidden">
                        <CardHeader className="flex flex-row items-start justify-between gap-2 p-4 pb-3">
                            <div className="grid gap-1">
                                <h3 className="text-base font-semibold">Sales and payments</h3>
                                <CardDescription className="text-[var(--muted-foreground)]">
                                    Click a reference to open the sale. Each sale is followed by its payments.
                                </CardDescription>
                            </div>
                            <span
                                aria-live="polite"
                                className="pt-0.5 text-xs text-[var(--muted-foreground)]"
                            >
                                {isLoading ? "Updating..." : ""}
                            </span>
                        </CardHeader>
                        <CardContent
                            className={`p-0 transition-opacity ${isLoading ? "opacity-60" : ""}`}
                        >
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[560px] text-sm">
                                    <caption className="sr-only">
                                        Sales and payments for the selected period
                                    </caption>
                                    <thead>
                                        <tr
                                            className="border-y border-[var(--border)] text-xs text-[var(--foreground)]"
                                            style={toneBackground("var(--primary)", 10)}
                                        >
                                            <th scope="col" className="px-4 py-2.5 text-left font-semibold">
                                                Date
                                            </th>
                                            <th scope="col" className="px-4 py-2.5 text-left font-semibold">
                                                Description
                                            </th>
                                            <th scope="col" className="px-4 py-2.5 text-right font-semibold">
                                                Receivable
                                            </th>
                                            <th scope="col" className="px-4 py-2.5 text-right font-semibold">
                                                Settled
                                            </th>
                                            <th scope="col" className="px-4 py-2.5 text-right font-semibold">
                                                Profit
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {report.length > 0 ? (
                                            report.map((row, index) => (
                                                <tr
                                                    key={`${row.type}-${row.sales_id}-${index}`}
                                                    className="border-b border-[var(--border)] last:border-b-0 hover:bg-[var(--muted)]"
                                                >
                                                    <td className="whitespace-nowrap px-4 py-2.5 text-[var(--muted-foreground)]">
                                                        {dayjs(row.date).format("DD MMM YYYY")}
                                                    </td>
                                                    <td className="px-4 py-2.5">
                                                        <button
                                                            type="button"
                                                            onClick={() => openDetails(row.sales_id)}
                                                            className="inline-flex items-center gap-2 rounded-sm text-left font-medium text-[var(--foreground)] underline-offset-2 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ring)]"
                                                        >
                                                            <span
                                                                className="h-1.5 w-1.5 shrink-0 rounded-full"
                                                                style={{
                                                                    backgroundColor:
                                                                        row.type === "payment"
                                                                            ? "var(--chart-2)"
                                                                            : "var(--chart-1)",
                                                                }}
                                                                aria-hidden="true"
                                                            />
                                                            {row.description}
                                                        </button>
                                                    </td>
                                                    <td className="whitespace-nowrap px-4 py-2.5 text-right tabular-nums">
                                                        {formatAmount(row.receivable, true)}
                                                    </td>
                                                    <td
                                                        className={`whitespace-nowrap px-4 py-2.5 text-right tabular-nums ${
                                                            Number(row.settled) < 0
                                                                ? "text-[var(--destructive)]"
                                                                : ""
                                                        }`}
                                                    >
                                                        {formatAmount(row.settled, true)}
                                                    </td>
                                                    <td
                                                        className={`whitespace-nowrap px-4 py-2.5 text-right tabular-nums ${
                                                            Number(row.profit) < 0
                                                                ? "text-[var(--destructive)]"
                                                                : ""
                                                        }`}
                                                    >
                                                        {formatAmount(row.profit, true)}
                                                    </td>
                                                </tr>
                                            ))
                                        ) : (
                                            <tr>
                                                <td
                                                    colSpan={5}
                                                    className="px-4 py-10 text-center text-[var(--muted-foreground)]"
                                                >
                                                    No sales in this period.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>

                            {report.length > 0 && (
                                <div
                                    className="flex flex-wrap items-center justify-between gap-x-8 gap-y-3 border-t border-[var(--border)] px-4 py-3"
                                    style={toneBackground("var(--primary)", 8)}
                                >
                                    <span className="text-sm font-semibold text-[var(--foreground)]">
                                        Period totals
                                    </span>
                                    <dl className="flex flex-wrap items-center gap-x-8 gap-y-2">
                                        <div className="flex items-baseline gap-2">
                                            <dt className="flex items-center gap-1.5 text-sm text-[var(--muted-foreground)]">
                                                <span
                                                    className="h-2 w-2 shrink-0 rounded-full"
                                                    style={{ backgroundColor: "var(--chart-1)" }}
                                                    aria-hidden="true"
                                                />
                                                Receivable
                                            </dt>
                                            <dd
                                                className="text-sm font-semibold tabular-nums"
                                                style={toneText("var(--chart-1)")}
                                            >
                                                {formatAmount(totals.receivable)}
                                            </dd>
                                        </div>
                                        <div className="flex items-baseline gap-2">
                                            <dt className="flex items-center gap-1.5 text-sm text-[var(--muted-foreground)]">
                                                <span
                                                    className="h-2 w-2 shrink-0 rounded-full"
                                                    style={{ backgroundColor: "var(--primary)" }}
                                                    aria-hidden="true"
                                                />
                                                Settled
                                            </dt>
                                            <dd
                                                className="text-sm font-semibold tabular-nums"
                                                style={toneText("var(--primary)")}
                                            >
                                                {formatAmount(totals.settled)}
                                            </dd>
                                        </div>
                                        <div className="flex items-baseline gap-2">
                                            <dt className="flex items-center gap-1.5 text-sm text-[var(--muted-foreground)]">
                                                <span
                                                    className="h-2 w-2 shrink-0 rounded-full"
                                                    style={{
                                                        backgroundColor:
                                                            totals.profit < 0
                                                                ? "var(--destructive)"
                                                                : "var(--chart-2)",
                                                    }}
                                                    aria-hidden="true"
                                                />
                                                Profit
                                            </dt>
                                            <dd
                                                className="text-sm font-semibold tabular-nums"
                                                style={toneText(
                                                    totals.profit < 0
                                                        ? "var(--destructive)"
                                                        : "var(--chart-2)"
                                                )}
                                            >
                                                {formatAmount(totals.profit)}
                                            </dd>
                                        </div>
                                    </dl>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </Grid>
            </Grid>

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
