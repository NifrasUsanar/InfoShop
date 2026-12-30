import dayjs from "dayjs";

/**
 * Quick date-range presets shared by the reports and dashboard filters.
 * Weeks start on Monday (en-GB), which is what the date pickers use.
 */
export const DATE_RANGE_PRESETS = [
    { value: "today", label: "Today" },
    { value: "yesterday", label: "Yesterday" },
    { value: "this_week", label: "This Week" },
    { value: "last_week", label: "Last Week" },
    { value: "this_month", label: "This Month" },
    { value: "last_month", label: "Last Month" },
    { value: "this_quarter", label: "This Quarter" },
    { value: "last_quarter", label: "Last Quarter" },
    { value: "this_year", label: "This Year" },
    { value: "last_year", label: "Last Year" },
    { value: "custom", label: "Custom" },
];

const format = (date) => date.format("YYYY-MM-DD");

// Monday-based start of week (dayjs' default locale starts weeks on Sunday).
const startOfWeek = (date) => date.subtract((date.day() + 6) % 7, "day");

const startOfQuarter = (date) =>
    date.subtract((date.month() % 3) + date.date() - 1, "day");

/**
 * Resolves a preset value into a { start_date, end_date } pair.
 * Returns null for "custom" (or unknown values) so the caller keeps the
 * dates the user picked manually.
 */
export function resolveDateRange(value, reference = dayjs()) {
    const base = dayjs(reference);

    switch (value) {
        case "today":
            return { start_date: format(base), end_date: format(base) };
        case "yesterday": {
            const day = base.subtract(1, "day");
            return { start_date: format(day), end_date: format(day) };
        }
        case "this_week": {
            const start = startOfWeek(base);
            return { start_date: format(start), end_date: format(base) };
        }
        case "last_week": {
            const start = startOfWeek(base).subtract(7, "day");
            return {
                start_date: format(start),
                end_date: format(start.add(6, "day")),
            };
        }
        case "this_month": {
            const start = base.startOf("month");
            return { start_date: format(start), end_date: format(base) };
        }
        case "last_month": {
            const start = base.subtract(1, "month").startOf("month");
            return {
                start_date: format(start),
                end_date: format(start.endOf("month")),
            };
        }
        case "this_quarter": {
            const start = startOfQuarter(base);
            return { start_date: format(start), end_date: format(base) };
        }
        case "last_quarter": {
            const start = startOfQuarter(base).subtract(3, "month");
            return {
                start_date: format(start),
                end_date: format(start.add(2, "month").endOf("month")),
            };
        }
        case "this_year": {
            const start = base.startOf("year");
            return { start_date: format(start), end_date: format(base) };
        }
        case "last_year": {
            const start = base.subtract(1, "year").startOf("year");
            return {
                start_date: format(start),
                end_date: format(start.endOf("year")),
            };
        }
        default:
            return null;
    }
}

/**
 * Finds the preset that matches a start/end pair, so the Period field can
 * reflect the dates the user picked manually. Falls back to "custom" when
 * the range matches no preset.
 */
export function matchDateRangePreset(startDate, endDate, reference = dayjs()) {
    if (!startDate && !endDate) return "all";
    if (!startDate || !endDate) return "custom";
    for (const preset of DATE_RANGE_PRESETS) {
        const range = resolveDateRange(preset.value, reference);
        if (
            range &&
            range.start_date === startDate &&
            range.end_date === endDate
        ) {
            return preset.value;
        }
    }
    return "custom";
}
