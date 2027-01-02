import * as React from "react";
import Button from "@mui/material/Button";
import Grid from "@mui/material/Grid";
import CloudUploadIcon from "@mui/icons-material/CloudUpload";
import { styled } from "@mui/material/styles";
import {
    MenuItem,
    Typography,
    Tab,
    Tabs,
    Switch,
    TextField,
    CardMedia,
    CardActions,
    Box,
    FormControlLabel,
    Card,
    Paper,
    Alert,
    InputAdornment,
    Accordion,
    AccordionSummary,
    AccordionDetails,
} from "@mui/material";
import ExpandMoreIcon from "@mui/icons-material/ExpandMore";

import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head } from "@inertiajs/react";
import { useState } from "react";
import Swal from "sweetalert2";
import axios from "axios";
import MiscSetting from "./Partials/MiscSetting";
import ModuleSetting from "./Partials/ModuleSetting";
import Template from "./Partials/Template";
import MailSetting from "./Partials/MailSetting";
import TelegramSetting from "./Partials/TelegramSetting";
import LoyaltyPointsSetting from "./Partials/LoyaltyPointsSetting";
import CurrencySetting from "./Partials/CurrencySetting";
import InvoiceNumberingSetting from "./Partials/InvoiceNumberingSetting";
import UnitTypeSettings from "./Partials/UnitTypeSettings";
import BarcodeTemplateEditor from "./Partials/BarcodeTemplateEditor";
import BarcodeTemplateDesigner from "./Partials/BarcodeTemplateDesigner";
import ReceiptSettingsPreview from "./Partials/ReceiptSettingsPreview";
import ReceiptTemplateDesigner from "./Partials/ReceiptTemplateDesigner";
import EmailTemplateDesigner from "./Partials/EmailTemplateDesigner";
import MasterOnly from "@/Components/MasterOnly";

const VisuallyHiddenInput = styled("input")({
    clip: "rect(0 0 0 0)",
    clipPath: "inset(50%)",
    height: 1,
    overflow: "hidden",
    position: "absolute",
    bottom: 0,
    left: 0,
    whiteSpace: "nowrap",
    width: 1,
});

const SETTINGS_TABS = ["shop", "receipt", "email", "barcode", "currency", "numbering", "units", "misc", "modules", "loyalty", "mail", "telegram"];

// The selected tab lives in the address (?tab=currency), so a refresh opens the
// same tab again. Anything else falls back to the first tab.
const initialSettingsTab = () => {
    const tab = new URLSearchParams(window.location.search).get("tab");

    return SETTINGS_TABS.includes(tab) ? tab : "shop";
};

const fontOptions = [
    { label: "Arial", fontFamily: "Arial, sans-serif" },
    { label: "Helvetica", fontFamily: "Helvetica, sans-serif" },
    { label: "Times New Roman", fontFamily: "'Times New Roman', serif" },
    { label: "Georgia", fontFamily: "Georgia, serif" },
    { label: "Courier New", fontFamily: "'Courier New', monospace" },
    { label: "Verdana", fontFamily: "Verdana, sans-serif" },
    { label: "Tahoma", fontFamily: "Tahoma, sans-serif" },
    { label: "Trebuchet MS", fontFamily: "'Trebuchet MS', sans-serif" },
    { label: "Comic Sans MS", fontFamily: "'Comic Sans MS', cursive" },
    { label: "OCR A Extended", fontFamily: "'OCR A Extended', monospace" },
    { label: "Monaco", fontFamily: "Monaco, monospace" },
    { label: "Lucida Console", fontFamily: "'Lucida Console', monospace" },
    { label: "Consolas", fontFamily: "Consolas, monospace" },
    {
        label: "Bitstream Vera Sans Mono",
        fontFamily: "'Bitstream Vera Sans Mono', monospace",
    },
    { label: "DejaVu Sans Mono", fontFamily: "'DejaVu Sans Mono', monospace" },
    { label: "Inconsolata", fontFamily: "'Inconsolata', monospace" },
    { label: "Source Code Pro", fontFamily: "'Source Code Pro', monospace" },
    { label: "Fira Code", fontFamily: "'Fira Code', monospace" },
    { label: "Droid Sans Mono", fontFamily: "'Droid Sans Mono', monospace" },
    { label: "Ubuntu Mono", fontFamily: "'Ubuntu Mono', monospace" },
    { label: "PT Mono", fontFamily: "'PT Mono', monospace" },
    { label: "Noto Mono", fontFamily: "'Noto Mono', monospace" },
    { label: "Hack", fontFamily: "'Hack', monospace" },
    { label: "Tisa Mono", fontFamily: "'Tisa Mono', monospace" },
    { label: "Space Mono", fontFamily: "'Space Mono', monospace" },
];

