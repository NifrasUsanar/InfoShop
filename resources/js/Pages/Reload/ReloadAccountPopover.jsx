import React, { useEffect, useState } from "react";
import {
    Box,
    Button,
    Popover,
    TextField,
    Typography,
} from "@mui/material";
import { IconPencil } from "@tabler/icons-react";
import Swal from "sweetalert2";
import axios from "axios";

export default function ReloadAccountPopover({
    open,
    anchorEl,
    onClose,
    reloadData,
    refreshReloads,
}) {
    const [accountNumber, setAccountNumber] = useState("");
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        if (open && reloadData) {
            setAccountNumber(reloadData.account_number || "");
        }
    }, [open, reloadData]);

    const handleSubmit = async (event) => {
        event.preventDefault();
        if (!reloadData?.id || saving) return;

        setSaving(true);
        try {
            const response = await axios.post(
                `/reloads/${reloadData.id}/update`,
                { account_number: accountNumber }
            );
            onClose();
            refreshReloads(window.location.pathname);
            Swal.fire({
                title: "Saved",
                text: response.data.message || "Account number updated.",
                icon: "success",
                position: "bottom-end",
                showConfirmButton: false,
                timer: 2000,
                timerProgressBar: true,
            });
        } catch (error) {
            console.error("Submission failed:", error.response);
            Swal.fire({
                title: "Could not save",
                text:
                    error.response?.data?.message ||
                    "An error occurred while saving.",
                icon: "error",
                showConfirmButton: true,
            });
        } finally {
            setSaving(false);
        }
    };

    const contextLabel = [reloadData?.contact_name, reloadData?.product_name]
        .filter(Boolean)
        .join(" - ");

    return (
        <Popover
            open={open}
            anchorEl={anchorEl}
            onClose={onClose}
            anchorOrigin={{ vertical: "bottom", horizontal: "left" }}
            transformOrigin={{ vertical: "top", horizontal: "left" }}
            slotProps={{
                paper: {
                    sx: {
                        mt: 1,
                        width: 300,
                        borderRadius: "12px",
                        border: "1px solid",
                        borderColor: "divider",
                        backgroundImage: "none",
                        boxShadow: "0 10px 30px rgba(15, 23, 42, 0.14)",
                        overflow: "hidden",
                    },
                },
            }}
        >
            <Box component="form" onSubmit={handleSubmit} sx={{ p: 1.75 }}>
                <Box
                    sx={{
                        display: "flex",
                        alignItems: "center",
                        gap: 0.75,
                    }}
                >
                    <IconPencil size={16} stroke={1.8} color="#1976d2" />
                    <Typography variant="subtitle2" fontWeight={700}>
                        Edit account number
                    </Typography>
                </Box>
                {contextLabel && (
                    <Typography
                        variant="caption"
                        color="text.secondary"
                        sx={{ display: "block", mt: 0.5 }}
                    >
                        {contextLabel}
                    </Typography>
                )}

                <TextField
                    autoFocus
                    required
                    fullWidth
                    size="small"
                    id="account_number"
                    name="account_number"
                    label="Account number"
                    value={accountNumber}
                    onChange={(event) => setAccountNumber(event.target.value)}
                    onFocus={(event) => event.target.select()}
                    sx={{ mt: 1.5 }}
                />

                <Box
                    sx={{
                        display: "flex",
                        justifyContent: "flex-end",
                        gap: 1,
                        mt: 1.75,
                    }}
                >
                    <Button
                        size="small"
                        color="inherit"
                        onClick={onClose}
                        disabled={saving}
                        sx={{ textTransform: "none" }}
                    >
                        Cancel
                    </Button>
                    <Button
                        size="small"
                        type="submit"
                        variant="contained"
                        disabled={saving || !accountNumber.trim()}
                        sx={{ textTransform: "none", px: 1.75 }}
                    >
                        {saving ? "Saving..." : "Save"}
                    </Button>
                </Box>
            </Box>
        </Popover>
    );
}
