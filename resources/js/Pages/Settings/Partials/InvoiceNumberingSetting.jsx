import React from 'react';
import {
    Alert,
    Box,
    Button,
    Chip,
    Grid,
    Paper,
    TextField,
    Typography,
} from '@mui/material';

const DEFAULT_FORMAT = '{year}/{register}/{serial}';
const DEFAULT_PADDING = '4';

const TOKENS = [
    { token: '{year}', description: '4-digit sale year' },
    { token: '{month}', description: '2-digit sale month' },
    { token: '{day}', description: '2-digit sale day' },
    { token: '{store}', description: 'Store sale prefix' },
    { token: '{register}', description: 'Register code (e.g. C1)' },
    { token: '{serial}', description: 'Next serial number' },
];

function buildPreview(format, padding) {
    const now = new Date();
    const digits = Math.max(1, Math.min(10, parseInt(padding, 10) || 4));
    const values = {
        year: String(now.getFullYear()),
        month: String(now.getMonth() + 1).padStart(2, '0'),
        day: String(now.getDate()).padStart(2, '0'),
        store: 'MAIN',
        register: 'C1',
        serial: '1'.padStart(digits, '0'),
    };

    return String(format || '').replace(
        /\{(year|month|day|store|register|serial)\}/g,
        (match, key) => values[key] ?? match
    );
}

export default function InvoiceNumberingSetting({
    handleSubmit,
    settingFormData,
    handleChange,
    setSettingFormData,
}) {
    const format = settingFormData.invoice_number_format ?? DEFAULT_FORMAT;
    const padding = settingFormData.invoice_serial_padding ?? DEFAULT_PADDING;
    const preview = buildPreview(format, padding);
    const hasSerial = format.includes('{serial}');
    const serialCount = (format.match(/\{serial\}/g) || []).length;

    const insertToken = (token) => {
        setSettingFormData((previous) => ({
            ...previous,
            invoice_number_format: `${previous.invoice_number_format ?? DEFAULT_FORMAT}${token}`,
        }));
    };

    const resetDefaults = () => {
        setSettingFormData((previous) => ({
            ...previous,
            invoice_number_format: DEFAULT_FORMAT,
            invoice_serial_padding: DEFAULT_PADDING,
        }));
    };

    return (
        <form encType="multipart/form-data" onSubmit={handleSubmit} method="post">
            <input type="hidden" name="setting_type" value="invoice_numbering" />
            <Box
                sx={{
                    justifyContent: 'center',
                    alignItems: 'center',
                    width: '100%',
                    display: 'flex',
                    flexDirection: 'column',
                }}
            >
                <Grid
                    container
                    spacing={2}
                    sx={{ width: { xs: '100%', sm: '60%' } }}
                >
                    <Paper elevation={3} sx={{ padding: 3, marginBottom: 2, width: '100%' }}>
                        <Grid container spacing={3}>
                            <Grid size={12}>
                                <Typography variant="h6" sx={{ mb: 1 }}>
                                    Invoice numbering
                                </Typography>
                                <Typography variant="body2" color="text.secondary">
                                    Choose how sale invoice numbers are generated. Existing
                                    invoices keep their numbers; the new format applies to
                                    the next sale.
                                </Typography>
                            </Grid>

                            <Grid size={{ xs: 12, sm: 8 }}>
                                <TextField
                                    fullWidth
                                    variant="outlined"
                                    label="Invoice number format"
                                    name="invoice_number_format"
                                    required
                                    value={format}
                                    onChange={handleChange}
                                    helperText="Use tokens below. Must include {serial} once."
                                />
                            </Grid>

                            <Grid size={{ xs: 12, sm: 4 }}>
                                <TextField
                                    fullWidth
                                    variant="outlined"
                                    type="number"
                                    label="Serial digits"
                                    name="invoice_serial_padding"
                                    required
                                    slotProps={{ htmlInput: { min: 1, max: 10 } }}
                                    value={padding}
                                    onChange={handleChange}
                                    helperText="e.g. 4 → 0001"
                                />
                            </Grid>

                            <Grid size={12}>
                                <Typography variant="body2" sx={{ mb: 1, fontWeight: 600 }}>
                                    Available tokens
                                </Typography>
                                <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 1 }}>
                                    {TOKENS.map((item) => (
                                        <Chip
                                            key={item.token}
                                            label={`${item.token} — ${item.description}`}
                                            onClick={() => insertToken(item.token)}
                                            variant="outlined"
                                            size="small"
                                        />
                                    ))}
                                </Box>
                            </Grid>

                            <Grid size={12}>
                                <Alert severity={hasSerial && serialCount === 1 ? 'info' : 'warning'}>
                                    Preview next number:{' '}
                                    <strong>{preview || '—'}</strong>
                                    {!hasSerial && ' — add {serial} to keep numbers unique.'}
                                    {serialCount > 1 && ' — use {serial} only once.'}
                                </Alert>
                                {!format.includes('{register}') && (
                                    <Alert severity="warning" sx={{ mt: 1 }}>
                                        If more than one register or counter issues invoices,
                                        include {'{register}'} so each register keeps a unique
                                        sequence.
                                    </Alert>
                                )}
                            </Grid>

                            <Grid size={12} sx={{ display: 'flex', gap: 1.5, flexWrap: 'wrap' }}>
                                <Button
                                    type="button"
                                    variant="outlined"
                                    onClick={resetDefaults}
                                >
                                    Reset to default
                                </Button>
                            </Grid>
                        </Grid>
                    </Paper>

                    <Grid size={12} sx={{ display: 'flex', justifyContent: 'end' }}>
                        <Button
                            type="submit"
                            variant="outlined"
                            size="large"
                            color="success"
                            fullWidth
                        >
                            UPDATE
                        </Button>
                    </Grid>
                </Grid>
            </Box>
        </form>
    );
}
