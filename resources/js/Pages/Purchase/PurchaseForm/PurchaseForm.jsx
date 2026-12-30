import * as React from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { useState, useEffect, useContext } from "react";
import { Head, Link } from "@inertiajs/react";
import {
    Box,
    Divider,
    Typography,
     Grid,
    InputLabel,
    IconButton,
    Autocomplete,
    TextField,
    Select,
    MenuItem,
    FormControl,
    Breadcrumbs
} from "@mui/material";
import HomeIcon from "@mui/icons-material/Home";
import Swal from "sweetalert2";
import axios from "axios";

import PersonAddIcon from "@mui/icons-material/PersonAdd";
import ContactFormModal from "@/Pages/Contact/Partial/FormDialog";
import ProductSearch from "./ProductSearch";
import PurchaseCartItems from "./PurchaseCartItems";
import PaymentsCheckoutDialog from "@/Components/PaymentsCheckoutDialog";
import PurchaseAppBar from "./PurchaseAppBar";
import dayjs from 'dayjs';
import MUIDatePicker from "@/Components/ui/MUIDatePicker";

import { usePurchase } from "@/Context/PurchaseContext";
import { SharedContext } from "@/Context/SharedContext";

export default function PurchaseForm({ vendors, purchase, stores }) {
    const { cartState, cartTotal, } = usePurchase();
    const { selectedVendor, setSelectedVendor } = useContext(SharedContext);

    const [open, setOpen] = useState(false);
    const [vendorList, setvendorList] = useState(vendors);
    const [openPayment, setOpenPayment] = useState(false);

    const handleClose = () => {
        setOpen(false);
    };

    //   Set selectedVendor state after form success
    const handleFormSuccess = (contact) => {
        setvendorList((prevvendors) => {
            // Create the new vendor object
            const newvendor = {
                id: contact.id,
                name: contact.name,
                balance: contact.balance,
            };

            // Update the vendor list
            const updatedvendorList = [...prevvendors, newvendor];

            // Select the newly added vendor directly
            setSelectedVendor(newvendor); // Set selected vendor to the new vendor

            return updatedvendorList; // Return the updated list
        });
    };

    useEffect(() => {
        if (!Array.isArray(vendorList) || vendorList.length === 0) {
            setSelectedVendor(null);
            return;
        }

        // Start with the first supplier, not id 1 (id 1 is the walk-in
        // customer, never a vendor). A vendor already picked stays picked as
        // long as it is still in the list.
        setSelectedVendor((current) => {
            if (current && vendorList.some((vendor) => String(vendor.id) === String(current.id))) {
                return current;
            }

            return vendorList[0];
        });
    }, [vendors]);

    const handleSubmit = (event) => {
        event.preventDefault();
        const submittedFormData = new FormData(event.currentTarget);
        const formJson = Object.fromEntries(submittedFormData.entries());
        formJson.cartItems = cartState
        formJson.total_amount = cartTotal
        formJson.amount_paid = cartTotal

        axios.post('/purchase/store', formJson)
        .then((resp) => {
            Swal.fire({
                title: "Success!",
                text: resp.data.message,
                icon: "success",
                showConfirmButton: false,
                timer: 2000,
                timerProgressBar: true,
            });     
        })
        .catch((error) => {
            console.error("Submission failed with errors:", error);
            console.log(formJson);
        });
    }

    const [purchaseForm, setPurchaseForm] = useState({
        store_id: stores[0].id,
        reference_no: '',
        purchase_date: dayjs().format('YYYY-MM-DD'), // default to today's date
    });

      // Handle changes for store, reference_no, and purchase_date
    const handlePurchaseForm = (e) => {
        const { name, value } = e.target;

        // Update the purchaseData state dynamically based on field name
        setPurchaseForm({
        ...purchaseForm,
        [name]: value, // Dynamically update the state based on input name
        });
    };

    return (
        <AuthenticatedLayout>
            <Head title="Add Purchase" />

            <Box className="mb-10">
                <Breadcrumbs aria-label="breadcrumb">
                    <Link
                        underline="hover"
                        sx={{ display: "flex", alignItems: "center" }}
                        color="inherit"
                        href="/"
                    >
                        <HomeIcon
                            sx={{ mr: 0.5, mb: "3px" }}
                            fontSize="inherit"
                        />
                        Home
                    </Link>
                    <Link underline="hover" color="inherit" href="/purchases">
                        Purchases
                    </Link>
                    <Typography sx={{ color: "text.primary" }}>
                        {purchase ? "Edit Product" : "Add Purchase"}
                    </Typography>
                </Breadcrumbs>
            </Box>

            <form
                id="purchase-form"
                encType="multipart/form-data"
                onSubmit={handleSubmit}
            >
                <Grid container spacing={2} sx={{ alignItems: "center" }}>
                    <Grid size={{ xs: 12, sm: 6, md: 3 }}>
                        <FormControl fullWidth size="small">
                            <InputLabel id="purchase-store-label">Store</InputLabel>
                            <Select
                                labelId="purchase-store-label"
                                value={purchaseForm.store_id}
                                label="Store"
                                onChange={handlePurchaseForm}
                                required
                                name="store_id"
                            >
                                {stores.map((store) => (
                                    <MenuItem key={store.id} value={store.id}>
                                        {store.name}
                                    </MenuItem>
                                ))}
                            </Select>
                        </FormControl>
                    </Grid>
                    <Grid size={{ xs: 12, sm: 6, md: 3 }}>
                        <TextField
                            label="Reference No"
                            name="reference_no"
                            value={purchaseForm.reference_no}
                            onChange={handlePurchaseForm}
                            fullWidth
                            size="small"
                            required
                        />
                    </Grid>
                    <Grid size={{ xs: 12, sm: 6, md: 3 }}>
                        <MUIDatePicker
                            label="Purchase Date"
                            name="purchase_date"
                            size="small"
                            value={purchaseForm.purchase_date}
                            onChange={(value) =>
                                handlePurchaseForm({
                                    target: { name: "purchase_date", value },
                                })
                            }
                        />
                    </Grid>
                    <Grid size={{ xs: 12, sm: 6, md: 3 }}>
                        <Box sx={{ display: "flex", alignItems: "center", gap: 1.5 }}>
                            {Array.isArray(vendorList) && (
                                <Autocomplete
                                    disablePortal
                                    options={vendorList}
                                    required
                                    size="small"
                                    value={selectedVendor || null}
                                    getOptionKey={(option) => option.id}
                                    getOptionLabel={(option) =>
                                        typeof option === "string" ? option : option.name
                                    }
                                    renderOption={(props, option) => {
                                        const { key, ...optionProps } = props;

                                        return (
                                            <li key={key ?? option.id} {...optionProps}>
                                                {option.name}
                                                <Typography
                                                    component="span"
                                                    variant="body2"
                                                    color="text.secondary"
                                                    sx={{ ml: 1 }}
                                                >
                                                    {Number(option.balance ?? 0).toFixed(2)}
                                                </Typography>
                                            </li>
                                        );
                                    }}
                                    onChange={(event, newValue) => {
                                        setSelectedVendor(newValue);
                                    }}
                                    renderInput={(params) => (
                                        <TextField {...params} label="Vendor" size="small" />
                                    )}
                                    sx={{ flex: 1, minWidth: 0 }}
                                />
                            )}
                            <IconButton
                                onClick={() => setOpen(true)}
                                aria-label="Add supplier"
                                sx={{
                                    bgcolor: "success.main",
                                    color: "white",
                                    width: 40,
                                    height: 40,
                                    flexShrink: 0,
                                    borderRadius: 1,
                                    "&:hover": {
                                        bgcolor: "success.dark",
                                    },
                                }}
                            >
                                <PersonAddIcon fontSize="small" />
                            </IconButton>
                        </Box>
                        <ContactFormModal
                            open={open}
                            handleClose={handleClose}
                            onSuccess={handleFormSuccess}
                            contactType={"vendor"}
                        />
                    </Grid>
                </Grid>
            </form>

            <Divider sx={{ my: "1rem" }} />
            <ProductSearch></ProductSearch>
            <Divider sx={{ my: "1rem" }} />
            
            <PurchaseCartItems />

            <PurchaseAppBar setOpenPayment={setOpenPayment} selectedVendor={selectedVendor} disable={!purchaseForm.reference_no}></PurchaseAppBar>
            <PaymentsCheckoutDialog
                open={openPayment}
                setOpen={setOpenPayment}
                useCart={usePurchase}
                selectedContact={selectedVendor}
                formData={purchaseForm}
            />
            
        </AuthenticatedLayout>
    );
}
