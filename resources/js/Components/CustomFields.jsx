import React from "react";
import { usePage } from "@inertiajs/react";
import {
    Checkbox,
    FormControlLabel,
    FormHelperText,
    Grid,
    MenuItem,
    TextField,
} from "@mui/material";

/**
 * Read the custom field values out of a model's meta_data column.
 */
export function customFieldValues(metaData) {
    if (!metaData) return {};

    let parsed = metaData;

    if (typeof parsed === "string") {
        try {
            parsed = JSON.parse(parsed);
        } catch {
            return {};
        }
    }

    if (
        parsed &&
        typeof parsed === "object" &&
        parsed.custom_fields &&
        typeof parsed.custom_fields === "object"
    ) {
        return parsed.custom_fields;
    }

    return {};
}

/**
 * Active custom field definitions configured for one entity.
 */
export function useCustomFields(entity) {
    const { props } = usePage();
    const all = props.customFields || {};
    const fields = Array.isArray(all[entity]) ? all[entity] : [];

    return fields.filter((field) => field.is_active !== false);
}

function isChecked(value) {
    return (
        value === true ||
        value === 1 ||
        value === "1" ||
        value === "true" ||
        value === "on" ||
        value === "yes"
    );
}

/**
 * Render the configured custom fields for an entity.
 *
 * The inputs submit as `custom_fields[key]`, which Laravel parses into a
 * nested array for multipart form posts and our CustomFieldService accepts
 * from JSON payloads too.
 */
export default function CustomFields({
    entity,
    values = {},
    columns = 2,
    dense = false,
}) {
    const fields = useCustomFields(entity);

    if (fields.length === 0) return null;

    return (
        <Grid container spacing={dense ? 1.5 : 2}>
            {fields.map((field) => {
                const name = `custom_fields[${field.key}]`;
                const value = values?.[field.key];
                const initialValue =
                    value !== undefined && value !== null
                        ? value
                        : field.default_value ?? "";
                const span =
                    field.type === "textarea" || columns === 1
                        ? 12
                        : { xs: 12, sm: 6 };

                if (field.type === "checkbox") {
                    return (
                        <Grid key={field.key} size={span}>
                            <input type="hidden" name={name} value="0" />
                            <FormControlLabel
                                sx={{ m: 0 }}
                                control={
                                    <Checkbox
                                        name={name}
                                        value="1"
                                        defaultChecked={isChecked(initialValue)}
                                    />
                                }
                                label={
                                    field.label +
                                    (field.is_required ? " *" : "")
                                }
                            />
                            {field.help_text && (
                                <FormHelperText sx={{ mt: 0 }}>
                                    {field.help_text}
                                </FormHelperText>
                            )}
                        </Grid>
                    );
                }

                if (field.type === "select") {
                    return (
                        <Grid key={field.key} size={span}>
                            <TextField
                                fullWidth
                                size="small"
                                select
                                name={name}
                                label={field.label}
                                required={Boolean(field.is_required)}
                                defaultValue={
                                    initialValue === null ||
                                    initialValue === undefined
                                        ? ""
                                        : String(initialValue)
                                }
                                helperText={field.help_text || ""}
                                slotProps={{
                                    inputLabel: { shrink: true },
                                }}
                            >
                                {field.is_required ? (
                                    <MenuItem value="" disabled>
                                        Select...
                                    </MenuItem>
                                ) : (
                                    <MenuItem value="">None</MenuItem>
                                )}
                                {(field.options || []).map((option) => (
                                    <MenuItem key={option} value={option}>
                                        {option}
                                    </MenuItem>
                                ))}
                            </TextField>
                        </Grid>
                    );
                }

                const inputType =
                    field.type === "number"
                        ? "number"
                        : field.type === "date"
                          ? "date"
                          : field.type === "email"
                            ? "email"
                            : "text";
                const isTextarea = field.type === "textarea";

                return (
                    <Grid key={field.key} size={span}>
                        <TextField
                            fullWidth
                            size="small"
                            name={name}
                            label={field.label}
                            required={Boolean(field.is_required)}
                            type={isTextarea ? "text" : inputType}
                            multiline={isTextarea}
                            minRows={isTextarea ? 3 : undefined}
                            defaultValue={
                                initialValue === null ||
                                initialValue === undefined
                                    ? ""
                                    : initialValue
                            }
                            placeholder={field.placeholder || ""}
                            helperText={field.help_text || ""}
                            slotProps={
                                inputType === "date" ||
                                isTextarea ||
                                (initialValue !== undefined &&
                                    initialValue !== null &&
                                    initialValue !== "")
                                    ? { inputLabel: { shrink: true } }
                                    : undefined
                            }
                        />
                    </Grid>
                );
            })}
        </Grid>
    );
}
