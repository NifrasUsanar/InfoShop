import React, { useContext } from "react";
import Card from "@mui/material/Card";
import CardContent from "@mui/material/CardContent";
import { Box, Typography } from "@mui/material";
import { IconPackage } from "@tabler/icons-react";
import { usePage } from "@inertiajs/react";

import { useSales as useCart } from "@/Context/SalesContext";
import { previewCartAddition } from "@/Context/useCartBase";
import { SharedContext } from "@/Context/SharedContext";
import { useCurrencyFormatter } from "@/lib/currencyFormatter";

export default function ProductItem({ product }) {
    const return_sale = usePage().props.return_sale;
    const formatCurrency = useCurrencyFormatter();

    const { name, price, image_url } = product;
    const { addToCart, cartState } = useCart();
    const { setCartItemModalOpen, setSelectedCartItem } = useContext(SharedContext);

    const handleAdd = () => {
        const quantityToAdd = return_sale ? -1 : 1;
        const productToAdd = { ...product, quantity: quantityToAdd };

        if (productToAdd.discount_percentage && Number(productToAdd.discount_percentage) !== 0) {
            const discount = (productToAdd.price * productToAdd.discount_percentage) / 100;
            productToAdd.discount = discount;
        }

        const preview = previewCartAddition(
            cartState,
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

    return (
        <Card
            elevation={1}
            role="button"
            tabIndex={0}
            aria-label={`Add ${name}`}
            onClick={handleAdd}
            onKeyDown={(event) => {
                if (event.key === "Enter" || event.key === " ") {
                    event.preventDefault();
                    handleAdd();
                }
            }}
            sx={{
                height: "100%",
                position: "relative",
                display: "flex",
                flexDirection: "column",
                cursor: "pointer",
                "&:focus-visible": {
                    outline: "2px solid",
                    outlineColor: "primary.main",
                    outlineOffset: 2,
                },
            }}
        >
            <Box
                sx={{
                    width: "100%",
                    height: 84,
                    flexShrink: 0,
                    bgcolor: "grey.100",
                    color: "text.disabled",
                    display: "flex",
                    alignItems: "center",
                    justifyContent: "center",
                    overflow: "hidden",
                }}
            >
                {image_url ? (
                    <Box
                        component="img"
                        src={image_url}
                        alt={name}
                        sx={{
                            width: "100%",
                            height: "100%",
                            objectFit: "cover",
                        }}
                    />
                ) : (
                    <IconPackage size={28} stroke={1.5} />
                )}
            </Box>

            <CardContent
                sx={{
                    flexGrow: 1,
                    width: "100%",
                    p: 1,
                    display: "flex",
                    flexDirection: "column",
                    alignItems: "center",
                    justifyContent: "space-between",
                    gap: 0.5,
                    "&:last-child": { pb: 1 },
                }}
            >
                <Typography
                    variant="body2"
                    title={name}
                    sx={{
                        fontWeight: 600,
                        lineHeight: 1.3,
                        textAlign: "center",
                        minHeight: "2.6em",
                        display: "-webkit-box",
                        WebkitLineClamp: 2,
                        WebkitBoxOrient: "vertical",
                        overflow: "hidden",
                        overflowWrap: "anywhere",
                    }}
                >
                    {name}
                </Typography>

                <Typography
                    variant="body2"
                    sx={{
                        fontWeight: 700,
                        fontVariantNumeric: "tabular-nums",
                        minHeight: "1.4em",
                    }}
                >
                    {price > 0 ? formatCurrency(price, false) : " "}
                </Typography>
            </CardContent>
        </Card>
    );
}
