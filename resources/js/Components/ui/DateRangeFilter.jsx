import * as React from "react";
import Grid from "@mui/material/Grid";
import MenuItem from "@mui/material/MenuItem";
import TextField from "@mui/material/TextField";
import MUIDatePicker from "./MUIDatePicker";
import {
    DATE_RANGE_PRESETS,
    matchDateRangePreset,
    resolveDateRange,
} from "@/lib/dateRangePresets";

/**
 * Period + Start Date + End Date filter fields.
 *
 * Renders Grid items, so it belongs inside a MUI <Grid container> or inside
 * its own <Grid container spacing={2}>. `onChange(startDate, endDate)` is
 * called with YYYY-MM-DD strings ("" clears a date).
 */
export default function DateRangeFilter({
    startDate,
    endDate,
    onChange,
    showPeriod = true,
    allowAllTime = false,
    periodLabel = "Period",
    startLabel = "Start Date",
    endLabel = "End Date",
    startName = "start_date",
    endName = "end_date",
    size = "small",
    startSize = { xs: 6, sm: 3, md: 2 },
    endSize = { xs: 6, sm: 3, md: 2 },
    periodSize = { xs: 6, sm: 3, md: 2 },
    itemSx,
}) {
    const period = !startDate && !endDate
        ? (allowAllTime ? "all" : "custom")
        : matchDateRangePreset(startDate, endDate);

    const handlePeriodChange = (value) => {
        if (value === "all") {
            onChange("", "");
            return;
        }
        const range = resolveDateRange(value);
        if (range) {
            onChange(range.start_date, range.end_date);
        }
    };

    return (
        <>
            {showPeriod && (
                <Grid size={periodSize} sx={itemSx}>
                    <TextField
                        label={periodLabel}
                        name="period"
                        select
                        size={size}
                        fullWidth
                        slotProps={{
                            inputLabel: {
                                shrink: true,
                            },
                        }}
                        value={period}
                        onChange={(e) => handlePeriodChange(e.target.value)}
                    >
                        {allowAllTime && (
                            <MenuItem value="all">
                                <em>All Time</em>
                            </MenuItem>
                        )}
                        {DATE_RANGE_PRESETS.map((option) => (
                            <MenuItem key={option.value} value={option.value}>
                                {option.label}
                            </MenuItem>
                        ))}
                    </TextField>
                </Grid>
            )}
            <Grid size={startSize} sx={itemSx}>
                <MUIDatePicker
                    name={startName}
                    label={startLabel}
                    size={size}
                    value={startDate}
                    onChange={(value) => onChange(value, endDate)}
                />
            </Grid>
            <Grid size={endSize} sx={itemSx}>
                <MUIDatePicker
                    name={endName}
                    label={endLabel}
                    size={size}
                    value={endDate}
                    onChange={(value) => onChange(startDate, value)}
                />
            </Grid>
        </>
    );
}
