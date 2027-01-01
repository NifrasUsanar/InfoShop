import React, { useState, useEffect } from "react";
import { Head, Link, router } from "@inertiajs/react";
import {
    AppBar,
    Box,
    CssBaseline,
    Divider,
    Drawer,
    IconButton,
    Toolbar,
    Tooltip,
    Typography,
    useMediaQuery,
    useTheme,
} from "@mui/material";
import { styled } from "@mui/material/styles";
import {
    IconChevronLeft,
    IconClock,
    IconHome,
    IconLayoutGrid,
    IconTable,
} from "@tabler/icons-react";
import axios from "axios";

import CartItems from "./Partial/CartItem";
import CartSummary from "./Partial/CartSummary";
import CartFooter from "./Partial/CartFooter";
import SearchBox from "./Partial/SearchBox";
import CartIcon from "./Partial/CartIcon";
import ProductGrid from "./Partial/ProductGrid";
import TableLayout from "./TableLayout";
import SyncStatusBar from "@/Components/SyncStatusBar";

import { SalesProvider } from "@/Context/SalesContext";
import { useLocalStorage } from "@/hooks/useLocalStorage";
import { useEditSaleCartSnapshot } from "@/hooks/useEditSaleCartSnapshot";
import CartItemsTop from "./Partial/CartItemsTop";
import OpenShiftDialog from "@/Components/OpenShiftDialog";
import Swal from "sweetalert2";

const drawerWidth = 530;

const DrawerHeader = styled("div")(({ theme }) => ({
    display: "flex",
    alignItems: "center",
    padding: theme.spacing(0, 1),
    // necessary for content to be below app bar
    ...theme.mixins.toolbar,
    justifyContent: "flex-end",
}));

const DrawerFooter = styled("div")(({ theme }) => ({
    display: "flex",
    flexDirection: "column",
    alignItems: "center",
    padding: 0,
    zIndex: "999",
}));

/**
 * Restores the cart of the sale being edited. Rendered above the layout
 * switch so toggling grid/table does not reload (and reset) the cart.
 */
function EditSaleCartLoader() {
    useEditSaleCartSnapshot();
    return null;
}

