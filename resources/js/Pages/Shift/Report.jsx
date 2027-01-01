import * as React from "react";
import { useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, Link } from "@inertiajs/react";
import dayjs from "dayjs";
import { Box, Button, Card, CardContent, CardHeader, Grid, Typography } from "@mui/material";
import PrintIcon from "@mui/icons-material/Print";
import { Clock, TrendingDown, TrendingUp, Wallet } from "lucide-react";
import KpiCard from "@/Components/ui/KpiCard";
import CloseShiftDialog from "./Partial/CloseShiftDialog";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";

export default function ShiftReport({ report, isAdmin = false }) {
    const formatCurrency = useCurrencyFormatter();
    const [closeOpen, setCloseOpen] = useState(false);
    const shift = report?.shift ?? {};
    const isOpen = shift.is_open;
    const variance = report?.variance;
    const register = shift.register && shift.register !== shift.store ? shift.register : null;
    const signedCurrency = (value) => {
        const amount = Number(value);
        if (amount > 0) return `+${formatCurrency(Math.abs(amount))}`;
        if (amount < 0) return `-${formatCurrency(Math.abs(amount))}`;
        return formatCurrency(0);
    };

    return (
        <AuthenticatedLayout>
            <Head title={isOpen ? "X Report" : "Z Report"} />

            <Box sx={{ display: "flex", flexDirection: "column", gap: 2 }}>
                <Box sx={{ display: "flex", flexWrap: "wrap", alignItems: "center", justifyContent: "space-between", gap: 1.5 }}>
                    <Box>
                        <Typography variant="h5" sx={{ fontWeight: 700, lineHeight: 1.25 }}>
                            {isOpen ? "X Report" : "Z Report"}
                        </Typography>
                        <Typography variant="body2" color="text.secondary">
                            {isOpen ? "Open shift summary" : "Closed shift summary"}
                        </Typography>
                    </Box>
                    <Box sx={{ display: "flex", flexWrap: "wrap", alignItems: "center", gap: 1 }}>
                        <Button component={Link} href="/shifts" variant="outlined" size="small" sx={{ whiteSpace: "nowrap" }}>
                            Back to Shifts
                        </Button>
                        <Button variant="outlined" size="small" startIcon={<PrintIcon />} onClick={() => window.print()} sx={{ whiteSpace: "nowrap" }}>
                            Print
                        </Button>
                        {isOpen && (
                            <Button variant="contained" color="error" size="small" onClick={() => setCloseOpen(true)} sx={{ whiteSpace: "nowrap" }}>
                                Close Shift
                            </Button>
                        )}
                    </Box>
                </Box>

                <Card>
                    <CardContent>
                        <Grid container spacing={2}>
                            <Grid size={{ xs: 12, sm: 6, md: 3 }}>
                                <Typography variant="caption" color="text.secondary">Cashier</Typography>
                                <Typography fontWeight={600} className="break-words">{shift.cashier || "-"}</Typography>
                            </Grid>
                            <Grid size={{ xs: 12, sm: 6, md: 3 }}>
                                <Typography variant="caption" color="text.secondary">Store / Register</Typography>
                                <Typography fontWeight={600} className="break-words">
                                    {shift.store || "-"}{register ? ` · ${register}` : ""}
                                </Typography>
                            </Grid>
                            <Grid size={{ xs: 6, sm: 3, md: 3 }}>
                                <Typography variant="caption" color="text.secondary">Opened</Typography>
                                <Typography fontWeight={600} className="whitespace-nowrap tabular-nums">
                                    {shift.opened_at ? dayjs(shift.opened_at).format("DD MMM YYYY, HH:mm") : "-"}
                                </Typography>
                            </Grid>
                            <Grid size={{ xs: 6, sm: 3, md: 3 }}>
                                <Typography variant="caption" color="text.secondary">Closed</Typography>
                                <Typography fontWeight={600} className="whitespace-nowrap tabular-nums">
                                    {shift.closed_at ? dayjs(shift.closed_at).format("DD MMM YYYY, HH:mm") : "-"}
                                </Typography>
                            </Grid>
                            {shift.closing_note && (
                                <Grid size={{ xs: 12 }}>
                                    <Typography variant="caption" color="text.secondary">Closing note</Typography>
                                    <Typography variant="body2" className="break-words">{shift.closing_note}</Typography>
                                </Grid>
                            )}
                        </Grid>
                    </CardContent>
                </Card>

                <dl className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                    <KpiCard label="Opening Cashier Balance" value={formatCurrency(report.opening_float)} tone="blue" icon={Wallet} />
                    <KpiCard label="Cash In" value={formatCurrency(report.cash_in)} tone="green" icon={TrendingUp} />
                    <KpiCard label="Cash Out" value={formatCurrency(report.cash_out)} tone="red" icon={TrendingDown} />
                    <KpiCard label="Expected Cash" value={formatCurrency(report.expected_cash)} tone="yellow" icon={Clock} />
                    {report.counted_cash !== null && report.counted_cash !== undefined && (
                        <KpiCard label="Closing Cashier Balance" value={formatCurrency(report.counted_cash)} tone="blue" icon={Wallet} />
                    )}
                    {variance !== null && variance !== undefined && (
                        <KpiCard
                            label="Variance"
                            value={signedCurrency(variance)}
                            tone={variance < 0 ? "red" : "green"}
                            icon={variance < 0 ? TrendingDown : TrendingUp}
                        />
                    )}
                    <KpiCard label="Sales Total" value={formatCurrency(report.sales_total)} tone="green" icon={TrendingUp} note={`${report.sales_count} ${report.sales_count === 1 ? "sale" : "sales"}`} />
                </dl>

                <Card>
                    <CardHeader title="Payment Breakdown" />
                    <CardContent sx={{ p: 0 }}>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[420px] text-sm">
                                <caption className="sr-only">Payment breakdown for this shift</caption>
                                <thead>
                                    <tr className="border-y border-[var(--border)] bg-[var(--muted)] text-sm text-[var(--foreground)]">
                                        <th className="px-4 py-2.5 text-left font-semibold">Method</th>
                                        <th className="px-4 py-2.5 text-right font-semibold">Payments</th>
                                        <th className="px-4 py-2.5 text-right font-semibold">Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {report.payments.length === 0 ? (
                                        <tr>
                                            <td colSpan={3} className="px-4 py-8 text-center text-[var(--muted-foreground)]">
                                                No sales payments in this shift.
                                            </td>
                                        </tr>
                                    ) : (
                                        report.payments.map((payment) => (
                                            <tr key={payment.payment_method} className="border-b border-[var(--border)] last:border-b-0 hover:bg-[var(--muted)]">
                                                <td className="whitespace-nowrap px-4 py-3 font-medium">{payment.payment_method}</td>
                                                <td className="whitespace-nowrap px-4 py-3 text-right tabular-nums">{payment.count}</td>
                                                <td className="whitespace-nowrap px-4 py-3 text-right tabular-nums">{formatCurrency(payment.amount)}</td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader title="Cash Movements" />
                    <CardContent sx={{ p: 0 }}>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[420px] text-sm">
                                <caption className="sr-only">Cash movements for this shift</caption>
                                <thead>
                                    <tr className="border-y border-[var(--border)] bg-[var(--muted)] text-sm text-[var(--foreground)]">
                                        <th className="px-4 py-2.5 text-left font-semibold">Source</th>
                                        <th className="px-4 py-2.5 text-left font-semibold">Description</th>
                                        <th className="px-4 py-2.5 text-right font-semibold">Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {report.cash_logs.length === 0 ? (
                                        <tr>
                                            <td colSpan={3} className="px-4 py-8 text-center text-[var(--muted-foreground)]">
                                                No cash movements in this shift.
                                            </td>
                                        </tr>
                                    ) : (
                                        report.cash_logs.map((log) => (
                                            <tr key={log.id} className="border-b border-[var(--border)] last:border-b-0 hover:bg-[var(--muted)]">
                                                <td className="whitespace-nowrap px-4 py-3 font-medium capitalize">{log.source}</td>
                                                <td className="px-4 py-3 text-[var(--muted-foreground)] break-words">{log.description || "-"}</td>
                                                <td className={`whitespace-nowrap px-4 py-3 text-right align-middle tabular-nums ${Number(log.amount) < 0 ? "text-[var(--destructive)]" : ""}`}>
                                                    {formatCurrency(log.amount)}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>
            </Box>

            <CloseShiftDialog
                open={closeOpen}
                shift={report}
                onClose={() => setCloseOpen(false)}
            />
        </AuthenticatedLayout>
    );
}
