import AppBar from "@mui/material/AppBar";
import Box from "@mui/material/Box";
import CssBaseline from "@mui/material/CssBaseline";
import Divider from "@mui/material/Divider";
import Drawer from "@mui/material/Drawer";
import IconButton from "@mui/material/IconButton";
import List from "@mui/material/List";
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
import React, { useState, useEffect } from "react";
import { Link, usePage, router } from "@inertiajs/react";
import InventoryIcon from "@mui/icons-material/Inventory";
import DashboardIcon from "@mui/icons-material/Dashboard";
import PaidIcon from "@mui/icons-material/Paid";
import ManageAccountsIcon from "@mui/icons-material/ManageAccounts";
import AddShoppingCartIcon from "@mui/icons-material/AddShoppingCart";
import StoreIcon from "@mui/icons-material/Store";
import AccountTreeIcon from "@mui/icons-material/AccountTree";
import PointOfSaleIcon from "@mui/icons-material/PointOfSale";
import CustomerIcon from "@mui/icons-material/PeopleAlt";
import VendorIcon from "@mui/icons-material/ContactEmergency";
import SettingsIcon from "@mui/icons-material/Settings";
import PaymentsIcon from "@mui/icons-material/Payments";
import AccountBalanceWalletIcon from "@mui/icons-material/AccountBalanceWallet";
import LogoutIcon from "@mui/icons-material/Logout";
import ShoppingCartCheckoutIcon from "@mui/icons-material/ShoppingCartCheckout";
import PeopleIcon from "@mui/icons-material/People";
import Tooltip from "@mui/material/Tooltip";
import Collapse from "@mui/material/Collapse";
import PhoneForwardedIcon from "@mui/icons-material/PhoneForwarded";
import WorkIcon from "@mui/icons-material/Work";
import ExpandLess from "@mui/icons-material/ExpandLess";
import ExpandMore from "@mui/icons-material/ExpandMore";
import BadgeIcon from "@mui/icons-material/Badge";
import ReceiptIcon from '@mui/icons-material/Receipt';
import SyncIcon from '@mui/icons-material/Sync';
import DevicesIcon from '@mui/icons-material/Devices';
import PermMediaIcon from '@mui/icons-material/PermMedia';
import HistoryIcon from '@mui/icons-material/History';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faMoneyCheck, faFileInvoice, faBoxesStacked, faPercent } from "@fortawesome/free-solid-svg-icons";
import { usePosMode } from "@/hooks/usePosMode";
import SyncStatusBar from "@/Components/SyncStatusBar";
import infoshopLogo from "@/infoshop.png";
const drawerWidth = 240;

