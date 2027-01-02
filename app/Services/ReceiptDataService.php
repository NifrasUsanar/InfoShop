<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\SaleAdjustment;
use App\Models\SaleItem;
use App\Models\Setting;
use App\Models\User;
use App\Support\Charges\SaleAdjustmentPresenter;
use Illuminate\Support\Facades\DB;

class ReceiptDataService
{
    /**
     * Get receipt data for a given sale ID
     * Returns a structured array with sale, salesItems, settings, and user_name
     *
     * @param int $saleId
     * @return array
     */
    public static function getReceiptData($saleId)
    {
        $imageUrl = config('app.public_path_prefix');

        // Fetch all settings
        $settings = Setting::all();
        $settingArray = $settings->pluck('meta_value', 'meta_key')->all();
        // A shop without a logo setting must still be able to print a receipt.
        $settingArray['shop_logo'] = $imageUrl . ($settingArray['shop_logo'] ?? '');

        // Fetch sale with joins
        $sale = Sale::select(
            'sales.id',
            'contact_id',
            'sale_date',
            'sale_time',
            'total_amount',
            'total_charge_amount',
            'discount',
            'loyalty_points_redeemed',
            'loyalty_discount',
            'loyalty_points_earned',
            'amount_received',
            'status',
            'payment_status',
            'stores.address',
            'contacts.name',
            'contacts.whatsapp',
            'contacts.balance as contact_balance',
            'sales.created_by',
            'invoice_number',
            'sales.public_token',
            'stores.sale_prefix',
            'stores.contact_number',
            'sales.created_at',
            // Whether the master has this sale yet: the receipt says so, so
            // nobody walks away with a receipt of a sale the shop does not
            // know about. The sync id says the counter made the sale - a sale
            // without one is the master's own and is never waiting.
            'sales.synced_at',
            'sales.sync_id',
            'sales.sync_state',
            'sales.sync_error'
        )
            ->leftJoin('contacts', 'sales.contact_id', '=', 'contacts.id')
            ->join('stores', 'sales.store_id', '=', 'stores.id')
            ->where('sales.id', $saleId)
            ->first();

        // Fetch merchandise sale items with joins. Applied charges/taxes live
        // in sale_adjustments and are returned separately.
        $salesItems = SaleItem::select(
            'sale_items.quantity',
            'sale_items.unit_price',
            'sale_items.discount',
            'sale_items.flat_discount',
            'sale_items.free_quantity',
            'sale_items.item_type',
            'sale_items.description',
            'products.name',
            DB::raw("CASE
                WHEN products.product_type = 'reload'
                THEN reload_and_bill_metas.account_number
                ELSE NULL
             END as account_number")
        )
            ->leftJoin('products', 'sale_items.product_id', '=', 'products.id')
            ->leftJoin('reload_and_bill_metas', function ($join) {
                $join->on('sale_items.id', '=', 'reload_and_bill_metas.sale_item_id')
                    ->where('products.product_type', '=', 'reload');
            })
            ->where('sale_items.sale_id', $saleId)
            ->where(function ($query) {
                $query->whereNull('sale_items.item_type')
                    ->orWhere('sale_items.item_type', '!=', 'charge');
            })
            ->whereNull('sale_items.charge_id')
            ->get();

        $adjustments = SaleAdjustment::where('sale_id', $saleId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (SaleAdjustment $adjustment) => SaleAdjustmentPresenter::forSale($adjustment))
            ->values()
            ->all();

        // Fetch user name
        $user = User::find($sale->created_by);

        return [
            'sale' => $sale,
            'salesItems' => $salesItems,
            'adjustments' => $adjustments,
            'settings' => $settingArray,
            'user_name' => $user->name ?? 'Unknown',
        ];
    }
}
