import * as React from "react";
import { useState, useEffect } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router, Link } from "@inertiajs/react";
import Grid from "@mui/material/Grid";
import {
    Button,
    Box,
    TextField,
    IconButton,
    Chip,
    InputAdornment,
} from "@mui/material";
import FindReplaceIcon from "@mui/icons-material/FindReplace";
import SearchIcon from "@mui/icons-material/Search";
import AddIcon from '@mui/icons-material/Add';
import DeleteIcon from '@mui/icons-material/HighlightOff';
import dayjs from "dayjs";
import Swal from "sweetalert2";
import axios from "axios";
import numeral from "numeral";

import { DataGrid } from "@mui/x-data-grid";
import CustomPagination from "@/Components/CustomPagination";
import DataGridContainer from "@/Components/DataGridContainer";
import EmployeeDialog from "./Partials/EmployeeDialog";
import SalaryFormDialog from "./Partials/SalaryFormDialog";
import EmployeeBalanceDialog from "./Partials/EmployeeBalanceDialog";
import PrintIcon from "@mui/icons-material/Print";
import { data } from "autoprefixer";
import DateRangeFilter from "@/Components/ui/DateRangeFilter";
import FilterDialog from "@/Components/FilterDialog";

const columns = (handleRowClick) => [
    { field: "id", headerName: "ID", width: 80 },
    {
        field: "name",
        headerName: "Name",
        width: 200,
        renderCell: (params) => (
            <Link underline="hover" href='#' className='hover:underline' onClick={(event) => { event.preventDefault(); handleRowClick(params.row, 'employee_edit'); }}>
                <p className='font-bold'>{params.value}</p>
            </Link>
        ),
    },
    {
        field: "contact_number",
        headerName: "Contact Number",
        width: 150,
    },
    {
        field: "address",
        headerName: "Address",
        width: 300,
    },
    {
        field: "joined_at",
        headerName: "Joined At",
        width: 120,
        renderCell: (params) => {
            return dayjs(params.value).format("YYYY-MM-DD");
        },
    },
    {
        field: "salary",
        headerName: "Salary",
        width: 180,
        align: 'right', headerAlign: 'right',

        renderCell: (params) => (
            <Button
                onClick={() => handleRowClick(params.row, 'add_salary')}
                variant="text"
                fullWidth
                sx={{
                    textAlign: "left",
                    fontWeight: "bold",
                    justifyContent: "flex-end",
                }}
            >
                {numeral(params.value).format('0,0.00') + ' / ' + params.row.salary_frequency}
            </Button>
        ),
    },
    {
        field: "balance",
        headerName: "Balance",
        width: 120,
        align: 'right', headerAlign: 'right',
        renderCell: (params) => (
            <Button
                onClick={() => handleRowClick(params.row, 'update_balance')}
                variant="text"
                fullWidth
                sx={{
                    textAlign: "left",
                    fontWeight: "bold",
                    justifyContent: "flex-end",
                }}
            >
                {numeral(params.value).format('0,0.00')}
            </Button>
        ),
    },
    {
        field: "role",
        headerName: "Role",
        width: 120,
    },
    {
        field: "status",
        headerName: "Status",
        width: 120,
    },
    {
        field: 'action',
        headerName: 'Actions',
        width: 150, align: 'right', headerAlign: 'right',
        renderCell: (params) => (
            <>
            <Link href={"/employee-balance-log?employee=" + params.row.id}>
            <IconButton sx={{ ml: '0.3rem' }} color="primary">
                    <PrintIcon />
                </IconButton>
            </Link>
                
                <IconButton sx={{ ml: '0.3rem' }} color="error" onClick={() => handleRowClick(params.row, "delete_employee")}>
                    <DeleteIcon sx={{ fontSize: 22 }} />
                </IconButton>
            </>
        ),
    },
];

