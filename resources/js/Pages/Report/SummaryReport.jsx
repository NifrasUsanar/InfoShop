import * as React from "react";
import { useEffect, useRef, useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router } from "@inertiajs/react";
import Grid from "@mui/material/Grid";
import { TextField, MenuItem } from "@mui/material";
import dayjs from "dayjs";
import numeral from "numeral";
import { ChartLine, Receipt, TrendingDown, TrendingUp, Wallet } from "lucide-react";
import { CartesianGrid, XAxis, YAxis, Line, LineChart } from "recharts";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/Components/ui/card";
import { ChartContainer, ChartLegend, ChartLegendContent, ChartTooltip } from "@/Components/ui/chart";
import DateRangeFilter from "@/Components/ui/DateRangeFilter";
import KpiCard from "@/Components/ui/KpiCard";
import { resolveDateRange } from "@/lib/dateRangePresets";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";

const TREND_CONFIG = {
    sales: { label: "Sales", color: "var(--chart-1)" },
    profit: { label: "Gross Profit", color: "var(--chart-2)" },
    expenses: { label: "Expenses", color: "var(--chart-3)" },
};

function TrendTooltip({ active, payload, formatCurrency }) {
    if (!active || !payload?.length) {
        return null;
    }

    const day = payload[0]?.payload?.date;

    return (
        <div className="min-w-[190px] rounded-lg border border-[var(--border)] bg-[var(--card)] px-3 py-2 text-xs text-[var(--card-foreground)] shadow-xl">
            <div className="mb-1.5 font-medium">
                {day ? dayjs(day).format("ddd, DD MMM YYYY") : ""}
            </div>
            <div className="grid gap-1">
                {payload.map((entry) => (
                    <div key={entry.dataKey} className="flex items-center justify-between gap-4">
                        <span className="flex items-center gap-1.5 text-[var(--muted-foreground)]">
                            <span
                                className="h-2 w-2 shrink-0 rounded-[2px]"
                                style={{ backgroundColor: entry.color }}
                            />
                            {entry.name}
                        </span>
                        <span className="font-medium tabular-nums">
                            {formatCurrency(entry.value)}
                        </span>
                    </div>
                ))}
            </div>
        </div>
    );
}

