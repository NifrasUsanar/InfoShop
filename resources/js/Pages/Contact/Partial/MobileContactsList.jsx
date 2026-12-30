import React, { useState } from 'react';
import { IconButton, Tooltip, Dialog, DialogTitle, DialogContent, DialogActions, Button, Menu, MenuItem, ListItemIcon, ListItemText } from '@mui/material';
import { ClipboardClock, PrinterIcon, ReceiptText, ShoppingCart } from 'lucide-react';
import DeleteIcon from '@mui/icons-material/HighlightOff';
import MoreVertIcon from '@mui/icons-material/MoreVert';
import { Link } from '@inertiajs/react';
import Catalog from '@/Pages/CatalogPOS/Catalog';
import { useCurrencyFormatter } from '@/lib/currencyFormatter';
import { balanceMeaning } from '@/lib/contactBalance';

const MobileContactsList = ({ contacts, handleContactEdit, handleDelete }) => {
    const [dialog, setDialog] = useState({ open: false, id: null });
    const [menuAnchor, setMenuAnchor] = useState(null);
    const [menuContact, setMenuContact] = useState(null);
    const formatCurrency = useCurrencyFormatter();

    const openDialog = (type, id = null) => setDialog({ open: true, type, id });
    const closeDialog = () => setDialog({ open: false, id: null });

    const openMenu = (anchor, contact) => {
        setMenuAnchor(anchor);
        setMenuContact(contact);
    };
    const closeMenu = () => {
        setMenuAnchor(null);
        setMenuContact(null);
    };

    return (
        <>
            <ul className="faded-bottom no-scrollbar grid gap-2 overflow-auto pt-1 pb-1 w-full">
                {contacts.map((contact) => (
                    <li className="p-3 w-full shadow-sm" key={contact.id}>
                        <div className="flex justify-between items-center">
                            <div
                                className="uppercase tracking-wide text-sm text-blue-900 font-semibold"
                                onClick={() => handleContactEdit(contact, 'contact_edit')}
                            >
                                {contact.name}
                            </div>                            <div className="flex ml-2">
                                <Tooltip title="Options">
                                    <IconButton
                                        color="primary"
                                        aria-label="Contact actions"
                                        onClick={(event) => openMenu(event.currentTarget, contact)}
                                    >
                                        <MoreVertIcon />
                                    </IconButton>
                                </Tooltip>
                            </div>
                        </div>

                        <div className="mt-2 grid grid-cols-2 gap-4">
                            <div onClick={() => handleContactEdit(contact, 'add_payment')}>
                                <div className="text-gray-500 text-sm">Balance</div>
                                <div className="text-gray-700 text-sm font-bold">
                                    {formatCurrency(contact.balance)}
                                </div>
                                <div className="text-xs text-gray-500">
                                    {balanceMeaning(contact.type, contact.balance)}
                                </div>
                            </div>
                            <div>
                                <div className="text-gray-500 text-sm">Phone</div>
                                <div className="text-gray-700 text-sm font-bold">{contact.phone ?? '-'}</div>
                            </div>
                        </div>
                    </li>
                ))}
            </ul>

            <Menu anchorEl={menuAnchor} open={Boolean(menuAnchor)} onClose={closeMenu}>
                {menuContact && [
                    <MenuItem
                        key="report"
                        component={Link}
                        href={`/reports/${menuContact.id}/${menuContact.type}`}
                        onClick={closeMenu}
                    >
                        <ListItemIcon><PrinterIcon size={18} style={{ color: '#1976d2' }} /></ListItemIcon>
                        <ListItemText>Report</ListItemText>
                    </MenuItem>,
                    menuContact.type === 'customer' ? (
                        <MenuItem
                            key="pending-receipt"
                            component={Link}
                            href={`/pending-sales-receipt/${menuContact.id}`}
                            onClick={closeMenu}
                        >
                            <ListItemIcon><ClipboardClock size={18} style={{ color: '#ed6c02' }} /></ListItemIcon>
                            <ListItemText>Pending Receipt</ListItemText>
                        </MenuItem>
                    ) : null,
                    menuContact.type === 'customer' ? (
                        <MenuItem
                            key="pending-sales"
                            component={Link}
                            href={`/sales/?pending-sales-receipt=${menuContact.id}`}
                            onClick={closeMenu}
                        >
                            <ListItemIcon><ReceiptText size={18} style={{ color: '#0288d1' }} /></ListItemIcon>
                            <ListItemText>Pending Sales</ListItemText>
                        </MenuItem>
                    ) : null,
                    <MenuItem
                        key="delete"
                        onClick={() => {
                            const contact = menuContact;
                            closeMenu();
                            handleDelete(contact.id, contact.name);
                        }}
                        sx={{ color: 'error.main' }}
                    >
                        <ListItemIcon sx={{ color: 'error.main' }}><DeleteIcon sx={{ fontSize: 22, color: 'error.main' }} /></ListItemIcon>
                        <ListItemText>Delete</ListItemText>
                    </MenuItem>,
                ]}
            </Menu>
        </>
    );
};

export default MobileContactsList;
