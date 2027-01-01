import { useReducer, useEffect } from 'react';
import axios from 'axios';

// Define a generic cart reducer
const cartReducer = (state, action) => {
  switch (action.type) {
    case 'ADD_TO_CART': {
      const cart = [...state];
      const existingProductIndex =
        action.payload.add_new_item === true
          ? -1
          : cart.findIndex(
              (item) =>
                item.id === action.payload.id &&
                item.batch_number === action.payload.batch_number &&
                (item.product_type !== 'custom' && item.product_type !== 'reload')
            );

      if (existingProductIndex !== -1) {
        // Item found, so just increase its quantity
        cart[existingProductIndex].quantity =
          parseFloat(cart[existingProductIndex].quantity) + 1;
      } else {
        const productToAdd = { ...action.payload, quantity: action.payload.quantity };
        cart.push(productToAdd);
      }
      return cart;
    }

    case 'REMOVE_FROM_CART': {
      const cart = [...state];
      cart.splice(action.payload.index, 1);
      return cart;
    }

    case 'UPDATE_PRODUCT_QUANTITY': {
      const cart = [...state];
      let existingProductIndex = action.payload.cart_index;

      if (existingProductIndex !== -1) {
        cart[existingProductIndex].quantity = action.payload.newQuantity;
        if (action.payload.newQuantity <= 0) {
          cart.splice(existingProductIndex, 1);
        }
      }

      return cart;
    }

    case 'UPDATE_CART_ITEM': {
      const cart = [...state];
      let existingProductIndex = action.payload.cart_index;
      if (!['reload', 'custom'].includes(action.payload.product_type) && !existingProductIndex) {
        existingProductIndex = cart.findIndex(
          (item) =>
            item.id === action.payload.id &&
            item.batch_number === action.payload.batch_number
        );
      }
      
      if (existingProductIndex !== -1) {
        const updatedItem = {
          ...cart[existingProductIndex],
          ...action.payload,
        };

        cart[existingProductIndex] = updatedItem;

        // Remove item if quantity becomes 0 or negative
        if (updatedItem.quantity == 0) {
          cart.splice(existingProductIndex, 1);
        }
      }

      return cart;
    }

    case 'EMPTY_CART': {
      return [];
    }

    case 'HOLD_CART': {
      // Held carts now live in the database through the held-cart API.
      return [];
    }

    case 'SET_HELD_CART_TO_CART': {
      return [...action.payload.cart];
    }

    default:
      return state;
  }
};

// Custom hook for cart logic, common for both sales and purchase contexts
// State key can be both purchase_cart or sales_cart
const useCartBase = (initialStateKey) => {
  const persistedState = localStorage.getItem(initialStateKey);
  const [cartState, dispatch] = useReducer(cartReducer, persistedState ? JSON.parse(persistedState) : []);

  const addToCart = (item, quantity = 1) => {
    dispatch({ type: 'ADD_TO_CART', payload: { ...item, quantity } });
  };

  const removeFromCart = (index) => {
    dispatch({
      type: 'REMOVE_FROM_CART',
      payload: { index }, // product should contain at least id and batch_number
    });
  };

  const updateProductQuantity = (itemId, batchNumber, newQuantity, cart_index) => {
    dispatch({
      type: 'UPDATE_PRODUCT_QUANTITY',
      payload: { id: itemId, batch_number: batchNumber, newQuantity, cart_index },
    });
  };

  const updateCartItem = (item) => {
    dispatch({
      type: 'UPDATE_CART_ITEM',
      payload: item,
    });
  };

  const holdCart = async (meta = {}) => {
    const response = await axios.post('/pos/held-carts', {
      contact_id: meta.contact_id ?? null,
      note: meta.note ?? null,
      label: meta.label ?? null,
      deposit: meta.deposit ?? 0,
      expires_in_hours: meta.expires_in_hours ?? null,
      items: cartState,
    });
    dispatch({ type: 'EMPTY_CART' });
    return response.data;
  };

  const emptyCart = () => {
    dispatch({ type: 'EMPTY_CART' });
  };

  // Set a held cart as the current cart from the items returned by the API.
  // An array of items is the normal path; a legacy localStorage key is kept
  // only as a fallback for carts held before the upgrade.
  const setHeldCartToCart = (itemsOrKey) => {
    if (Array.isArray(itemsOrKey)) {
      if (itemsOrKey.length > 0) {
        dispatch({ type: 'SET_HELD_CART_TO_CART', payload: { cart: itemsOrKey } });
      }
      return;
    }

    const heldCarts = JSON.parse(localStorage.getItem('heldCarts')) || {};
    const cart = heldCarts[itemsOrKey] || [];
    if (cart.length > 0) {
      dispatch({ type: 'SET_HELD_CART_TO_CART', payload: { cart } });
      delete heldCarts[itemsOrKey];
      localStorage.setItem('heldCarts', JSON.stringify(heldCarts));
    }
  };

  const removeHeldItem = async (id) => {
    if (typeof id === 'number' || /^\d+$/.test(String(id))) {
      await axios.delete(`/pos/held-carts/${id}`);
      return;
    }

    const heldCarts = JSON.parse(localStorage.getItem('heldCarts')) || {};
    delete heldCarts[id];
    localStorage.setItem('heldCarts', JSON.stringify(heldCarts));
  };

  useEffect(() => {
    localStorage.setItem(initialStateKey, JSON.stringify(cartState));
  }, [cartState, initialStateKey]);

  return { cartState, addToCart, removeFromCart, updateProductQuantity, emptyCart, updateCartItem, holdCart, setHeldCartToCart, removeHeldItem };
};

export default useCartBase;