function AuthenticatedLayout({ header, children, ...props }) {
    const user = usePage().props.auth.user;
    const shop_name = usePage().props.settings.shop_name;
    const modules = usePage().props.modules;
    const pageLabel = usePage().props.pageLabel;
    const pathname = usePage().url;
    const permissions = usePage().props.userPermissions;
    const { isClient, isMasterOnly, posConfigured } = usePosMode();

    const [mobileOpen, setMobileOpen] = useState(false);
    const [isClosing, setIsClosing] = useState(false);

    useEffect(() => {
        const childDiv = document.querySelector(".scrollParent");
        if (childDiv) {
            childDiv.setAttribute("data-custom-attribute", "value");
        }
    }, []);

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

    const NavItem = ({ href, icon: Icon, label, open, selected, onClick, icontype }) => (
        <Link preserveScroll href={href}>
            <ListItem disablePadding sx={{ display: "block" }}>
                <ListItemButton
                    selected={selected}
                    sx={[
                        {
                            minHeight: 48,
                            px: 2.5,
                            "&.Mui-selected": {
                                color: "white",
                                backgroundColor: "#1976d2", // Background color when selected
                                "& .MuiListItemIcon-root": {
                                    // Target the icon within the selected state
                                    color: "white", // Icon color when selected
                                },
                            },
                            "&:hover": {
                                color: "white",
                                backgroundColor: "#5f72f5", // Background color on hover
                                "& .MuiListItemIcon-root": {
                                    color: "white", // Icon color on hover
                                },
                            },
                        },
                        open
                            ? { justifyContent: "initial" }
                            : { justifyContent: "center" },
                    ]}
                    onClick={onClick}
                >
                    <ListItemIcon
                        sx={[
                            {
                                minWidth: 0,
                                justifyContent: "center",
                            },
                            open ? { mr: 3 } : { mr: "auto" },
                        ]}
                    >
                        {icontype && icontype === 'fa' ? (
                            <FontAwesomeIcon icon={Icon} size="xl" />
                        ) : (
                            Icon && <Icon />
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

    const drawer = (
        <>
            <Toolbar sx={{ display: "flex", justifyContent: "center" }}>
                <img
                    src={infoshopLogo}
                    style={{ objectFit: "contain", height: "100%" }}
                ></img>
            </Toolbar>
            <Divider />
            <List>
                <NavItem
                    href="/dashboard"
                    icon={DashboardIcon}
                    label="Dashboard"
                    open={open}
                    selected={isSelected("/dashboard")}
                />

                {canAccess("pos") && (
                    <NavItem
                        href="/pos"
                        icon={PointOfSaleIcon}
                        label="POS"
                        open={open}
                        selected={isSelected("/pos")}
                    />
                )}
                {canSee("products") && (
                    <NavItem
                        href="/products"
                        icon={InventoryIcon}
                        label="Products"
                        open={open}
                        selected={isSelected("/products")}
                    />
                )}

                {canAccess("sales") && (
                    <NavItem
                        href="/sales"
                        icon={PaidIcon}
                        label="Sales"
                        open={open}
                        selected={isSelected("/sales")}
                    />
                )}
                <NavItem
                    href="/reports/dailycash"
                    icon={WorkIcon}
                    label="Cash Drawer"
                    open={open}
                    selected={isSelected("/reports/dailycash")}
                />

                {canSee("customers") && (
                    <NavItem
                        href="/customers"
                        icon={CustomerIcon}
                        label="Customers"
                        open={open}
                        selected={isSelected("/customers")}
                    />
                )}
                {canSee("vendors") && (
                    <NavItem
                        href="/vendors"
                        icon={VendorIcon}
                        label="Suppliers"
                        open={open}
                        selected={isSelected("/vendors")}
                    />
                )}

                {(canAccess("inventory") && modules.includes("Inventory")) && (
                    <NavItem
                        href="/inventory"
                        icon={faBoxesStacked}
                        icontype={'fa'}
                        label="Inventory"
                        open={open}
                        selected={isSelected("/inventory")}
                    />
                )}


                {canSee("collections") && (
                    <NavItem
                        href="/collections"
                        icon={AccountTreeIcon}
                        label="Collections"
                        open={open}
                        selected={isSelected("/collections")}
                    />
                )}

                {canSee("expenses") && (
                    <NavItem
                        href="/expenses"
                        icon={AccountBalanceWalletIcon}
                        label="Expenses"
                        open={open}
                        selected={isSelected("/expenses")}
                    />
                )}

                {canSee("charges") && (
                    <NavItem
                        href="/charges"
                        icon={faPercent}
                        icontype={'fa'}
                        label="Charges/Tax"
                        open={open}
                        selected={isSelected("/charges")}
                    />
                )}

                {canAccess("quotations") && (
                    <NavItem
                        href="/quotations"
                        icon={faFileInvoice}
                        icontype={'fa'}
                        label="Quotations"
                        open={open}
                        selected={isSelected("/quotations")}
                    />
                )}

                {(canAccess("reloads") && modules.includes("Reloads")) && (
                    <NavItem
                        href="/reloads"
                        icon={PhoneForwardedIcon}
                        label="Reloads"
                        open={open}
                        selected={isSelected("/reloads")}
                    />
                )}

                {(canAccess("cheques") && modules.includes("Cheques")) && (
                    <NavItem
                        href="/cheques?status=pending"
                        icon={faMoneyCheck}
                        icontype={'fa'}
                        label="Cheques"
                        open={open}
                        selected={isSelected("/cheques")}
                    />
                )}
                {canAccess("sold-items") && (
                    <NavItem
                        href="/sold-items"
                        icon={ShoppingCartCheckoutIcon}
                        label="Sold Items"
                        open={open}
                        selected={isSelected("/sold-items")}
                    />
                )}
                {canSee("purchases") && (
                    <NavItem
                        href="/purchases"
                        icon={AddShoppingCartIcon}
                        label="Purchases"
                        open={open}
                        selected={isSelected("/purchases")}
                    />
                )}
                {canAccess("payments") && (
                    <NavItem
                        href="/payments/sales"
                        icon={PaymentsIcon}
                        label="Payments"
                        open={open}
                        selected={isSelected("/payments")}
                    />
                )}
                {canAccess("stores") && (
                    <NavItem
                        href="/stores"
                        icon={StoreIcon}
                        label="Stores"
                        open={open}
                        selected={isSelected("/stores")}
                    />
                )}
                {!isClient && canAccess("stores") && (
                    <NavItem
                        href="/clients"
                        icon={DevicesIcon}
                        label="Counters"
                        open={open}
                        selected={isSelected("/clients")}
                    />
                )}
                {canAccess("employees") && (
                    <NavItem
                        href="/employees"
                        icon={BadgeIcon}
                        label="Employees"
                        open={open}
                        selected={isSelected("/employees")}
                    />
                )}
                {canAccess("payroll") && (
                    <NavItem
                        href="/payroll"
                        icon={ReceiptIcon}
                        label="Payroll"
                        open={open}
                        selected={isSelected("/payroll")}
                    />
                )}
                {canAccess("media") && (
                    <NavItem
                        href="/media"
                        icon={PermMediaIcon}
                        label="Media"
                        open={open}
                        selected={isSelected("/media")}
                    />
                )}
                {canSee("settings") && (
                    <NavItem
                        href="/settings"
                        icon={SettingsIcon}
                        label="Settings"
                        open={open}
                        selected={isSelected("/settings")}
                    />
                )}
                <NavItem
                    href="/profile"
                    icon={ManageAccountsIcon}
                    label="Profile"
                    open={open}
                    selected={isSelected("/profile")}
                />
                {(user.user_role === "admin" || user.user_role === "super-admin") && !isMasterOnly("users") && (
                    <>
                        <ListItemButton
                            onClick={handleCollapse}
                            selected={isUserMenuActive}
                            sx={{
                                "&.Mui-selected": {
                                    color: "white",
                                    backgroundColor: "#1976d2",
                                    "& .MuiListItemIcon-root": {
                                        color: "white",
                                    },
                                },
                                "&:hover": {
                                    color: "white",
                                    backgroundColor: "#5f72f5",
                                    "& .MuiListItemIcon-root": {
                                        color: "white",
                                    },
                                },
                            }}
                        >
                            <ListItemIcon>
                                <PeopleIcon />
                            </ListItemIcon>
                            <ListItemText primary="User" />
                            {collapse ? <ExpandLess /> : <ExpandMore />}
                        </ListItemButton>
                        <Collapse in={collapse} timeout="auto" unmountOnExit>
                            <List component="div" disablePadding>
                                <NavItem
                                    href="/users"
                                    icon={null}
                                    label="All"
                                    open={open}
                                    // sx={{ pl: 5 }}
                                    selected={isSelected("/users")}
                                />
                                <NavItem
                                    href="/user/role"
                                    icon={null}
                                    label="User Role"
                                    open={open}
                                    // sx={{ pl: 5 }}
                                    selected={isSelected("/user/role")}
                                />
                            </List>
                        </Collapse>
                    </>
                )}

                {canAccess("activity-log") && (
                    <NavItem
                        href="/activity-log"
                        icon={HistoryIcon}
                        label="Activity Log"
                        open={open}
                        selected={isSelected("/activity-log")}
                    />
                )}

                {isClient && (
                    <NavItem
                        href="/sync"
                        icon={SyncIcon}
                        label="Sync"
                        open={open}
                        selected={isSelected("/sync")}
                    />
                )}

                <NavItem
                    href={"#"}
                    icon={LogoutIcon}
                    label="Logout"
                    open={open}
                    onClick={(e) => {
                        e.preventDefault(); // Prevent default link behavior
                        router.post(document.location.origin + "/logout"); // Call your logout function here
                    }}
                />
            </List>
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
                        },
                    }}
                >
                    {drawer}
                </Drawer>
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
                    classes={{
                        paper: "scrollParent", // Adds class to the child div
                    }}
                >
                    {drawer}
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
