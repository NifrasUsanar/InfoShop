import React, { useEffect, useState } from "react";
import {
    Alert,
    Box,
    Button,
    CircularProgress,
    Dialog,
    Divider,
    IconButton,
    ListItemIcon,
    ListItemText,
    Menu,
    MenuItem,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableRow,
    Tooltip,
    Typography,
} from "@mui/material";
import {
    IconArrowBackUp,
    IconCalendar,
    IconCash,
    IconCircleCheck,
    IconClock,
    IconDots,
    IconPackage,
    IconPencil,
    IconPrinter,
    IconReceipt,
    IconTicket,
    IconTrash,
    IconUser,
    IconWallet,
    IconX,
} from "@tabler/icons-react";
import { Link } from "@inertiajs/react";
import axios from "axios";
import Swal from "sweetalert2";
import dayjs from "dayjs";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";

const panelDivider = "#e7e5e1";

const tableHeadCellSx = {
    py: 1,
    px: 1.5,
    fontSize: 12,
    fontWeight: 600,
    color: "text.secondary",
    backgroundColor: "#ffffff",
    borderBottom: "1px solid #eceef2",
    whiteSpace: "nowrap",
};

const tableCellSx = {
    py: 1.5,
    px: 1.5,
    fontSize: 13,
    borderBottom: "1px solid #eceef2",
};

function SummaryRow({ icon: Icon, iconColor, label, value }) {
    return (
        <Box
            sx={{
                display: "flex",
                alignItems: "center",
                justifyContent: "space-between",
                gap: 1.5,
            }}
        >
            <Box
                sx={{
                    display: "flex",
                    alignItems: "center",
                    gap: 0.75,
                    color: "text.secondary",
                    minWidth: 0,
                }}
            >
                <Icon size={16} stroke={1.85} color={iconColor} />
                <Typography variant="caption" noWrap>
                    {label}
                </Typography>
            </Box>
            <Typography
                variant="body2"
                fontWeight={600}
                sx={{
                    textAlign: "right",
                    fontVariantNumeric: "tabular-nums",
                    overflowWrap: "anywhere",
                }}
            >
                {value || "-"}
            </Typography>
        </Box>
    );
}

function TabButton({ active, onClick, children }) {
    return (
        <Box
            component="button"
            type="button"
            onClick={onClick}
            sx={{
                border: 0,
                cursor: "pointer",
                borderRadius: "8px",
                px: 1.5,
                py: 0.75,
                fontFamily: "inherit",
                fontSize: 12.5,
                fontWeight: 600,
                color: active ? "#111827" : "#64748b",
                backgroundColor: active ? "#ffffff" : "transparent",
                boxShadow: active
                    ? "0 1px 2px rgba(15, 23, 42, 0.08)"
                    : "none",
                "&:hover": {
                    color: "#111827",
                    backgroundColor: active
                        ? "#ffffff"
                        : "rgba(255, 255, 255, 0.55)",
                },
            }}
        >
            {children}
        </Box>
    );
}

