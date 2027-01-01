import React, { useEffect } from "react";
import { TextField, Typography, Box } from "@mui/material";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";

/**
 * Loyalty points redemption control used in the POS checkout dialogs.
 * Clamps points to the customer's balance, the minimum redeem rule and the
 * payable amount so the total can never go below zero.
 */
export default function LoyaltyRedeemField({
    contact,
    settings,
    points,
    maxAmount,
    onChange,
    disabled = false,
}) {
    const formatCurrency = useCurrencyFormatter();
    const rate = Number(settings?.amount_per_point || 0);
    const balance = Number(contact?.loyalty_points || 0);
    const minPoints = Number(settings?.min_points_for_redeem || 0);
    const enabled = Boolean(settings?.enabled) && rate > 0;
    const isGuest = !contact || Number(contact.id) === 1;

    const maxByAmount = Math.floor(Math.max(0, Number(maxAmount) || 0) / rate);
    const maxPoints = Math.max(0, Math.min(balance, maxByAmount));
    const value = Number(points) || 0;

    useEffect(() => {
        if (enabled && !isGuest && value > maxPoints) {
            const clamped = maxPoints;
            onChange(clamped, Math.min(Math.round(clamped * rate * 100) / 100, Math.max(0, Number(maxAmount) || 0)));
        }
    }, [maxPoints, value, enabled, isGuest]);

    if (!enabled || isGuest) {
        return null;
    }

    const applyPoints = (raw) => {
        let next = parseFloat(raw);
        if (Number.isNaN(next)) next = 0;
        next = Math.max(0, Math.min(next, maxPoints));
        const discount = Math.min(
            Math.round(next * rate * 100) / 100,
            Math.max(0, Number(maxAmount) || 0)
        );
        onChange(next, discount);
    };

    const discount = Math.min(
        Math.round(value * rate * 100) / 100,
        Math.max(0, Number(maxAmount) || 0)
    );

    return (
        <Box sx={{ mt: 1.5 }}>
            <TextField
                fullWidth
                size="small"
                type="number"
                label="Redeem Loyalty Points"
                value={value === 0 ? "" : value}
                placeholder="0"
                disabled={disabled || maxPoints <= 0}
                onChange={(e) => applyPoints(e.target.value)}
                slotProps={{
                    inputLabel: { shrink: true },
                    htmlInput: { min: 0, max: maxPoints, step: 1 },
                }}
                helperText={
                    maxPoints > 0
                        ? `Available ${balance} pts. Min redeem ${minPoints} pts. Max usable now ${maxPoints} pts (${formatCurrency(discount)} discount).`
                        : `Available ${balance} pts. Not enough points to redeem this sale.`
                }
            />
            {value > 0 && value < minPoints && (
                <Typography variant="caption" color="error" sx={{ display: "block", mt: 0.5 }}>
                    At least {minPoints} points are required to redeem.
                </Typography>
            )}
        </Box>
    );
}