function POS({ products, customers, return_sale, categories, edit_sale, sale_data, default_charges, all_collections, register, registers, currentStore, currentStoreId, shift }) {
    const cartType = edit_sale ? 'sale_edit_cart' : (return_sale ? 'sales_return_cart' : 'sales_cart');
    const shiftRequired = Boolean(shift?.requires_shift && !shift?.active);
    const [mobileOpen, setMobileOpen] = useState(false);
    const [isClosing, setIsClosing] = useState(false);
    const [dataProducts, setDataProducts] = useState(products);
    const [templates, setTemplates] = useState([]);
    const [viewMode, setViewMode] = useState('products'); // 'products' or 'collections'
    const [selectedCollection, setSelectedCollection] = useState(null);
    const [selectedChildCategories, setSelectedChildCategories] = useState([]);
    const [tabValue, setTabValue] = useState(0);

    // Layout preference, remembered per device. Below `md` the table layout is
    // not usable (the summary panel needs 530px, the cart table the rest), so
    // the drawer/grid layout is used regardless of the preference.
    const [storedLayout, setStoredLayout] = useLocalStorage('pos_layout', 'grid');
    const layout = storedLayout === 'table' ? 'table' : 'grid';
    const theme = useTheme();
    const isSmallScreen = useMediaQuery(theme.breakpoints.down('md'));
    const isTableLayout = layout === 'table' && !isSmallScreen;

    const handleLayoutToggle = () => {
        setStoredLayout(layout === 'table' ? 'grid' : 'table');
    };

    const handleDrawerClose = () => {
        setIsClosing(true);
        setMobileOpen(false);
    };

    const handleDrawerTransitionEnd = () => {
        setIsClosing(false);
    };

    const handleDrawerToggle = () => {
        if (!isClosing) {
            setMobileOpen(!mobileOpen);
        }
    };

    useEffect(() => {
        if (cartType === "sales_return_cart") {
            localStorage.setItem('sales_return_cart', JSON.stringify([]));
        }

        if (cartType === "sale_edit_cart") {
            localStorage.setItem('sale_edit_cart', JSON.stringify([]));
        }
    }, [cartType])

    useEffect(() => {
        if (edit_sale && !sale_data?.cart_snapshot) {
            Swal.fire({
                title: 'Only recent sales can be edited',
                text: 'Please select a recent sale to edit',
                icon: 'error',
                confirmButtonText: 'Go to Sales',
                showCancelButton: false,
                showCloseButton: false,
                allowOutsideClick: false
            }).then(() => {
                router.get("/sales")
            })
        }
    }, [edit_sale, sale_data?.cart_snapshot])


    // useEffect(() => {
    //     document.addEventListener("keydown", detectKyDown, true);
    // },[])

    // const detectKyDown = (e) => {
    //     console.log(e.key);
    // }

    const handleCollectionClick = async (collection) => {
        try {
            // Fetch products for this collection (parent or child)
            const payload = { collection_id: collection.id };
            const response = await axios.post(`/pos/filter`, payload);

            setDataProducts(response.data);
            setTemplates([]);
            setSelectedCollection(collection);

            // Show child categories if this collection has children
            if (collection.children && collection.children.length > 0) {
                setSelectedChildCategories(collection.children);
            } else {
                setSelectedChildCategories([]);
            }

            setViewMode('products');
        } catch (error) {
            console.error("Error fetching products for collection:", error);
        }
    };

    const handleViewModeChange = (mode) => {
        setViewMode(mode);
        // If switching view mode via bottom bar (tabs), clear selected collection and child categories
        if (mode === 'products' || mode === 'collections') {
            setSelectedCollection(null);
            setSelectedChildCategories([]);
        }
    };

    // Shared by the grid layout and the "Browse products" dialog of the table layout
    const productGridProps = {
        products,
        dataProducts,
        setDataProducts,
        templates,
        setTemplates,
        viewMode,
        selectedCollection,
        selectedChildCategories,
        setSelectedCollection,
        setSelectedChildCategories,
        tabValue,
        setTabValue,
        all_collections,
        categories,
        onCollectionClick: handleCollectionClick,
        onViewModeChange: handleViewModeChange,
        drawerWidth,
    };

    const drawer = (
        <>
            <Box
                component="form"
                action="/pos"
                method="post"
                sx={{
                    display: 'flex',
                    flexDirection: 'column',
                    height: '100%',
                    p: 2,
                    pb: 0
                }}
            >
                {/* Top Group: CartItemsTop + Items + Summary */}
                <Box
                    sx={{
                        display: 'flex',
                        flexDirection: 'column',
                        flex: 1,
                        minHeight: 0
                    }}
                >
                    <Box sx={{ display: { xs: 'none', sm: 'block' } }}>
                        <CartItemsTop customers={customers} />
                    </Box>
                    <Divider />
                    <Box sx={{ flex: 1, overflow: 'auto', pr: 1 }}>
                        {/* Cart Items - List of all items */}
                        <CartItems />
                        {/* Cart Summary - Total and discount area */}
                        <CartSummary />
                    </Box>
                </Box>

                {/* Bottom Group: Footer Buttons */}
                <DrawerFooter sx={{ flexShrink: 0, mt: 2 }}>
                    {/* Cart footer - Buttons */}
                    <CartFooter />
                </DrawerFooter>
            </Box>
        </>
    );

    return (
        <SalesProvider cartType={cartType} defaultCharges={default_charges}>
            <EditSaleCartLoader />
            <Head title="Point of Sale" />
            <Box sx={{ display: "flex" }}>
                <CssBaseline />
                <AppBar
                    position="fixed"
                    sx={isTableLayout ? {} : {
                        width: { sm: `calc(100% - ${drawerWidth}px)` },
                        mr: { sm: `${drawerWidth}px` },
                    }}
                >
                    <Toolbar sx={{ paddingY: "10px", gap: { xs: 0.5, sm: 1 } }}>
                        <IconButton
                            color="inherit"
                            aria-label="open drawer"
                            edge="start"
                            onClick={handleDrawerToggle}
                            sx={{ mr: 0, display: { sm: "none" } }}
                        >
                            <CartIcon></CartIcon>
                        </IconButton>
                        <Box sx={{ display: { xs: "none", sm: "flex" } }}>
                            <Typography variant="h4" noWrap component="h1">
                                POS
                            </Typography>
                        </Box>

                        {/* Product Search Box - in the table layout the search sits above the cart table instead */}
                        {isTableLayout ? (
                            <Box sx={{ flexGrow: 1 }} />
                        ) : (
                            <Box
                                sx={{
                                    flex: 1,
                                    minWidth: 0,
                                    display: "flex",
                                    ml: { sm: 1, xs: 0 },
                                }}
                            >
                                <SearchBox sx={{ ml: 0, width: "100%" }} />
                            </Box>
                        )}

                        <SyncStatusBar />

                        <Tooltip title={isTableLayout ? "Switch to grid layout" : "Switch to table layout"}>
                            <IconButton
                                color="inherit"
                                aria-label="toggle POS layout"
                                aria-pressed={isTableLayout}
                                onClick={handleLayoutToggle}
                                sx={{
                                    ml: 0,
                                    p: "10px",
                                    display: { xs: "none", sm: "inline-flex" },
                                    "& .MuiSvgIcon-root": {
                                        fontSize: 30,
                                    },
                                }}
                                type="button"
                            >
                                {isTableLayout ? (
                                    <IconLayoutGrid size={24} stroke={1.8} />
                                ) : (
                                    <IconTable size={24} stroke={1.8} />
                                )}
                            </IconButton>
                        </Tooltip>

                        <Tooltip title={shift?.active ? "Shift open. Manage shifts" : "Shifts"}>
                            <IconButton
                                component={Link}
                                href="/shifts"
                                aria-label="Shifts"
                                color="inherit"
                                sx={{ ml: 0, p: "10px" }}
                            >
                                <IconClock size={24} stroke={1.8} />
                            </IconButton>
                        </Tooltip>

                        <IconButton
                            component={Link}
                            href="/dashboard"
                            aria-label="Dashboard"
                            color="inherit"
                            sx={{
                                ml: 0,
                                p: "10px",
                                color: "default", // Unchecked color
                                "& .MuiSvgIcon-root": {
                                    fontSize: 30, // Customize icon size
                                },
                            }}
                        >
                            <IconHome size={24} stroke={1.8} />
                        </IconButton>

                    </Toolbar>
                </AppBar>

                {isTableLayout ? (
                    <TableLayout
                        drawerWidth={drawerWidth}
                        customers={customers}
                        return_sale={return_sale}
                    />
                ) : (
                    <>
                        <Box
                            component="main"
                            sx={{
                                flexGrow: 1,
                                p: 3,
                                width: { sm: `calc(100% - ${drawerWidth}px)` },
                            }}
                        >
                            <Toolbar />

                            {/* Product items area  */}
                            <ProductGrid {...productGridProps} showBottomBar={!return_sale} />
                        </Box>
                        <Box
                            component="nav"
                            sx={{ width: { sm: drawerWidth }, flexShrink: { sm: 0 } }}
                        >
                            {/* Mobile Drawer */}
                            <Drawer
                                variant="temporary"
                                open={mobileOpen}
                                onTransitionEnd={handleDrawerTransitionEnd}
                                onClose={handleDrawerClose}
                                ModalProps={{
                                    keepMounted: true, // Better open performance on mobile.
                                }}
                                sx={{
                                    display: { xs: "block", sm: "none" },
                                    "& .MuiDrawer-paper": {
                                        boxSizing: "border-box",
                                        width: "100%",
                                    },
                                }}
                                anchor="right"
                            >
                                <DrawerHeader>
                                    <CartItemsTop customers={customers} />
                                    <IconButton onClick={handleDrawerClose}>
                                        <IconChevronLeft size={22} stroke={1.8} />
                                    </IconButton>
                                </DrawerHeader>
                                {drawer}
                            </Drawer>

                            {/* Desktop drawer */}
                            <Drawer
                                variant="permanent"
                                sx={{
                                    display: { xs: "none", sm: "block" },
                                    "& .MuiDrawer-paper": {
                                        boxSizing: "border-box",
                                        width: drawerWidth,
                                    },
                                }}
                                open
                                anchor="right"
                            >
                                {drawer}
                            </Drawer>
                        </Box>
                    </>
                )}
            </Box>

            <OpenShiftDialog
                open={shiftRequired}
                required
                currentStoreId={currentStoreId}
                storeName={currentStore}
                registers={registers}
            />
        </SalesProvider>
    );
}

export default POS;
