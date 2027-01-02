import React, { useState, useEffect, useContext } from 'react';
import { Autocomplete, TextField, Box, Divider, IconButton, Tooltip, Typography } from '@mui/material';
import {
    IconCalendar,
    IconCheck,
    IconClock,
    IconPencil,
    IconPlus,
    IconRefresh,
} from '@tabler/icons-react';
import FormDialog from '@/Pages/Contact/Partial/FormDialog';
import dayjs from 'dayjs';
import MUIDatePicker from '@/Components/ui/MUIDatePicker';
import MUITimePicker from '@/Components/ui/MUITimePicker';
import { useCurrencyFormatter } from '@/lib/currencyFormatter';

import { SharedContext } from '@/Context/SharedContext';

export default function CartItemsTop({ customers }) {
  const [open, setOpen] = useState(false);
  const [customerList, setCustomerList] = useState(customers);
  const [isDateTimeEditMode, setIsDateTimeEditMode] = useState(false);
  const formatCurrency = useCurrencyFormatter();
  const {
    selectedCustomer,
    setSelectedCustomer,
    saleDate,
    setSaleDate,
    saleTime,
    setSaleTime,
    isSaleTimeManual,
    setIsSaleTimeManual,
  } = useContext(SharedContext);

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

  // Reload the table after form success
  const handleFormSuccess = (contact) => {
    setCustomerList((prevCustomers) => {
      const newCustomer = { id: contact.id, name: contact.name, balance: contact.balance };

      const updatedCustomerList = [...prevCustomers, newCustomer];

      setSelectedCustomer(newCustomer);

      return updatedCustomerList;
    });
  };

  useEffect(() => {
    if (customerList) {
      const initialCustomer = customerList.find(customer => customer.id === 1) || customerList[0];
      setSelectedCustomer(initialCustomer || null);
    }
  }, [customers]);

  const handleTimeChange = (value) => {
    setIsSaleTimeManual(true);
    setSaleTime(value);
  };

  const handleTimeEditClick = () => {
    setIsDateTimeEditMode(true);
  };

  const handleTimeSave = () => {
    setIsDateTimeEditMode(false);
  };

  const handleTimeReset = () => {
    setIsSaleTimeManual(false);
    setSaleTime(dayjs().format('HH:mm'));
  };

  const formatPoints = (value) => {
    const points = Number(value || 0);
    return `${Number.isInteger(points) ? points : points.toFixed(2)} pts`;
  };

  const getCustomerLabel = (option) => {
    if (!option) return '';
    if (typeof option === 'string') return option;
    if (option.isCreateNew) return '+ Add new customer';
    return `${option.name} | ${formatCurrency(option.balance ?? 0)} | ${formatPoints(option.loyalty_points)}`;
  };

  const dateLabel = saleDate && dayjs(saleDate).isValid()
    ? dayjs(saleDate).format('DD MMM YYYY')
    : 'Date required';
  const parsedSaleTime = saleTime ? dayjs(`2000-01-01T${saleTime}`) : null;
  const timeLabel = parsedSaleTime && parsedSaleTime.isValid()
    ? parsedSaleTime.format('hh:mm A')
    : 'Time required';

  return (
    <Box
      sx={{
        width: '100%',
        my: { xs: 1, sm: 1.25 },
        display: 'flex',
        flexDirection: 'column',
        gap: 1,
      }}
    >
      {Array.isArray(customerList) && (
        <Autocomplete
          disablePortal
          options={optionsWithCreateNew}
          fullWidth
          value={selectedCustomer || null}
          getOptionKey={(option) => option.id}
          getOptionLabel={getCustomerLabel}
          renderOption={(props, option) => {
            const { key, ...optionProps } = props;
            if (option.isCreateNew) {
              return (
                <Box key={key}>
                  <Box
                    component="li"
                    {...optionProps}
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
              <Box
                key={key}
                component="li"
                {...optionProps}
                sx={{
                  display: 'flex',
                  justifyContent: 'space-between',
                  alignItems: 'center',
                  gap: 2,
                  width: '100%',
                }}
              >
                <span>{option.name}</span>
                <Typography
                  component="span"
                  variant="body2"
                  color="text.secondary"
                  sx={{ whiteSpace: 'nowrap' }}
                >
                  {formatCurrency(option.balance ?? 0)} · {formatPoints(option.loyalty_points)}
                </Typography>
              </Box>
            );
          }}
          onChange={(event, newValue) => {
            if (newValue?.isCreateNew) {
              setOpen(true);
              return;
            }
            setSelectedCustomer(newValue);
          }}
          size="small"
          renderInput={(params) => <TextField {...params} label="Customer" />}
        />
      )}

      {isDateTimeEditMode ? (
        <Box sx={{ display: 'flex', alignItems: 'center', gap: 1 }}>
          <Box sx={{ flex: 1, minWidth: 0 }}>
            <MUIDatePicker
              name="sale_date"
              label="Date"
              value={saleDate}
              onChange={setSaleDate}
              size="small"
            />
          </Box>
          <Box sx={{ flex: 1, minWidth: 0 }}>
            <MUITimePicker
              name="sale_time"
              label="Time"
              value={saleTime}
              onChange={handleTimeChange}
              size="small"
            />
          </Box>
          <Tooltip title="Save date and time">
            <IconButton
              size="small"
              onClick={handleTimeSave}
              color="primary"
              aria-label="Save date and time"
            >
              <IconCheck size={18} stroke={1.8} />
            </IconButton>
          </Tooltip>
          {isSaleTimeManual && (
            <Tooltip title="Reset to current time">
              <IconButton
                size="small"
                onClick={handleTimeReset}
                color="secondary"
                aria-label="Reset to current time"
              >
                <IconRefresh size={18} stroke={1.8} />
              </IconButton>
            </Tooltip>
          )}
        </Box>
      ) : (
        <Box
          sx={{
            display: 'flex',
            alignItems: 'center',
            gap: 1.5,
            px: 0.5,
          }}
        >
          <Box sx={{ display: 'flex', alignItems: 'center', gap: 0.5, color: 'text.secondary' }}>
            <IconCalendar size={15} stroke={1.8} />
            <Typography variant="body2">{dateLabel}</Typography>
          </Box>
          <Box sx={{ display: 'flex', alignItems: 'center', gap: 0.5, color: 'text.secondary' }}>
            <IconClock size={15} stroke={1.8} />
            <Typography variant="body2">{timeLabel}</Typography>
          </Box>
          <Box sx={{ flex: 1 }} />
          <Tooltip title="Edit date and time">
            <IconButton
              size="small"
              onClick={handleTimeEditClick}
              color="primary"
              aria-label="Edit date and time"
            >
              <IconPencil size={16} stroke={1.8} />
            </IconButton>
          </Tooltip>
        </Box>
      )}

      <FormDialog open={open} handleClose={handleClose} onSuccess={handleFormSuccess} contactType={'customer'} />
    </Box>
  );
}
