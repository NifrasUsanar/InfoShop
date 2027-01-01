import * as React from "react";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/Components/ui/card"
import {
    IconChartAreaFilled,
    IconPackageFilled,
    IconShoppingCartFilled,
    IconUserFilled,
} from "@tabler/icons-react"
import { usePage } from "@inertiajs/react"
import { useCurrencyFormatter } from "@/lib/currencyFormatter"

const kpiCardHoverClass =
    "group transition duration-200 ease-out hover:-translate-y-0.5 hover:shadow-md active:translate-y-0 active:shadow-sm motion-reduce:transform-none motion-reduce:transition-none";
const kpiIconHoverClass =
    "transition duration-200 ease-out group-hover:scale-110 motion-reduce:transform-none motion-reduce:transition-none";

export function OverViewCards() {
    const { data } = usePage().props;
    const auth = usePage().props.auth.user;
    const formatCurrency = useCurrencyFormatter();
    return (
        <>
            {(auth.user_role == "admin" || auth.user_role == "super-admin") && (
                <div className='grid gap-4 sm:grid-cols-2 lg:grid-cols-4 uppercase'>
                    <Card className={`${kpiCardHoverClass} bg-blue-300 text-blue-950`}>
                        <CardHeader className='flex flex-row items-center justify-between space-y-0 pb-2'>
                            <CardTitle className='text-sm font-medium'>
                                Total Items
                            </CardTitle>
                            <IconPackageFilled size={22} className={kpiIconHoverClass} />
                        </CardHeader>
                        <CardContent>
                            <div className='text-2xl font-bold'>{data.totalItems}</div>
                            <p className='text-muted-foreground text-xs'>
                                {data.totalQuantities} QTY
                            </p>
                        </CardContent>
                    </Card>
                    <Card className={`${kpiCardHoverClass} bg-yellow-200 text-yellow-900`}>
                        <CardHeader className='flex flex-row items-center justify-between space-y-0 pb-2'>
                            <CardTitle className='text-sm font-medium'>
                                Total valuation
                            </CardTitle>
                            <IconChartAreaFilled size={22} className={kpiIconHoverClass} />
                        </CardHeader>
                        <CardContent>
                            <div className='text-2xl font-bold'>{formatCurrency(data.totalValuation)}</div>
                            {/* <p className='text-muted-foreground text-xs'>
                        +180.1% from last month
                    </p> */}
                        </CardContent>
                    </Card>
                    <Card className={`${kpiCardHoverClass} cursor-pointer bg-green-300 text-green-950`} onClick={() => window.location.href = route('sales.items.summary')}>
                        <CardHeader className='flex flex-row items-center justify-between space-y-0 pb-2'>
                            <CardTitle className='text-sm font-medium'>Sold Items</CardTitle>
                            <IconShoppingCartFilled size={22} className={kpiIconHoverClass} />
                        </CardHeader>
                        <CardContent>
                            <div className='text-2xl font-bold'>{data.soldItems}</div>
                            {/* <p className='text-muted-foreground text-xs'>
                                +19% from last month
                            </p> */}
                        </CardContent>
                    </Card>
                    <Card className={`${kpiCardHoverClass} bg-red-300 text-red-950`}>
                        <CardHeader className='flex flex-row items-center justify-between space-y-0 pb-2'>
                            <CardTitle className='text-sm font-medium'>
                                Customer balance
                            </CardTitle>
                            <IconUserFilled size={22} className={kpiIconHoverClass} />
                        </CardHeader>
                        <CardContent>
                            <div className='text-2xl font-bold'>{formatCurrency(data.customerBalance)}</div>
                            {/* <p className='text-muted-foreground text-xs'>
                        +201 since last hour
                    </p> */}
                        </CardContent>
                    </Card>
                </div>
            )}
        </>
    )
}
