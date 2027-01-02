import * as React from "react";
import { useState, useEffect } from "react";
import { router } from "@inertiajs/react";
import Button from "@mui/material/Button";
import TextField from "@mui/material/TextField";
import Dialog from "@mui/material/Dialog";
import DialogActions from "@mui/material/DialogActions";
import DialogContent from "@mui/material/DialogContent";
import DialogTitle from "@mui/material/DialogTitle";
import InputAdornment from "@mui/material/InputAdornment";
import PersonOutlinedIcon from "@mui/icons-material/PersonOutlined";
import EmailOutlinedIcon from "@mui/icons-material/EmailOutlined";
import PhoneOutlinedIcon from "@mui/icons-material/PhoneOutlined";
import WhatsAppIcon from "@mui/icons-material/WhatsApp";
import LocationOnOutlinedIcon from "@mui/icons-material/LocationOnOutlined";
import Box from "@mui/material/Box";
import Divider from "@mui/material/Divider";
import Typography from "@mui/material/Typography";
import Swal from "sweetalert2";
import axios from "axios";
import CustomFields, {
    customFieldValues,
    useCustomFields,
} from "@/Components/CustomFields";

function FieldIcon({ icon: Icon }) {
    return (
        <InputAdornment position="start">
            <Icon fontSize="small" sx={{ color: "rgba(0, 0, 0, 0.45)" }} />
        </InputAdornment>
    );
}

export default function FormDialog({
    open,
    handleClose,
    contact,
    contactType,
    onSuccess,
}) {
    const entity = contactType === "vendor" ? "vendor" : "customer";
    const contactCustomFields = useCustomFields(entity);

    const [formData, setFormData] = useState({
        name: "",
        email: "",
        phone: "",
        address: "",
        whatsapp:'',
        type: contactType, // Type of contact (customer or vendor)
    });

    const handleChange = (event) => {
        const { name, value } = event.target;
        setFormData((prevData) => ({
            ...prevData,
            [name]: value, // Update specific field based on name
        }));
    };

    // Update form state if the contact prop is filled
    useEffect(() => {
        if (contact) {
            setFormData({
                name: contact.name || "", // Update name if available
                email: contact.email || "", // Update email if available
                phone: contact.phone || "", // Update phone if available
                whatsapp: contact.whatsapp || "",
                address: contact.address || "", // Update address if available
                type: contact.type || "", // Update type if available
            });
        }
        else setFormData({
            name: "",
            email: "",
            phone: "",
            address: "",
            whatsapp: '',
            type: contactType,
        })
    }, [contact]); // Dependency array includes contact

    const handleSubmit = (event) => {
        event.preventDefault();

        const formData = new FormData(event.currentTarget);
        const formJson = Object.fromEntries(formData.entries());
        formJson.type = contactType;
        // Determine the endpoint based on whether we are editing or adding
        const endpoint = contact ? `/contact/${contact.id}` : "/contact";

        // Send form data via Axios
        axios
            .post(endpoint, formJson)
            .then((response) => {
                // Notify user of success
                Swal.fire({
                    title: "Success!",
                    text: "Successfully saved",
                    icon: "success",
                    position: "bottom-start",
                    showConfirmButton: false,
                    timer: 3000,
                    timerProgressBar: true,
                    toast: true,
                });
                handleClose(); // Close dialog on success
                setFormData({
                    name: "",
                    email: "",
                    phone: "",
                    address: "",
                    whatsapp: '',
                    type: contactType,
                })
                onSuccess(response.data.data);
            })
            .catch((error) => {
                console.error(
                    "Submission failed with errors:",
                    error.response.data.errors
                );

                // Show error message if submission fails
                Swal.fire({
                    title: "Error!",
                    text:
                        error.response.data.message ||
                        "An error occurred while saving.",
                    icon: "error",
                    // position: '-start',
                    showConfirmButton: true,
                });
            });
    };

    return (
        <>
            <Dialog
                open={open}
                onClose={handleClose}
                slotProps={{
                    paper: {
                        component: "form",
                        onSubmit: handleSubmit,
                    }
                }}
            >
                <DialogTitle>Contact Information</DialogTitle>
                <DialogContent>
                    {/* Collection Name */}
                    {/* Name of the contact (both customers and vendors) */}
                    <TextField
                        className="py-8 mb-4"
                        autoFocus
                        required
                        margin="dense"
                        id="name"
                        name="name"
                        label="Name"
                        placeholder={`Enter ${contactType === "vendor" ? "supplier" : "customer"} name`}
                        type="text"
                        fullWidth
                        variant="outlined" // Changed variant to "outlined"
                        value={formData.name} // Use formData object
                        onChange={handleChange} // Single handleChange for all fields
                        slotProps={{
                            input: {
                                startAdornment: <FieldIcon icon={PersonOutlinedIcon} />,
                            },
                        }}
                    />

                    {/* Contact's email */}
                    <TextField
                        className="py-8 mb-4"
                        margin="dense"
                        id="email"
                        name="email"
                        label="Email"
                        placeholder="name@example.com"
                        type="email"
                        fullWidth
                        variant="outlined" // Changed variant to "outlined"
                        value={formData.email} // Use formData object
                        onChange={handleChange}
                        slotProps={{
                            input: {
                                startAdornment: <FieldIcon icon={EmailOutlinedIcon} />,
                            },
                        }}
                    />

                    {/* Phone number */}
                    <TextField
                        className="py-8 mb-4"
                        margin="dense"
                        id="phone"
                        name="phone"
                        label="Phone"
                        placeholder="07XXXXXXXX"
                        type="text"
                        fullWidth
                        variant="outlined" // Changed variant to "outlined"
                        value={formData.phone} // Use formData object
                        onChange={handleChange}
                        slotProps={{
                            input: {
                                startAdornment: <FieldIcon icon={PhoneOutlinedIcon} />,
                            },
                        }}
                    />

                    {/* Whatsapp number */}
                    <TextField
                        className="py-8 mb-4"
                        margin="dense"
                        name="whatsapp"
                        placeholder="94XXXXXXXXX"
                        label="Whatsapp"
                        type="text"
                        fullWidth
                        variant="outlined" // Changed variant to "outlined"
                        value={formData.whatsapp} // Use formData object
                        onChange={handleChange}
                        slotProps={{
                            input: {
                                startAdornment: <FieldIcon icon={WhatsAppIcon} />,
                            },
                        }}
                    />

                    {/* Address */}
                    <TextField
                        className="py-8 mb-4"
                        margin="dense"
                        id="address"
                        name="address"
                        label="Address"
                        placeholder="Street, city"
                        type="text"
                        fullWidth
                        variant="outlined" // Changed variant to "outlined"
                        value={formData.address} // Use formData object
                        onChange={handleChange}
                        slotProps={{
                            input: {
                                startAdornment: <FieldIcon icon={LocationOnOutlinedIcon} />,
                            },
                        }}
                    />

                    {contactCustomFields.length > 0 && (
                        <Box sx={{ mt: 2 }}>
                            <Divider sx={{ mb: 2 }} />
                            <Typography variant="subtitle2" sx={{ mb: 1.5 }}>
                                Additional Information
                            </Typography>
                            <CustomFields
                                key={contact?.id ?? "new"}
                                entity={entity}
                                values={customFieldValues(contact?.meta_data)}
                                columns={1}
                            />
                        </Box>
                    )}
                </DialogContent>
                <DialogActions>
                    <Button onClick={handleClose}>Cancel</Button>
                    <Button type="submit">SAVE</Button>
                </DialogActions>
            </Dialog>
        </>
    );
}
