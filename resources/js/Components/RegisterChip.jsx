import * as React from "react";
import { useState } from "react";
import { router } from "@inertiajs/react";
import { Chip, Menu, MenuItem, Tooltip } from "@mui/material";
import axios from "axios";
import Swal from "sweetalert2";

/**
 * The invoices a counter issues.
 *
 * The series is part of the invoice number, so the cashier has to know which
 * one is running. A counter is bound to its own series; a master with more
 * than one series of the store may pick one of them.
 */
export default function RegisterChip({ register, registers, isClient }) {
    const [anchor, setAnchor] = useState(null);

    if (!register) {
        return null;
    }

    const others = (registers ?? []).filter((row) => row.id !== register.id);

    const label = register.label || `Counter ${register.register_no}`;

    const pick = async (registerNo) => {
        setAnchor(null);

        try {
            const response = await axios.post("/pos/register", { register_no: registerNo });

            Swal.fire({
                title: response.data.message,
                icon: "success",
                timer: 2000,
                timerProgressBar: true,
                showConfirmButton: false,
                toast: true,
                position: "bottom-start",
            });

            router.reload({ only: ["register", "registers"] });
        } catch (error) {
            Swal.fire({
                title:
                    error.response?.data?.message ?? "The counter could not be changed.",
                icon: "error",
            });
        }
    };

    const chip = (
        <Chip
            size="small"
            color="primary"
            variant="outlined"
            label={`${label} · ${register.current_serial}`}
            onClick={(event) => (others.length && !isClient ? setAnchor(event.currentTarget) : null)}
            sx={{
                cursor: others.length && !isClient ? "pointer" : "default",
                // The chip sits on the blue AppBar; the primary outline
                // would be the same blue as the bar and vanish into it.
                color: "inherit",
                borderColor: "rgba(255, 255, 255, 0.55)",
            }}
        />
    );

    if (!others.length || isClient) {
        return (
            <Tooltip title={`The invoices carry the number of ${label}.`}>
                {chip}
            </Tooltip>
        );
    }

    return (
        <>
            <Tooltip title="Pick the invoices this counter issues.">
                {chip}
            </Tooltip>

            <Menu
                anchorEl={anchor}
                open={Boolean(anchor)}
                onClose={() => setAnchor(null)}
            >
                {others.map((row) => (
                    <MenuItem
                        key={row.id}
                        onClick={() => pick(row.register_no)}
                    >
                        {row.label || `Counter ${row.register_no}`}
                    </MenuItem>
                ))}
            </Menu>
        </>
    );
}