function TabPanel(props) {
    const { children, value, index, ...other } = props;

    return (
        <div
            role="tabpanel"
            hidden={value !== index}
            id={`vertical-tabpanel-${index}`}
            aria-labelledby={`vertical-tab-${index}`}
            {...other}
        >
            {value === index && (
                <Box sx={{ p: 3 }}>
                    {children}
                </Box>
            )}
        </div>
    );
}

export default function Setting({ settings, unitTypes = [] }) {
    const [settingFormData, setSettingFormData] = useState(() => {
        let currencySettings = {
            currency_symbol: 'Rs.',
            currency_code: 'LKR',
            symbol_position: 'before',
            decimal_separator: '.',
            thousands_separator: ',',
            decimal_places: '2',
            negative_format: 'minus',
            show_currency_code: 'no',
        };

        if (settings.currency_settings) {
            try {
                const parsed = JSON.parse(settings.currency_settings);
                currencySettings = { ...currencySettings, ...parsed };
            } catch (error) {
                console.error("Failed to parse currency settings:", error);
            }
        }

        let invoiceNumberingSettings = {
            invoice_number_format: "{year}/{register}/{serial}",
            invoice_serial_padding: "4",
        };

        if (settings.invoice_number_settings) {
            try {
                const parsed = JSON.parse(settings.invoice_number_settings);
                invoiceNumberingSettings = {
                    ...invoiceNumberingSettings,
                    ...(parsed.format
                        ? { invoice_number_format: parsed.format }
                        : {}),
                    ...(parsed.serial_padding
                        ? {
                              invoice_serial_padding: String(
                                  parsed.serial_padding
                              ),
                          }
                        : {}),
                };
            } catch (error) {
                console.error(
                    "Failed to parse invoice numbering settings:",
                    error
                );
            }
        }

        return {
            shop_logo: settings.shop_logo,
            app_icon: settings.app_icon,
            sale_receipt_note: settings.sale_receipt_note ?? "",
            shop_name: settings.shop_name,
            sale_print_padding_right: settings.sale_print_padding_right ?? "0",
            sale_print_padding_left: settings.sale_print_padding_left ?? "0",
            sale_print_font: settings.sale_print_font,
            show_receipt_shop_name: !(
                settings.show_receipt_shop_name !== undefined &&
                settings.show_receipt_shop_name !== null &&
                settings.show_receipt_shop_name !== "" &&
                Number(settings.show_receipt_shop_name) !== 1
            )
                ? 1
                : 0,
            show_barcode_store: settings.show_barcode_store,
            show_barcode_product_price: settings.show_barcode_product_price,
            show_barcode_product_name: settings.show_barcode_product_name,
            sale_receipt_second_note: settings.sale_receipt_second_note ?? "",
            auto_open_print_dialog: settings.auto_open_print_dialog ?? '0',
            enable_unit_discount: 'yes',
            enable_flat_item_discount: 'no',
            enable_free_quantity: 'no',
            cart_first_focus: 'quantity',
            ...currencySettings,
            ...invoiceNumberingSettings,
        };
    });

    const [barcodeSettings, setBarcodeSettings] = useState(() => {
        const initialBarcodeSettings = new Map([
            ["container_height", "28mm"],
            ["store_font_size", "0.8em"],
            ["price_font_size", "0.8em"],
            ["price_margin_top", "-3px"],
            ["price_margin_bottom", "-5px"],
            ["barcode_margin_top", "-10px"],
            ["barcode_height", 35],
            ["barcode_font_size", 14],
            ["barcode_width", 1.5],
            ["barcode_format", "CODE128"],
            ["product_name_margin_top", "-4px"],
            ["product_name_font_size", "0.7em"],
        ]);

        // Parse JSON if barcode_settings exists in settings
        if (settings.barcode_settings) {
            try {
                const parsedSettings = JSON.parse(settings.barcode_settings);
                Object.entries(parsedSettings).forEach(([key, value]) => {
                    initialBarcodeSettings.set(key, value);
                });
            } catch (error) {
                console.error("Failed to parse barcode settings:", error);
            }
        }

        return initialBarcodeSettings;
    });

    const handleBarcodeFieldChange = (e) => {
        const { name, value } = e.target;
        setBarcodeSettings((prevSettings) => new Map(prevSettings).set(name, value));
    };

    const handleFontChange = (event) => {
        const selectedFontFamily = event.target.value;
        setSettingFormData({
            ...settingFormData,
            sale_print_font: selectedFontFamily,
        });
    };

    const handleChange = (e) => {
        const { name, value, type, checked } = e.target;
        setSettingFormData({
            ...settingFormData,
            [name]: type === "checkbox" ? (checked ? "on" : "off") : value,
        });
    };

    // Receipt padding is expressed in px and clamped to a sane print range.
    const handlePaddingChange = (e) => {
        const { name, value } = e.target;
        const parsed =
            value === ""
                ? ""
                : Math.max(0, Math.min(40, parseInt(value, 10) || 0));
        setSettingFormData((prev) => ({ ...prev, [name]: parsed }));
    };

    const handleShowShopNameChange = (e) => {
        setSettingFormData((prev) => ({
            ...prev,
            show_receipt_shop_name: e.target.checked ? 1 : 0,
        }));
    };

    const handleFileChange = (e) => {
        const file = e.target.files[0];
        const { name } = e.target;
        if (file) {
            const reader = new FileReader();
            reader.onloadend = () => {
                setSettingFormData({
                    ...settingFormData,
                    [name]: reader.result,
                });
            };
            reader.readAsDataURL(file);
        }
    };

    const handleSubmit = (event) => {
        event.preventDefault();
        const submittedFormData = new FormData(event.currentTarget);
        const formJson = Object.fromEntries(submittedFormData.entries());

        if (formJson.setting_type === 'barcode') {
            const barcodeSettingsObject = Object.fromEntries(barcodeSettings);
            formJson.barcodeSettings = JSON.stringify(barcodeSettingsObject);
        }

        axios.post('/settings-update', formJson, {
            headers: {
                'Content-Type': 'multipart/form-data'
            }
        })
            .then((response) => {
                Swal.fire({
                    title: "Success!",
                    text: "Successfully saved",
                    icon: "success",
                    showConfirmButton: false,
                    timer: 2000,
                    timerProgressBar: true,
                });
            })
            .catch((error) => {
                console.error("Submission failed with errors:", error);
                const response = error?.response?.data;
                const errors = response?.errors;
                const message =
                    response?.message ||
                    (errors
                        ? Object.values(errors).flat().join("\n")
                        : "Could not save settings.");
                Swal.fire({
                    icon: "error",
                    title: "Save failed",
                    text: message,
                });
            });
    };

    const [tabValue, setTabValue] = useState(initialSettingsTab);

    const handleTabChange = (event, newValue) => {
        setTabValue(newValue);

        // Keep the tab in the address (?tab=currency) so a refresh opens the
        // same tab again and a section can be linked to.
        const url = new URL(window.location.href);
        url.searchParams.set("tab", newValue);
        window.history.replaceState(window.history.state, "", url);
    };

    return (
        <AuthenticatedLayout>
            <Head title="Settings" />
            <Box component="div">
                <MasterOnly fallback={
                    <Alert severity="info">
                        These settings belong to the master. This counter shows them,
                        but it cannot change them.
                    </Alert>
                }>
                <Box
                    sx={{
                        flexGrow: 1,
                        maxWidth: { xs: 350, sm: '100%' },
                        bgcolor: 'background.paper',
                    }}
                >
                    <Tabs value={tabValue} onChange={handleTabChange} variant="scrollable" scrollButtons="auto">
                        <Tab label="SHOP" value="shop" />
                        <Tab label="RECEIPT" value="receipt" />
                        <Tab label="EMAIL" value="email" />
                        <Tab label="BARCODE" value="barcode" />
                        <Tab label="CURRENCY" value="currency" />
                        <Tab label="NUMBERING" value="numbering" />
                        <Tab label="UNITS" value="units" />
                        <Tab label="MISC" value="misc" />
                        <Tab label="MODULES" value="modules" />
                        <Tab label="LOYALTY" value="loyalty" />
                        <Tab label="MAIL" value="mail" />
                        <Tab label="TELEGRAM" value="telegram" />
                    </Tabs>
                </Box>

                <TabPanel value={tabValue} index="shop">
                    <form
                        encType="multipart/form-data"
                        onSubmit={handleSubmit}
                        method="post"
                    >
                        <input type="hidden" name="setting_type" value={'shop_information'} />
                        <Box
                            sx={{
                                justifyContent: "center",
                                alignItems: "center",
                                width: "100%",
                                display: "flex",
                                flexDirection: "column",
                            }}
                        >
                            <Grid
                                container
                                sx={{ width: { xs: "100%", sm: "60%" } }}
                            >
                                <Paper sx={{ padding: { xs: '0.5rem', sm: "1rem" }, marginBottom: "1rem", width: '100%' }}>
                                    <Grid size={12} container spacing={2}>
                                        <Grid size={{ xs: 12, sm: 6 }}>
                                            <Card>
                                                <CardMedia
                                                    sx={{
                                                        width: "100%",
                                                        height: 200,
                                                        contain: "content",
                                                        padding: "8px",
                                                        backgroundSize: "contain",
                                                        backgroundOrigin: "content-box",
                                                    }}
                                                    image={settingFormData.shop_logo}
                                                    title="shop logo"
                                                />
                                                <CardActions className="mt-0">
                                                    <Button
                                                        component="label"
                                                        role={undefined}
                                                        variant="contained"
                                                        tabIndex={-1}
                                                        startIcon={<CloudUploadIcon />}
                                                        fullWidth
                                                    >
                                                        Upload shop logo
                                                        <VisuallyHiddenInput
                                                            type="file"
                                                            onChange={handleFileChange}
                                                            name="shop_logo"
                                                        />
                                                    </Button>
                                                </CardActions>
                                            </Card>
                                        </Grid>

                                        <Grid size={{ xs: 12, sm: 6 }}>
                                            <Card>
                                                <CardMedia
                                                    sx={{
                                                        width: "100%",
                                                        height: 200,
                                                        contain: "content",
                                                        padding: "8px",
                                                        backgroundSize: "contain",
                                                        backgroundOrigin: "content-box",
                                                    }}
                                                    image={settingFormData.app_icon}
                                                    title="app icon"
                                                />
                                                <CardActions className="mt-0">
                                                    <Button
                                                        component="label"
                                                        role={undefined}
                                                        variant="contained"
                                                        tabIndex={-1}
                                                        startIcon={<CloudUploadIcon />}
                                                        fullWidth
                                                    >
                                                        Upload app icon
                                                        <VisuallyHiddenInput
                                                            type="file"
                                                            onChange={handleFileChange}
                                                            name="app_icon"
                                                        />
                                                    </Button>
                                                </CardActions>
                                            </Card>
                                        </Grid>

                                        <Grid size={12}>
                                            <TextField
                                                fullWidth
                                                variant="outlined"
                                                label={"Shop name"}
                                                name="shop_name"
                                                multiline
                                                required
                                                sx={{ mt: "2rem" }}
                                                value={settingFormData.shop_name}
                                                onChange={handleChange}
                                            />
                                        </Grid>
                                    </Grid>
                                </Paper>
                                <Grid
                                    size={12}
                                    sx={{ display: "flex", justifyContent: "end" }}
                                >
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
                </TabPanel>

                <TabPanel value={tabValue} index={'receipt'}>
                    <ReceiptTemplateDesigner
                        initialTemplate={settings.receipt_template}
                        settings={settingFormData}
                        fontOptions={fontOptions}
                    />

                    <Accordion sx={{ mt: 3, borderRadius: 2, "&:before": { display: "none" } }}>
                        <AccordionSummary expandIcon={<ExpandMoreIcon />}>
                            <Box>
                                <Typography variant="subtitle1" sx={{ fontWeight: 600 }}>
                                    Current receipt settings
                                </Typography>
                                <Typography variant="caption" color="text.secondary">
                                    These options are still used by the real receipt until the new template is connected to receipts.
                                </Typography>
                            </Box>
                        </AccordionSummary>
                        <AccordionDetails>
                    <Grid container spacing={3} sx={{ alignItems: "flex-start" }}>
                        <Grid size={{ xs: 12, md: 7 }}>
                            <form
                                encType="multipart/form-data"
                                onSubmit={handleSubmit}
                                method="post"
                            >
                                <input
                                    type="hidden"
                                    name="setting_type"
                                    value={'receipt'}
                                />
                                <Paper
                                    elevation={3}
                                    sx={{ padding: 3, marginBottom: 2 }}
                                >
                                    <Grid container spacing={2}>
                                        <Grid size={12}>
                                            <TextField
                                                fullWidth
                                                variant="outlined"
                                                label="Receipt note"
                                                name="sale_receipt_note"
                                                multiline
                                                minRows={2}
                                                value={settingFormData.sale_receipt_note}
                                                onChange={handleChange}
                                                helperText="Shown at the bottom of the receipt (HTML allowed). Leave empty to hide."
                                            />
                                        </Grid>
                                        <Grid size={12}>
                                            <TextField
                                                fullWidth
                                                variant="outlined"
                                                label="Second note"
                                                name="sale_receipt_second_note"
                                                multiline
                                                minRows={2}
                                                value={settingFormData.sale_receipt_second_note}
                                                onChange={handleChange}
                                                helperText="Optional extra line printed below the receipt note (HTML allowed)."
                                            />
                                        </Grid>
                                        <Grid size={12}>
                                            <input
                                                type="hidden"
                                                name="show_receipt_shop_name"
                                                value={
                                                    Number(
                                                        settingFormData.show_receipt_shop_name ?? 1
                                                    ) === 1
                                                        ? 1
                                                        : 0
                                                }
                                            />
                                            <FormControlLabel
                                                control={
                                                    <Switch
                                                        checked={
                                                            Number(
                                                                settingFormData.show_receipt_shop_name ?? 1
                                                            ) === 1
                                                        }
                                                        onChange={handleShowShopNameChange}
                                                    />
                                                }
                                                label="Show shop name on receipt"
                                            />
                                        </Grid>
                                        <Grid size={{ xs: 6, sm: 6 }}>
                                            <TextField
                                                fullWidth
                                                variant="outlined"
                                                type="number"
                                                label="Padding right"
                                                name="sale_print_padding_right"
                                                value={settingFormData.sale_print_padding_right}
                                                onChange={handlePaddingChange}
                                                slotProps={{
                                                    htmlInput: { min: 0, max: 40, step: 1 },
                                                    input: {
                                                        endAdornment: (
                                                            <InputAdornment position="end">
                                                                px
                                                            </InputAdornment>
                                                        ),
                                                    },
                                                }}
                                                helperText="0–40 px"
                                            />
                                        </Grid>
                                        <Grid size={{ xs: 6, sm: 6 }}>
                                            <TextField
                                                fullWidth
                                                variant="outlined"
                                                type="number"
                                                label="Padding left"
                                                name="sale_print_padding_left"
                                                value={settingFormData.sale_print_padding_left}
                                                onChange={handlePaddingChange}
                                                slotProps={{
                                                    htmlInput: { min: 0, max: 40, step: 1 },
                                                    input: {
                                                        endAdornment: (
                                                            <InputAdornment position="end">
                                                                px
                                                            </InputAdornment>
                                                        ),
                                                    },
                                                }}
                                                helperText="0–40 px"
                                            />
                                        </Grid>
                                        <Grid size={{ xs: 12, sm: 6 }}>
                                            <TextField
                                                fullWidth
                                                name="sale_print_font"
                                                label="Font for receipt"
                                                value={settingFormData.sale_print_font}
                                                onChange={handleFontChange}
                                                select
                                            >
                                                {fontOptions.map((option) => (
                                                    <MenuItem
                                                        key={option.fontFamily}
                                                        value={option.fontFamily}
                                                    >
                                                        <Typography style={{ fontFamily: option.fontFamily }}>
                                                            {option.label}
                                                        </Typography>
                                                    </MenuItem>
                                                ))}
                                            </TextField>
                                        </Grid>
                                        <Grid size={{ xs: 12, sm: 6 }}>
                                            <TextField
                                                fullWidth
                                                variant="outlined"
                                                label="Auto open print dialog"
                                                name="auto_open_print_dialog"
                                                value={settingFormData.auto_open_print_dialog}
                                                onChange={handleChange}
                                                select
                                            >
                                                <MenuItem value="1">Yes</MenuItem>
                                                <MenuItem value="0">No</MenuItem>
                                            </TextField>
                                        </Grid>
                                    </Grid>
                                </Paper>
                                <Button
                                    type="submit"
                                    variant="outlined"
                                    size="large"
                                    color="success"
                                    fullWidth
                                >
                                    UPDATE
                                </Button>
                            </form>
                        </Grid>

                        <Grid size={{ xs: 12, md: 5 }}>
                            <ReceiptSettingsPreview
                                settings={settingFormData}
                            />
                        </Grid>
                    </Grid>
                        </AccordionDetails>
                    </Accordion>
                </TabPanel>
                <TabPanel value={tabValue} index={'email'}>
                    <Box sx={{ width: "100%" }}>
                        <EmailTemplateDesigner
                            initialTemplate={settings.sale_receipt_email_template}
                            settings={settings}
                            fontOptions={fontOptions}
                        />
                    </Box>
                </TabPanel>
                <TabPanel value={tabValue} index={'barcode'}>
                    <Box
                        sx={{
                            width: "100%",
                            display: "flex",
                            flexDirection: "column",
                            gap: 2,
                        }}
                    >
                        <Box sx={{ width: "100%" }}>
                            <BarcodeTemplateDesigner
                                initialTemplate={settings.barcode_template_json}
                                settings={settings}
                                fontOptions={fontOptions}
                            />
                        </Box>

                        <Accordion
                            slotProps={{ transition: { unmountOnExit: true } }}
                            sx={{ borderRadius: 2, "&:before": { display: "none" } }}
                        >
                            <AccordionSummary expandIcon={<ExpandMoreIcon />}>
                                <Typography variant="subtitle1" sx={{ fontWeight: 600 }}>
                                    Barcode display options & legacy HTML template
                                </Typography>
                            </AccordionSummary>
                            <AccordionDetails>
                                <Grid container sx={{ width: "100%" }}>
                                    <form
                                        encType="multipart/form-data"
                                        onSubmit={handleSubmit}
                                        method="post"
                                        style={{ marginBottom: "2rem", width: "100%" }}
                                    >
                                        <input type="hidden" name="setting_type" value={"barcode"} />
                                        <Paper elevation={0} variant="outlined" sx={{ padding: 2, marginBottom: 2 }}>
                                            <Typography variant="h6" sx={{ mb: 2, fontWeight: 600 }}>
                                                Barcode Display Options
                                            </Typography>
                                            <Grid
                                                container
                                                spacing={2}
                                                sx={{ display: "flex", width: "100%" }}
                                            >
                                                <Grid size={{ xs: 12, sm: 6 }}>
                                                    <FormControlLabel
                                                        control={
                                                            <Switch
                                                                name="show_barcode_store"
                                                                value={settingFormData.show_barcode_store}
                                                                onChange={handleChange}
                                                                checked={settingFormData.show_barcode_store === "on"}
                                                            />
                                                        }
                                                        label="STORE NAME"
                                                    />
                                                </Grid>
                                                <Grid size={{ xs: 12, sm: 6 }}>
                                                    <FormControlLabel
                                                        control={
                                                            <Switch
                                                                name="show_barcode_product_price"
                                                                value={settingFormData.show_barcode_product_price}
                                                                onChange={handleChange}
                                                                checked={settingFormData.show_barcode_product_price === "on"}
                                                            />
                                                        }
                                                        label="PRODUCT PRICE"
                                                    />
                                                </Grid>
                                                <Grid size={{ xs: 12, sm: 6 }}>
                                                    <FormControlLabel
                                                        control={
                                                            <Switch
                                                                name="show_barcode_product_name"
                                                                value={settingFormData.show_barcode_product_name}
                                                                onChange={handleChange}
                                                                checked={settingFormData.show_barcode_product_name === "on"}
                                                            />
                                                        }
                                                        label="PRODUCT NAME"
                                                    />
                                                </Grid>
                                            </Grid>
                                            <Grid spacing={2} container sx={{ mt: 2 }}>
                                                {[...barcodeSettings.keys()].map((key) => (
                                                    <Grid size={{ xs: 12, sm: 6, md: 3 }} key={key}>
                                                        <TextField
                                                            fullWidth
                                                            variant="outlined"
                                                            label={key.replace(/_/g, " ").replace(/\b\w/g, (char) => char.toUpperCase())}
                                                            name={key}
                                                            value={barcodeSettings.get(key)}
                                                            onChange={handleBarcodeFieldChange}
                                                            size="small"
                                                        />
                                                    </Grid>
                                                ))}
                                            </Grid>
                                            <Box sx={{ display: "flex", justifyContent: "flex-end", gap: 2, mt: 2 }}>
                                                <Button
                                                    type="submit"
                                                    variant="outlined"
                                                    size="large"
                                                    color="success"
                                                >
                                                    UPDATE OPTIONS
                                                </Button>
                                            </Box>
                                        </Paper>
                                    </form>

                                    <Box sx={{ width: "100%" }}>
                                        <BarcodeTemplateEditor settings={settings} />
                                    </Box>
                                </Grid>
                            </AccordionDetails>
                        </Accordion>
                    </Box>
                </TabPanel>

                <TabPanel value={tabValue} index={'currency'}>
                    <CurrencySetting handleSubmit={handleSubmit} settingFormData={settingFormData} handleChange={handleChange} />
                </TabPanel>

                <TabPanel value={tabValue} index={'numbering'}>
                    <InvoiceNumberingSetting handleSubmit={handleSubmit} settingFormData={settingFormData} handleChange={handleChange} setSettingFormData={setSettingFormData} />
                </TabPanel>
                <TabPanel value={tabValue} index={'units'}>
                    <UnitTypeSettings unitTypes={unitTypes} />
                </TabPanel>
                <TabPanel value={tabValue} index={'misc'}>
                    <MiscSetting handleSubmit={handleSubmit} settingFormData={settingFormData} handleChange={handleChange} setSettingFormData={setSettingFormData} settings={settings} />
                </TabPanel>
                <TabPanel value={tabValue} index={'modules'}>
                    <ModuleSetting handleSubmit={handleSubmit} settingFormData={settingFormData} handleChange={handleChange} setSettingFormData={setSettingFormData} settings={settings} />
                </TabPanel>
                <TabPanel value={tabValue} index={'template'}>
                    <Template />
                </TabPanel>
                <TabPanel value={tabValue} index={'mail'}>
                    <MailSetting handleSubmit={handleSubmit} settingFormData={settingFormData} handleChange={handleChange} setSettingFormData={setSettingFormData} settings={settings} />
                </TabPanel>
                <TabPanel value={tabValue} index={'telegram'}>
                    <TelegramSetting handleSubmit={handleSubmit} settingFormData={settingFormData} handleChange={handleChange} setSettingFormData={setSettingFormData} settings={settings} />
                </TabPanel>
                <TabPanel value={tabValue} index={'loyalty'}>
                    <LoyaltyPointsSetting handleSubmit={handleSubmit} settingFormData={settingFormData} handleChange={handleChange} setSettingFormData={setSettingFormData} settings={settings} />
                </TabPanel>
                </MasterOnly>
            </Box>
        </AuthenticatedLayout>
    );
}
