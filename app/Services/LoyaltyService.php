<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\LoyaltyPointTransaction;
use App\Models\Sale;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

class LoyaltyService
{
    public const GUEST_CONTACT_ID = 1;

    /**
     * Current loyalty configuration with safe defaults.
     *
     * @return array{amount_per_point: float, max_points_per_purchase: float, points_expiration_days: int, min_points_for_redeem: float}
     */
    public static function settings(): array
    {
        $raw = Setting::where('meta_key', 'loyalty_points_settings')->value('meta_value');
        $parsed = $raw ? json_decode($raw, true) : [];
        $parsed = is_array($parsed) ? $parsed : [];

        return [
            'amount_per_point' => (float) ($parsed['amount_per_point'] ?? 0),
            'max_points_per_purchase' => (float) ($parsed['max_points_per_purchase'] ?? 0),
            'points_expiration_days' => (int) ($parsed['points_expiration_days'] ?? 0),
            'min_points_for_redeem' => (float) ($parsed['min_points_for_redeem'] ?? 0),
        ];
    }

    public static function enabled(): bool
    {
        return self::settings()['amount_per_point'] > 0;
    }

    public static function balanceFor(Contact|int|null $contact): float
    {
        if (! $contact) {
            return 0.0;
        }

        $id = $contact instanceof Contact ? $contact->id : $contact;

        return (float) (Contact::whereKey($id)->value('loyalty_points') ?? 0);
    }

    /**
     * Validate a points redemption before a checkout starts.
     *
     * @return array{ok: bool, points: float, amount: float, error?: string}
     */
    public static function validateRedemption(?Contact $contact, float $points): array
    {
        $points = max(0, round($points, 2));
        $settings = self::settings();

        if ($points <= 0) {
            return ['ok' => true, 'points' => 0.0, 'amount' => 0.0];
        }

        if (! self::enabled()) {
            return ['ok' => false, 'points' => 0.0, 'amount' => 0.0, 'error' => 'Loyalty points are not enabled.'];
        }

        if (! $contact || (int) $contact->id === self::GUEST_CONTACT_ID) {
            return ['ok' => false, 'points' => 0.0, 'amount' => 0.0, 'error' => 'Select a customer to redeem loyalty points.'];
        }

        if ($settings['min_points_for_redeem'] > 0 && $points < $settings['min_points_for_redeem']) {
            return ['ok' => false, 'points' => 0.0, 'amount' => 0.0, 'error' => 'At least '.$settings['min_points_for_redeem'].' points are needed to redeem.'];
        }

        $balance = (float) ($contact->loyalty_points ?? 0);

        if ($points > $balance) {
            return ['ok' => false, 'points' => 0.0, 'amount' => 0.0, 'error' => 'The customer does not have enough loyalty points.'];
        }

        return [
            'ok' => true,
            'points' => $points,
            'amount' => round($points * $settings['amount_per_point'], 2),
        ];
    }

    /**
     * Record a redemption for a sale and reduce the customer's balance.
     */
    public static function redeem(Contact $contact, float $points, Sale $sale, ?int $userId = null): float
    {
        $check = self::validateRedemption($contact, $points);

        if (! $check['ok']) {
            throw new \RuntimeException($check['error'] ?? 'Invalid loyalty redemption.');
        }

        if ($check['points'] <= 0) {
            return 0.0;
        }

        $contact = Contact::whereKey($contact->id)->lockForUpdate()->firstOrFail();

        if ($check['points'] > (float) $contact->loyalty_points) {
            throw new \RuntimeException('The customer does not have enough loyalty points.');
        }

        LoyaltyPointTransaction::create([
            'contact_id' => $contact->id,
            'store_id' => $sale->store_id,
            'points' => -abs($check['points']),
            'type' => 'redeem',
            'description' => 'Redeemed on Sale #'.($sale->invoice_number ?: $sale->id),
            'reference_id' => $sale->id,
            'created_by' => $userId ?? $sale->created_by ?? auth()->id(),
        ]);

        $newBalance = max(0, (float) $contact->loyalty_points - $check['points']);
        $contact->loyalty_points = $newBalance;
        $contact->loyalty_points_balance = $newBalance;
        $contact->save();

        return $check['amount'];
    }

