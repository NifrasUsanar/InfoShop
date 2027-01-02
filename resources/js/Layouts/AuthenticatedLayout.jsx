import AppBar from "@mui/material/AppBar";
import Box from "@mui/material/Box";
import Button from "@mui/material/Button";
import CssBaseline from "@mui/material/CssBaseline";
import Divider from "@mui/material/Divider";
import Drawer from "@mui/material/Drawer";
import IconButton from "@mui/material/IconButton";
import List from "@mui/material/List";
import ListSubheader from "@mui/material/ListSubheader";
import ListItem from "@mui/material/ListItem";
import ListItemButton from "@mui/material/ListItemButton";
import ListItemIcon from "@mui/material/ListItemIcon";
import ListItemText from "@mui/material/ListItemText";
import MenuIcon from "@mui/icons-material/Menu";
import Toolbar from "@mui/material/Toolbar";
import Typography from "@mui/material/Typography";
import Grid from "@mui/material/Grid";
import { MenuItem } from "@mui/material";
import Chip from "@mui/material/Chip";
import { useState, useEffect, useLayoutEffect, useRef } from "react";
import { Link, usePage, router } from "@inertiajs/react";
import LogoutIcon from "@mui/icons-material/Logout";
import Tooltip from "@mui/material/Tooltip";
import Collapse from "@mui/material/Collapse";
import { alpha } from "@mui/material/styles";
import {
    IconBox,
    IconBuildingBank,
    IconBuildingStore,
    IconBuildingWarehouse,
    IconCashRegister,
    IconChevronDown,
    IconChevronUp,
    IconClock,
    IconCoin,
    IconCreditCard,
    IconDeviceDesktop,
    IconDeviceMobile,
    IconFileInvoice,
    IconForms,
    IconHistory,
    IconIdBadge2,
    IconLayoutDashboard,
    IconLibraryPhoto,
    IconLogout,
    IconNotes,
    IconPercentage,
    IconRefresh,
    IconReceipt,
    IconReceipt2,
    IconSettings,
    IconShoppingCart,
    IconShoppingCartPlus,
    IconStack2,
    IconTruckDelivery,
    IconUserCog,
    IconUserCircle,
    IconUsers,
    IconWallet,
} from "@tabler/icons-react";
import { usePosMode } from "@/hooks/usePosMode";
import SyncStatusBar from "@/Components/SyncStatusBar";
import infoshopLogo from "@/infoshop.png";
const drawerWidth = 240;
const sidebarScrollStorageKey = "infoshop.sidebar.scrollTop";
const sidebarCollapsedGroupsStorageKey = "infoshop.sidebar.collapsedGroups";

function readSidebarScroll() {
    try {
        const value = Number(window.sessionStorage.getItem(sidebarScrollStorageKey));
        return Number.isFinite(value) ? value : 0;
    } catch {
        return 0;
    }
}

function writeSidebarScroll(value) {
    try {
        window.sessionStorage.setItem(sidebarScrollStorageKey, String(value));
    } catch {
        // Keep the in-memory position when browser storage is unavailable.
    }
}

function readCollapsedNavGroups() {
    try {
        const raw = window.localStorage.getItem(sidebarCollapsedGroupsStorageKey);
        const parsed = raw ? JSON.parse(raw) : {};
        if (!parsed || typeof parsed !== "object" || Array.isArray(parsed)) {
            return {};
        }

        return Object.fromEntries(
            Object.entries(parsed).filter(([, value]) => typeof value === "boolean")
        );
    } catch {
        return {};
    }
}

function writeCollapsedNavGroups(groups) {
    try {
        window.localStorage.setItem(
            sidebarCollapsedGroupsStorageKey,
            JSON.stringify(groups)
        );
    } catch {
        // Collapsed groups still work for the current render when storage is unavailable.
    }
}

// Only daily operating screens get their own accent. Everything else shares
// the neutral slate so the important destinations stand out.
const navIconColors = {
    "/dashboard": "#4F46E5",
    "/pos": "#047857",
    "/sales": "#2563EB",
    "/products": "#B45309",
    "/reports/dailycash": "#0E7490",
    "/shifts": "#7C3AED",
    "/customers": "#DB2777",
    "#": "#B91C1C",
};
const neutralNavColor = "#475569";
const navSelectedBackground =
    "linear-gradient(135deg, #1565c0 0%, #3949ab 100%)";
