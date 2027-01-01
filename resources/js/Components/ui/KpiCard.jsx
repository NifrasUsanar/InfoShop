import * as React from "react";
import { Card, CardContent, CardHeader, CardTitle } from "@/Components/ui/card";

/**
 * Summary figure shared by the report pages, using the same colour tones and
 * layout as the dashboard overview cards.
 *
 * `tone` is one of blue, yellow, green or red. `icon` is an optional lucide
 * icon component shown in the top-right corner.
 */
const TONES = {
    blue: "bg-blue-300 text-blue-950",
    yellow: "bg-yellow-200 text-yellow-900",
    green: "bg-green-300 text-green-950",
    red: "bg-red-300 text-red-950",
};

export default function KpiCard({ label, value, note, tone = "blue", icon: Icon }) {
    return (
        <Card className={TONES[tone] ?? TONES.blue}>
            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                <CardTitle className="text-sm font-medium">{label}</CardTitle>
                {Icon && <Icon aria-hidden="true" />}
            </CardHeader>
            <CardContent>
                <div className="whitespace-nowrap text-xl font-bold tabular-nums sm:text-2xl">{value}</div>
                {note && <p className="mt-1 text-xs opacity-80">{note}</p>}
            </CardContent>
        </Card>
    );
}
