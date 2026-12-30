import React from "react";
import {
    Box,
    Divider,
    Paper,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableRow,
    Typography,
} from "@mui/material";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";

const SAMPLE_ITEMS = [
    { name: "Sample Product A", qty: 2, price: 450, total: 900 },
    { name: "Sample Product B", qty: 1, price: 250, total: 250 },
];

/**
 * Live preview of the receipt, fed by the unsaved Receipt settings form.
 * Mirrors the layout/style values used by Sale/ReceiptDisplay.jsx.
 */
export default function ReceiptSettingsPreview({ settings }) {
    const formatCurrency = useCurrencyFormatter();

    const fontFamily = settings.sale_print_font || "Arial, sans-serif";
    const paddingLeft = Number.parseFloat(settings.sale_print_padding_left) || 0;
    const paddingRight = Number.parseFloat(settings.sale_print_padding_right) || 0;
    const showShopName = !(
        settings.show_receipt_shop_name !== undefined &&
        settings.show_receipt_shop_name !== null &&
        settings.show_receipt_shop_name !== "" &&
        Number(settings.show_receipt_shop_name) !== 1
    );
    const shopName = settings.shop_name || "Your shop name";
    const receiptNote = settings.sale_receipt_note || "";
    const secondNote = settings.sale_receipt_second_note || "";

    const logo = settings.shop_logo
        ? settings.shop_logo.startsWith("data:")
            ? settings.shop_logo
            : `${window.location.origin}/${settings.shop_logo}`
        : null;

    const total = SAMPLE_ITEMS.reduce((sum, item) => sum + item.total, 0);
    const paid = 1200;
    const balance = paid - total;

    const cellSx = {
        border: "none",
        py: 0.25,
        px: 0,
        fontFamily,
        fontSize: 12,
        color: "black",
        whiteSpace: "nowrap",
    };
    const headerSx = { ...cellSx, fontWeight: 700 };
    const summaryLabelSx = { ...cellSx, fontWeight: 700, textAlign: "right" };
    const summaryValueSx = { ...cellSx, fontWeight: 700, textAlign: "right" };
    const noteStyle = { fontFamily, fontSize: 11, fontWeight: 700, color: "black" };

    return (
        <Box sx={{ position: { md: "sticky" }, top: 16 }}>
            <Paper elevation={2} sx={{ p: 2 }}>
                <Typography variant="subtitle2" sx={{ fontWeight: 600 }}>
                    Live preview
                </Typography>
                <Typography
                    variant="caption"
                    color="text.secondary"
                    sx={{ display: "block", mb: 1.5 }}
                >
                    Sample sale — updates as you edit. Actual values come from
                    the saved settings.
                </Typography>

                <Box
                    sx={{
                        bgcolor: "grey.100",
                        borderRadius: 1,
                        p: { xs: 1, sm: 1.5 },
                        overflowX: "auto",
                    }}
                >
                    <Paper
                        elevation={0}
                        sx={{
                            width: 340,
                            maxWidth: "100%",
                            mx: "auto",
                            p: 2,
                            textAlign: "center",
                            color: "black",
                        }}
                    >
                        <Box
                            style={{
                                paddingLeft: `${paddingLeft}px`,
                                paddingRight: `${paddingRight}px`,
                                fontFamily,
                            }}
                        >
                            {logo ? (
                                <Box
                                    component="img"
                                    src={logo}
                                    alt="Shop logo"
                                    sx={{
                                        display: "block",
                                        mx: "auto",
                                        width: 84,
                                        maxHeight: 84,
                                        objectFit: "contain",
                                        mb: 0.5,
                                    }}
                                />
                            ) : null}

                            {showShopName && (
                                <Typography
                                    sx={{
                                        fontFamily,
                                        fontSize: 16,
                                        fontWeight: 700,
                                        lineHeight: 1.25,
                                    }}
                                >
                                    {shopName}
                                </Typography>
                            )}

                            <Typography
                                sx={{
                                    fontFamily,
                                    fontSize: 11,
                                    lineHeight: 1.35,
                                    wordBreak: "break-word",
                                }}
                            >
                                123 Main Street, City
                                <br />
                                +94 77 123 4567
                            </Typography>
                        </Box>

                        <Divider
                            sx={{
                                borderBottom: "1px dashed",
                                borderColor: "black",
                                my: 1.25,
                            }}
                        />

                        <Box sx={{ textAlign: "left", fontFamily }}>
                            <Typography
                                sx={{
                                    fontFamily,
                                    fontSize: 11,
                                    fontWeight: 700,
                                }}
                            >
                                Receipt No: INV-0001
                            </Typography>
                            <Typography
                                sx={{
                                    fontFamily,
                                    fontSize: 11,
                                    fontWeight: 700,
                                }}
                            >
                                Date: 30-Dec-2026, 3:45 PM By: Cashier
                            </Typography>
                            <Typography
                                sx={{
                                    fontFamily,
                                    fontSize: 11,
                                    fontWeight: 700,
                                }}
                            >
                                Customer: Walk-in Customer
                            </Typography>
                        </Box>

                        <Divider
                            sx={{
                                borderBottom: "1px dashed",
                                borderColor: "black",
                                my: 1.25,
                            }}
                        />

                        <Table size="small" sx={{ tableLayout: "fixed" }}>
                            <TableHead>
                                <TableRow>
                                    <TableCell sx={headerSx}>Item</TableCell>
                                    <TableCell sx={headerSx} align="right">
                                        Qty
                                    </TableCell>
                                    <TableCell sx={headerSx} align="right">
                                        Price
                                    </TableCell>
                                    <TableCell sx={headerSx} align="right">
                                        Total
                                    </TableCell>
                                </TableRow>
                            </TableHead>
                            <TableBody>
                                {SAMPLE_ITEMS.map((item) => (
                                    <TableRow key={item.name}>
                                        <TableCell
                                            sx={{
                                                ...cellSx,
                                                whiteSpace: "normal",
                                                wordBreak: "break-word",
                                                fontWeight: 700,
                                            }}
                                        >
                                            {item.name}
                                        </TableCell>
                                        <TableCell sx={cellSx} align="right">
                                            {item.qty}
                                        </TableCell>
                                        <TableCell sx={cellSx} align="right">
                                            {formatCurrency(item.price, false)}
                                        </TableCell>
                                        <TableCell sx={cellSx} align="right">
                                            {formatCurrency(item.total, false)}
                                        </TableCell>
                                    </TableRow>
                                ))}

                                <TableRow>
                                    <TableCell sx={summaryLabelSx} colSpan={3}>
                                        Total:
                                    </TableCell>
                                    <TableCell sx={summaryValueSx} align="right">
                                        {formatCurrency(total, false)}
                                    </TableCell>
                                </TableRow>
                                <TableRow>
                                    <TableCell sx={summaryLabelSx} colSpan={3}>
                                        Paid:
                                    </TableCell>
                                    <TableCell sx={summaryValueSx} align="right">
                                        {formatCurrency(paid, false)}
                                    </TableCell>
                                </TableRow>
                                <TableRow>
                                    <TableCell sx={summaryLabelSx} colSpan={3}>
                                        Balance:
                                    </TableCell>
                                    <TableCell sx={summaryValueSx} align="right">
                                        {formatCurrency(balance, false)}
                                    </TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>

                        <Divider
                            sx={{
                                borderBottom: "1px dashed",
                                borderColor: "black",
                                my: 1.25,
                            }}
                        />

                        {receiptNote ? (
                            <div
                                style={{ ...noteStyle, wordBreak: "break-word" }}
                                dangerouslySetInnerHTML={{ __html: receiptNote }}
                            />
                        ) : null}
                        {secondNote ? (
                            <div
                                style={{ ...noteStyle, wordBreak: "break-word" }}
                                dangerouslySetInnerHTML={{ __html: secondNote }}
                            />
                        ) : null}
                        {!receiptNote && !secondNote && (
                            <Typography
                                sx={{
                                    fontFamily,
                                    fontSize: 11,
                                    color: "text.disabled",
                                }}
                            >
                                Footer notes are hidden
                            </Typography>
                        )}
                    </Paper>
                </Box>
            </Paper>
        </Box>
    );
}