    /**
     * Award points for a completed sale. Returns the number of points earned.
     */
    public static function earnForSale(Sale $sale): float
    {
        if (($sale->sale_type ?? 'sale') !== 'sale') {
            return 0.0;
        }

        if (! self::enabled()) {
            return 0.0;
        }

        $contactId = $sale->contact_id;

        if (! $contactId || (int) $contactId === self::GUEST_CONTACT_ID) {
            return 0.0;
        }

        $existing = LoyaltyPointTransaction::where('type', 'earn')
            ->where('reference_id', $sale->id)
            ->first();

        if ($existing) {
            return (float) $existing->points;
        }

        $settings = self::settings();
        $base = max(0, (float) $sale->total_amount);
        $points = floor($base / $settings['amount_per_point']);

        if ($settings['max_points_per_purchase'] > 0) {
            $points = min($points, $settings['max_points_per_purchase']);
        }

        if ($points <= 0) {
            return 0.0;
        }

        $contact = Contact::whereKey($contactId)->lockForUpdate()->firstOrFail();

        LoyaltyPointTransaction::create([
            'contact_id' => $contact->id,
            'store_id' => $sale->store_id,
            'points' => $points,
            'type' => 'earn',
            'description' => 'Earned on Sale #'.($sale->invoice_number ?: $sale->id),
            'expires_at' => $settings['points_expiration_days'] > 0
                ? now()->addDays($settings['points_expiration_days'])
                : null,
            'reference_id' => $sale->id,
            'created_by' => $sale->created_by ?? auth()->id(),
        ]);

        $newBalance = (float) $contact->loyalty_points + $points;
        $contact->loyalty_points = $newBalance;
        $contact->loyalty_points_balance = $newBalance;
        $contact->save();

        return (float) $points;
    }

    /**
     * Adjust a customer's points manually. Positive adds, negative removes.
     */
    public static function adjust(Contact $contact, float $points, string $description, ?int $storeId = null, ?int $userId = null): LoyaltyPointTransaction
    {
        if ($points == 0.0) {
            throw new \RuntimeException('Adjustment points cannot be zero.');
        }

        return DB::transaction(function () use ($contact, $points, $description, $storeId, $userId) {
            $contact = Contact::whereKey($contact->id)->lockForUpdate()->firstOrFail();
            $newBalance = max(0, (float) $contact->loyalty_points + $points);
            $applied = $newBalance - (float) $contact->loyalty_points;

            if ($applied == 0.0) {
                throw new \RuntimeException('The adjustment would leave the balance unchanged.');
            }

            $transaction = LoyaltyPointTransaction::create([
                'contact_id' => $contact->id,
                'store_id' => $storeId ?? auth()->user()?->store_id ?? 1,
                'points' => $applied,
                'type' => 'manual_adjustment',
                'description' => $description ?: 'Manual adjustment',
                'created_by' => $userId ?? auth()->id() ?? 1,
            ]);

            $contact->loyalty_points = $newBalance;
            $contact->loyalty_points_balance = $newBalance;
            $contact->save();

            return $transaction;
        });
    }

    /**
     * Expire earned points that have passed their expiry date.
     */
    public static function expireDue(): int
    {
        $expiredCount = 0;

        $due = LoyaltyPointTransaction::where('type', 'earn')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->get();

        foreach ($due as $earn) {
            $alreadyExpired = LoyaltyPointTransaction::where('type', 'expire')
                ->where('reference_id', $earn->id)
                ->exists();

            if ($alreadyExpired) {
                continue;
            }

            DB::transaction(function () use ($earn, &$expiredCount) {
                $contact = Contact::whereKey($earn->contact_id)->lockForUpdate()->first();

                if (! $contact) {
                    return;
                }

                $available = (float) $contact->loyalty_points;
                $expire = min((float) $earn->points, max(0, $available));

                if ($expire <= 0) {
                    return;
                }

                LoyaltyPointTransaction::create([
                    'contact_id' => $contact->id,
                    'store_id' => $earn->store_id,
                    'points' => -abs($expire),
                    'type' => 'expire',
                    'description' => 'Points expired from transaction #'.$earn->id,
                    'reference_id' => $earn->id,
                    'created_by' => $earn->created_by ?? 1,
                ]);

                $newBalance = max(0, $available - $expire);
                $contact->loyalty_points = $newBalance;
                $contact->loyalty_points_balance = $newBalance;
                $contact->save();

                $expiredCount++;
            });
        }

        return $expiredCount;
    }
}
