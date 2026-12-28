import { useEffect } from 'react';
import { usePage } from '@inertiajs/react';

import { useSales } from '@/Context/SalesContext';

/**
 * Loads the lines of the sale being edited into the cart.
 *
 * The edit-sale cart starts empty (see POS.jsx) and every line of the stored
 * snapshot is added back once per page view. Must be rendered inside the
 * SalesProvider and above anything that unmounts (e.g. the POS layout switch),
 * otherwise an edit in progress would be reset to the snapshot.
 */
export function useEditSaleCartSnapshot() {
    const edit_sale = usePage().props.edit_sale;
    const sale_data = usePage().props.sale_data;
    const { emptyCartItemsOnly, addToCart } = useSales();

    useEffect(() => {
        if (edit_sale && sale_data?.cart_snapshot) {
            emptyCartItemsOnly();
            const cartItems = JSON.parse(sale_data.cart_snapshot);
            cartItems.forEach((item) => {
                addToCart(item, item.quantity);
            });
        }
    }, [edit_sale, sale_data?.cart_snapshot]);
}

export default useEditSaleCartSnapshot;
