import React, { useContext, useEffect, useState } from "react";
import Button from "@mui/material/Button";
import {
    IconCreditCard,
    IconDotsVertical,
    IconFolder,
    IconHandStop,
    IconReceipt,
    IconShoppingCart,
    IconTrash,
} from "@tabler/icons-react";
import Grid from "@mui/material/Grid";

import Menu from '@mui/material/Menu';
import MenuItem from '@mui/material/MenuItem';
import Divider from '@mui/material/Divider';
import { useTheme, useMediaQuery } from '@mui/material';
import { styled, alpha } from '@mui/material/styles';

import { useSales as useCart } from "@/Context/SalesContext";
import { SharedContext } from "@/Context/SharedContext";
import useHoverMenu from "@/hooks/useHoverMenu";
import { usePage, Link } from "@inertiajs/react";

import HeldItemsModal from "./HeldItemsModal";
import PaymentsCheckoutDialog from "@/Components/PaymentsCheckoutDialog";
import QuotationDialog from "./QuotationDialog";
import CashCheckoutDialog from "./CashCheckoutDialog";
import SaleTemplateDialog from "../SaleTemplate/SaleTemplateDialog";

import Swal from "sweetalert2";
import { hasOpenDialog, isPosShortcut, POS_SHORTCUTS } from "../posShortcuts";

const StyledMenu = styled((props) => (
    <Menu
        elevation={0}
        anchorOrigin={{
            vertical: 'bottom',
            horizontal: 'right',
        }}
        transformOrigin={{
            vertical: 'top',
            horizontal: 'right',
        }}
        {...props}
    />
))(({ theme }) => ({
    '& .MuiPaper-root': {
        borderRadius: 6,
        marginTop: theme.spacing(1),
        minWidth: 180,
        [theme.breakpoints.down('sm')]: {
            width: "100%",
        },
        color: 'rgb(55, 65, 81)',
        boxShadow:
            'rgb(255, 255, 255) 0px 0px 0px 0px, rgba(0, 0, 0, 0.05) 0px 0px 0px 1px, rgba(0, 0, 0, 0.1) 0px 10px 15px -3px, rgba(0, 0, 0, 0.05) 0px 4px 6px -2px',
        '& .MuiMenu-list': {
            padding: '4px 0',
        },
        '& .MuiMenuItem-root': {
            gap: theme.spacing(1.5),
            '& svg': {
                flexShrink: 0,
                color: theme.palette.text.secondary,
            },
            '&:active': {
                backgroundColor: alpha(
                    theme.palette.primary.main,
                    theme.palette.action.selectedOpacity,
                ),
            },
        },
        ...theme.applyStyles('dark', {
            color: theme.palette.grey[300],
        }),
    },
}));

