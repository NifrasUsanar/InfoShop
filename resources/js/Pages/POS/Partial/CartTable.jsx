import React, { useContext, useState } from 'react';
import {
    Box,
    ButtonBase,
    IconButton,
    Menu,
    MenuItem,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableHead,
    TableRow,
    Tooltip,
    Typography,
} from '@mui/material';
import { IconDotsVertical, IconTrash } from '@tabler/icons-react';

import QuantityInput from './QuantityInput';
import CartItemModal from './CartItemModal';

import { useSales as useCart } from '@/Context/SalesContext';
import { SharedContext } from '@/Context/SharedContext';
import useHoverMenu from '@/hooks/useHoverMenu';
import { useCurrencyFormatter } from '@/lib/currencyFormatter';

const unitDiscount = (item) => Number(item.discount || 0);
const flatDiscount = (item) => Number(item.flat_discount || 0);

// Same line total SalesContext uses for the cart total.
const lineTotal = (item) =>
    (Number(item.price) - unitDiscount(item)) * Number(item.quantity) - flatDiscount(item);

/**
 * The cart as an invoice-style table for the POS table layout.
 *
 * Mirrors the interactive parts of Partial/CartItem.jsx (the drawer list):
 * name opens CartItemModal, inline QuantityInput, delete, and the per-row
 * ADD FREE ITEMS / DUPLICATE menu.
 */
