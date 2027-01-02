import React, { useState, useContext, useRef, useEffect, useCallback } from "react";
import {
    Alert,
    Box,
    CircularProgress,
    Divider,
    IconButton,
    Snackbar,
    TextField,
    Autocomplete,
} from "@mui/material";
import { usePage } from "@inertiajs/react";
import { IconSearch } from "@tabler/icons-react";
import axios from "axios";
import _ from "lodash";

import { useSales as useCart } from "@/Context/SalesContext";
import { previewCartAddition } from "@/Context/useCartBase";
import { SharedContext } from "@/Context/SharedContext";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";

/**
 * A product whose barcode or sku is exactly the searched text.
 * Barcodes are scanned, so they are matched exactly and not by "contains".
 */
const findExactCode = (products, query) => {
    const needle = String(query || '').trim().toLowerCase();
    if (!needle || !Array.isArray(products)) return null;

    return products.find((product) =>
        (product.barcode && String(product.barcode).trim().toLowerCase() === needle) ||
        (product.sku && String(product.sku).trim().toLowerCase() === needle)
    ) || null;
};

export default function SearchBox({ sx, compact = false }) {
    const return_sale = usePage().props.return_sale;
    const formatCurrency = useCurrencyFormatter();
    const { setCartItemModalOpen, setSelectedCartItem } = useContext(SharedContext);

    const { addToCart, cartState } = useCart();
    const [loading, setLoading] = useState(false);
    const [search_query, setQuery] = useState("");
    const [options, setOptions] = useState([]);
    const [inputValue, setInputValue] = useState("");
    const [notice, setNotice] = useState("");
    const searchRef = useRef(null);

    // The debounced search runs with the state of the first render, so the
    // cart and sale mode are kept in refs to always work on current state.
    const cartStateRef = useRef(cartState);
    useEffect(() => {
        cartStateRef.current = cartState;
    }, [cartState]);

    const returnSaleRef = useRef(return_sale);
    useEffect(() => {
        returnSaleRef.current = return_sale;
    }, [return_sale]);

    const addProductToCart = (product) => {
        const quantityToAdd = returnSaleRef.current ? -1 : 1;
        const productToAdd = { ...product, quantity: quantityToAdd };

        if (productToAdd.discount_percentage && Number(productToAdd.discount_percentage) !== 0) {
            const discount = (productToAdd.price * productToAdd.discount_percentage) / 100;
            productToAdd.discount = discount;
        }

        const preview = previewCartAddition(
            cartStateRef.current,
            productToAdd,
            quantityToAdd
        );

        addToCart(productToAdd, quantityToAdd);

        setSelectedCartItem({
            ...productToAdd,
            quantity: preview.newQuantity,
            cart_index: preview.cartIndex,
        });
        setCartItemModalOpen(true);
    };

    const fetchProducts = (query, { notifyEmpty = false } = {}) => {
        const searchText = String(query || '').trim();

        if (searchText.length < 1) {
            return;
        }

        setNotice("");
        setLoading(true);
        axios
            .get(`/products/search`, {
                params: { search_query: searchText },
            })
            .then((response) => {
                const products = response.data.products || [];
                setOptions(products);
                setLoading(false);

                if (products.length === 0) {
                    if (notifyEmpty) {
                        setNotice(`No product found for "${searchText}".`);
                    }
                    return;
                }

                // An exact barcode/sku match is added right away, even when the
                // search returned more than one product.
                const exactMatch = findExactCode(products, searchText);
                // A single result is added as before, but only for queries long
                // enough to be meaningful (a one character query only lists
                // suggestions).
                const singleMatch = searchText.length > 2 && products.length === 1 ? products[0] : null;
                const productToAdd = exactMatch || singleMatch;

                if (productToAdd) {
                    addProductToCart(productToAdd);
                }
            })
            .catch((error) => {
                console.error(error);
                setLoading(false);
                setNotice("Product search failed. Please try again.");
            });
    };

    const debouncedFetchProducts = useCallback(
        _.debounce((query) => {
            fetchProducts(query);
        }, 300),
        []
    );

    useEffect(() => {
        if (searchRef.current) {
            searchRef.current.focus();
        }
        return () => {
            debouncedFetchProducts.cancel();
        };
    }, [debouncedFetchProducts]);

    const submitSearch = (rawQuery) => {
        const domValue = searchRef.current?.value;
        const searchText = String(
            rawQuery ?? (domValue !== undefined ? domValue : search_query || inputValue) ?? ""
        ).trim();

        if (!searchText) return;

        debouncedFetchProducts.cancel();
        const knownExact = findExactCode(options, searchText);

        if (knownExact) {
            setNotice("");
            addProductToCart(knownExact);
            return;
        }

        fetchProducts(searchText, { notifyEmpty: true });
    };

    const onSearchInputChange = (e) => {
        const input = e.target.value;
        setQuery(input);

        const searchText = input.trim();

        if (!searchText) {
            debouncedFetchProducts.cancel();
            setOptions([]);
            setNotice("");
            return;
        }

        // A barcode/sku that is already known is looked up immediately,
        // without waiting for the debounce.
        if (findExactCode(options, searchText)) {
            debouncedFetchProducts.cancel();
            fetchProducts(searchText);
            return;
        }

        debouncedFetchProducts(searchText);
    };

    useEffect(() => {
        document.addEventListener("keydown", detectKyDown, true);
    }, []);

    const detectKyDown = (e) => {
        if (e.key === "ArrowUp") {
            e.preventDefault();
            const searchBox = document.getElementById('searchBox');
            if (searchBox) {
                searchBox.focus();
                searchBox.select();
            }
        }
    };

    return (
        <>
            <Box
                elevation={0}
                sx={{
                    p: "2px 2px",
                    ml: { sm: "2rem", xs: '0.5rem' },
                    display: "flex",
                    alignItems: "center",
                    width: "100%",
                    height: "55px",
                    backgroundColor: "white",
                    borderRadius: "5px",
                    ...sx,
                }}
            >
                <Autocomplete
                    id="searchBox"
                    fullWidth
                    disableCloseOnSelect
                    freeSolo
                    options={options}
                    inputValue={inputValue}
                    handleHomeEndKeys
                    onInputChange={(event, value) => {
                        const nextValue = event?.type === "reset" ? "" : value;
                        setInputValue(nextValue);
                        if (event?.type === "reset") {
                            setQuery("");
                            setOptions([]);
                            setNotice("");
                        }
                    }}
                    getOptionLabel={(option) =>
                        typeof option === "string"
                            ? option
                            : [
                                  option.name,
                                  option.barcode,
                                  option.sku,
                                  option.batch_number,
                                  `${formatCurrency(option.price ?? 0)}${option.unit ? ` / ${option.unit}` : ""}`,
                              ]
                                  .filter(Boolean)
                                  .join(" | ")
                    }
                    getOptionKey={(option) => option.id + option.batch_id}
                    onChange={(event, product) => {
                        if (
                            product &&
                            typeof product === "object" &&
                            product.id
                        ) {
                            addProductToCart(product);
                        }
                    }}
                    noOptionsText="No products found"
                    renderInput={(params) => (
                        <TextField
                            {...params}
                            inputRef={searchRef}
                            fullWidth
                            size={compact ? "small" : "medium"}
                            placeholder="Search products, barcode or SKU"
                            id="searchBox"
                            onChange={onSearchInputChange}
                            onFocus={(event) => {
                                event.target.select();
                            }}
                            slotProps={{
                                ...params.slotProps,
                                htmlInput: {
                                    ...params.slotProps?.htmlInput,
                                    'aria-label': 'Search products by name, barcode or SKU',
                                    onKeyDown: (event) => {
                                        if (event.key === "Enter") {
                                            event.preventDefault();
                                            event.stopPropagation();
                                            submitSearch();
                                            return;
                                        }
                                        params.slotProps?.htmlInput?.onKeyDown?.(event);
                                    },
                                },
                            }}
                            sx={{
                                "& .MuiOutlinedInput-root": {
                                    "& fieldset": {
                                        border: "none", // Remove the border
                                    },
                                    "&:hover fieldset": {
                                        border: "none", // Remove border on hover
                                    },
                                    "&.Mui-focused fieldset": {
                                        border: "none", // Remove border when focused
                                    },
                                },
                                "& .MuiInputBase-input::placeholder": {
                                    color: "text.secondary",
                                    opacity: 1,
                                },
                            }}
                        />
                    )}
                />

                <Divider sx={{ height: 28, m: 0.5 }} orientation="vertical" />
                <IconButton
                    type="button"
                    sx={{ p: "10px" }}
                    aria-label="Search products"
                    onClick={() => submitSearch()}
                    disabled={loading}
                >
                    {loading ? (
                        <CircularProgress size={20} color="primary" />
                    ) : (
                        <IconSearch size={22} stroke={1.8} />
                    )}
                </IconButton>
            </Box>

            <Snackbar
                open={Boolean(notice)}
                autoHideDuration={2500}
                onClose={() => setNotice("")}
                anchorOrigin={{ vertical: "top", horizontal: "center" }}
            >
                <Alert
                    severity="warning"
                    variant="filled"
                    onClose={() => setNotice("")}
                    sx={{ width: "100%" }}
                >
                    {notice}
                </Alert>
            </Snackbar>
        </>
    );
}
