import * as React from "react";
import { Box, Paper, Typography } from "@mui/material";
import AddIcon from "@mui/icons-material/Add";

/**
 * The "Add counter" tile that sits in the counter grid next to the cards.
 *
 * The whole tile is one button: the same grid cell size as a counter card,
 * a dashed outline so it reads as an empty slot, and the label says what
 * adding one gives you.
 */
export default function AddCounterCard({ onClick }) {
    return (
        <Paper
            component="button"
            type="button"
            aria-haspopup="dialog"
            onClick={onClick}
            sx={{
                p: 2,
                minHeight: 180,
                borderRadius: 2,
                borderStyle: "dashed",
                background: "none",
                cursor: "pointer",
                display: "flex",
                flexDirection: "column",
                alignItems: "center",
                justifyContent: "center",
                gap: 0.75,
                textAlign: "center",
                fontFamily: "inherit",
                "&:hover": {
                    borderColor: "primary.main",
                    bgcolor: "action.hover",
                    "& .add-counter-icon, & .add-counter-label": { color: "primary.main" },
                },
                "&:focus-visible": {
                    borderColor: "primary.main",
                    "& .add-counter-icon, & .add-counter-label": { color: "primary.main" },
                },
            }}
        >
            <Box
                className="add-counter-icon"
                sx={{ color: "text.secondary", display: "flex", transition: "color 120ms" }}
            >
                <AddIcon fontSize="large" />
            </Box>
            <Typography
                className="add-counter-label"
                component="span"
                variant="subtitle2"
                sx={{ fontWeight: 600, color: "text.primary", transition: "color 120ms" }}
            >
                Add counter
            </Typography>
            <Typography component="span" variant="caption" color="text.secondary">
                Give another till its own invoice series and token
            </Typography>
        </Paper>
    );
}
