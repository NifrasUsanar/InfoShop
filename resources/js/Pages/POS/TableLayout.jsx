import React from 'react';
import {
    Box,
    Toolbar,
} from '@mui/material';

import SearchBox from './Partial/SearchBox';
import CartItemsTop from './Partial/CartItemsTop';
import CartTable from './Partial/CartTable';
import CartSummary from './Partial/CartSummary';
import CartFooter from './Partial/CartFooter';

/**
 * POS table layout: search + cart table on the left, customer/date/time, totals
 * and payment on the right. Products are added from the search field, which
 * matches on name, barcode and SKU.
 *
 * Only used on `sm` and up - below that the POS falls back to the drawer
 * layout (see POS.jsx).
 *
 * The held carts live in the More menu of the cart footer (see CartFooter),
 * so there is no separate button for them here.
 */
export default function TableLayout({
    drawerWidth,
    customers,
    return_sale,
}) {
    return (
        <Box
            component="main"
            sx={{
                flexGrow: 1,
                width: '100%',
                height: '100vh',
                display: 'flex',
                flexDirection: 'column',
                overflow: 'hidden',
            }}
        >
            <Toolbar />

            <Box sx={{ display: 'flex', flex: 1, minHeight: 0 }}>
                {/* Left: search field and the cart table */}
                <Box
                    sx={{
                        flex: 1,
                        minWidth: 0,
                        minHeight: 0,
                        display: 'flex',
                        flexDirection: 'column',
                        p: 2,
                        gap: 1,
                    }}
                >
                    <SearchBox sx={{ ml: 0, height: '60px', boxShadow: 1 }} />

                    <CartTable />
                </Box>

                {/* Right: customer/date/time, totals and payment */}
                <Box
                    component="form"
                    action="/pos"
                    method="post"
                    aria-label="Cart totals and payment"
                    sx={{
                        width: drawerWidth,
                        flexShrink: 0,
                        borderLeft: 1,
                        borderColor: 'divider',
                        bgcolor: 'background.paper',
                        display: 'flex',
                        flexDirection: 'column',
                    }}
                >
                    <Box sx={{ flex: 1, minHeight: 0, overflow: 'auto', p: 2, pb: 0 }}>
                        <CartItemsTop customers={customers} />
                        <CartSummary />
                    </Box>
                    <Box sx={{ flexShrink: 0, p: 2, pt: 0 }}>
                        <CartFooter />
                    </Box>
                </Box>
            </Box>
        </Box>
    );
}