export default function ViewDetailsDialog({
    open,
    setOpen,
    selectedTransaction = null,
    type = "sale",
    sale = null,
    onEdit,
    onDelete,
}) {
    const formatCurrency = useCurrencyFormatter();
    const isSale = type === "sale" || type === "sales";
    const [tabValue, setTabValue] = useState(0);
    const [details, setDetails] = useState(null);
    const [items, setItems] = useState([]);
    const [payments, setPayments] = useState([]);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const [reloadKey, setReloadKey] = useState(0);
    const [actionMenuAnchor, setActionMenuAnchor] = useState(null);

    const showActions = Boolean(sale && (onEdit || onDelete));

    const handleClose = () => {
        setActionMenuAnchor(null);
        setOpen(false);
    };

    const handleSaleAction = (action) => {
        setActionMenuAnchor(null);
        handleClose();
        if (action === "edit") onEdit?.(sale);
        if (action === "delete") onDelete?.(sale);
    };

    useEffect(() => {
        if (!open || !selectedTransaction) return;

        let cancelled = false;
        const transactionType =
            type === "sale" || type === "sales" ? "sale" : type;

        setLoading(true);
        setError(null);
        setDetails(null);
        setItems([]);
        setPayments([]);
        setTabValue(0);

        axios
            .post(`/getorderdetails/${transactionType}`, {
                transaction_id: selectedTransaction,
            })
            .then((response) => {
                if (cancelled) return;
                setPayments(response.data.payments ?? []);
                setItems(response.data.items ?? []);
                setDetails(response.data.details ?? null);
            })
            .catch((fetchError) => {
                if (cancelled) return;
                console.error("Error fetching order details:", fetchError);
                setError(
                    fetchError?.response?.data?.message ||
                        "Could not load the order details."
                );
            })
            .finally(() => {
                if (!cancelled) setLoading(false);
            });

        return () => {
            cancelled = true;
        };
    }, [open, selectedTransaction, type, reloadKey]);

    const handleDeletePayment = async (paymentId) => {
        const result = await Swal.fire({
            title: "Remove this payment?",
            showDenyButton: true,
            confirmButtonText: "Remove",
            denyButtonText: "Cancel",
            confirmButtonColor: "#d32f2f",
        });

        if (!result.isConfirmed) return;

        try {
            const response = await axios.post(`/delete-payment/${type}`, {
                transaction_id: paymentId,
            });
            setPayments((previous) =>
                previous.filter((payment) => payment.id !== paymentId)
            );
            Swal.fire({
                title: "Removed",
                text: response.data.message,
                icon: "success",
                showConfirmButton: false,
                timer: 2000,
                timerProgressBar: true,
            });
        } catch (deleteError) {
            console.error("Deletion failed with errors:", deleteError);
            Swal.fire({
                title: "Could not remove payment",
                text:
                    deleteError?.response?.data?.error ||
                    "Please try again.",
                icon: "error",
                showConfirmButton: true,
            });
        }
    };

    const dateLabel = details?.date
        ? dayjs(details.date).format("DD-MM-YYYY")
        : "-";
    const createdLabel = details?.created_at
        ? dayjs(details.created_at).format("DD-MM-YYYY hh:mm A")
        : "-";
    const totalCost = items.reduce(
        (sum, item) =>
            sum +
            (Number(item.quantity) || 0) * (Number(item.unit_cost) || 0),
        0
    );
    const paidTotal = payments.reduce(
        (sum, payment) => sum + (Number(payment.amount) || 0),
        0
    );

    return (
        <Dialog
            fullWidth
            maxWidth="md"
            open={open}
            onClose={handleClose}
            aria-labelledby="view-details-title"
            slotProps={{
                paper: {
                    sx: {
                        borderRadius: "14px",
                        overflow: "hidden",
                        backgroundImage: "none",
                        maxHeight: "92vh",
                    },
                },
            }}
        >
            <Box
                sx={{
                    display: "grid",
                    gridTemplateColumns: {
                        xs: "1fr",
                        sm: "270px minmax(0, 1fr)",
                    },
                    minHeight: { sm: 380 },
                    overflowY: { xs: "auto", sm: "visible" },
                    maxHeight: { xs: "92vh", sm: "none" },
                }}
            >
                {/* Summary panel */}
                <Box
                    sx={{
                        backgroundColor: "#f6f5f2",
                        px: 3,
                        py: 2.75,
                        borderRight: { sm: `1px solid ${panelDivider}` },
                        borderBottom: {
                            xs: `1px solid ${panelDivider}`,
                            sm: "none",
                        },
                        display: "flex",
                        flexDirection: "column",
                    }}
                >
                    <Box>
                        <Box
                            sx={{
                                display: "flex",
                                alignItems: "center",
                                gap: 0.75,
                                color: "text.secondary",
                            }}
                        >
                            <IconReceipt size={16} stroke={1.85} />
                            <Typography variant="caption" fontWeight={600}>
                                Order Details
                            </Typography>
                        </Box>
                        <Typography
                            id="view-details-title"
                            variant="h6"
                            fontWeight={700}
                            sx={{ mt: 0.75, fontSize: "1.05rem", lineHeight: 1.25 }}
                        >
                            {details?.reference ||
                                (isSale ? "Sale details" : "Purchase details")}
                        </Typography>
                    </Box>

                    <Box sx={{ mt: 2.75 }}>
                        <Box
                            sx={{
                                display: "flex",
                                alignItems: "center",
                                gap: 0.75,
                                color: "text.secondary",
                            }}
                        >
                            <IconWallet
                                size={16}
                                stroke={1.85}
                                color="#1976d2"
                            />
                            <Typography variant="caption" fontWeight={600}>
                                Total Amount
                            </Typography>
                        </Box>
                        <Typography
                            variant="h4"
                            fontWeight={800}
                            sx={{
                                mt: 0.25,
                                letterSpacing: "-0.02em",
                                fontVariantNumeric: "tabular-nums",
                            }}
                        >
                            {formatCurrency(details?.total_amount ?? 0, false)}
                        </Typography>
                        {details?.status && (
                            <Box
                                sx={{
                                    display: "flex",
                                    alignItems: "center",
                                    gap: 0.5,
                                    mt: 0.75,
                                    color: "primary.main",
                                }}
                            >
                                <IconCircleCheck size={16} stroke={1.95} />
                                <Typography
                                    variant="caption"
                                    fontWeight={600}
                                    sx={{ textTransform: "capitalize" }}
                                >
                                    {details.status}
                                </Typography>
                            </Box>
                        )}
                    </Box>

                    <Divider sx={{ my: 2.25, borderColor: panelDivider }} />

                    <Box
                        sx={{
                            display: "flex",
                            flexDirection: "column",
                            gap: 1.25,
                        }}
                    >
                        <SummaryRow
                            icon={IconUser}
                            iconColor="#db2777"
                            label="Contact"
                            value={details?.contact_name}
                        />
                        <SummaryRow
                            icon={IconCalendar}
                            iconColor="#0e7490"
                            label="Date"
                            value={dateLabel}
                        />
                        <SummaryRow
                            icon={IconTicket}
                            iconColor="#b45309"
                            label="Discount"
                            value={formatCurrency(details?.discount ?? 0, false)}
                        />
                        <SummaryRow
                            icon={IconClock}
                            iconColor="#7c3aed"
                            label="Created"
                            value={createdLabel}
                        />
                    </Box>

                    <Box sx={{ mt: "auto", pt: 2.25 }}>
                        <Divider sx={{ mb: 1.75, borderColor: panelDivider }} />
                        <Box
                            sx={{
                                display: "flex",
                                flexDirection: "column",
                                gap: 1,
                            }}
                        >
                            <SummaryRow
                                icon={IconPackage}
                                iconColor="#475569"
                                label="Total Cost"
                                value={formatCurrency(totalCost, false)}
                            />
                            <SummaryRow
                                icon={IconCash}
                                iconColor="#15803d"
                                label="Paid"
                                value={formatCurrency(paidTotal, false)}
                            />
                        </Box>
                    </Box>
                </Box>

                {/* Detail panel */}
                <Box
                    sx={{
                        display: "flex",
                        flexDirection: "column",
                        minWidth: 0,
                        backgroundColor: "#ffffff",
                    }}
                >
                    <Box
                        sx={{
                            display: "flex",
                            alignItems: "center",
                            justifyContent: "space-between",
                            gap: 1,
                            px: { xs: 2, sm: 2.5 },
                            py: 1.5,
                            borderBottom: "1px solid #eceef2",
                            flexShrink: 0,
                        }}
                    >
                        <Box
                            sx={{
                                display: "inline-flex",
                                alignItems: "center",
                                gap: "2px",
                                p: "3px",
                                borderRadius: "10px",
                                backgroundColor: "#f3f4f6",
                            }}
                        >
                            <TabButton
                                active={tabValue === 0}
                                onClick={() => setTabValue(0)}
                            >
                                Items
                            </TabButton>
                            <TabButton
                                active={tabValue === 1}
                                onClick={() => setTabValue(1)}
                            >
                                Payments
                            </TabButton>
                        </Box>
                        <IconButton
                            aria-label="Close details"
                            onClick={handleClose}
                            size="small"
                            sx={{ color: "text.secondary" }}
                        >
                            <IconX size={20} stroke={1.75} />
                        </IconButton>
                    </Box>

                    <Box
                        sx={{
                            flex: 1,
                            px: { xs: 2, sm: 2.5 },
                            py: 1.25,
                            overflowX: "auto",
                        }}
                    >
                        {loading ? (
                            <Box
                                role="status"
                                aria-label="Loading details"
                                sx={{
                                    display: "flex",
                                    justifyContent: "center",
                                    py: 6,
                                }}
                            >
                                <CircularProgress size={24} />
                            </Box>
                        ) : error ? (
                            <Alert
                                severity="error"
                                sx={{ mt: 1 }}
                                action={
                                    <Button
                                        color="inherit"
                                        size="small"
                                        onClick={() =>
                                            setReloadKey((key) => key + 1)
                                        }
                                        sx={{ textTransform: "none" }}
                                    >
                                        Retry
                                    </Button>
                                }
                            >
                                {error}
                            </Alert>
                        ) : tabValue === 0 ? (
                            <Table size="small" sx={{ minWidth: 480 }}>
                                <TableHead>
                                    <TableRow>
                                        <TableCell sx={tableHeadCellSx}>
                                            Name
                                        </TableCell>
                                        <TableCell
                                            align="right"
                                            sx={tableHeadCellSx}
                                        >
                                            Qty
                                        </TableCell>
                                        <TableCell
                                            align="right"
                                            sx={tableHeadCellSx}
                                        >
                                            Price
                                        </TableCell>
                                        <TableCell
                                            align="right"
                                            sx={tableHeadCellSx}
                                        >
                                            Cost
                                        </TableCell>
                                        <TableCell
                                            align="right"
                                            sx={tableHeadCellSx}
                                        >
                                            Discount
                                        </TableCell>
                                    </TableRow>
                                </TableHead>
                                <TableBody>
                                    {items.length === 0 ? (
                                        <TableRow>
                                            <TableCell
                                                colSpan={5}
                                                sx={{
                                                    ...tableCellSx,
                                                    color: "text.secondary",
                                                }}
                                            >
                                                No items recorded.
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        items.map((item, index) => (
                                            <TableRow
                                                key={index}
                                                sx={{
                                                    "&:hover": {
                                                        backgroundColor:
                                                            "grey.50",
                                                    },
                                                }}
                                            >
                                                <TableCell sx={tableCellSx}>
                                                    <Typography
                                                        variant="body2"
                                                        fontWeight={600}
                                                    >
                                                        {item.name}
                                                    </Typography>
                                                    {item.batch_number && (
                                                        <Typography
                                                            variant="caption"
                                                            color="text.secondary"
                                                            sx={{
                                                                display: "block",
                                                                mt: 0.25,
                                                                textTransform:
                                                                    "uppercase",
                                                            }}
                                                        >
                                                            {item.batch_number}
                                                        </Typography>
                                                    )}
                                                </TableCell>
                                                <TableCell
                                                    align="right"
                                                    sx={{
                                                        ...tableCellSx,
                                                        fontVariantNumeric:
                                                            "tabular-nums",
                                                    }}
                                                >
                                                    {item.quantity}
                                                </TableCell>
                                                <TableCell
                                                    align="right"
                                                    sx={{
                                                        ...tableCellSx,
                                                        fontVariantNumeric:
                                                            "tabular-nums",
                                                    }}
                                                >
                                                    {formatCurrency(
                                                        parseFloat(
                                                            item.unit_price
                                                        ) || 0,
                                                        false
                                                    )}
                                                </TableCell>
                                                <TableCell
                                                    align="right"
                                                    sx={{
                                                        ...tableCellSx,
                                                        fontVariantNumeric:
                                                            "tabular-nums",
                                                    }}
                                                >
                                                    {formatCurrency(
                                                        parseFloat(
                                                            item.unit_cost
                                                        ) || 0,
                                                        false
                                                    )}
                                                </TableCell>
                                                <TableCell
                                                    align="right"
                                                    sx={{
                                                        ...tableCellSx,
                                                        fontVariantNumeric:
                                                            "tabular-nums",
                                                    }}
                                                >
                                                    {formatCurrency(
                                                        parseFloat(
                                                            item.discount
                                                        ) || 0,
                                                        false
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))
                                    )}
                                </TableBody>
                            </Table>
                        ) : (
                            <Table size="small" sx={{ minWidth: 420 }}>
                                <TableHead>
                                    <TableRow>
                                        <TableCell sx={tableHeadCellSx}>
                                            Method
                                        </TableCell>
                                        <TableCell
                                            align="right"
                                            sx={tableHeadCellSx}
                                        >
                                            Amount
                                        </TableCell>
                                        <TableCell sx={tableHeadCellSx}>
                                            Date
                                        </TableCell>
                                        <TableCell
                                            align="right"
                                            sx={tableHeadCellSx}
                                        >
                                            Action
                                        </TableCell>
                                    </TableRow>
                                </TableHead>
                                <TableBody>
                                    {payments.length === 0 ? (
                                        <TableRow>
                                            <TableCell
                                                colSpan={4}
                                                sx={{
                                                    ...tableCellSx,
                                                    color: "text.secondary",
                                                }}
                                            >
                                                No payments recorded.
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        payments.map((payment, index) => {
                                            const amount = Number(payment.amount);
                                            const isCredit =
                                                payment.payment_method_behavior === "credit" ||
                                                payment.payment_method === "Credit";
                                            const methodLabel =
                                                payment.payment_method_label ||
                                                payment.payment_method;
                                            const refund = amount < 0;
                                            const canDelete =
                                                !payment.parent_id && !isCredit;

                                            return (
                                                <TableRow
                                                    key={payment.id ?? index}
                                                    sx={{
                                                        "&:hover": {
                                                            backgroundColor:
                                                                "grey.50",
                                                        },
                                                    }}
                                                >
                                                    <TableCell
                                                        sx={{
                                                            ...tableCellSx,
                                                            fontWeight: 600,
                                                        }}
                                                    >
                                                        {refund
                                                            ? `${methodLabel} Refund`
                                                            : methodLabel}
                                                        {payment.reference ? (
                                                            <span className="ml-1 text-xs font-normal text-gray-500">
                                                                ({payment.reference})
                                                            </span>
                                                        ) : null}
                                                    </TableCell>
                                                    <TableCell
                                                        align="right"
                                                        sx={{
                                                            ...tableCellSx,
                                                            fontVariantNumeric:
                                                                "tabular-nums",
                                                            color: refund
                                                                ? "error.main"
                                                                : "text.primary",
                                                        }}
                                                    >
                                                        {isCredit
                                                            ? `- ${formatCurrency(
                                                                  Math.abs(amount),
                                                                  false
                                                              )}`
                                                            : formatCurrency(
                                                                  amount,
                                                                  false
                                                              )}
                                                    </TableCell>
                                                    <TableCell sx={tableCellSx}>
                                                        {payment.transaction_date || "-"}
                                                    </TableCell>
                                                    <TableCell
                                                        align="right"
                                                        sx={tableCellSx}
                                                    >
                                                        {canDelete && (
                                                            <Tooltip title="Remove payment">
                                                                <IconButton
                                                                    size="small"
                                                                    aria-label="Remove payment"
                                                                    onClick={() =>
                                                                        handleDeletePayment(
                                                                            payment.id
                                                                        )
                                                                    }
                                                                    sx={{
                                                                        color: "text.secondary",
                                                                        "&:hover": {
                                                                            color: "error.main",
                                                                        },
                                                                    }}
                                                                >
                                                                    <IconTrash
                                                                        size={17}
                                                                        stroke={1.75}
                                                                    />
                                                                </IconButton>
                                                            </Tooltip>
                                                        )}
                                                    </TableCell>
                                                </TableRow>
                                            );
                                        })
                                    )}
                                </TableBody>
                            </Table>
                        )}
                    </Box>

                    <Box
                        sx={{
                            display: "flex",
                            alignItems: "center",
                            justifyContent: "space-between",
                            gap: 1,
                            px: { xs: 2, sm: 2.5 },
                            py: 1.5,
                            borderTop: "1px solid #eceef2",
                            flexShrink: 0,
                        }}
                    >
                        <Typography variant="caption" color="text.secondary">
                            {tabValue === 0
                                ? `${items.length} line ${
                                      items.length === 1 ? "item" : "items"
                                  }`
                                : `${payments.length} ${
                                      payments.length === 1
                                          ? "payment"
                                          : "payments"
                                  }`}
                        </Typography>
                        <Box sx={{ display: "flex", alignItems: "center", gap: 1 }}>
                            {showActions && (
                                <>
                                    <Button
                                        variant="outlined"
                                        size="small"
                                        startIcon={<IconDots size={17} stroke={1.9} />}
                                        onClick={(event) =>
                                            setActionMenuAnchor(event.currentTarget)
                                        }
                                        sx={{
                                            textTransform: "none",
                                            fontWeight: 600,
                                            color: "text.primary",
                                            borderColor: "#d9dde5",
                                            borderRadius: "8px",
                                            px: 1.5,
                                            py: 0.75,
                                            "&:hover": {
                                                borderColor: "#b8c0cc",
                                                backgroundColor: "#f8fafc",
                                            },
                                        }}
                                    >
                                        Actions
                                    </Button>
                                    <Menu
                                        anchorEl={actionMenuAnchor}
                                        open={Boolean(actionMenuAnchor)}
                                        onClose={() => setActionMenuAnchor(null)}
                                        anchorOrigin={{
                                            vertical: "top",
                                            horizontal: "right",
                                        }}
                                        transformOrigin={{
                                            vertical: "bottom",
                                            horizontal: "right",
                                        }}
                                        sx={{
                                            zIndex: (theme) =>
                                                theme.zIndex.modal + 1,
                                        }}
                                    >
                                        <MenuItem
                                            component={Link}
                                            href={`/receipt/${sale.id}`}
                                            onClick={handleClose}
                                        >
                                            <ListItemIcon>
                                                <IconPrinter
                                                    size={18}
                                                    stroke={1.8}
                                                    color="#1976d2"
                                                />
                                            </ListItemIcon>
                                            <ListItemText>Print Receipt</ListItemText>
                                        </MenuItem>
                                        <MenuItem
                                            component={Link}
                                            href={`/receipt-new/${sale.id}`}
                                            onClick={handleClose}
                                        >
                                            <ListItemIcon>
                                                <IconPrinter
                                                    size={18}
                                                    stroke={1.8}
                                                    color="#2e7d32"
                                                />
                                            </ListItemIcon>
                                            <ListItemText>
                                                Print New Receipt
                                            </ListItemText>
                                        </MenuItem>
                                        <MenuItem
                                            component={Link}
                                            href={`/pos/${sale.id}/return`}
                                            onClick={handleClose}
                                            disabled={sale.sale_type === "return"}
                                        >
                                            <ListItemIcon>
                                                <IconArrowBackUp
                                                    size={18}
                                                    stroke={1.8}
                                                    color="#0288d1"
                                                />
                                            </ListItemIcon>
                                            <ListItemText>Return Sale</ListItemText>
                                        </MenuItem>
                                        <MenuItem
                                            onClick={() => handleSaleAction("edit")}
                                        >
                                            <ListItemIcon>
                                                <IconPencil
                                                    size={18}
                                                    stroke={1.8}
                                                    color="#ed6c02"
                                                />
                                            </ListItemIcon>
                                            <ListItemText>Edit Sale</ListItemText>
                                        </MenuItem>
                                        <MenuItem
                                            onClick={() => handleSaleAction("delete")}
                                            sx={{ color: "error.main" }}
                                        >
                                            <ListItemIcon sx={{ color: "error.main" }}>
                                                <IconTrash size={18} stroke={1.8} />
                                            </ListItemIcon>
                                            <ListItemText>Delete Sale</ListItemText>
                                        </MenuItem>
                                    </Menu>
                                </>
                            )}
                            <Button
                                variant="outlined"
                                onClick={handleClose}
                                sx={{
                                    textTransform: "none",
                                    fontWeight: 600,
                                    color: "text.primary",
                                    borderColor: "#d9dde5",
                                    borderRadius: "8px",
                                    px: 2,
                                    py: 0.75,
                                    "&:hover": {
                                        borderColor: "#b8c0cc",
                                        backgroundColor: "#f8fafc",
                                    },
                                }}
                            >
                                Close
                            </Button>
                        </Box>
                    </Box>
                </Box>
            </Box>
        </Dialog>
    );
}
