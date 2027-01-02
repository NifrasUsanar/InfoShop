import React, { useMemo, useRef } from "react";
import { Head, Link } from "@inertiajs/react";
import { Box, Button, Paper, Typography } from "@mui/material";
import ArrowBackIosIcon from "@mui/icons-material/ArrowBackIos";
import PrintIcon from "@mui/icons-material/Print";
import { useReactToPrint } from "react-to-print";

import ReceiptTemplateRenderer from "@/Components/ReceiptTemplateRenderer";
import {
    buildReceiptTemplateData,
    normalizeReceiptTemplate,
} from "@/lib/receiptTemplate";

export default function NewReceipt({
    sale,
    salesItems,
    adjustments = [],
    settings,
    user_name,
    template,
}) {
    const contentRef = useRef(null);
    const printFn = useReactToPrint({ contentRef });

    const receiptTemplate = useMemo(
        () => normalizeReceiptTemplate(template),
        [template]
    );
    const receiptData = useMemo(
        () =>
            buildReceiptTemplateData({
                sale,
                salesItems,
                adjustments,
                settings: settings || {},
                userName: user_name,
            }),
        [sale, salesItems, adjustments, settings, user_name]
    );

    if (!sale) {
        return (
            <Box sx={{ p: 4, textAlign: "center" }}>
                <Head title="Sale Receipt" />
                <Typography color="error">Sale not found.</Typography>
            </Box>
        );
    }

    return (
        <Box
            sx={{
                minHeight: "100vh",
                bgcolor: "grey.100",
                py: { xs: 2, sm: 4 },
                px: 2,
            }}
        >
            <Head title={`Receipt ${sale.invoice_number || ""}`} />

            <Box
                sx={{
                    maxWidth: 760,
                    mx: "auto",
                    display: "flex",
                    alignItems: "center",
                    justifyContent: "space-between",
                    gap: 1.5,
                    mb: 2,
                    "@media print": { display: "none" },
                }}
            >
                <Button
                    component={Link}
                    href="/sales"
                    variant="outlined"
                    startIcon={<ArrowBackIosIcon />}
                    sx={{ textTransform: "none" }}
                >
                    Back
                </Button>
                <Button
                    variant="contained"
                    startIcon={<PrintIcon />}
                    onClick={() => printFn()}
                    sx={{ textTransform: "none" }}
                >
                    Print
                </Button>
            </Box>

            <Paper
                elevation={2}
                sx={{
                    width: "fit-content",
                    maxWidth: "100%",
                    mx: "auto",
                    p: 2,
                    "@media print": {
                        boxShadow: "none",
                        p: 0,
                        m: 0,
                        width: "auto",
                        maxWidth: "none",
                    },
                }}
            >
                <div ref={contentRef}>
                    <ReceiptTemplateRenderer
                        template={receiptTemplate}
                        data={receiptData}
                        rootSx={{
                            width: `${receiptTemplate.page.width_mm}mm`,
                            maxWidth: "none",
                        }}
                    />
                </div>
            </Paper>
        </Box>
    );
}