const navWaterBackground =
    "linear-gradient(115deg, #1565c0 0%, #1976d2 26%, #2563eb 50%, #4f46e5 76%, #1976d2 100%)";
const navWaveMask =
    "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 240 48' preserveAspectRatio='none'%3E%3Cpath d='M16 0C11 8 21 16 16 24C11 32 21 40 16 48H240V0Z' fill='%23fff'/%3E%3C/svg%3E\")";
const navActiveIconTile = {
    color: "#ffffff",
    backgroundColor: "rgba(255, 255, 255, 0.18)",
};
const navWaterBaseSx = {
    position: "relative",
    overflow: "hidden",
    isolation: "isolate",
    transition: "color 180ms ease 180ms",
    "&::before": {
        content: '""',
        position: "absolute",
        top: 0,
        bottom: 0,
        left: "-12%",
        width: "112%",
        background: navWaterBackground,
        backgroundSize: "220% 100%",
        maskImage: navWaveMask,
        WebkitMaskImage: navWaveMask,
        maskSize: "100% 100%",
        WebkitMaskSize: "100% 100%",
        maskRepeat: "no-repeat",
        WebkitMaskRepeat: "no-repeat",
        transform: "translateX(100%)",
        transition: "transform 475ms cubic-bezier(0.4, 0, 0.2, 1)",
        pointerEvents: "none",
        zIndex: 0,
    },
    "&::after": {
        content: '""',
        position: "absolute",
        top: "-20%",
        bottom: "-20%",
        left: 0,
        width: "42%",
        background:
            "linear-gradient(90deg, transparent 0%, rgba(255, 255, 255, 0.08) 20%, rgba(255, 255, 255, 0.3) 50%, rgba(186, 230, 253, 0.18) 72%, transparent 100%)",
        filter: "blur(7px)",
        transform: "translateX(-140%) skewX(-18deg)",
        opacity: 0,
        pointerEvents: "none",
        zIndex: 1,
    },
    "& .MuiListItemIcon-root, & .MuiListItemText-root, & > svg": {
        position: "relative",
        zIndex: 2,
    },
};
const navWaterHoverSx = {
    color: "white",
    "& .nav-icon-tile": navActiveIconTile,
    "&::before": {
        transform: "translateX(0)",
        animation: "navWaterFlow 3.2s ease-in-out infinite",
    },
    "&::after": {
        animation: "navWaterSheen 2.2s ease-in-out infinite",
    },
};
const navIconTileSx = {
    width: 32,
    height: 32,
    borderRadius: "9px",
    display: "grid",
    placeItems: "center",
    flexShrink: 0,
    "& svg": {
        width: 20,
        height: 20,
        display: "block",
    },
};
const navGroupPaths = {
    overview: ["/dashboard"],
    selling: ["/pos", "/sales", "/quotations", "/sold-items", "/reloads"],
    stock: ["/products", "/collections", "/inventory", "/purchases", "/transfers"],
    people: ["/customers", "/vendors", "/employees", "/payroll"],
    finance: ["/reports/dailycash", "/shifts", "/payments", "/expenses", "/cheques", "/charges", "/payment-methods"],
    system: [
        "/stores",
        "/clients",
        "/sync",
        "/media",
        "/settings",
        "/custom-fields",
        "/users",
        "/user/role",
        "/activity-log",
    ],
};

function NavGroup({ label, collapsed, onToggle, children }) {
    return (
        <>
            <ListSubheader
                component="li"
                disableSticky
                sx={{
                    p: 0,
                    lineHeight: "normal",
                    backgroundColor: "transparent",
                }}
            >
                <Button
                    fullWidth
                    aria-expanded={!collapsed}
                    onClick={onToggle}
                    sx={{
                        justifyContent: "space-between",
                        minHeight: 32,
                        px: 2.5,
                        py: 0.5,
                        borderRadius: 0,
                        fontSize: 11,
                        fontWeight: 600,
                        lineHeight: 1.5,
                        textTransform: "none",
                        color: "text.secondary",
                        "&:hover": {
                            backgroundColor: "transparent",
                            color: "text.primary",
                        },
                    }}
                >
                    <span>{label}</span>
                    {collapsed ? (
                        <IconChevronDown size={16} stroke={2} />
                    ) : (
                        <IconChevronUp size={16} stroke={2} />
                    )}
                </Button>
            </ListSubheader>
            <Collapse in={!collapsed} timeout="auto" unmountOnExit>
                <List component="div" disablePadding>
                    {children}
                </List>
            </Collapse>
        </>
    );
}

