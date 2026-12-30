import * as React from 'react';
import { useState, useEffect } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import DataGridContainer from '@/Components/DataGridContainer';
import CustomPagination from '@/Components/CustomPagination';
import { Head, usePage, router } from '@inertiajs/react';
import Grid from '@mui/material/Grid';
import { Button, Box, IconButton } from '@mui/material';
import AddIcon from '@mui/icons-material/Add';

import { DataGrid } from '@mui/x-data-grid';

import FormDialog from './Partial/FormDialog';
import MasterOnly from '@/Components/MasterOnly';
import DeleteIcon from '@mui/icons-material/HighlightOff';
import axios from 'axios';
import Swal from 'sweetalert2';

const columns = (handleAction) => [
  {
    field: 'name', headerName: 'Name', width: 200,
    renderCell: (params) => (
      <MasterOnly fallback={<p className='font-bold'>{params.value}</p>}>
        <p className='cursor-pointer font-bold' onClick={() => handleAction(params.row, 'edit')}>
          {params.value}
        </p>
      </MasterOnly>
    )
  },
  { field: 'collection_type', headerName: 'Collection Type', width: 150 },
  {
    field: 'parent',
    headerName: 'Parent Collection',
    width: 180,
    renderCell: (params) => (
      <span className="text-gray-600">
        {params.row.parent ? params.row.parent.name : '—'}
      </span>
    )
  },
  { field: 'description', headerName: 'Description', width: 250 },
  { field: 'created_at', headerName: 'Created At', width: 150 },
  {
    field: 'action',
    headerName: 'Actions',
    width: 150,
    renderCell: (params) => (
      <>
        <MasterOnly>
          <IconButton onClick={() => handleAction(params.row, 'delete')} color='error' variant="filled">
            <DeleteIcon sx={{ fontSize: 22 }} />
          </IconButton>
        </MasterOnly>
      </>
    ),
  },
];

export default function Collection({ collections }) {
  const auth = usePage().props.auth.user;
  const [dataCollections, setDataCollections] = useState(collections);
  const [searchTerms, setSearchTerms] = useState({ per_page: 100 });
  const [open, setOpen] = useState(false);
  const [selectedCollection, setSelectedCollection] = useState(null);

  const refreshCollections = (url = window.location.pathname) => {
    const options = {
      preserveState: true,
      preserveScroll: true,
      only: ['collections'],
      onSuccess: (response) => {
        setDataCollections(response.props.collections);
      },
    };
    router.get(url, searchTerms, options);
  };

  const [initialized, setInitialized] = useState(false);
  useEffect(() => {
    if (!initialized) {
      setInitialized(true);
      return;
    }
    refreshCollections(window.location.pathname);
  }, [searchTerms]);

  const handleClickOpen = () => {
    setSelectedCollection(null);
    setOpen(true);
  };

  const handleAction = (collection, action) => {
    if (action === "edit") {
      setSelectedCollection(collection); // Set selected collection for editing
      setOpen(true);
    }
    else if (action === "delete") {
      console.log(collection.id);
      Swal.fire({
        title: 'Are you sure?',
        text: "You won't be able to revert this!",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete it!',
        cancelButtonText: 'No, cancel',
        reverseButtons: true
      }).then((result) => {
        if (result.isConfirmed) {

          axios.delete(`/collections/${collection.id}`)
            .then((response) => {
              Swal.fire(
                'Deleted!',
                'Collection has been deleted.',
                'success'
              );
              refreshCollections();
            })
            .catch((error) => {
              console.error(error);
              Swal.fire(
                'Error!',
                'Something went wrong.',
                'error'
              );
            });
        }
      });
    }
  }

  const handleClose = () => {
    setSelectedCollection(null);
    setOpen(false);
  };

  return (
    <AuthenticatedLayout>
      <Head title="Collections" />

      <Grid
        container
        spacing={2}
        sx={{ alignItems: "center", width: "100%", justifyContent: "end" }}
        size={12}
      >
        <Grid size={{ xs: 12, sm: "auto" }}>
          <MasterOnly>
            <Button
              variant="contained"
              color="success"
              size="small"
              startIcon={<AddIcon />}
              onClick={handleClickOpen}
              sx={{ height: 40 }}
            >
              Add Collection
            </Button>
          </MasterOnly>
        </Grid>
      </Grid>

      <DataGridContainer reserveBottom={80}>
        <DataGrid
          rows={dataCollections?.data ?? []}
          columns={columns(handleAction)}
          hideFooter
          slotProps={{
            toolbar: {
              showQuickFilter: true,
            },
          }}
        />
      </DataGridContainer>

      <Grid size={12} container sx={{ justifyContent: "end", alignItems: "center", mt: 2 }}>
        <CustomPagination
          refreshTable={refreshCollections}
          setSearchTerms={setSearchTerms}
          searchTerms={searchTerms}
          data={dataCollections}
        />
      </Grid>

      <FormDialog open={open} handleClose={handleClose} collection={selectedCollection} />
    </AuthenticatedLayout>
  );
}
