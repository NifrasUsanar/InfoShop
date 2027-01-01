import * as React from "react";
import { TextField } from "@mui/material";

const fieldSx = {
    "& .MuiInputBase-root": { fontSize: 13 },
    "& .MuiInputLabel-root": { fontSize: 13 },
};

export default function LabelField({
    label = "Label",
    value = "",
    onChange,
    placeholder,
}) {
    return (
        <TextField
            fullWidth
            size="small"
            label={label}
            placeholder={placeholder}
            value={value}
            slotProps={{ htmlInput: { maxLength: 80 } }}
            onChange={(event) => onChange(event.target.value)}
            sx={fieldSx}
        />
    );
}