export default function CartTable() {
    const formatCurrency = useCurrencyFormatter();
    const { cartState, removeFromCart, addToCart } = useCart();
    const { setCartItemModalOpen, setSelectedCartItem, cartItemModalOpen } = useContext(SharedContext);

    // Handle cart item menu
    const [menuItem, setMenuItem] = useState(null);
    const cartMenu = useHoverMenu({
        onClose: () => setMenuItem(null),
    });
    const open = cartMenu.open;

    const handleClick = (event, item) => {
        setMenuItem(item); // store the specific item
        cartMenu.openOnClick(event.currentTarget);
    };

    const handleHoverOpen = (event, item) => {
        setMenuItem(item);
        cartMenu.openOnHover(event.currentTarget);
    };

    const handleClose = cartMenu.close;
    // Handle cart item menu end

    const handleCartMenuClick = (item, type) => {
        if (type === 'free') {
            const freeItem = { ...item, price: 0, cost: 0, add_new_item: true, quantity: 1, is_free: true };
            addToCart(freeItem);
        }
        else if (type === "duplicate") {
            const duplicateItem = { ...item, add_new_item: true };
            addToCart(duplicateItem);
        }
        handleClose()
    };

    // The Discount column only appears when at least one line has a discount
    const showDiscount = cartState.some((item) => unitDiscount(item) > 0 || flatDiscount(item) > 0);

    const openCartItemModal = (item, index) => {
        setSelectedCartItem({ ...item, cart_index: index });
        setCartItemModalOpen(true);
    };

    return (
        <>
            <TableContainer sx={{ flex: 1, minHeight: 0, overflow: 'auto' }}>
                <Table stickyHeader size="small" aria-label="Cart items">
                    <TableHead>
                        <TableRow>
                            <TableCell sx={{ width: 56, fontWeight: 'bold' }}>#</TableCell>
                            <TableCell sx={{ fontWeight: 'bold', minWidth: 220 }}>Item</TableCell>
                            <TableCell align="right" sx={{ fontWeight: 'bold', whiteSpace: 'nowrap' }}>Unit price</TableCell>
                            <TableCell align="center" sx={{ fontWeight: 'bold', width: 120 }}>Qty</TableCell>
                            {showDiscount && (
                                <TableCell align="right" sx={{ fontWeight: 'bold', whiteSpace: 'nowrap' }}>Discount</TableCell>
                            )}
                            <TableCell align="right" sx={{ fontWeight: 'bold', whiteSpace: 'nowrap' }}>Line total</TableCell>
                            <TableCell align="right" sx={{ fontWeight: 'bold', width: 96 }} />
                        </TableRow>
                    </TableHead>
                    <TableBody>
                        {cartState.length === 0 && (
                            <TableRow>
                                <TableCell colSpan={showDiscount ? 7 : 6} sx={{ py: 4, textAlign: 'center', color: 'text.secondary' }}>
                                    Cart is empty - search for a product above to start a sale.
                                </TableCell>
                            </TableRow>
                        )}

                        {cartState.map((item, index) => {
                            const total = lineTotal(item);
                            const isFree = total === 0;
                            const unit = unitDiscount(item);
                            const flat = flatDiscount(item);

                            return (
                                <TableRow key={index} hover>
                                    <TableCell sx={{ color: 'text.secondary' }}>{index + 1}</TableCell>
                                    <TableCell>
                                        <Box sx={{ display: 'flex', alignItems: 'center', flexWrap: 'wrap', gap: 1 }}>
                                            <ButtonBase
                                                component="button"
                                                type="button"
                                                tabIndex={0}
                                                onClick={() => openCartItemModal(item, index)}
                                                aria-haspopup="dialog"
                                                sx={{
                                                    fontWeight: 'bold',
                                                    fontSize: '0.95rem',
                                                    lineHeight: 1.35,
                                                    textAlign: 'left',
                                                    borderRadius: 0.5,
                                                    '&:hover .item-name': { textDecoration: 'underline' },
                                                    '&:focus-visible': {
                                                        outline: '2px solid',
                                                        outlineColor: 'primary.main',
                                                        outlineOffset: 2,
                                                        '& .item-name': { textDecoration: 'underline' },
                                                    },
                                                }}
                                            >
                                                <span className='item-name'>
                                                    {item.name}{item.unit ? ` | ${item.unit}` : ''}
                                                </span>
                                            </ButtonBase>
                                            {isFree && (
                                                <span className='bg-green-700 text-white px-2 py-1 rounded-md'>Free</span>
                                            )}
                                        </Box>
                                    </TableCell>
                                    <TableCell align="right" sx={{ whiteSpace: 'nowrap' }}>
                                        {formatCurrency(item.price, false)}
                                    </TableCell>
                                    <TableCell align="center">
                                        <QuantityInput cartItem={{ ...item, cart_index: index }}></QuantityInput>
                                    </TableCell>
                                    {showDiscount && (
                                        <TableCell align="right" sx={{ whiteSpace: 'nowrap' }}>
                                            {unit > 0 ? formatCurrency(unit, false) : '-'}
                                            {flat > 0 && (
                                                <Typography component="div" variant="caption" color="text.secondary">
                                                    flat {formatCurrency(flat, false)}
                                                </Typography>
                                            )}
                                        </TableCell>
                                    )}
                                    <TableCell align="right" sx={{ whiteSpace: 'nowrap' }}>
                                        <b>{formatCurrency(total, false)}</b>
                                    </TableCell>
                                    <TableCell align="right" sx={{ whiteSpace: 'nowrap' }}>
                                        <Tooltip title="Delete">
                                            <IconButton
                                                aria-label={`Delete ${item.name}`}
                                                color='error'
                                                size="small"
                                                onClick={() => removeFromCart(index)}
                                            >
                                                <IconTrash size={18} stroke={1.8} />
                                            </IconButton>
                                        </Tooltip>
                                        <Tooltip title="More actions">
                                            <IconButton
                                                aria-label={`More actions for ${item.name}`}
                                                size="small"
                                                aria-haspopup="true"
                                                aria-controls="cart-table-menu"
                                                aria-expanded={open && menuItem === item ? 'true' : undefined}
                                                onClick={(e) => handleClick(e, item)}
                                                onMouseEnter={(e) => handleHoverOpen(e, item)}
                                                onMouseLeave={cartMenu.scheduleClose}
                                            >
                                                <IconDotsVertical size={18} stroke={1.8} />
                                            </IconButton>
                                        </Tooltip>
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            </TableContainer>

            <Menu
                id="cart-table-menu"
                anchorEl={cartMenu.anchorEl}
                open={cartMenu.open}
                onClose={handleClose}
                disableScrollLock
                disableAutoFocusItem={cartMenu.openedByHover}
                slotProps={cartMenu.slotProps}
            >
                <MenuItem onClick={() => handleCartMenuClick(menuItem, 'free')}>
                    ADD FREE COPY{menuItem ? ` OF ${menuItem.name}` : ''}
                </MenuItem>
                <MenuItem onClick={() => handleCartMenuClick(menuItem, 'duplicate')}>
                    DUPLICATE{menuItem ? ` ${menuItem.name}` : ''}
                </MenuItem>
            </Menu>

            {cartItemModalOpen && <CartItemModal />}
        </>
    );
}
