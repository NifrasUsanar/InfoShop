import React, { createContext, useContext, useMemo, useState, useEffect, useRef } from 'react';
import useCartBase from './useCartBase';
import axios from 'axios';
import {
  calculateChargeAmount as computeChargeAmount,
  chargeBaseAfterDiscount,
  normalizeDefaultCharges,
} from '@/lib/charges';

const SalesContext = createContext();

const SalesProvider = ({ children, cartType = 'sales_cart', defaultCharges = [] }) => {
  const { cartState, addToCart, removeFromCart, updateProductQuantity, emptyCart, updateCartItem, holdCart: holdCartBase, setHeldCartToCart: setHeldCartToCartBase, removeHeldItem } = useCartBase(cartType);
  const [charges, setCharges] = useState([]);
  const [discount, setDiscount] = useState(0);

  const buildDefaultCharges = () => {
    const isReturn = cartType === 'sales_return_cart';

    return normalizeDefaultCharges(defaultCharges, isReturn);
  };

  const holdCart = async (meta = {}) => {
    const result = await holdCartBase({
      ...meta,
      charges,
      discount,
    });
    setCharges(buildDefaultCharges());
    setDiscount(0);
    return result;
  };

  const setHeldCartToCart = (payload) => {
    if (Array.isArray(payload)) {
      setHeldCartToCartBase(payload);
      return;
    }

    if (payload && typeof payload === 'object' && Array.isArray(payload.items)) {
      if (payload.items.length > 0) {
        setHeldCartToCartBase(payload.items);
      }
      if (Array.isArray(payload.charges)) {
        setCharges(payload.charges);
      }
      setDiscount(Number(payload.discount ?? 0));
      return;
    }

    setHeldCartToCartBase(payload);
  };

  // Track previous defaultCharges to prevent infinite loops
  const prevDefaultChargesRef = useRef();
  const prevCartTypeRef = useRef();

  // Initialize charges from defaultCharges prop (no API calls)
  useEffect(() => {
    // Check if defaultCharges or cartType actually changed
    const chargesChanged = JSON.stringify(prevDefaultChargesRef.current) !== JSON.stringify(defaultCharges);
    const cartTypeChanged = prevCartTypeRef.current !== cartType;

    if (!chargesChanged && !cartTypeChanged) {
      return; // Skip if nothing changed
    }

    prevDefaultChargesRef.current = defaultCharges;
    prevCartTypeRef.current = cartType;

    setCharges(buildDefaultCharges());
  }, [defaultCharges, cartType]);

  const addCharge = (charge) => {
    setCharges((prevCharges) => [
      ...prevCharges,
      {
        ...charge,
        id: charge.id || `charge_${Date.now()}`,
      },
    ]);
  };

  const removeCharge = (chargeId) => {
    setCharges((prevCharges) =>
      prevCharges.filter((charge) => charge.id !== chargeId)
    );
  };

  const updateCharge = (chargeId, updatedData) => {
    setCharges((prevCharges) =>
      prevCharges.map((charge) =>
        charge.id === chargeId ? { ...charge, ...updatedData } : charge
      )
    );
  };

  const { cartTotal, totalQuantity, totalProfit } = useMemo(() => {
    return cartState.reduce(
      (acc, item) => {
        const quantity = Number(item.quantity)
        const cost = Number(item.cost)
        const unitPrice = Number(item.price);
        const unitDiscount = Number(item.discount || 0);
        const flatDiscount = Number(item.flat_discount || 0);

        const discountedUnitPrice = unitPrice - unitDiscount;
        const itemTotal = discountedUnitPrice * quantity - flatDiscount;
        const itemProfit = (discountedUnitPrice - cost) * quantity - flatDiscount;

        acc.cartTotal += itemTotal;
        acc.totalQuantity += quantity;
        acc.totalProfit += itemProfit;

        return acc;
      },
      { cartTotal: 0, totalQuantity: 0, totalProfit: 0 }
    );
  }, [cartState]);

  const returnChargeAmount = (charge) => {
    if (cartType !== 'sales_return_cart') {
      return null;
    }

    const originalAmount = Number(charge.original_amount);
    const originalQuantity = Number(charge.original_quantity);
    if (!Number.isFinite(originalAmount) || !Number.isFinite(originalQuantity) || originalQuantity <= 0) {
      return null;
    }

    const proportion = Math.min(1, Math.abs(Number(totalQuantity || 0)) / originalQuantity);
    return -Math.abs(originalAmount) * proportion;
  };

  const calculateChargeAmount = (charge) => {
    const returnedAmount = returnChargeAmount(charge);
    if (returnedAmount !== null) {
      return returnedAmount;
    }

    return computeChargeAmount(charge, Math.abs(cartTotal));
  };

  const calculateChargeAmountWithDiscount = (charge, discountAmount = discount) => {
    const returnedAmount = returnChargeAmount(charge);
    if (returnedAmount !== null) {
      return returnedAmount;
    }

    const discountedCartTotal = chargeBaseAfterDiscount(cartTotal, discountAmount);
    return computeChargeAmount(charge, discountedCartTotal);
  };

  const calculateChargesWithDiscount = (discountAmount) => {
    return charges.reduce(
      (sum, charge) => sum + calculateChargeAmountWithDiscount(charge, discountAmount),
      0
    );
  };

  const totalChargeAmount = useMemo(() => {
    return charges.reduce((sum, charge) => sum + calculateChargeAmount(charge), 0);
  }, [charges, cartTotal]);

  const finalTotal = useMemo(() => {
    return cartTotal + totalChargeAmount;
  }, [cartTotal, totalChargeAmount]);

  // Reset charges and discount when cart is emptied (for next transaction)
  const handleEmptyCart = () => {
    emptyCart();

    // Reset charges to default charges
    setCharges(buildDefaultCharges());
    setDiscount(0);
  };

  // Empty only cart items, preserve charges and discount
  const emptyCartItemsOnly = () => {
    emptyCart();
  };

  return (
    <SalesContext.Provider
      value={{
        cartState,
        cartTotal,
        totalQuantity,
        totalProfit,
        charges,
        totalChargeAmount,
        finalTotal,
        discount,
        setDiscount,
        calculateChargeAmount,
        calculateChargeAmountWithDiscount,
        calculateChargesWithDiscount,
        addCharge,
        removeCharge,
        updateCharge,
        addToCart,
        removeFromCart,
        updateProductQuantity,
        emptyCart: handleEmptyCart,
        emptyCartItemsOnly,
        updateCartItem,
        holdCart,
        setHeldCartToCart,
        removeHeldItem,
      }}
    >
      {children}
    </SalesContext.Provider>
  );
};

const useSales = () => {
  const context = useContext(SalesContext);
  if (!context) {
    throw new Error('useSales must be used within a SalesProvider');
  }
  return context;
};

export { SalesProvider, useSales };
