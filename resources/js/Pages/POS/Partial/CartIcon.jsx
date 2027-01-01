import {
    Badge
} from "@mui/material";
import { IconShoppingCart } from '@tabler/icons-react';

import { useSales as useCart } from '@/Context/SalesContext';

export default function CartIcon() {
    const { cartState, cartTotal, totalQuantity } = useCart();
    return (
        <Badge badgeContent={cartState.length} color="error">
        <IconShoppingCart size={22} stroke={1.8} />
    </Badge>
    );
}


