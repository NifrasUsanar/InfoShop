/**
 * What a contact's balance means, in words.
 *
 * A negative balance is money the contact still has to pay / the shop still
 * has to pay: a customer owes the shop, the shop owes a supplier. A positive
 * balance is an advance: the customer has paid ahead, or the shop has paid a
 * supplier ahead.
 */
export const balanceMeaning = (type, balance) => {
    const value = Number(balance ?? 0);

    if (Math.abs(value) < 0.005) {
        return "Settled up";
    }

    if (type === "vendor") {
        return value < 0 ? "The shop owes this supplier" : "Advance paid to this supplier";
    }

    return value < 0 ? "This customer owes the shop" : "Advance held for this customer";
};

/**
 * The heading of the total strip above the contacts list.
 */
export const totalBalanceLabel = (type, total) => {
    const value = Number(total ?? 0);

    if (Math.abs(value) < 0.005) {
        return "Balances settled up";
    }

    if (type === "vendor") {
        return value < 0 ? "The shop owes suppliers" : "Advances paid to suppliers";
    }

    return value < 0 ? "Customers owe the shop" : "Advances held from customers";
};