export default function Employee({ employees, stores, }) {
    const [dataEmployees, setDataEmployees] = useState(employees);
    const [totalEmployees, setTotalEmployees] = useState(0)
    const [employeeModalOpen, setEmployeeModalOpen] = useState(false)
    const [salaryModalOpen, setSalaryModalOpen] = useState(false)
    const [balanceModalOpen, setBalanceModalOpen] = useState(false)
    const [selectedEmployee, setSelectedEmployee] = useState(0)

    const [searchTerms, setSearchTerms] = useState({
        start_date: '',
        end_date: '',
        role: '',
        search_query: "",
    });

    const handleRowClick = (employee, action) => {
        setSelectedEmployee(employee);
        if (action == 'employee_edit') {
            setEmployeeModalOpen(true);
        }
        else if (action == "update_balance") {
            setBalanceModalOpen(true)
        }
        else if (action === 'delete_employee') {
            deleteEmployee(employee.id);
        }
        else if (action == "add_salary") {
            setSalaryModalOpen(true)
        }
    };

    const deleteEmployee = (employeeID) => {
        Swal.fire({
            title: "Do you want to remove the record?",
            showDenyButton: true,
            confirmButtonText: "YES",
            denyButtonText: `NO`,
        }).then((result) => {
            if (result.isConfirmed) {
                axios.post(`/employee/${employeeID}/delete`)
                    .then((response) => {
                        const updatedData = dataEmployees.data.filter((item) => item.id !== employeeID);
                        setDataEmployees({ ...dataEmployees, data: updatedData });
                        Swal.fire({
                            title: "Success!",
                            text: response.data.message,
                            icon: "success",
                            showConfirmButton: false,
                            timer: 2000,
                            timerProgressBar: true,
                        });
                    })
                    .catch((error) => {
                        console.error("Deletion failed with errors:", error);
                    });
            }
        });
    }

    const refreshEmployees = (url) => {
        const options = {
            preserveState: true, // ```jsx
            preserveScroll: true, // Preserves the current scroll position
            only: ["employees"], // Only reload specified properties
            onSuccess: (response) => {
                setDataEmployees(response.props.employees);
            },
        };
        router.get(url, searchTerms, options);
    };

    //Get total employees
    useEffect(() => {
        const total = Object.values(dataEmployees.data).reduce((accumulator, current) => {
            return accumulator + parseFloat(current.balance);
        }, 0);
        setTotalEmployees(total);
    }, [dataEmployees]);

    useEffect(() => {
                refreshEmployees(window.location.pathname);
            }, [searchTerms]);

    const handleSearchChange = (e) => {
        const { name, value } = e.target;
        setSearchTerms((prev) => ({ ...prev, [name]: value }));
    };

    const handleEmployeeClickOpen = () => {
        setSelectedEmployee(null);
        setEmployeeModalOpen(true);
    };

    const activeFilterCount = [
        Boolean(searchTerms.start_date || searchTerms.end_date),
    ].filter(Boolean).length;

    const clearFilters = () => {
        setSearchTerms((prev) => ({
            ...prev,
            start_date: "",
            end_date: "",
            search_query: prev.search_query,
        }));
    };

    return (
        <AuthenticatedLayout>
            <Head title="Employees" />
            <Box
                sx={{
                    display: "flex",
                    alignItems: "center",
                    justifyContent: "flex-end",
                    flexWrap: "wrap",
                    gap: 1.5,
                    mt: 1,
                    mb: 1,
                }}
            >
                {activeFilterCount > 0 && (
                    <Box
                        sx={{
                            display: "flex",
                            alignItems: "center",
                            flexWrap: { xs: "nowrap", sm: "wrap" },
                            gap: 1,
                            width: { xs: "100%", sm: "auto" },
                            overflowX: { xs: "auto", sm: "visible" },
                            "& .MuiChip-root": { flexShrink: 0 },
                        }}
                    >
                        {(searchTerms.start_date || searchTerms.end_date) && (
                            <Chip
                                size="small"
                                label={`Date: ${searchTerms.start_date || "Any"} → ${searchTerms.end_date || "Any"}`}
                                onDelete={() =>
                                    setSearchTerms((prev) => ({
                                        ...prev,
                                        start_date: "",
                                        end_date: "",
                                    }))
                                }
                            />
                        )}
                    </Box>
                )}

                <Box
                    sx={{
                        display: "flex",
                        alignItems: "center",
                        flexWrap: "wrap",
                        gap: 1,
                        width: { xs: "100%", sm: "auto" },
                        flex: { xs: "1 1 100%", sm: "0 0 auto" },
                    }}
                >
                    <TextField
                        name="search_query"
                        placeholder="Search employees by name"
                        value={searchTerms.search_query}
                        onChange={handleSearchChange}
                        size="small"
                        sx={{
                            flex: { xs: "1 1 170px", sm: "0 0 280px" },
                            minWidth: 0,
                            height: 40,
                        }}
                        slotProps={{
                            input: {
                                startAdornment: (
                                    <InputAdornment position="start">
                                        <SearchIcon fontSize="small" />
                                    </InputAdornment>
                                ),
                            },
                        }}
                    />

                    <FilterDialog
                        title="Filter employees"
                        activeFilterCount={activeFilterCount}
                        onClear={clearFilters}
                    >
                        <DateRangeFilter
                            startDate={searchTerms.start_date}
                            endDate={searchTerms.end_date}
                            onChange={(start, end) =>
                                setSearchTerms((prev) => ({
                                    ...prev,
                                    start_date: start,
                                    end_date: end,
                                }))
                            }
                            periodSize={{ xs: 12, sm: 6 }}
                            startSize={{ xs: 12, sm: 6 }}
                            endSize={{ xs: 12, sm: 6 }}
                        />
                    </FilterDialog>

                    <Button
                        variant="contained"
                        onClick={() => handleEmployeeClickOpen()}
                        sx={{ height: 40, whiteSpace: "nowrap" }}
                        startIcon={<AddIcon />}
                        size="small"
                        color="success"
                    >
                        Add Employee
                    </Button>
                </Box>
            </Box>

            <DataGridContainer reserveBottom={80}>
                <DataGrid
                    rows={dataEmployees?.data}
                    columns={columns(handleRowClick)}
                    initialState={{
                        columns: {
                            columnVisibilityModel: {
                                // Hide columns status and traderName, the other columns will remain visible
                                address: false,
                                email: false,
                                created_at: false,
                                joined_at: false,
                            },
                        },
                    }}
                    hideFooter
                />
            </DataGridContainer>
            <Grid size={12} container spacing={2} sx={{ justifyContent: "end", alignItems: "center", mt: 2 }}>
                <Chip size="large" label={'Total Balance:' + numeral(totalEmployees).format('0,0')} color="primary" />
                <CustomPagination
                    refreshTable={refreshEmployees}
                   setSearchTerms={setSearchTerms}
                    searchTerms={searchTerms}
                    data={dataEmployees}
                ></CustomPagination>
            </Grid>

            <EmployeeDialog
                open={employeeModalOpen}
                setOpen={setEmployeeModalOpen}
                employee={selectedEmployee}
                stores={stores}
                refreshEmployees={refreshEmployees}
            />
            {selectedEmployee ? (
                <>
                    <SalaryFormDialog
                        open={salaryModalOpen}
                        employee={selectedEmployee}
                        stores={stores}
                        refreshEmployees={refreshEmployees}
                        setOpen={setSalaryModalOpen}
                    />

                    <EmployeeBalanceDialog
                        open={balanceModalOpen}
                        employee={selectedEmployee}
                        stores={stores}
                        refreshEmployees={refreshEmployees}
                        setOpen={setBalanceModalOpen}
                    />

                </>
            ) : null}
        </AuthenticatedLayout>
    );
}