export default function CartFooter() {
    const return_sale = usePage().props.return_sale;
    const edit_sale = usePage().props.edit_sale;

    const { cartState, holdCart, emptyCart } = useCart();
    const { selectedCustomer, saleDate, saleTime } = useContext(SharedContext);
    const [heldModalOpen, setHeldModalOpen] = useState(false);
    const [paymentsModalOpen, setPaymentsModalOpen] = useState(false);
    const [quotationModalOpen, setQuotationModalOpen] = useState(false);
    const [saleTemplateModalOpen, setSaleTemplateModalOpen] = useState(false);

    const theme = useTheme();
    const isMobile = useMediaQuery(theme.breakpoints.down('sm'));

    const moreMenu = useHoverMenu();
    const open = moreMenu.open;
    const handleClick = (event) => {
        moreMenu.openOnClick(event.currentTarget);
    };
    const handleHoverOpen = (event) => {
        moreMenu.openOnHover(event.currentTarget);
    };
    const handleClose = moreMenu.close;

    useEffect(() => {
        const handleShortcut = (event) => {
            if (!isPosShortcut(event, POS_SHORTCUTS.payments)) return;
            event.preventDefault();
            if (
                cartState.length === 0 ||
                selectedCustomer === null ||
                !saleDate ||
                paymentsModalOpen ||
                hasOpenDialog()
            ) {
                return;
            }
            setPaymentsModalOpen(true);
        };

        window.addEventListener('keydown', handleShortcut);
        return () => window.removeEventListener('keydown', handleShortcut);
    }, [cartState.length, selectedCustomer, saleDate, paymentsModalOpen]);

    const onCartHold = () => {
        handleClose();
        Swal.fire({
            title: "Do you want to hold this cart?",
            input: "text",
            inputLabel: "Note (optional)",
            inputPlaceholder: "Customer name, table or reminder",
            showDenyButton: true,
            confirmButtonText: "YES",
            denyButtonText: `NO`,
        }).then(async (result) => {
            if (result.isConfirmed) {
                try {
                    await holdCart({
                        contact_id: selectedCustomer?.id ?? null,
                        note: result.value || null,
                    });
                    Swal.fire({
                        title: "Cart held",
                        icon: "success",
                        showConfirmButton: false,
                        timer: 1500,
                    });
                } catch (error) {
                    Swal.fire({
                        title: "Could not hold cart",
                        text: error?.response?.data?.message || "Please try again.",
                        icon: "error",
                    });
                }
            }
        });
    };

    const onCartEmpty = () => {
        Swal.fire({
            title: "Do you want to clear this cart?",
            showDenyButton: true,
            confirmButtonText: "YES",
            denyButtonText: `NO`,
        }).then((result) => {
            if (result.isConfirmed) {
                emptyCart();
            }
        });
    };

    return (
        <div className={'w-full pb-2'}>
            <Grid
                container
                spacing={1}
                size={12}
            >
                {!isMobile && (
                    <Grid size={{ xs: 6, sm: 3 }}>
                        <Button
                            variant="contained"
                            color="error"
                            endIcon={<IconTrash size={18} stroke={1.8} />}
                            disabled={
                                cartState.length === 0 || selectedCustomer === null
                            }
                            onClick={onCartEmpty}
                            size="large"
                            fullWidth
                        >
                            EMPTY
                        </Button>
                    </Grid>
                )}

                <Grid size={{ xs: 12, sm: 3 }}>
                    <Button
                        id="demo-customized-button"
                        aria-controls={open ? 'demo-customized-menu' : undefined}
                        aria-haspopup="true"
                        aria-expanded={open ? 'true' : undefined}
                        variant="contained"
                        size="large"
                        fullWidth
                        disableElevation
                        onClick={handleClick}
                        onMouseEnter={handleHoverOpen}
                        onMouseLeave={moreMenu.scheduleClose}
                        endIcon={<IconDotsVertical size={18} stroke={1.8} />}
                        sx={{
                            bgcolor: "#1A2027",
                            '&:hover': {
                                bgcolor: "#2A3346",
                            },
                        }}
                    >
                        {isMobile ? "Actions" : "More"}
                    </Button>
                    <StyledMenu
                        id="demo-customized-menu"
                        anchorEl={moreMenu.anchorEl}
                        open={open}
                        onClose={handleClose}
                        disableScrollLock
                        disableAutoFocusItem={moreMenu.openedByHover}
                        slotProps={{
                            ...moreMenu.slotProps,
                            list: {
                                'aria-labelledby': 'demo-customized-button',
                            },
                        }}
                    >

                        {isMobile ? (
                            <div>
                                <MenuItem
                                    disableRipple
                                    disabled={cartState.length === 0 || selectedCustomer === null || return_sale}
                                    onClick={onCartEmpty}
                                >
                                    <IconTrash size={18} stroke={1.8} />
                                    EMPTY
                                </MenuItem>
                                <MenuItem
                                    disableRipple
                                    disabled={cartState.length === 0}
                                    onClick={() => {
                                        setPaymentsModalOpen(true);
                                        handleClose();
                                    }}
                                >
                                    <IconCreditCard size={18} stroke={1.8} />
                                    {`PAYMENT (${POS_SHORTCUTS.payments})`}
                                </MenuItem>
                            </div>
                        ) : null}

                        <MenuItem disableRipple disabled={
                            cartState.length === 0 || selectedCustomer === null || return_sale
                        } onClick={onCartHold} sx={{ width: '100%' }}>
                            <IconHandStop size={18} stroke={1.8} />
                            HOLD
                        </MenuItem>
                        <MenuItem disableRipple onClick={() => { setHeldModalOpen(true); handleClose(); }} disabled={return_sale}>
                            <IconShoppingCart size={18} stroke={1.8} />
                            HOLD ITEMS
                        </MenuItem>
                        <Divider sx={{ my: 0.5 }} />
                        <MenuItem disabled={cartState.length === 0} onClick={() => { setSaleTemplateModalOpen(true); handleClose(); }}>
                            <IconFolder size={18} stroke={1.8} />
                            GROUP ITEMS
                        </MenuItem>
                        <Divider sx={{ my: 0.5 }} />
                        {/* <Link href={`/receipt/1`} style={{ textDecoration: 'none', color: 'inherit' }}>
                            <MenuItem>
                                <PrintIcon />
                                PRINT
                            </MenuItem>
                        </Link> */}
                        <MenuItem onClick={() => setQuotationModalOpen(true)} disableRipple disabled={selectedCustomer?.id === 1 || cartState.length === 0 || selectedCustomer === null}
                        >
                            <IconReceipt size={18} stroke={1.8} />
                            QUOTATION
                        </MenuItem>
                    </StyledMenu>
                </Grid>

                {/* Show only for desktop, hide it for mobile */}
                {!isMobile && (
                    <Grid size={{ xs: 6, sm: 6 }}>
                        <Button
                            variant="contained"
                            endIcon={<IconCreditCard size={18} stroke={1.8} />}
                            disabled={
                                cartState.length === 0 || selectedCustomer === null || !saleDate
                            }
                            onClick={() => setPaymentsModalOpen(true)}
                            aria-keyshortcuts={POS_SHORTCUTS.payments}
                            size="large"
                            fullWidth
                        >
                            {`PAYMENTS (${POS_SHORTCUTS.payments})`}
                        </Button>
                    </Grid>
                )}
            </Grid>

            <Grid container sx={{ mt: 1 }}>
                <CashCheckoutDialog
                    disabled={
                        cartState.length === 0 || selectedCustomer === null || !saleDate
                    }
                />
            </Grid>

            <HeldItemsModal
                modalOpen={heldModalOpen}
                setModalOpen={setHeldModalOpen}
            />
            <PaymentsCheckoutDialog
                useCart={useCart}
                open={paymentsModalOpen}
                setOpen={setPaymentsModalOpen}
                selectedContact={selectedCustomer}
                is_sale={true}
                formData={{ sale_date: saleDate, sale_time: saleTime }}
            />
            <QuotationDialog
                useCart={useCart}
                open={quotationModalOpen}
                setOpen={setQuotationModalOpen}
                selectedContact={selectedCustomer}
            />

            <SaleTemplateDialog open={saleTemplateModalOpen} setOpen={setSaleTemplateModalOpen} />
        </div>
    );
}
