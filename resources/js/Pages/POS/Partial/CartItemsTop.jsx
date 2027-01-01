import React, { useState, useEffect, useContext } from 'react';
import { Autocomplete, TextField, Grid, Tooltip, Box, Divider, IconButton } from '@mui/material';
import { IconCheck, IconPencil, IconPlus, IconRefresh } from '@tabler/icons-react';
import FormDialog from '@/Pages/Contact/Partial/FormDialog';
import { usePage } from "@inertiajs/react";
import dayjs from 'dayjs';
import MUIDatePicker from '@/Components/ui/MUIDatePicker';
import MUITimePicker from '@/Components/ui/MUITimePicker';

import { SharedContext } from '@/Context/SharedContext';

export default function CartItemsTop({ customers }) {
  const return_sale = usePage().props.return_sale;
  const [open, setOpen] = useState(false);
  const [customerList, setCustomerList] = useState(customers)
  const [isTimeEditMode, setIsTimeEditMode] = useState(false);
  const { selectedCustomer, setSelectedCustomer, saleDate, setSaleDate, saleTime, setSaleTime, isSaleTimeManual, setIsSaleTimeManual } = useContext(SharedContext);

  // Special option for creating a new customer
  const CREATE_NEW_OPTION = {
    id: 'create-new',
    name: 'Add new customer',
    isCreateNew: true
  };

  // Include "Add new customer" at the top of the list
  const optionsWithCreateNew = [CREATE_NEW_OPTION, ...customerList];

  const handleClose = () => {
    setOpen(false);
  };

  //   Reload the table after form success
  const handleFormSuccess = (contact) => {

    setCustomerList((prevCustomers) => {
      // Create the new customer object
      const newCustomer = { id: contact.id, name: contact.name, balance: contact.balance };

      // Update the customer list
      const updatedCustomerList = [...prevCustomers, newCustomer];

      // Select the newly added customer directly
      setSelectedCustomer(newCustomer); // Set selected customer to the new customer

      return updatedCustomerList; // Return the updated list
    });
  };

  useEffect(() => {
    if (customerList) {
      const initialCustomer = customerList.find(customer => customer.id === 1) || customerList[0];
      setSelectedCustomer(initialCustomer || null);
    }
  }, [customers]);


  const handleTimeEditClick = () => {
    setIsSaleTimeManual(true); // Stop auto-updates immediately
    setIsTimeEditMode(true);
  };

  const handleTimeSave = () => {
    setIsTimeEditMode(false);
  };

  const handleTimeReset = () => {
    setIsSaleTimeManual(false); // Resume auto-updates
    setSaleTime(dayjs().format('HH:mm')); // Set to current time immediately
  };

  return (
    <Box sx={{ width: '100%' }}>
      <Grid container spacing={2} sx={{ width: '100%', marginY: { xs: '1rem', sm: '1.2rem' }, alignItems: 'center', justifyContent: 'space-between', flexDirection: { xs: 'column-reverse', sm: 'row' } }}>
      <Tooltip
        title={!saleDate ? "Sale date is required" : ""}
        arrow
        placement="top"
        open={!saleDate}
        disableHoverListener
        slotProps={{
          popper: { disablePortal: true },
        }}
      >
        <Grid size={{ xs: 12, sm: 6 }} sx={{ width: '100%' }}>
          <MUIDatePicker
            name="sale_date"
            label="Date"
            value={saleDate}
            onChange={setSaleDate}
            size="small"
          />
        </Grid>
      </Tooltip>

      <Tooltip
        title={!saleTime ? "Sale time is required" : ""}
        arrow
        placement="top"
        open={!saleTime}
        disableHoverListener
        slotProps={{
          popper: { disablePortal: true },
        }}
      >
        <Grid size={{ xs: 12, sm: 6 }} sx={{ width: '100%' }}>
          {isTimeEditMode ? (
            <Box sx={{ display: 'flex', gap: 1, alignItems: 'center' }}>
              <MUITimePicker
                name="sale_time"
                label="Time"
                value={saleTime}
                onChange={setSaleTime}
                size="small"
                sx={{ flex: 1 }}
              />
              <IconButton
                size="small"
                onClick={handleTimeSave}
                color="primary"
                title="Save time"
                aria-label="Save time"
              >
                <IconCheck size={18} stroke={1.8} />
              </IconButton>
            </Box>
          ) : (
            <Box sx={{ display: 'flex', gap: 1, alignItems: 'center' }}>
              <TextField
                name="sale_time"
                label="Time"
                value={dayjs(saleTime, 'HH:mm').format('hh:mm A')}
                size="small"
                fullWidth
                disabled
                slotProps={{
                  input: {
                    readOnly: true,
                  }
                }}
              />
              <IconButton
                size="small"
                onClick={handleTimeEditClick}
                color="primary"
                title="Edit time"
                aria-label="Edit time"
              >
                <IconPencil size={18} stroke={1.8} />
              </IconButton>
              {isSaleTimeManual && (
                <IconButton
                  size="small"
                  onClick={handleTimeReset}
                  color="secondary"
                  title="Reset to current time"
                  aria-label="Reset to current time"
                >
                  <IconRefresh size={18} stroke={1.8} />
                </IconButton>
              )}
            </Box>
          )}
        </Grid>
      </Tooltip>

      <Grid size={{ xs: 12, sm: 12 }} width={'100%'}>
        {Array.isArray(customerList) && (
          <Autocomplete
            disablePortal
            options={optionsWithCreateNew}
            fullWidth
            value={selectedCustomer || null}
            getOptionKey={(option) => option.id}
            getOptionLabel={(option) => {
              if (option.isCreateNew) {
                return '+ Add new customer';
              }
              return typeof option === 'string' ? option : option.name + ' | ' + parseFloat(option.balance).toFixed(2) + ' | ' + parseFloat(option.loyalty_points || 0) + ' pts';
            }}
            renderOption={(props, option) => {
              if (option.isCreateNew) {
                return (
                  <Box>
                    <Box
                      component="li"
                      {...props}
                      sx={{
                        color: 'primary.main',
                        fontWeight: 600,
                        py: 1.5,
                        display: 'flex',
                        alignItems: 'center',
                        gap: 1,
                        '&:hover': {
                          backgroundColor: 'primary.100',
                          color: 'primary.900'
                        }
                      }}
                    >
                      <IconPlus size={18} stroke={1.8} />
                      Add new customer
                    </Box>
                    <Divider sx={{ mt: 1 }} />
                  </Box>
                );
              }
              return (
                <Box component="li" {...props}>
                  {option.name} | {parseFloat(option.balance).toFixed(2)} | {parseFloat(option.loyalty_points || 0)} pts
                </Box>
              );
            }}
            onChange={(event, newValue) => {
              // Check if "Add new customer" option was selected
              if (newValue?.isCreateNew) {
                setOpen(true); // Open the form dialog
                return; // Don't set this as the selected customer
              }
              setSelectedCustomer(newValue);
            }}
            size='small'
            renderInput={(params) => <TextField {...params} label="Customer" />}
          />
        )}
      </Grid>

      <FormDialog open={open} handleClose={handleClose} onSuccess={handleFormSuccess} contactType={'customer'} />
      </Grid>
    </Box>
  );
}
