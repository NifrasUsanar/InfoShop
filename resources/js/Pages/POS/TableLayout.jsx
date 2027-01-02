import React, { useContext, useEffect } from 'react';
import {
    Box,
    Dialog,
    DialogContent,
    DialogTitle,
    IconButton,
    Toolbar,
} from '@mui/material';
import { IconX } from '@tabler/icons-react';

import CartItemsTop from './Partial/CartItemsTop';
import CartTable from './Partial/CartTable';
import CartSummary from './Partial/CartSummary';
import CartFooter from './Partial/CartFooter';
import ProductGrid from './Partial/ProductGrid';
import POSBottomBar from './Partial/POSBottomBar';
import { SharedContext } from '@/Context/SharedContext';

/**
 * POS table layout: search + cart table on the left, customer/date/time, totals
 * and payment on the right. Products are added from the search field, which
 * matches on name, barcode and SKU, or from the Browse products dialog.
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
    productGridProps,
    browseOpen,
    setBrowseOpen,
}) {
    const { cartItemModalOpen } = useContext(SharedContext);

    // Adding a product from the browser opens its item dialog over the table
    // layout, so the browser closes to keep the item dialog in front.
    useEffect(() => {
        if (cartItemModalOpen) {
            setBrowseOpen(false);
        }
    }, [cartItemModalOpen]);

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
                {/* Left: the cart table */}
                <Box
                    sx={{
                        flex: 1,
                        minWidth: 0,
                        minHeight: 0,
                        display: 'flex',
                        flexDirection: 'column',
                        p: 2,
                    }}
                >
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

            <Dialog
                open={browseOpen}
                onClose={() => setBrowseOpen(false)}
                fullWidth
                maxWidth="xl"
                aria-label="Browse products"
                slotProps={{
                    paper: {
                        sx: {
                            height: {
                                xs: 'calc(100dvh - 24px)',
                                md: 'min(85vh, 820px)',
                            },
                            maxHeight: {
                                xs: 'calc(100dvh - 24px)',
                                md: 'min(85vh, 820px)',
                            },
                            m: { xs: 1.5, md: 4 },
                            display: 'flex',
                            flexDirection: 'column',
                        },
                    },
                }}
            >
                <DialogTitle
                    component="div"
                    sx={{
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'space-between',
                        py: 1.5,
                    }}
                >
                    Browse products
                    <IconButton
                        aria-label="Close browse products"
                        onClick={() => setBrowseOpen(false)}
                    >
                        <IconX size={20} stroke={1.8} />
                    </IconButton>
                </DialogTitle>
                <DialogContent
                    dividers
                    sx={{
                        p: 1.5,
                        flex: 1,
                        minHeight: 0,
                        overflow: 'hidden',
                        display: 'flex',
                        flexDirection: 'column',
                    }}
                >
                    <POSBottomBar
                        embedded
                        setProducts={productGridProps.setDataProducts}
                        setTemplates={productGridProps.setTemplates}
                        categories={productGridProps.categories}
                        onViewModeChange={productGridProps.onViewModeChange}
                        tabValue={productGridProps.tabValue}
                        onTabChange={productGridProps.setTabValue}
                    />
                    <Box
                        sx={{
                            flex: 1,
                            minHeight: 0,
                            overflowY: 'auto',
                            pr: 0.5,
                        }}
                    >
                        <ProductGrid
                            {...productGridProps}
                            showBottomBar={false}
                            embedded
                        />
                    </Box>
                </DialogContent>
            </Dialog>
        </Box>
    );
}
