import { useState } from "react";
import {
    Box,
    Button,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    Grid,
} from "@mui/material";
import FilterListIcon from "@mui/icons-material/FilterList";

/**
 * Shared "Filters (n)" button + dialog shell used by the list pages
 * (Products, Sold Items, Sales, Cheques...).
 *
 * The dialog applies changes live: children are bound directly to the page's
 * filter state, so there is no Apply button — only Clear all and Close.
 *
 * @param {Object} props
 * @param {string} props.title           Dialog title, e.g. "Filter products"
 * @param {number} props.activeFilterCount Number shown next to "Filters"
 * @param {Function} props.onClear       Resets the page's filters
 * @param {React.ReactNode} props.children Filter fields (MUI Grid items)
 * @param {string} [props.maxWidth]      MUI Dialog maxWidth (default "sm")
 */
export default function FilterDialog({
    title,
    activeFilterCount = 0,
    onClear,
    children,
    maxWidth = "sm",
}) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button
                variant="contained"
                size="small"
                startIcon={<FilterListIcon />}
                onClick={() => setOpen(true)}
                sx={{ height: 40, whiteSpace: "nowrap" }}
            >
                Filters{activeFilterCount > 0 ? ` (${activeFilterCount})` : ""}
            </Button>

            <Dialog
                open={open}
                onClose={() => setOpen(false)}
                fullWidth
                maxWidth={maxWidth}
            >
                <DialogTitle>{title}</DialogTitle>
                <DialogContent>
                    <Grid container spacing={2} sx={{ pt: 1 }}>
                        {children}
                    </Grid>
                </DialogContent>
                <DialogActions>
                    <Button onClick={onClear}>Clear all</Button>
                    <Box sx={{ flex: 1 }} />
                    <Button onClick={() => setOpen(false)}>Close</Button>
                </DialogActions>
            </Dialog>
        </>
    );
}
