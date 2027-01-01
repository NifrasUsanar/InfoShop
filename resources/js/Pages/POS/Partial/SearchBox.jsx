import React, { useState, useContext, useRef, useEffect, useCallback } from "react";
import {
    Box,
    Divider,
    IconButton,
    TextField,
    Autocomplete,
} from "@mui/material";
import { usePage } from "@inertiajs/react";
import { IconSearch } from "@tabler/icons-react";
import axios from "axios";
import _ from "lodash";

import { useSales as useCart } from "@/Context/SalesContext";
import { SharedContext } from "@/Context/SharedContext";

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

export default function SearchBox({ sx }) {
    const return_sale = usePage().props.return_sale;
    const { setCartItemModalOpen, setSelectedCartItem } = useContext(SharedContext);

    const { addToCart, cartState } = useCart();
    const [loading, setLoading] = useState(false);
    const [search_query, setQuery] = useState("");
    const [options, setOptions] = useState([]);
    const [inputValue, setInputValue] = useState("");
    const searchRef = useRef(null);

    // The debounced search runs with the state of the first render, so the
    // cart is kept in a ref to always work on the current cart.
    const cartStateRef = useRef(cartState);
    useEffect(() => {
        cartStateRef.current = cartState;
    }, [cartState]);

    const addProductToCart = (product) => {
        if (product.discount_percentage && Number(product.discount_percentage) !== 0) {
            const discount = (product.price * product.discount_percentage) / 100;
            product.discount = discount;
        }

        product.quantity = 1;
        addToCart(product);

        // This one enables the same item added multiple times and also ensure only the reload product is added, by this, we can get the last added item of reload product so we can modify the cart item. becuase we are using cartindex as an id to update cart item
        if (product.product_type === "reload") {
            const currentCart = cartStateRef.current;
            const lastAddedIndex = currentCart.length > 0 ? currentCart.length : 0;
            product.cart_index = lastAddedIndex;
        }

        setSelectedCartItem(product);
        setCartItemModalOpen(true);
    };

    const fetchProducts = (query) => {
        const searchText = String(query || '').trim();

        if (searchText.length < 1) {
            return;
        }

        setLoading(true);
        axios
            .get(`/products/search`, {
                params: { search_query: searchText },
            }) // Send both parameters
            .then((response) => {
                const products = response.data.products || []; // Set options with response products
                setOptions(products);
                setLoading(false);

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
                console.error(error); // Log any errors
                setLoading(false);
            });
    };

    const debouncedFetchProducts = useCallback(
        _.debounce((search_query) => {
            fetchProducts(search_query);
        }, 300), // 500ms debounce delay
        []
    );

    useEffect(() => {
        if (searchRef.current) {
            searchRef.current.focus();
        }
        return () => {
            debouncedFetchProducts.cancel(); // Cleanup: Cancel pending debounced calls
        };
    }, [debouncedFetchProducts]);

    const onSearchInputChange = (e) => {
        const input = e.target.value;
        setQuery(input); // Update query state immediately for responsive UI

        const searchText = input.trim();

        if (!searchText) {
            debouncedFetchProducts.cancel();
            setOptions([]);
            return;
        }

        // A barcode/sku that is already known is looked up immediately,
        // without waiting for the debounce.
        if (findExactCode(options, searchText)) {
            debouncedFetchProducts.cancel();
            fetchProducts(searchText);
            return;
        }

        debouncedFetchProducts(searchText); // Call the debounced fetch logic
    };

    useEffect(() => {
        document.addEventListener("keydown", detectKyDown, true);
    }, [])

    const detectKyDown = (e) => {
        if (e.key === "ArrowUp") {
            e.preventDefault();
            const searchBox = document.getElementById('searchBox');
            if (searchBox) {
                searchBox.focus();
                searchBox.select();
            }
        }
    }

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
                    disabled={return_sale}
                    fullWidth
                    disableCloseOnSelect
                    freeSolo
                    options={options}
                    inputValue={inputValue}
                    handleHomeEndKeys
                    inputProps={{
                        'aria-label': 'Search products by name, barcode or SKU',
                    }}

                    onInputChange={(event, value) => {
                        setInputValue(value);
                    }}
                    // getOptionLabel={(option) => option.name || ''}
                    getOptionLabel={(option) =>
                        typeof option === "string"
                            ? option
                            : `${option.name} | ${option.barcode} ${option.sku ? `| ${option.sku}` : ""} | ${option.batch_number} | Rs.${option.price}`
                    }
                    getOptionKey={(option) => option.id + option.batch_id}
                    onChange={(event, product) => {
                        if (
                            product &&
                            typeof product === "object" &&
                            product.id
                        ) {
                            addToCart(product); // Add product to cart
                            product.quantity = 1

                            // This one enables the same item added multiple times and also ensure only the reload product is added, by this, we can get the last added item of reload product so we can modify the cart item. becuase we are using cartindex as an id to update cart item
                            if (product.product_type === "reload") {
                                const lastAddedIndex = cartState.length > 0 ? cartState.length : 0;
                                product.cart_index = lastAddedIndex;
                            }

                            setSelectedCartItem(product)
                            setCartItemModalOpen(true)
                        }
                    }}
                    renderInput={(params) => (
                        <TextField
                            {...params}
                            inputRef={searchRef}
                            fullWidth
                            placeholder="Search products, barcode or SKU"
                            id="searchBox"
                            onChange={
                                onSearchInputChange
                            }
                            onFocus={(event) => {
                                event.target.select();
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
                            }}
                        />
                    )}
                />

                <Divider sx={{ height: 28, m: 0.5 }} orientation="vertical" />
                <IconButton
                    type="button"
                    sx={{ p: "10px" }}
                    aria-label="search"
                >
                    <IconSearch size={22} stroke={1.8} />
                </IconButton>

            </Box>
        </>
    );
}