function Ledger({ title, rows, tone }) {
    return (
        <Card
            className="h-full"
            style={{
                backgroundColor: `color-mix(in oklab, ${tone} 6%, var(--card))`,
                borderColor: `color-mix(in oklab, ${tone} 28%, var(--border))`,
            }}
        >
            <CardHeader className="p-4 pb-2">
                <h3 className="flex items-center gap-2 text-base font-semibold">
                    <span
                        className="h-2.5 w-2.5 shrink-0 rounded-full"
                        style={{ backgroundColor: tone }}
                        aria-hidden="true"
                    />
                    {title}
                </h3>
            </CardHeader>
            <CardContent className="p-4 pt-0">
                <table className="w-full text-sm">
                    <caption className="sr-only">{title} breakdown</caption>
                    <tbody>
                        {rows.map((row) => (
                            <tr
                                key={row.label}
                                className={row.total ? "border-t border-[var(--border)]" : undefined}
                            >
                                <th
                                    scope="row"
                                    className={`py-1.5 pr-2 text-left font-normal ${
                                        row.muted ? "text-[var(--muted-foreground)]" : ""
                                    }`}
                                >
                                    {row.label}
                                </th>
                                <td
                                    className={`py-1.5 text-right tabular-nums ${
                                        row.total ? "font-semibold" : ""
                                    } ${row.negative ? "text-[var(--destructive)]" : ""} ${
                                        row.muted ? "text-[var(--muted-foreground)]" : ""
                                    }`}
                                >
                                    {row.value}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </CardContent>
        </Card>
    );
}

export default function SalesReport({ stores, report, trend = [] }) {
    const formatCurrency = useCurrencyFormatter();

    const [searchTerms, setSearchTerms] = useState({
        ...resolveDateRange("this_month"),
        store: 'All',
    });
    const [isLoading, setIsLoading] = useState(false);

    const isFirstRender = useRef(true);

    // Reload the report whenever a filter changes. The server already sent
    // the report for the initial filter values, so skip that first run.
    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        router.get(window.location.pathname, searchTerms, {
            preserveState: true, // Preserves the current component's state
            preserveScroll: true, // Preserves the current scroll position
            replace: true, // Filter changes should not flood the browser history
            only: ["report", "trend"], // Only reload specified properties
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

    const totalSales = Number(report.total_sales) || 0;
    const totalReceived = Number(report.total_received) || 0;
    const totalDiscount = Number(report.total_discount) || 0;
    const grossSales = totalSales + totalDiscount;
    const outstanding = totalSales - totalReceived;

    const totalExpenses = Number(report.total_expenses) || 0;
    const grossProfit = Number(report.total_profit) || 0;
    const salaryExpense = Number(report.salary_expense) || 0;
    const otherExpenses = totalExpenses - salaryExpense;
    const netProfit = grossProfit - totalExpenses;
    const netMargin = totalSales > 0 ? (netProfit / totalSales) * 100 : null;

    const cashSales = Number(report.cash_sale) || 0;
    const cashRefunds = Number(report.cash_refund) || 0; // Summed as negative amounts
    const cashPurchases = Number(report.cash_purchase) || 0;
    const netCash = cashSales + cashRefunds - cashPurchases;

    const salesRows = [
        { label: "Gross sales", value: formatCurrency(grossSales) },
        {
            label: "Less discounts",
            value: formatCurrency(-totalDiscount),
            negative: totalDiscount > 0,
        },
        { label: "Net sales", value: formatCurrency(totalSales), total: true },
        { label: "Received", value: formatCurrency(totalReceived) },
        { label: "Outstanding", value: formatCurrency(outstanding) },
    ];

    const cashRows = [
        { label: "Cash sales", value: formatCurrency(cashSales) },
        { label: "Cash refunds", value: formatCurrency(cashRefunds), negative: cashRefunds < 0 },
        {
            label: "Cash purchases",
            value: formatCurrency(-cashPurchases),
            negative: cashPurchases > 0,
        },
        {
            label: "Net cash movement",
            value: formatCurrency(netCash),
            total: true,
            negative: netCash < 0,
        },
    ];

    const profitRows = [
        { label: "Gross profit", value: formatCurrency(grossProfit) },
        {
            label: "Salary",
            value: formatCurrency(-salaryExpense),
            negative: salaryExpense > 0,
        },
        {
            label: "Other expenses",
            value: formatCurrency(-otherExpenses),
            negative: otherExpenses > 0,
        },
        {
            label: "Net profit",
            value: formatCurrency(netProfit),
            total: true,
            negative: netProfit < 0,
        },
        {
            label: "Net margin",
            value: netMargin !== null ? `${netMargin.toFixed(1)}%` : "n/a",
            muted: true,
        },
    ];

    const hasTrendData = trend.some(
        (day) =>
            (Number(day.sales) || 0) !== 0 ||
            (Number(day.profit) || 0) !== 0 ||
            (Number(day.expenses) || 0) !== 0
    );

    return (
        <AuthenticatedLayout>
            <Head title="Summary Report" />
            <Grid
                container
                spacing={2}
                sx={{ alignItems: "center", width: "100%", mt: "1rem", justifyContent: "center" }}
                size={12}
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
                        <MenuItem value={'All'}>All</MenuItem>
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
                            label="Net Sales"
                            value={formatCurrency(totalSales)}
                            tone="blue"
                            icon={ChartLine}
                        />
                        <KpiCard
                            label="Received"
                            value={formatCurrency(totalReceived)}
                            tone="yellow"
                            icon={Wallet}
                        />
                        <KpiCard
                            label="Expenses"
                            value={formatCurrency(totalExpenses)}
                            tone="red"
                            icon={Receipt}
                        />
                        <KpiCard
                            label="Net Profit"
                            value={formatCurrency(netProfit)}
                            tone={netProfit < 0 ? "red" : "green"}
                            icon={netProfit < 0 ? TrendingDown : TrendingUp}
                            note={netMargin !== null ? `${netMargin.toFixed(1)}% margin` : null}
                        />
                    </dl>
                </Grid>
            </Grid>

            {/* Daily trend for the selected period */}
            <Grid container spacing={2} sx={{ width: "100%", justifyContent: "center", mt: 2 }}>
                <Grid size={{ xs: 12 }}>
                    <Card>
                        <CardHeader className="flex flex-row items-start justify-between gap-2 pb-2">
                            <div className="grid gap-1">
                                <CardTitle className="text-lg">Sales, profit and expenses</CardTitle>
                                <CardDescription className="text-[var(--muted-foreground)]">
                                    Daily totals for the selected period
                                </CardDescription>
                            </div>
                            <span aria-live="polite" className="pt-1 text-xs text-[var(--muted-foreground)]">
                                {isLoading ? "Updating..." : ""}
                            </span>
                        </CardHeader>
                        <CardContent>
                            {hasTrendData ? (
                                <ChartContainer
                                    config={TREND_CONFIG}
                                    className="aspect-auto h-[260px] w-full sm:h-[320px]"
                                >
                                    <LineChart
                                        data={trend}
                                        margin={{ top: 8, right: 12, left: 0, bottom: 0 }}
                                    >
                                        <CartesianGrid vertical={false} />
                                        <XAxis
                                            dataKey="date"
                                            tickLine={false}
                                            axisLine={false}
                                            tickMargin={8}
                                            minTickGap={28}
                                            tickFormatter={(value) => dayjs(value).format("DD MMM")}
                                        />
                                        <YAxis
                                            tickLine={false}
                                            axisLine={false}
                                            tickMargin={8}
                                            width={52}
                                            tickFormatter={(value) => numeral(value).format("0.0a")}
                                        />
                                        <ChartTooltip
                                            cursor={false}
                                            content={<TrendTooltip formatCurrency={formatCurrency} />}
                                        />
                                        <ChartLegend content={<ChartLegendContent />} />
                                        <Line
                                            type="monotone"
                                            dataKey="sales"
                                            name="Sales"
                                            stroke="var(--color-sales)"
                                            strokeWidth={2}
                                            dot={trend.length <= 14}
                                            activeDot={{ r: 4 }}
                                        />
                                        <Line
                                            type="monotone"
                                            dataKey="profit"
                                            name="Gross Profit"
                                            stroke="var(--color-profit)"
                                            strokeWidth={2}
                                            dot={trend.length <= 14}
                                            activeDot={{ r: 4 }}
                                        />
                                        <Line
                                            type="monotone"
                                            dataKey="expenses"
                                            name="Expenses"
                                            stroke="var(--color-expenses)"
                                            strokeWidth={2}
                                            dot={trend.length <= 14}
                                            activeDot={{ r: 4 }}
                                        />
                                    </LineChart>
                                </ChartContainer>
                            ) : (
                                <div className="flex h-[240px] items-center justify-center text-sm text-[var(--muted-foreground)]">
                                    No transactions in this period.
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </Grid>
            </Grid>

            {/* Breakdown ledgers */}
            <Grid
                container
                spacing={2}
                sx={{ width: "100%", justifyContent: "center", mt: 2, alignItems: "stretch" }}
            >
                <Grid size={{ xs: 12, md: 4 }} sx={{ display: "flex", flexDirection: "column" }}>
                    <Ledger title="Sales" rows={salesRows} tone="var(--chart-1)" />
                </Grid>
                <Grid size={{ xs: 12, md: 4 }} sx={{ display: "flex", flexDirection: "column" }}>
                    <Ledger title="Cash Flow" rows={cashRows} tone="var(--primary)" />
                </Grid>
                <Grid size={{ xs: 12, md: 4 }} sx={{ display: "flex", flexDirection: "column" }}>
                    <Ledger title="Profit" rows={profitRows} tone="var(--chart-2)" />
                </Grid>
            </Grid>
        </AuthenticatedLayout>
    );
}