function AuthenticatedLayout({ children }) {
    const open = true;
    const user = usePage().props.auth.user;
    const shop_name = usePage().props.settings.shop_name;
    const modules = usePage().props.modules;
    const pageLabel = usePage().props.pageLabel;
    const pathname = usePage().url;
    const permissions = usePage().props.userPermissions;
    const { isClient, isMasterOnly, posConfigured } = usePosMode();

    const [mobileOpen, setMobileOpen] = useState(false);
    const [isClosing, setIsClosing] = useState(false);
    const [collapsedGroups, setCollapsedGroups] = useState(readCollapsedNavGroups);
    const sidebarScrollRef = useRef(null);

    useEffect(() => {
        const childDiv = document.querySelector(".scrollParent");
        if (childDiv) {
            childDiv.setAttribute("data-custom-attribute", "value");
        }
    }, []);

    useLayoutEffect(() => {
        const scrollContainer = sidebarScrollRef.current;
        if (!scrollContainer) return;

        scrollContainer.scrollTop = readSidebarScroll();
    }, [pathname]);

    useEffect(() => {
        writeCollapsedNavGroups(collapsedGroups);
    }, [collapsedGroups]);

    const handleSidebarScroll = (event) => {
        writeSidebarScroll(event.currentTarget.scrollTop);
    };

    const toggleNavGroup = (group) => {
        setCollapsedGroups((previous) => ({
            ...previous,
            [group]: !previous[group],
        }));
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

    //Logic to selected menu item
    const currentPath = pathname.split("?")[0];
    const isSelected = (href) => {
        const baseHref = href.split("?")[0]; // Extract the base path by removing query parameters
        return (
            currentPath === baseHref || currentPath.startsWith(baseHref + "/")
        );
    };

    const activeNavGroup =
        Object.entries(navGroupPaths).find(([, paths]) =>
            paths.some((href) => isSelected(href))
        )?.[0] ?? null;

    useEffect(() => {
        if (!activeNavGroup) return;

        setCollapsedGroups((previous) => {
            if (!previous[activeNavGroup]) return previous;
            return { ...previous, [activeNavGroup]: false };
        });
    }, [pathname, activeNavGroup]);

    const userMenuPaths = ["/users", "/user/role"];
    const isUserMenuActive = userMenuPaths.some((href) => isSelected(href));
    const [collapse, setCollapse] = useState(isUserMenuActive);

    useEffect(() => {
        if (isUserMenuActive) {
            setCollapse(true);
        }
    }, [isUserMenuActive]);

    const handleCollapse = () => {
        setCollapse(!collapse);
    };

    const canAccess = (permission) => {
        return user.user_role === 'super-admin' || permissions.includes(permission);
    };

    // On a client the master owns these sections: they are mirrored, so the
    // navigation does not show them at all. The pages that a client does see
    // are read-only wherever the master owns the data.
    const canSee = (permission) => {
        return canAccess(permission) && !isMasterOnly(permission);
    };

    const NavItem = ({
        href,
        icon: Icon,
        label,
        open,
        selected,
        onClick,
        color = navIconColors[href.split("?")[0]] ?? neutralNavColor,
    }) => (
        <Link preserveScroll href={href}>
            <ListItem disablePadding sx={{ display: "block" }}>
                <ListItemButton
                    className="nav-item"
                    selected={selected}
                    sx={[
                        navWaterBaseSx,
                        {
                            minHeight: 48,
                            px: 2.5,
                            "& .nav-icon-tile": {
                                color,
                                backgroundColor: alpha(color, 0.14),
                                transition:
                                    "color 180ms ease 180ms, background-color 180ms ease 180ms",
                            },
                            "&.Mui-selected": {
                                color: "white",
                                background: navSelectedBackground,
                                "& .nav-icon-tile": navActiveIconTile,
                            },
                            "&:hover": navWaterHoverSx,
                        },
                        open
                            ? { justifyContent: "initial" }
                            : { justifyContent: "center" },
                    ]}
                    onClick={onClick}
                >
                    <ListItemIcon
                        sx={{
                            minWidth: 0,
                            justifyContent: "center",
                            mr: open ? 2.5 : "auto",
                        }}
                    >
                        {Icon ? (
                            <Box className="nav-icon-tile" sx={navIconTileSx}>
                                <Icon size={20} stroke={1.75} />
                            </Box>
                        ) : (
                            <Box sx={{ width: 32, height: 32 }} />
                        )}
                    </ListItemIcon>
                    <ListItemText
                        primary={label}
                        sx={[open ? { opacity: 1 } : { opacity: 0 }]}
                    />
                </ListItemButton>
            </ListItem>
        </Link>
    );

    const showPos = canAccess("pos");
    const showSales = canAccess("sales");
    const showQuotations = canAccess("quotations");
    const showSoldItems = canAccess("sold-items");
    const showReloads = canAccess("reloads") && modules.includes("Reloads");
    const showProducts = canSee("products");
    const showInventory = canAccess("inventory") && modules.includes("Inventory");
    const showPurchases = canSee("purchases");
    const showTransfers = canAccess("transfers");
    const showSuppliers = canSee("vendors");
    const showPayments = canAccess("payments");
    const showCollections = canSee("collections");
    const showExpenses = canSee("expenses");
    const showCheques = canAccess("cheques") && modules.includes("Cheques");
    const showCharges = canSee("charges");
    const showPaymentMethods = canSee("payment_methods");
    const showCustomers = canSee("customers");
    const showEmployees = canAccess("employees");
    const showPayroll = canAccess("payroll");
    const showStores = canAccess("stores");
    const showCounters = !isClient && showStores;
    const showSync = isClient;
    const showMedia = canAccess("media");
    const showSettings = canSee("settings");
    const showCustomFields = canSee("custom_fields");
    const showUsers =
        (user.user_role === "admin" || user.user_role === "super-admin") &&
        !isMasterOnly("users");
    const showActivityLog = canAccess("activity-log");

    const renderDrawer = (scrollRef, onScroll) => (
        <>
            <Toolbar sx={{ display: "flex", justifyContent: "center", flexShrink: 0 }}>
                <img
                    src={infoshopLogo}
                    style={{ objectFit: "contain", height: "100%" }}
                ></img>
            </Toolbar>
            <Divider sx={{ flexShrink: 0 }} />
            <Box
                ref={scrollRef}
                onScroll={onScroll}
                className={scrollRef ? "scrollParent" : undefined}
                sx={{ flex: 1, minHeight: 0, overflowY: "auto" }}
            >
            <List>
                <NavGroup
                    label="Overview"
                    collapsed={Boolean(collapsedGroups.overview)}
                    onToggle={() => toggleNavGroup("overview")}
                >
                    <NavItem
                        href="/dashboard"
                        icon={IconLayoutDashboard}
                        label="Dashboard"
                        open={open}
                        selected={isSelected("/dashboard")}
                    />
                </NavGroup>

                {(showPos || showSales || showQuotations || showSoldItems || showReloads) && (
                    <NavGroup
                        label="Selling"
                        collapsed={Boolean(collapsedGroups.selling)}
                        onToggle={() => toggleNavGroup("selling")}
                    >
                        {showPos && (
                            <NavItem
                                href="/pos"
                                icon={IconCashRegister}
                                label="POS"
                                open={open}
                                selected={isSelected("/pos")}
                            />
                        )}
                        {showSales && (
                            <NavItem
                                href="/sales"
                                icon={IconReceipt}
                                label="Sales"
                                open={open}
                                selected={isSelected("/sales")}
                            />
                        )}
                        {showQuotations && (
                            <NavItem
                                href="/quotations"
                                icon={IconFileInvoice}
                                label="Quotations"
                                open={open}
                                selected={isSelected("/quotations")}
                            />
                        )}
                        {showSoldItems && (
                            <NavItem
                                href="/sold-items"
                                icon={IconShoppingCart}
                                label="Sold Items"
                                open={open}
                                selected={isSelected("/sold-items")}
                            />
                        )}
                        {showReloads && (
                            <NavItem
                                href="/reloads"
                                icon={IconDeviceMobile}
                                label="Reloads"
                                open={open}
                                selected={isSelected("/reloads")}
                            />
                        )}
                    </NavGroup>
                )}

                {(showProducts || showCollections || showInventory || showPurchases || showTransfers) && (
                    <NavGroup
                        label="Stock"
                        collapsed={Boolean(collapsedGroups.stock)}
                        onToggle={() => toggleNavGroup("stock")}
                    >
                        {showProducts && (
                            <NavItem
                                href="/products"
                                icon={IconBox}
                                label="Products"
                                open={open}
                                selected={isSelected("/products")}
                            />
                        )}
                        {showCollections && (
                            <NavItem
                                href="/collections"
                                icon={IconStack2}
                                label="Collections"
                                open={open}
                                selected={isSelected("/collections")}
                            />
                        )}
                        {showInventory && (
                            <NavItem
                                href="/inventory"
                                icon={IconBuildingWarehouse}
                                label="Inventory"
                                open={open}
                                selected={isSelected("/inventory")}
                            />
                        )}
                        {showPurchases && (
                            <NavItem
                                href="/purchases"
                                icon={IconShoppingCartPlus}
                                label="Purchases"
                                open={open}
                                selected={isSelected("/purchases")}
                            />
                        )}
                        {showTransfers && (
                            <NavItem
                                href="/transfers"
                                icon={IconTruckDelivery}
                                label="Transfers"
                                open={open}
                                selected={isSelected("/transfers")}
                            />
                        )}
                    </NavGroup>
                )}

                {(showCustomers || showSuppliers || showEmployees || showPayroll) && (
                    <NavGroup
                        label="People"
                        collapsed={Boolean(collapsedGroups.people)}
                        onToggle={() => toggleNavGroup("people")}
                    >
                        {showCustomers && (
                            <NavItem
                                href="/customers"
                                icon={IconUsers}
                                label="Customers"
                                open={open}
                                selected={isSelected("/customers")}
                            />
                        )}
                        {showSuppliers && (
                            <NavItem
                                href="/vendors"
                                icon={IconTruckDelivery}
                                label="Suppliers"
                                open={open}
                                selected={isSelected("/vendors")}
                            />
                        )}
                        {showEmployees && (
                            <NavItem
                                href="/employees"
                                icon={IconIdBadge2}
                                label="Employees"
                                open={open}
                                selected={isSelected("/employees")}
                            />
                        )}
                        {showPayroll && (
                            <NavItem
                                href="/payroll"
                                icon={IconBuildingBank}
                                label="Payroll"
                                open={open}
                                selected={isSelected("/payroll")}
                            />
                        )}
                    </NavGroup>
                )}

                <NavGroup
                    label="Finance"
                    collapsed={Boolean(collapsedGroups.finance)}
                    onToggle={() => toggleNavGroup("finance")}
                >
                <NavItem
                    href="/reports/dailycash"
                    icon={IconWallet}
                    label="Cash Drawer"
                    open={open}
                    selected={isSelected("/reports/dailycash")}
                />
                <NavItem
                    href="/shifts"
                    icon={IconClock}
                    label="Shifts"
                    open={open}
                    selected={isSelected("/shifts")}
                />
                {showPayments && (
                    <NavItem
                        href="/payments/sales"
                        icon={IconCreditCard}
                        label="Payments"
                        open={open}
                        selected={isSelected("/payments")}
                    />
                )}
                {showExpenses && (
                    <NavItem
                        href="/expenses"
                        icon={IconReceipt2}
                        label="Expenses"
                        open={open}
                        selected={isSelected("/expenses")}
                    />
                )}
                {showCheques && (
                    <NavItem
                        href="/cheques?status=pending"
                        icon={IconNotes}
                        label="Cheques"
                        open={open}
                        selected={isSelected("/cheques")}
                    />
                )}
                {showCharges && (
                    <NavItem
                        href="/charges"
                        icon={IconPercentage}
                        label="Charges/Tax"
                        open={open}
                        selected={isSelected("/charges")}
                    />
                )}
                {showPaymentMethods && (
                    <NavItem
                        href="/payment-methods"
                        icon={IconCoin}
                        label="Payment Methods"
                        open={open}
                        selected={isSelected("/payment-methods")}
                    />
                )}
                </NavGroup>

                {(showStores || showCounters || showSync || showMedia || showSettings || showCustomFields || showUsers || showActivityLog) && (
                    <NavGroup
                        label="System"
                        collapsed={Boolean(collapsedGroups.system)}
                        onToggle={() => toggleNavGroup("system")}
                    >
                    {showStores && (
                    <NavItem
                        href="/stores"
                        icon={IconBuildingStore}
                        label="Stores"
                        open={open}
                        selected={isSelected("/stores")}
                    />
                )}
                {showCounters && (
                    <NavItem
                        href="/clients"
                        icon={IconDeviceDesktop}
                        label="Counters"
                        open={open}
                        selected={isSelected("/clients")}
                    />
                )}
                {showSync && (
                    <NavItem
                        href="/sync"
                        icon={IconRefresh}
                        label="Sync"
                        open={open}
                        selected={isSelected("/sync")}
                    />
                )}
                {showMedia && (
                    <NavItem
                        href="/media"
                        icon={IconLibraryPhoto}
                        label="Media"
                        open={open}
                        selected={isSelected("/media")}
                    />
                )}
                {showSettings && (
                    <NavItem
                        href="/settings"
                        icon={IconSettings}
                        label="Settings"
                        open={open}
                        selected={isSelected("/settings")}
                    />
                )}
                {showCustomFields && (
                    <NavItem
                        href="/custom-fields"
                        icon={IconForms}
                        label="Custom Fields"
                        open={open}
                        selected={isSelected("/custom-fields")}
                    />
                )}
                {showUsers && (
                    <>
                        <ListItemButton
                            className="nav-item"
                            onClick={handleCollapse}
                            selected={isUserMenuActive}
                            sx={[
                                navWaterBaseSx,
                                {
                                    minHeight: 48,
                                    px: 2.5,
                                    "& .nav-icon-tile": {
                                        color: neutralNavColor,
                                        backgroundColor: alpha(neutralNavColor, 0.14),
                                        transition:
                                            "color 180ms ease 180ms, background-color 180ms ease 180ms",
                                    },
                                    "&.Mui-selected": {
                                        color: "white",
                                        background: navSelectedBackground,
                                        "& .nav-icon-tile": navActiveIconTile,
                                    },
                                    "&:hover": navWaterHoverSx,
                                },
                            ]}
                        >
                            <ListItemIcon sx={{ minWidth: 0, justifyContent: "center", mr: 2.5 }}>
                                <Box className="nav-icon-tile" sx={navIconTileSx}>
                                    <IconUserCog size={20} stroke={1.75} />
                                </Box>
                            </ListItemIcon>
                            <ListItemText primary="User" />
                            {collapse ? (
                                <IconChevronUp size={18} stroke={2} />
                            ) : (
                                <IconChevronDown size={18} stroke={2} />
                            )}
                        </ListItemButton>
                        <Collapse in={collapse} timeout="auto" unmountOnExit>
                            <List component="div" disablePadding>
                                <NavItem
                                    href="/users"
                                    icon={null}
                                    label="All"
                                    open={open}
                                    selected={isSelected("/users")}
                                />
                                <NavItem
                                    href="/user/role"
                                    icon={null}
                                    label="User Role"
                                    open={open}
                                    selected={isSelected("/user/role")}
                                />
                            </List>
                        </Collapse>
                    </>
                )}
                {showActivityLog && (
                    <NavItem
                        href="/activity-log"
                        icon={IconHistory}
                        label="Activity Log"
                        open={open}
                        selected={isSelected("/activity-log")}
                    />
                )}
                    </NavGroup>
                )}
            </List>
            </Box>
            <Box sx={{ flexShrink: 0 }}>
                <Divider />
                <List>
                    <NavItem
                        href="/profile"
                        icon={IconUserCircle}
                        label="Profile"
                        open={open}
                        selected={isSelected("/profile")}
                    />
                    <NavItem
                        href={"#"}
                        icon={IconLogout}
                        label="Logout"
                        open={open}
                        onClick={(e) => {
                            e.preventDefault();
                            router.post(document.location.origin + "/logout");
                        }}
                    />
                </List>
            </Box>
        </>
    );

    return (
        <Box sx={{ display: "flex" }}>
            <CssBaseline />
            <AppBar
                position="fixed"
                sx={{
                    width: { sm: `calc(100% - ${drawerWidth}px)` },
                    ml: { sm: `${drawerWidth}px` },
                }}
            >
                <Toolbar>
                    <IconButton
                        color="inherit"
                        aria-label="open drawer"
                        edge="start"
                        onClick={handleDrawerToggle}
                        sx={{ mr: 2, display: { sm: "none" } }}
                    >
                        <MenuIcon fontSize="large" />
                    </IconButton>
                    <Grid
                        container
                        spacing={2}
                        sx={{
                            alignItems: { sm: "center", xs: "start" },
                            justifyContent: "space-between",
                            width: "100%",
                            display: "flex",
                            flexDirection: { xs: "column", sm: "row" },
                        }}
                    >
                        <Box sx={{ display: "flex", alignItems: "center", gap: 1 }}>
                            <Typography
                                variant="h5"
                                noWrap
                                component="div"
                                sx={{
                                    textTransform: "capitalize",
                                    fontSize: { xs: "1rem", sm: "1.5rem" },
                                }}
                            >
                                {shop_name} | {pageLabel}
                            </Typography>
                            {isClient && (
                                <Tooltip
                                    title={
                                        posConfigured
                                            ? "This counter mirrors a master: the master-owned sections are read-only"
                                            : "This counter has no master configured yet - it sells offline, but it cannot sync"
                                    }
                                    arrow
                                >
                                    <Chip
                                        size="small"
                                        color={posConfigured ? "info" : "warning"}
                                        variant="filled"
                                        label={posConfigured ? "Counter" : "Not connected"}
                                        sx={{ color: "white" }}
                                    />
                                </Tooltip>
                            )}
                            {/* Whether the master has what this counter sold:
                                on every page, not only in the POS. */}
                            {isClient && <SyncStatusBar sx={{ ml: 0 }} />}
                        </Box>
                        <Tooltip title="Logout" arrow>
                            <IconButton
                                color="white"
                                size="large"
                                onClick={(e) =>
                                    router.post(
                                        document.location.origin + "/logout"
                                    )
                                }
                                sx={{ display: { xs: "none", sm: "block" } }}
                            >
                                <LogoutIcon
                                    fontSize="large"
                                    sx={{ color: "white" }}
                                />
                            </IconButton>
                        </Tooltip>
                    </Grid>
                </Toolbar>
            </AppBar>

            <Box
                component="nav"
                sx={{ width: { sm: drawerWidth }, flexShrink: { sm: 0 } }}
            >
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
                            width: drawerWidth,
                            height: "100%",
                            display: "flex",
                            flexDirection: "column",
                            overflow: "hidden",
                        },
                    }}
                >
                    {renderDrawer()}
                </Drawer>
                <Drawer
                    variant="permanent"
                    sx={{
                        display: { xs: "none", sm: "block" },
                        "& .MuiDrawer-paper": {
                            boxSizing: "border-box",
                            width: drawerWidth,
                            height: "100%",
                            display: "flex",
                            flexDirection: "column",
                            overflow: "hidden",
                        },
                    }}
                    open
                >
                    {renderDrawer(sidebarScrollRef, handleSidebarScroll)}
                </Drawer>
            </Box>
            <Box
                component="main"
                sx={{
                    flexGrow: 1,
                    p: 2,
                    width: { sm: `calc(100% - ${drawerWidth}px)` },
                }}
            >
                <Toolbar />
                {children}
            </Box>
        </Box>
    );
}

export default AuthenticatedLayout;
