import React from "react";
import { Head } from "@inertiajs/react";
import { ReceiptDisplay } from "./ReceiptDisplay";

export default function Receipt({ sale, salesItems, adjustments = [], settings, user_name, credit_sale = false, public_url, isPublic = false }) {

    return (
        <>
            <Head title="Sale Receipt" />
            <ReceiptDisplay
                sale={sale}
                salesItems={salesItems}
                adjustments={adjustments}
                settings={settings}
                user_name={user_name}
                credit_sale={credit_sale}
                public_url={public_url}
                isPublic={isPublic}
                autoTriggerPrint={false}
                hideActionButtons={false}
            />
        </>
    );
}
